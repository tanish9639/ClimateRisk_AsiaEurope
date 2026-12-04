"""Internal FastAPI service for trained, versioned heatwave prediction models."""
from __future__ import annotations

import json
import math
import os
from datetime import date, timedelta
from pathlib import Path
from typing import Annotated, Any, Optional

import joblib
import pandas as pd
from fastapi import FastAPI, Header, HTTPException, status
from pydantic import BaseModel, Field, model_validator
from climate_model import MODEL_TYPE, predict_daily_climatology, risk_category

BASE_DIR = Path(__file__).resolve().parent
CATALOG_PATH = Path(os.getenv("MODEL_CATALOG_PATH", str(BASE_DIR / "artifacts/model_catalog.json")))
FEATURES_PATH = Path(os.getenv("FEATURES_PATH", str(BASE_DIR.parent / "data/processed/heatwave_features.csv")))
MODEL_DIR = Path(os.getenv("MODEL_DIR", str(BASE_DIR / "artifacts")))
SERVICE_TOKEN = os.getenv("CLIMATE_ML_TOKEN", "")
FEATURE_COLUMNS = ["temp_max_c", "temp_min_c", "temp_mean_c", "temp_range_c", "rolling_3d_temp_max", "rolling_7d_temp_max", "temp_max_change_c", "sin_day_of_year", "cos_day_of_year", "latitude"]
PREDICTION_HORIZON_DAYS = 1

app = FastAPI(title="ClimateRisk Global ML Service", version="1.0.0", docs_url=None, redoc_url=None)


class HeatwaveRequest(BaseModel):
    model_version: str = Field(min_length=1, max_length=80)
    region_id: int = Field(gt=0)
    region_name: str = Field(min_length=1, max_length=180)
    prediction_start: date
    prediction_end: date
    region_latitude: Optional[float] = Field(default=None, ge=-90, le=90)
    scenario_weather: Optional["ScenarioWeather"] = None


class ScenarioWeather(BaseModel):
    """User-provided previous-day and rolling temperature estimates for a future scenario."""

    temp_max_c: float = Field(ge=-90, le=70)
    temp_min_c: float = Field(ge=-90, le=70)
    temp_mean_c: float = Field(ge=-90, le=70)
    rolling_3d_temp_max: float = Field(ge=-90, le=70)
    rolling_7d_temp_max: float = Field(ge=-90, le=70)
    temp_max_change_c: float = Field(ge=-40, le=40)

    @model_validator(mode="after")
    def validate_temperature_order(self) -> "ScenarioWeather":
        if not self.temp_min_c <= self.temp_mean_c <= self.temp_max_c:
            raise ValueError("Scenario temperatures must satisfy minimum <= mean <= maximum")
        return self


HeatwaveRequest.model_rebuild()


class ClimatologyRequest(BaseModel):
    model_version: str = Field(min_length=1, max_length=80)
    city: str = Field(min_length=1, max_length=180)
    prediction_date: date


def require_internal_token(token: Annotated[Optional[str], Header(alias="X-Internal-Token")] = None) -> None:
    if not SERVICE_TOKEN or token != SERVICE_TOKEN:
        raise HTTPException(status_code=status.HTTP_401_UNAUTHORIZED, detail="Internal service authentication failed")


def load_catalog() -> dict[str, Any]:
    if not CATALOG_PATH.exists():
        return {"models": []}
    return json.loads(CATALOG_PATH.read_text())


def find_model(version: str) -> dict[str, Any]:
    for item in load_catalog().get("models", []):
        if item.get("version") == version:
            return item
    raise HTTPException(status_code=404, detail="Model version is not registered")


def model_artifact_path(model: dict[str, Any]) -> Path:
    """Resolve a catalog artifact without allowing paths outside MODEL_DIR."""
    artifact_name = model.get("artifact")
    if not isinstance(artifact_name, str) or not artifact_name:
        raise HTTPException(status_code=503, detail="The model catalog does not contain a usable artifact reference")

    model_dir = MODEL_DIR.resolve()
    artifact = (model_dir / artifact_name).resolve()
    if not artifact.is_relative_to(model_dir):
        raise HTTPException(status_code=422, detail="The model artifact reference is outside the configured model directory")
    return artifact


@app.get("/health")
def health() -> dict[str, Any]:
    catalog = load_catalog()
    return {"status": "ok", "models_registered": len(catalog.get("models", [])), "features_available": FEATURES_PATH.exists()}


@app.get("/models")
def models(x_internal_token: Annotated[Optional[str], Header()] = None) -> dict[str, Any]:
    require_internal_token(x_internal_token)
    return {"models": load_catalog().get("models", [])}


@app.get("/models/{version}/metrics")
def metrics(version: str, x_internal_token: Annotated[Optional[str], Header()] = None) -> dict[str, Any]:
    require_internal_token(x_internal_token)
    model = find_model(version)
    return {"version": version, "metrics": model.get("metrics"), "target_definition": model.get("target_definition"), "limitations": model.get("limitations")}


@app.post("/predict/heatwave")
def predict_heatwave(request: HeatwaveRequest, x_internal_token: Annotated[Optional[str], Header()] = None) -> dict[str, Any]:
    require_internal_token(x_internal_token)
    if (request.prediction_end - request.prediction_start).days != PREDICTION_HORIZON_DAYS:
        raise HTTPException(
            status_code=422,
            detail=f"prediction_end must be exactly {PREDICTION_HORIZON_DAYS} days after prediction_start (the end date is exclusive)",
        )
    if request.prediction_start.year != 2027:
        raise HTTPException(status_code=422, detail="The prediction service accepts 2027 target dates only")
    model_info = find_model(request.model_version)
    if model_info.get("model_type") == MODEL_TYPE:
        raise HTTPException(status_code=422, detail="Select the 2027 climatology endpoint for this model version")
    artifact = model_artifact_path(model_info)
    if not artifact.exists():
        raise HTTPException(status_code=503, detail="Validated model artifact is unavailable")
    if request.scenario_weather is None or request.region_latitude is None:
        raise HTTPException(status_code=422, detail="2027 predictions require estimated previous-day temperatures and a registered city latitude")
    feature_date = request.prediction_start - timedelta(days=1)
    day_of_year = feature_date.timetuple().tm_yday
    weather = request.scenario_weather
    recent = pd.DataFrame([{
        "city": request.region_name,
        "observed_on": pd.Timestamp(feature_date),
        "temp_max_c": weather.temp_max_c,
        "temp_min_c": weather.temp_min_c,
        "temp_mean_c": weather.temp_mean_c,
        "temp_range_c": weather.temp_max_c - weather.temp_min_c,
        "rolling_3d_temp_max": weather.rolling_3d_temp_max,
        "rolling_7d_temp_max": weather.rolling_7d_temp_max,
        "temp_max_change_c": weather.temp_max_change_c,
        "sin_day_of_year": math.sin(2 * math.pi * day_of_year / 365.25),
        "cos_day_of_year": math.cos(2 * math.pi * day_of_year / 365.25),
        "latitude": request.region_latitude,
    }])
    input_source = "user_supplied_2027_scenario_weather_estimates"
    pipeline = joblib.load(artifact)
    probability = float(pipeline.predict_proba(recent[FEATURE_COLUMNS])[0][1])
    risk_category = "low" if probability < .20 else "moderate" if probability < .50 else "high"
    return {
        "model_version": request.model_version,
        "target": "2027_next_day_heatwave_risk_scenario",
        "prediction_horizon_days": PREDICTION_HORIZON_DAYS,
        "probability": round(probability, 5),
        "risk_category": risk_category,
        "uncertainty": "This 2027 probability is a temperature-only next-day >=30 degC risk scenario from a model trained on one year of 2025 data for eight cities. It uses user-supplied weather estimates, not verified 2027 observations or a live forecast. It is not a climatological heatwave definition, disaster likelihood, or official warning.",
        "input_summary": {"city": str(recent.iloc[0]["city"]), "feature_date": str(recent.iloc[0]["observed_on"].date()), "target_date": str(request.prediction_start), "input_source": input_source, "features": {key: float(recent.iloc[0][key]) for key in FEATURE_COLUMNS}},
    }


@app.post("/predict/2027-climatology")
def predict_2027_climatology(request: ClimatologyRequest, x_internal_token: Annotated[Optional[str], Header()] = None) -> dict[str, Any]:
    """Return the trained calendar-season estimate for one supported city/date."""
    require_internal_token(x_internal_token)
    if request.prediction_date.year != 2027:
        raise HTTPException(status_code=422, detail="The climatology endpoint accepts 2027 target dates only")
    model_info = find_model(request.model_version)
    if model_info.get("model_type") != MODEL_TYPE:
        raise HTTPException(status_code=422, detail="The selected model is not a daily climatology model")
    artifact = model_artifact_path(model_info)
    if not artifact.exists():
        raise HTTPException(status_code=503, detail="Validated model artifact is unavailable")
    try:
        model = joblib.load(artifact)
        result = predict_daily_climatology(model, [request.city], [request.prediction_date]).iloc[0]
    except (KeyError, ValueError) as exception:
        raise HTTPException(status_code=422, detail=str(exception)) from exception
    probability = float(result["probability_daily_maximum_at_least_30_c"])
    estimated_maximum = float(result["estimated_mean_maximum_temperature_c"])
    return {
        "model_version": request.model_version,
        "model_type": MODEL_TYPE,
        "target": "2027_daily_climatology_heat_risk",
        "prediction_date": request.prediction_date.isoformat(),
        "probability_daily_maximum_at_least_30_c": round(probability, 5),
        "estimated_mean_daily_maximum_temperature_c": round(estimated_maximum, 3),
        "risk_category": risk_category(probability),
        "input_source": "historical_reanalysis_climatology",
        "uncertainty": model_info.get("limitations"),
    }
