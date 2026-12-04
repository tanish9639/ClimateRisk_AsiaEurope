# Deployment guide

Deploy Laravel and FastAPI as separate services. Use HTTPS, a production database, private storage for source data and model artifacts, backups, and a secret manager outside local development.

## Download and train

Use Python 3.10+ for a clean environment. The downloader makes a public multi-location request to Open-Meteo's Historical Weather API for ERA5-Land daily temperatures at the eight registered grid points.

```bash
cd ml-service
python3 -m venv .venv
source .venv/bin/activate
pip install -r requirements.txt
python scripts/download_era5_land.py
python scripts/train_2027.py
```

This creates:

- `data/raw/era5_land_daily_2000_2025.csv` and `.manifest.json` — daily max/mean/min temperatures, source metadata, license, retrieval time, and checksum.
- `ml-service/artifacts/heat-risk-2027-era5-land-v1.joblib` — final classifier and temperature-regression artifacts.
- `ml-service/artifacts/heat-risk-2027-era5-land-v1.evaluation.json` — chronological 2021–2025 validation metrics.
- `data/processed/forecast_2027.csv` — 365 daily estimates for each of eight cities.
- `ml-service/artifacts/model_catalog.json` — version, source hash, metrics, training span, and limitations for Laravel and FastAPI.

The data is CC BY 4.0. Preserve attribution to Open-Meteo and the underlying ERA5-Land / ECMWF data when distributing the source or derived outputs.

## Laravel initialise and load data

`migrate:fresh` resets the database; back up any existing database before using it. On a fresh install:

```bash
cd backend
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan climate:sync-models ../ml-service/artifacts/model_catalog.json
php artisan climate:load-2027-climatology ../data/raw/era5_land_daily_2000_2025.manifest.json ../data/raw/era5_land_daily_2000_2025.csv ../data/processed/forecast_2027.csv
```

The loader imports historical observations, registers the ERA5-Land dataset and model metadata, then upserts all 2,920 2027 city/day estimates. It can be rerun to refresh the same model version's records.

## Inference service

Set the same strong `CLIMATE_ML_TOKEN` in `backend/.env` and `ml-service/.env`. Configure `MODEL_CATALOG_PATH` and `MODEL_DIR` with private paths when required. Start the service:

```bash
cd ml-service
set -a; source .env; set +a
uvicorn app:app --host 127.0.0.1 --port 8001
```

Only Laravel should reach internal prediction endpoints. `/predict/2027-climatology` returns an individual 2027 city/date seasonal estimate. The browser-facing map and prediction centre read the precomputed records from Laravel's database. The public health endpoint is intended for operational monitoring. Keep source data and model artifacts private where required; never expose the internal token to browsers.

## Interpretation

The historical holdout evaluates whether the model reproduces later city-season patterns. It does not validate actual 2027 daily weather. The classifier's target is a daily maximum ≥30°C, not a location-specific heatwave definition. Outputs do not account for 2027 weather systems, humidity, wind, exposure, health outcomes, or official alerts.
