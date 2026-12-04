"""Regression tests for the authenticated FastAPI inference boundary."""
from __future__ import annotations

import json
import sys
import tempfile
import unittest
from datetime import date, timedelta
from pathlib import Path

import joblib
import pandas as pd
from fastapi import HTTPException
from sklearn.dummy import DummyClassifier

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
import app as service


class PredictionServiceTest(unittest.TestCase):
    def setUp(self) -> None:
        self.temp_dir = tempfile.TemporaryDirectory()
        root = Path(self.temp_dir.name)
        service.SERVICE_TOKEN = "test-token"
        service.MODEL_DIR = root / "artifacts"
        service.MODEL_DIR.mkdir()
        service.CATALOG_PATH = service.MODEL_DIR / "model_catalog.json"
        service.FEATURES_PATH = root / "features.csv"
        self.target_date = date(2027, 1, 1)

        classifier = DummyClassifier(strategy="prior")
        classifier.fit([[1] * 10, [2] * 10], [0, 1])
        joblib.dump(classifier, service.MODEL_DIR / "test-v1.joblib")
        service.CATALOG_PATH.write_text(json.dumps({"models": [{
            "version": "test-v1",
            "artifact": "test-v1.joblib",
            "metrics": {"f1": .5},
            "target_definition": "Test definition",
        }]}))
        self.write_features()

    def tearDown(self) -> None:
        self.temp_dir.cleanup()

    def write_features(self, missing: str | None = None) -> None:
        row = {
            "region_id": 1,
            "city": "Berlin",
            "observed_on": "2026-10-16",
            "target_date": self.target_date.isoformat(),
            "temp_max_c": 33.1,
            "temp_min_c": 24.8,
            "temp_mean_c": 28.5,
            "temp_range_c": 8.3,
            "rolling_3d_temp_max": 32.4,
            "rolling_7d_temp_max": 31.6,
            "temp_max_change_c": 0.7,
            "sin_day_of_year": 0.8,
            "cos_day_of_year": -0.6,
            "latitude": 52.5,
        }
        if missing:
            row[missing] = None
        pd.DataFrame([row]).to_csv(service.FEATURES_PATH, index=False)

    def payload(self) -> dict[str, object]:
        start = self.target_date
        return {
            "model_version": "test-v1",
            "region_id": 1,
            "region_name": "Berlin",
            "prediction_start": start.isoformat(),
            "prediction_end": (start + timedelta(days=1)).isoformat(),
            "region_latitude": 52.5,
            "scenario_weather": {
                "temp_max_c": 33.1,
                "temp_min_c": 24.8,
                "temp_mean_c": 28.5,
                "rolling_3d_temp_max": 32.4,
                "rolling_7d_temp_max": 31.6,
                "temp_max_change_c": 0.7,
            },
        }

    def test_prediction_requires_the_internal_token(self) -> None:
        with self.assertRaises(HTTPException) as context:
            service.predict_heatwave(service.HeatwaveRequest(**self.payload()), None)
        self.assertEqual(context.exception.status_code, 401)

    def test_prediction_requires_2027_scenario_weather(self) -> None:
        payload = self.payload()
        payload.pop("scenario_weather")
        with self.assertRaises(HTTPException) as context:
            service.predict_heatwave(service.HeatwaveRequest(**payload), "test-token")
        self.assertEqual(context.exception.status_code, 422)
        self.assertIn("2027 predictions require estimated previous-day temperatures", context.exception.detail)

    def test_prediction_uses_the_defined_one_day_window(self) -> None:
        payload = self.payload()
        payload["prediction_end"] = (self.target_date + timedelta(days=2)).isoformat()
        with self.assertRaises(HTTPException) as context:
            service.predict_heatwave(service.HeatwaveRequest(**payload), "test-token")
        self.assertEqual(context.exception.status_code, 422)

    def test_prediction_returns_a_versioned_result(self) -> None:
        result = service.predict_heatwave(service.HeatwaveRequest(**self.payload()), "test-token")
        self.assertEqual(result["model_version"], "test-v1")
        self.assertEqual(result["prediction_horizon_days"], 1)
        self.assertEqual(result["target"], "2027_next_day_heatwave_risk_scenario")


if __name__ == "__main__":
    unittest.main()
