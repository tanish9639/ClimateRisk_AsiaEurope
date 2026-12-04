# ClimateRisk Global — 2027 daily climate estimates

ClimateRisk Global is a Laravel + FastAPI project that generates a full calendar of daily temperature-risk estimates for 2027 at eight city grid points. A city/season model is trained on 2000–2025 daily ERA5-Land historical reanalysis, validated on 2021–2025, and used to estimate (1) the seasonal mean daily high and (2) the historical probability that a date's maximum reaches 30°C.

These are climate-based estimates, not actual daily weather forecasts. Weather systems and year-specific anomalies in 2027 cannot be predicted this far in advance. ERA5-Land is gridded reanalysis, so historical values are model estimates, not station-verified observations. The 30°C threshold is a project hot-day indicator, not a local heatwave definition or official warning.

## Included

- Reproducible downloader for Open-Meteo Historical Weather API ERA5-Land data, covering Beijing, Budapest, Delhi, Riyadh, Rome, Stuttgart, Tokyo, and Warsaw from 2000 through 2025.
- City-specific seasonal logistic-regression classifier and ridge-regression temperature model, with a chronological 2021–2025 holdout evaluation.
- Versioned model artifact, evaluation metrics, 2,920 generated 2027 city/day estimates, and an authenticated FastAPI inference endpoint.
- Laravel dashboard, date-selectable 2027 map and prediction centre, historical temperature explorer, source register, CSV/PDF exports, roles, and audit trail.
- Source attribution and CC BY 4.0 license metadata for the downloaded data.
- Administrator self-service password change at `/admin/password`.

## Run locally

Use Python 3.10+, PHP 8.3+, Composer, and SQLite.

```bash
# 1. Install the ML service dependencies.
cd ml-service
python3 -m venv .venv
source .venv/bin/activate
pip install -r requirements.txt

# 2. Download historical ERA5-Land data, train, and produce 2027 estimates.
python scripts/download_era5_land.py
python scripts/train_2027.py

# 3. Initialise Laravel and load historical observations and daily estimates.
cd ../backend
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan climate:sync-models ../ml-service/artifacts/model_catalog.json
php artisan climate:load-2027-climatology ../data/raw/era5_land_daily_2000_2025.manifest.json ../data/raw/era5_land_daily_2000_2025.csv ../data/processed/forecast_2027.csv
```

Set the same strong `CLIMATE_ML_TOKEN` in `backend/.env` and `ml-service/.env`. Start the services in separate terminals:

```bash
cd backend && php artisan serve
```

```bash
cd ml-service
set -a; source .env; set +a
uvicorn app:app --host 127.0.0.1 --port 8001
```

Open `http://127.0.0.1:8000`. The local seeded login is `admin@climaterisk.local` / `ChangeMe!12345`; change the password at `/admin/password` before using a non-local environment.

## Documentation

- [Architecture](docs/architecture.md)
- [Data provenance and preprocessing](docs/data-provenance.md)
- [Deployment guide](docs/deployment-guide.md)
- [User guide](docs/user-guide.md)
