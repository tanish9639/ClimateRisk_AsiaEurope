"""Download multi-year daily ERA5-Land temperature reanalysis for project cities."""
from __future__ import annotations

import argparse
import csv
import hashlib
import json
from datetime import date, datetime, timezone
from pathlib import Path
from urllib.parse import urlencode
from urllib.request import Request, urlopen


BASE_DIR = Path(__file__).resolve().parents[2]
API_URL = "https://archive-api.open-meteo.com/v1/archive"
CITIES = [
    {"city": "Beijing", "country": "China", "iso_code": "CHN", "continent": "Asia", "latitude": 39.894550, "longitude": 116.359830, "timezone": "Asia/Shanghai"},
    {"city": "Stuttgart", "country": "Germany", "iso_code": "DEU", "continent": "Europe", "latitude": 48.681896, "longitude": 9.121621, "timezone": "Europe/Berlin"},
    {"city": "Budapest", "country": "Hungary", "iso_code": "HUN", "continent": "Europe", "latitude": 47.486816, "longitude": 19.064040, "timezone": "Europe/Budapest"},
    {"city": "Delhi", "country": "India", "iso_code": "IND", "continent": "Asia", "latitude": 28.646748, "longitude": 77.274800, "timezone": "Asia/Kolkata"},
    {"city": "Rome", "country": "Italy", "iso_code": "ITA", "continent": "Europe", "latitude": 41.862915, "longitude": 12.539912, "timezone": "Europe/Rome"},
    {"city": "Tokyo", "country": "Japan", "iso_code": "JPN", "continent": "Asia", "latitude": 35.676624, "longitude": 139.691120, "timezone": "Asia/Tokyo"},
    {"city": "Warsaw", "country": "Poland", "iso_code": "POL", "continent": "Europe", "latitude": 52.267130, "longitude": 20.961182, "timezone": "Europe/Warsaw"},
    {"city": "Riyadh", "country": "Saudi Arabia", "iso_code": "SAU", "continent": "Asia", "latitude": 24.710016, "longitude": 46.688103, "timezone": "Asia/Riyadh"},
]
FIELDS = ["iso_code", "region_name", "country_name", "continent", "latitude", "longitude", "observed_on", "mean_temperature_c", "maximum_temperature_c", "minimum_temperature_c", "hot_day", "quality_flag"]


def request_all_cities(start: str, end: str) -> tuple[list[dict], list[dict]]:
    params = {
        "latitude": ",".join(str(city["latitude"]) for city in CITIES),
        "longitude": ",".join(str(city["longitude"]) for city in CITIES),
        "start_date": start, "end_date": end,
        "daily": "temperature_2m_max,temperature_2m_min,temperature_2m_mean",
        "timezone": ",".join(city["timezone"] for city in CITIES), "models": "era5_land",
    }
    url = f"{API_URL}?{urlencode(params)}"
    request = Request(url, headers={"User-Agent": "ClimateRisk-Global/1.0 (ERA5-Land research dataset)"})
    with urlopen(request, timeout=60) as response:
        payload = json.loads(response.read().decode("utf-8"))
    payloads = payload if isinstance(payload, list) else [payload]
    if len(payloads) != len(CITIES):
        raise RuntimeError(f"Open-Meteo returned {len(payloads)} location records; expected {len(CITIES)}")
    rows = []
    locations = []
    for city, location_data in zip(CITIES, payloads):
        daily = location_data.get("daily") or {}
        dates = daily.get("time") or []
        maximum = daily.get("temperature_2m_max") or []
        minimum = daily.get("temperature_2m_min") or []
        mean = daily.get("temperature_2m_mean") or []
        if not dates or not (len(dates) == len(maximum) == len(minimum) == len(mean)):
            raise RuntimeError(f"Open-Meteo returned incomplete daily data for {city['city']}: {location_data}")
        city_rows = []
        for observed_on, max_c, min_c, mean_c in zip(dates, maximum, minimum, mean):
            if max_c is None or min_c is None or mean_c is None:
                continue
            if not float(min_c) <= float(mean_c) <= float(max_c):
                raise RuntimeError(f"Invalid temperature ordering for {city['city']} on {observed_on}")
            city_rows.append({
                "iso_code": city["iso_code"], "region_name": city["city"], "country_name": city["country"],
                "continent": city["continent"], "latitude": city["latitude"], "longitude": city["longitude"],
                "observed_on": observed_on, "mean_temperature_c": round(float(mean_c), 3),
                "maximum_temperature_c": round(float(max_c), 3), "minimum_temperature_c": round(float(min_c), 3),
                "hot_day": int(float(max_c) >= 30), "quality_flag": "estimated",
            })
        rows.extend(city_rows)
        locations.append({"city": city["city"], "timezone": location_data.get("timezone"), "latitude": location_data.get("latitude"), "longitude": location_data.get("longitude"), "elevation": location_data.get("elevation"), "daily_rows": len(city_rows)})
        print(f"Received {len(city_rows)} daily records for {city['city']}", flush=True)
    return rows, locations


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--start", default="2000-01-01", help="First training date (YYYY-MM-DD)")
    parser.add_argument("--end", default="2025-12-31", help="Last training date (YYYY-MM-DD)")
    parser.add_argument("--output", type=Path, default=BASE_DIR / "data/raw/era5_land_daily_2000_2025.csv")
    args = parser.parse_args()
    start = date.fromisoformat(args.start)
    end = date.fromisoformat(args.end)
    if end < start or end.year >= 2027:
        raise ValueError("Date range must be ordered and end before 2027")

    rows, locations = request_all_cities(start.isoformat(), end.isoformat())

    rows.sort(key=lambda row: (row["iso_code"], row["observed_on"]))
    args.output.parent.mkdir(parents=True, exist_ok=True)
    with args.output.open("w", newline="", encoding="utf-8") as handle:
        writer = csv.DictWriter(handle, fieldnames=FIELDS)
        writer.writeheader()
        writer.writerows(rows)
    digest = hashlib.sha256(args.output.read_bytes()).hexdigest()
    manifest = {
        "source": "Open-Meteo Historical Weather API, ERA5-Land reanalysis",
        "source_url": API_URL,
        "source_license": "CC BY 4.0; attribute Open-Meteo and the underlying ERA5-Land/ECMWF data",
        "retrieved_at": datetime.now(timezone.utc).isoformat(),
        "coverage": [start.isoformat(), end.isoformat()],
        "variables": ["temperature_2m_max", "temperature_2m_min", "temperature_2m_mean"],
        "units": "degrees Celsius",
        "temporal_resolution": "Daily, local calendar date at each city grid point",
        "spatial_resolution": "ERA5-Land approximately 0.1 degrees (about 11 km)",
        "quality_note": "ERA5-Land is a reanalysis estimate combining observations and numerical weather modelling; imported values are flagged estimated, not station-verified.",
        "cities": locations,
        "row_count": len(rows),
        "source_sha256": digest,
        "missing_value_policy": "Rows with any missing daily temperature are omitted; no temperature values are imputed.",
    }
    args.output.with_suffix(".manifest.json").write_text(json.dumps(manifest, indent=2), encoding="utf-8")
    print(json.dumps({"output": str(args.output), "rows": len(rows), "sha256": digest}, indent=2))


if __name__ == "__main__":
    main()
