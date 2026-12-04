"""Train a temperature-only next-day heatwave-risk classifier from the supplied workbook."""
from __future__ import annotations

import argparse
import json
from datetime import datetime, timezone
from pathlib import Path

import joblib
import pandas as pd
from sklearn.ensemble import RandomForestClassifier
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import accuracy_score, average_precision_score, brier_score_loss, f1_score, precision_score, recall_score, roc_auc_score
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import StandardScaler

FEATURES = ["temp_max_c", "temp_min_c", "temp_mean_c", "temp_range_c", "rolling_3d_temp_max", "rolling_7d_temp_max", "temp_max_change_c", "sin_day_of_year", "cos_day_of_year", "latitude"]
TARGET_DEFINITION = "Next-day daily maximum temperature of at least 30 degC. This is a temperature-only heatwave-risk proxy for the supplied 2025 pilot data, not a climatological heatwave definition."


def evaluate(name: str, pipeline: Pipeline, x_test: pd.DataFrame, y_test: pd.Series) -> dict:
    probability = pipeline.predict_proba(x_test)[:, 1]
    predicted = (probability >= .5).astype(int)
    return {"algorithm": name, "accuracy": round(float(accuracy_score(y_test, predicted)), 4), "precision": round(float(precision_score(y_test, predicted, zero_division=0)), 4), "recall": round(float(recall_score(y_test, predicted, zero_division=0)), 4), "f1": round(float(f1_score(y_test, predicted, zero_division=0)), 4), "average_precision": round(float(average_precision_score(y_test, probability)), 4), "roc_auc": round(float(roc_auc_score(y_test, probability)), 4), "brier": round(float(brier_score_loss(y_test, probability)), 4)}


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("features", type=Path)
    parser.add_argument("--holdout-start", default="2025-09-01", help="First target date reserved for chronological testing (YYYY-MM-DD)")
    parser.add_argument("--version", default="heatwave-pilot-2025-v1")
    parser.add_argument("--output-dir", type=Path, default=Path("artifacts"))
    args = parser.parse_args()
    frame = pd.read_csv(args.features, parse_dates=["observed_on", "target_date"]).dropna(subset=FEATURES + ["heatwave_event"])
    if frame.empty or not set(FEATURES + ["observed_on", "target_date", "heatwave_event"]).issubset(frame):
        raise ValueError("Feature file is missing the documented source-derived columns")
    holdout_start = pd.Timestamp(args.holdout_start)
    train = frame[frame.target_date < holdout_start]
    test = frame[frame.target_date >= holdout_start]
    if train.empty or test.empty or train.heatwave_event.nunique() < 2 or test.heatwave_event.nunique() < 2:
        raise ValueError("Chronological split needs both classes in train and holdout data")
    candidates = {
        "logistic_regression": Pipeline([("scale", StandardScaler()), ("model", LogisticRegression(max_iter=2000, random_state=42))]),
        "random_forest": Pipeline([("model", RandomForestClassifier(n_estimators=300, min_samples_leaf=5, random_state=42, n_jobs=-1))]),
    }
    results = []
    for name, pipeline in candidates.items():
        pipeline.fit(train[FEATURES], train.heatwave_event)
        results.append((evaluate(name, pipeline, test[FEATURES], test.heatwave_event), pipeline))
    metrics, best = max(results, key=lambda pair: pair[0]["f1"])
    args.output_dir.mkdir(parents=True, exist_ok=True)
    evaluation = {
        "chronological_holdout_start": holdout_start.date().isoformat(),
        "training_rows": int(len(train)), "test_rows": int(len(test)),
        "models": [result for result, _ in results],
        "selected_algorithm": metrics["algorithm"], "target_definition": TARGET_DEFINITION,
    }
    (args.output_dir / f"{args.version}.evaluation.json").write_text(json.dumps(evaluation, indent=2))
    artifact_name = f"{args.version}.joblib"; joblib.dump(best, args.output_dir / artifact_name)
    catalog_path = args.output_dir / "model_catalog.json"; catalog = {"models": []}
    if catalog_path.exists(): catalog = json.loads(catalog_path.read_text())
    catalog["models"] = [item for item in catalog["models"] if item.get("version") != args.version]
    manifest_path = args.features.with_suffix(".manifest.json")
    source_metadata = json.loads(manifest_path.read_text()) if manifest_path.exists() else {}
    catalog["models"].append({
        "version": args.version, "algorithm": metrics["algorithm"], "artifact": artifact_name,
        "trained_at": datetime.now(timezone.utc).isoformat(), "chronological_holdout_start": holdout_start.date().isoformat(),
        "prediction_horizon_days": 1, "metrics": metrics, "target_definition": TARGET_DEFINITION,
        "data_coverage": source_metadata.get("coverage"), "source_sha256": source_metadata.get("source_sha256"),
        "training_rows": int(len(train)), "test_rows": int(len(test)),
        "limitations": "Pilot model trained on one year (2025) of hourly temperature observations from eight city grid points. It predicts next-day >=30 degC heat risk only; it is not a climatological heatwave definition, a live forecast, or an official warning.",
    })
    catalog_path.write_text(json.dumps(catalog, indent=2))
    print(json.dumps({"selected_model": metrics, "artifact": str(args.output_dir / artifact_name)}, indent=2))


if __name__ == "__main__":
    main()
