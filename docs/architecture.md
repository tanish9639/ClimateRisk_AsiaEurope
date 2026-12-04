# Architecture

ClimateRisk Global uses Laravel for authenticated exploration and reporting, FastAPI for versioned model inference, and Python scripts for downloading, validating, training, and generating the full 2027 estimate calendar.

```mermaid
flowchart LR
  API[Open-Meteo Historical Weather API] --> Download[ERA5-Land downloader]
  Download --> Raw[(2000–2025 daily temperatures + manifest)]
  Raw --> Train[Seasonal classifier + temperature regression]
  Train --> Artifact[Versioned model + holdout metrics]
  Train --> Forecast[2,920 city/day estimates for 2027]
  Raw --> Import[Laravel observation importer]
  Forecast --> Import
  Artifact --> ML[FastAPI authenticated inference]
  Import --> DB[(Laravel SQLite / database)]
  DB --> UI[Laravel map, explorer, prediction centre]
  DB --> Export[CSV / PDF reports]
  UI --> ML
```

## Estimate method

The binary classifier estimates the historical probability that a city's calendar-day maximum reaches 30°C. A ridge-regression model estimates the city's seasonal mean daily maximum. Both use city-specific Fourier calendar-season features and no future weather input. Training rows are dated 2000–2020; dates from 2021–2025 are held out for chronological validation; final artifacts are refit on the full 2000–2025 data after validation.

The application stores daily output under target `2027_daily_climatology_heat_risk`. Map and prediction-centre selections read the precomputed estimate records; the FastAPI endpoint can also calculate an individual 2027 city/date estimate from the same artifact.

## Entity relationships

```mermaid
erDiagram
  USERS ||--o{ REPORTS : creates
  USERS ||--o{ AUDIT_LOGS : produces
  COUNTRIES ||--o{ REGIONS : contains
  REGIONS ||--o{ CLIMATE_OBSERVATIONS : has
  DATASETS ||--o{ CLIMATE_OBSERVATIONS : sources
  REGIONS ||--o{ PREDICTIONS : receives
  MODEL_VERSIONS ||--o{ PREDICTIONS : generates
  REGIONS ||--o{ REPORTS : scopes
```

## Boundaries

| Module | Responsibility |
|---|---|
| Laravel UI | Historical temperature visualisation, date-selectable 2027 estimates, reports, model metadata, user roles, and audit log |
| Laravel commands | Validated historical import, model-catalog synchronisation, and 2027 estimate loading |
| FastAPI | Authenticated 2027 seasonal estimate inference and legacy scenario model endpoint |
| Data scripts | ERA5-Land retrieval, source manifest, city-season training, chronological evaluation, and 2027 output generation |

The model uses daily temperature only. It does not estimate rainfall, drought, humidity-related stress, disaster losses, health outcomes, or official warnings.
