"""Train a multi-year city seasonal model and precompute daily 2027 estimates."""
from __future__ import annotations

import argparse
import hashlib
import json
import sys
from datetime import date, datetime, timezone
from pathlib import Path

import joblib
import numpy as np
import pandas as pd
from sklearn.linear_model import LogisticRegression, Ridge
from sklearn.metrics import accuracy_score, average_precision_score, brier_score_loss, mean_absolute_error, mean_squared_error, roc_auc_score
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import StandardScaler

BASE_DIR = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(BASE_DIR))
from climate_model import (  # noqa: E402
    CITY_ORDER, FEATURE_COLUMNS, MODEL_TYPE, MODEL_VERSION, TARGET_THRESHOLD_C,
    build_features, predict_daily_climatology, risk_category,
)

DEFAULT_DATA = BASE_DIR.parent / "data/raw/era5_land_daily_2000_2025.csv"
TARGET_DEFINITION = (
    "Daily probability that the local-calendar-date maximum temperature reaches 30°C or higher, "
    "estimated from that city's multi-year seasonal pattern; paired with a city/date seasonal mean-maximum estimate. "
    "This is a climatological estimate, not a day-specific weather forecast or official heatwave warning."
)
LIMITATIONS = (
    "Uses 2000–2025 ERA5-Land reanalysis daily temperatures for eight city grid points. "
    "The 2027 values are seasonal climate estimates based on city and calendar season only; they do not predict "
    "the actual weather or account for a specific 2027 weather system, year-specific climate anomaly, urban microclimate, "
    "humidity, wind, exposure, or local heat-health thresholds. Historical reanalysis is modelled data, not station-verified observations."
)


def source_hash(path: Path) -> str:
    return hashlib.sha256(path.read_bytes()).hexdigest()


def binary_metrics(labels: pd.Series, probability: np.ndarray) -> dict:
    predicted = probability >= 0.5
    return {
        "threshold": TARGET_THRESHOLD_C,
        "accuracy_at_0_5": round(float(accuracy_score(labels, predicted)), 4),
        "average_precision": round(float(average_precision_score(labels, probability)), 4),
        "roc_auc": round(float(roc_auc_score(labels, probability)), 4),
        "brier_score": round(float(brier_score_loss(labels, probability)), 4),
        "hot_day_rate": round(float(labels.mean()), 4),
    }


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("data", type=Path, nargs="?", default=DEFAULT_DATA, help="Daily ERA5-Land temperature CSV")
    parser.add_argument("--holdout-start", default="2021-01-01", help="First date reserved for time-based validation")
    parser.add_argument("--output-dir", type=Path, default=BASE_DIR / "artifacts")
    parser.add_argument("--forecast-output", type=Path, default=BASE_DIR.parent / "data/processed/forecast_2027.csv")
    args = parser.parse_args()
    if not args.data.is_file():
        raise FileNotFoundError(f"Historical data was not found: {args.data}")
    if args.data.with_suffix(".manifest.json").exists():
        manifest = json.loads(args.data.with_suffix(".manifest.json").read_text(encoding="utf-8"))
        if manifest.get("source") != "Open-Meteo Historical Weather API, ERA5-Land reanalysis":
            raise ValueError("Training input provenance does not identify the expected ERA5-Land source")
    else:
        raise ValueError("A matching source manifest is required beside the historical data CSV")

    frame = pd.read_csv(args.data, parse_dates=["observed_on"])
    required = {"region_name", "iso_code", "observed_on", "maximum_temperature_c"}
    if missing := required.difference(frame.columns):
        raise ValueError(f"Historical CSV is missing columns: {', '.join(sorted(missing))}")
    frame["maximum_temperature_c"] = pd.to_numeric(frame["maximum_temperature_c"], errors="coerce")
    frame = frame.dropna(subset=["region_name", "observed_on", "maximum_temperature_c"]).copy()
    if set(frame["region_name"].unique()) != set(CITY_ORDER):
        raise ValueError("Historical data must contain all eight project cities")
    if frame["observed_on"].dt.year.max() >= 2027:
        raise ValueError("Training data must contain historical dates only, before 2027")
    frame["hot_day"] = frame["maximum_temperature_c"].ge(TARGET_THRESHOLD_C).astype(int)
    holdout_start = pd.Timestamp(args.holdout_start)
    train = frame[frame["observed_on"] < holdout_start]
    holdout = frame[frame["observed_on"] >= holdout_start]
    if train.empty or holdout.empty or train["hot_day"].nunique() != 2 or holdout["hot_day"].nunique() != 2:
        raise ValueError("Chronological validation period must contain both hot and non-hot days")

    x_train = build_features(train["region_name"], train["observed_on"])
    x_holdout = build_features(holdout["region_name"], holdout["observed_on"])
    classifier = Pipeline([
        ("scale", StandardScaler()),
        ("model", LogisticRegression(C=0.8, max_iter=4000, solver="lbfgs", random_state=42)),
    ])
    regressor = Pipeline([
        ("scale", StandardScaler()),
        ("model", Ridge(alpha=4.0)),
    ])
    classifier.fit(x_train, train["hot_day"])
    regressor.fit(x_train, train["maximum_temperature_c"])
    holdout_probability = classifier.predict_proba(x_holdout)[:, 1]
    holdout_maximum = regressor.predict(x_holdout)
    regression_rmse = float(np.sqrt(mean_squared_error(holdout["maximum_temperature_c"], holdout_maximum)))
    metrics = {
        "classifier": binary_metrics(holdout["hot_day"], holdout_probability),
        "maximum_temperature_regression": {
            "mae_c": round(float(mean_absolute_error(holdout["maximum_temperature_c"], holdout_maximum)), 3),
            "rmse_c": round(regression_rmse, 3),
            "observed_mean_c": round(float(holdout["maximum_temperature_c"].mean()), 3),
        },
        "validation_period": [holdout["observed_on"].min().date().isoformat(), holdout["observed_on"].max().date().isoformat()],
        "training_period": [train["observed_on"].min().date().isoformat(), train["observed_on"].max().date().isoformat()],
        "training_rows": int(len(train)),
        "validation_rows": int(len(holdout)),
        "feature_count": len(FEATURE_COLUMNS),
    }

    # Refit the versioned artefact on the full documented historical period after
    # computing the strictly chronological validation metrics above.
    full_features = build_features(frame["region_name"], frame["observed_on"])
    final_classifier = Pipeline([
        ("scale", StandardScaler()),
        ("model", LogisticRegression(C=0.8, max_iter=4000, solver="lbfgs", random_state=42)),
    ]).fit(full_features, frame["hot_day"])
    final_regressor = Pipeline([
        ("scale", StandardScaler()),
        ("model", Ridge(alpha=4.0)),
    ]).fit(full_features, frame["maximum_temperature_c"])
    model = {
        "model_type": MODEL_TYPE,
        "version": MODEL_VERSION,
        "classifier": final_classifier,
        "regressor": final_regressor,
        "feature_columns": FEATURE_COLUMNS,
        "city_order": CITY_ORDER,
        "threshold_c": TARGET_THRESHOLD_C,
        "trained_on": [frame["observed_on"].min().date().isoformat(), frame["observed_on"].max().date().isoformat()],
        "training_rows": int(len(frame)),
    }
    args.output_dir.mkdir(parents=True, exist_ok=True)
    artifact_name = f"{MODEL_VERSION}.joblib"
    joblib.dump(model, args.output_dir / artifact_name)

    iso_codes = frame.drop_duplicates("region_name").set_index("region_name")["iso_code"].to_dict()
    forecast_dates = [date(2027, 1, 1) + pd.Timedelta(days=offset) for offset in range(365)]
    forecast = pd.concat([
        predict_daily_climatology(model, [city] * len(forecast_dates), forecast_dates).assign(
            iso_code=iso_codes[city], region_name=city,
        ) for city in CITY_ORDER
    ], ignore_index=True)
    forecast["risk_category"] = forecast["probability_daily_maximum_at_least_30_c"].map(risk_category)
    forecast["probability_daily_maximum_at_least_30_c"] = forecast["probability_daily_maximum_at_least_30_c"].round(6)
    forecast["estimated_mean_maximum_temperature_c"] = forecast["estimated_mean_maximum_temperature_c"].round(3)
    forecast["model_version"] = MODEL_VERSION
    forecast["input_source"] = "historical_reanalysis_climatology"
    forecast["historical_years"] = "2000-2025"
    args.forecast_output.parent.mkdir(parents=True, exist_ok=True)
    forecast.to_csv(args.forecast_output, index=False)

    catalog_path = args.output_dir / "model_catalog.json"
    catalog = json.loads(catalog_path.read_text(encoding="utf-8")) if catalog_path.exists() else {"models": []}
    catalog["models"] = [
        item for item in catalog.get("models", [])
        if item.get("version") not in {MODEL_VERSION, "heatwave-pilot-2025-v1"}
    ]
    catalog["models"].append({
        "version": MODEL_VERSION,
        "model_type": MODEL_TYPE,
        "algorithm": "City-specific seasonal logistic regression + ridge regression",
        "artifact": artifact_name,
        "trained_at": datetime.now(timezone.utc).isoformat(),
        "prediction_horizon_days": 365,
        "metrics": metrics,
        "target_definition": TARGET_DEFINITION,
        "data_coverage": manifest.get("coverage"),
        "source_sha256": source_hash(args.data),
        "source": manifest.get("source"),
        "source_license": manifest.get("source_license"),
        "training_dataset_reference": str(args.data.relative_to(BASE_DIR.parent)),
        "training_rows": int(len(frame)),
        "validation_rows": int(len(holdout)),
        "forecast_output": str(args.forecast_output.relative_to(BASE_DIR.parent)),
        "forecast_rows": int(len(forecast)),
        "limitations": LIMITATIONS,
    })
    catalog_path.write_text(json.dumps(catalog, indent=2), encoding="utf-8")
    evaluation_path = args.output_dir / f"{MODEL_VERSION}.evaluation.json"
    evaluation_path.write_text(json.dumps({"metrics": metrics, "target_definition": TARGET_DEFINITION, "limitations": LIMITATIONS}, indent=2), encoding="utf-8")
    print(json.dumps({
        "selected_model": MODEL_VERSION,
        "algorithm": catalog["models"][-1]["algorithm"],
        "training_rows": len(frame),
        "training_period": model["trained_on"],
        "validation": metrics,
        "artifact": str(args.output_dir / artifact_name),
        "forecast_csv": str(args.forecast_output),
        "forecast_rows": len(forecast),
    }, indent=2))


if __name__ == "__main__":
    main()
