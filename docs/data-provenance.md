# Data provenance and preprocessing

## Historical training source

| Purpose | Dataset | Source / license | Variables and coverage |
|---|---|---|---|
| Historical temperatures and model training | ERA5-Land daily reanalysis at eight project city grid points | [Open-Meteo Historical Weather API](https://open-meteo.com/en/docs/historical-weather-api); CC BY 4.0. Attribute Open-Meteo and the underlying ERA5-Land / ECMWF data. | Daily maximum, mean, and minimum 2 m air temperature, 2000-01-01 to 2025-12-31, local calendar day, approximately 0.1° spatial resolution. |
| Geographic context | Natural Earth | Public-domain country references already used in the project map. | Country boundaries. |

The downloader writes `data/raw/era5_land_daily_2000_2025.csv` and a JSON manifest containing retrieval time, locations, coverage, missing-value policy, license, and a SHA-256 hash. The original 2025 workbook is retained for audit history but is not used to train the new full-year 2027 model.

ERA5-Land is reanalysis: it combines available observations with numerical weather modelling to estimate conditions on a grid. The Laravel import therefore flags these records as `estimated`; they are not station-verified measurements. Daily rows missing any of the three requested temperature variables are omitted. The downloader does not impute temperature values.

## Model and target

`train_2027.py` creates a city-specific seasonal feature basis from four annual Fourier harmonics. It fits:

1. Logistic regression for the probability that the day's maximum temperature reaches 30°C.
2. Ridge regression for the seasonal mean daily maximum temperature.

It reserves 2021-01-01 through 2025-12-31 for chronological validation, then refits the final versioned artifacts on all available 2000–2025 rows and emits one estimate per city per day for 2027. The holdout includes a full five-year period rather than randomly mixing dates across train and validation.

The ≥30°C target is a simple hot-day indicator shared across the eight cities. It is not a local percentile-based heatwave definition, a health-risk probability, or an emergency alert. The 2027 outputs describe historical calendar-season patterns; the model has no knowledge of specific 2027 weather systems or year-specific anomalies.

## Reproduction

```bash
cd ml-service
python scripts/download_era5_land.py
python scripts/train_2027.py
cd ../backend
php artisan climate:sync-models ../ml-service/artifacts/model_catalog.json
php artisan climate:load-2027-climatology ../data/raw/era5_land_daily_2000_2025.manifest.json ../data/raw/era5_land_daily_2000_2025.csv ../data/processed/forecast_2027.csv
```

The model artifact, evaluation JSON, forecast CSV, and registered model metadata preserve the selected version, source hash, training period, holdout metrics, and limitations.
