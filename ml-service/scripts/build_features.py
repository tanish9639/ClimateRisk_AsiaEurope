"""Build temperature-only daily features from the supplied 2025 workbook.

The input workbook is retained unchanged in ``data/raw``.  This script derives the
daily, city-level values used by both the Laravel application and the ML service;
it never fills missing observations.
"""
from __future__ import annotations

import argparse
import hashlib
import json
from pathlib import Path

import numpy as np
import pandas as pd


COUNTRY_CODES = {
    "China": "CHN", "Germany": "DEU", "Hungary": "HUN", "India": "IND",
    "Italy": "ITA", "Japan": "JPN", "Poland": "POL", "Saudi Arabia": "SAU",
}
FEATURE_COLUMNS = [
    "temp_max_c", "temp_min_c", "temp_mean_c", "temp_range_c",
    "rolling_3d_temp_max", "rolling_7d_temp_max", "temp_max_change_c",
    "sin_day_of_year", "cos_day_of_year", "latitude",
]
TARGET_DEFINITION = (
    "Next-day daily maximum temperature of at least 30 degC. This is a "
    "temperature-only heatwave-risk proxy for the supplied 2025 pilot data, "
    "not a climatological heatwave definition."
)


def sha256(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as source:
        for chunk in iter(lambda: source.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("source", type=Path, help="User-supplied hourly temperature XLSX workbook")
    parser.add_argument("--output", type=Path, default=Path("../data/processed/heatwave_features.csv"))
    parser.add_argument("--observations-output", type=Path, default=Path("../data/processed/heatwave_observations.csv"))
    args = parser.parse_args()
    if not args.source.is_file():
        raise FileNotFoundError(f"Workbook was not found: {args.source}")
    hourly = pd.read_excel(args.source)
    required = {"city", "country_name", "continent", "latitude", "longitude", "time", "temperature_2m_c"}
    if missing := required.difference(hourly.columns):
        raise ValueError(f"Workbook is missing required columns: {', '.join(sorted(missing))}")
    hourly["time"] = pd.to_datetime(hourly["time"], errors="coerce")
    hourly["temperature_2m_c"] = pd.to_numeric(hourly["temperature_2m_c"], errors="coerce")
    hourly = hourly.dropna(subset=["time", "temperature_2m_c", "city", "country_name", "latitude", "longitude"]).copy()
    hourly["observed_on"] = hourly["time"].dt.normalize()
    daily = (
        hourly.groupby(["city", "country_name", "continent", "latitude", "longitude", "observed_on"], as_index=False)["temperature_2m_c"]
        .agg(temp_max_c="max", temp_min_c="min", temp_mean_c="mean")
        .sort_values(["city", "observed_on"])
        .reset_index(drop=True)
    )
    daily["iso_code"] = daily["country_name"].map(COUNTRY_CODES)
    if daily["iso_code"].isna().any():
        missing = sorted(daily.loc[daily["iso_code"].isna(), "country_name"].unique())
        raise ValueError(f"No ISO mapping is defined for: {', '.join(missing)}")
    grouped = daily.groupby("city", group_keys=False)
    daily["temp_range_c"] = daily["temp_max_c"] - daily["temp_min_c"]
    daily["rolling_3d_temp_max"] = grouped["temp_max_c"].transform(lambda values: values.rolling(3, min_periods=3).mean())
    daily["rolling_7d_temp_max"] = grouped["temp_max_c"].transform(lambda values: values.rolling(7, min_periods=7).mean())
    daily["temp_max_change_c"] = grouped["temp_max_c"].diff()
    day_of_year = daily["observed_on"].dt.dayofyear
    daily["sin_day_of_year"] = np.sin(2 * np.pi * day_of_year / 365.25)
    daily["cos_day_of_year"] = np.cos(2 * np.pi * day_of_year / 365.25)
    daily["target_date"] = daily["observed_on"] + pd.Timedelta(days=1)
    daily["heatwave_event"] = grouped["temp_max_c"].shift(-1).ge(30).astype("Int64")
    daily.loc[grouped["temp_max_c"].shift(-1).isna(), "heatwave_event"] = pd.NA
    observations = daily.assign(
        region_name=daily["city"], period_type="daily",
        maximum_temperature_c=daily["temp_max_c"], minimum_temperature_c=daily["temp_min_c"],
        mean_temperature_c=daily["temp_mean_c"], hot_day=daily["temp_max_c"].ge(30).astype(int),
        quality_flag="verified",
    )[["iso_code", "region_name", "observed_on", "period_type", "mean_temperature_c", "maximum_temperature_c", "minimum_temperature_c", "hot_day", "quality_flag"]]
    result = daily[["city", "country_name", "continent", "iso_code", "latitude", "longitude", "observed_on", "target_date", *FEATURE_COLUMNS, "heatwave_event"]].replace([np.inf, -np.inf], np.nan)
    args.output.parent.mkdir(parents=True, exist_ok=True)
    result.to_csv(args.output, index=False)
    args.observations_output.parent.mkdir(parents=True, exist_ok=True)
    observations.to_csv(args.observations_output, index=False)
    manifest = {
        "source_file": str(args.source), "source_sha256": sha256(args.source),
        "source": "User-supplied workbook; Open-Meteo hourly 2025 temperature data as documented in the supplied analysis.",
        "variables": ["temperature_2m_c"], "units": "degrees C", "temporal_resolution": "Hourly aggregated to daily",
        "coverage": [str(daily.observed_on.min().date()), str(daily.observed_on.max().date())],
        "cities": daily[["city", "country_name", "continent", "iso_code", "latitude", "longitude"]].drop_duplicates().to_dict("records"),
        "feature_columns": FEATURE_COLUMNS, "target_definition": TARGET_DEFINITION,
        "feature_rows": len(result), "observation_rows": len(observations),
        "missing_values": result.isna().sum().to_dict(), "missing_value_policy": "No values are imputed; incomplete feature rows are excluded from training.",
    }
    args.output.with_suffix(".manifest.json").write_text(json.dumps(manifest, indent=2, default=str))


if __name__ == "__main__":
    main()
