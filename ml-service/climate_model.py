"""Feature and inference helpers shared by 2027 climatology training and API."""
from __future__ import annotations

from datetime import date
from typing import Any, Iterable

import numpy as np
import pandas as pd

MODEL_VERSION = "heat-risk-2027-era5-land-v1"
MODEL_TYPE = "daily_2027_climatology"
TARGET_THRESHOLD_C = 30.0
HARMONICS = 4
FEATURE_COLUMNS = [
    *[f"city__{city}" for city in (
        "Beijing", "Stuttgart", "Budapest", "Delhi", "Rome", "Tokyo", "Warsaw", "Riyadh"
    )],
    *[
        f"{city}__{feature}"
        for city in ("Beijing", "Stuttgart", "Budapest", "Delhi", "Rome", "Tokyo", "Warsaw", "Riyadh")
        for feature in [f"sin_{harmonic}" for harmonic in range(1, HARMONICS + 1)]
        + [f"cos_{harmonic}" for harmonic in range(1, HARMONICS + 1)]
    ],
]
CITY_ORDER = ("Beijing", "Stuttgart", "Budapest", "Delhi", "Rome", "Tokyo", "Warsaw", "Riyadh")


def build_features(cities: Iterable[str], dates: Iterable[Any]) -> pd.DataFrame:
    """Build city-specific smooth seasonal features without using future weather."""
    city_values = list(cities)
    date_values = pd.to_datetime(list(dates), errors="raise")
    if len(city_values) != len(date_values):
        raise ValueError("City and date input lengths do not match")
    unknown = sorted(set(city_values).difference(CITY_ORDER))
    if unknown:
        raise ValueError(f"Unsupported cities: {', '.join(unknown)}")

    result = pd.DataFrame(index=range(len(city_values)))
    day_position = (date_values.dayofyear.to_numpy() - 1) / 365.2425
    harmonic_features: dict[str, np.ndarray] = {}
    for harmonic in range(1, HARMONICS + 1):
        harmonic_features[f"sin_{harmonic}"] = np.sin(2 * np.pi * harmonic * day_position)
        harmonic_features[f"cos_{harmonic}"] = np.cos(2 * np.pi * harmonic * day_position)

    city_array = np.asarray(city_values, dtype=object)
    for city in CITY_ORDER:
        indicator = (city_array == city).astype(float)
        result[f"city__{city}"] = indicator
        for name, values in harmonic_features.items():
            result[f"{city}__{name}"] = indicator * values
    return result[FEATURE_COLUMNS]


def predict_daily_climatology(model: dict[str, Any], cities: Iterable[str], dates: Iterable[Any]) -> pd.DataFrame:
    """Return estimated high temperature and historical hot-day probability."""
    city_values = list(cities)
    date_values = [pd.Timestamp(value).date() for value in dates]
    features = build_features(city_values, date_values)
    probability = model["classifier"].predict_proba(features)[:, 1]
    estimated_maximum = model["regressor"].predict(features)
    return pd.DataFrame({
        "city": city_values,
        "prediction_date": [value.isoformat() for value in date_values],
        "estimated_mean_maximum_temperature_c": estimated_maximum,
        "probability_daily_maximum_at_least_30_c": probability,
    })


def risk_category(probability: float) -> str:
    if probability < 0.20:
        return "low"
    if probability < 0.50:
        return "moderate"
    return "high"
