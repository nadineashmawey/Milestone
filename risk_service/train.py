"""Fit on labelled historical outcomes and evaluate a separate held-out CSV."""

import argparse
import csv
import hashlib
import json
import math
from datetime import datetime, timezone
from pathlib import Path

from model import FEATURES, predict, sigmoid, validate_signals


def read_rows(path):
    with path.open(encoding="utf-8-sig", newline="") as stream:
        rows = list(csv.DictReader(stream))
    if len(rows) < 20:
        raise ValueError("Use at least 20 labelled cases in each split; larger real datasets are preferable")
    if {row["missed"] for row in rows} != {"0", "1"}:
        raise ValueError("Both missed and on-time outcomes must be represented")
    if len({row["case_id"] for row in rows}) != len(rows) or any(not row["case_id"] for row in rows):
        raise ValueError("Each case needs a unique nonempty case_id")
    for row in rows:
        validate_signals(row)
    return rows


def fit(rows):
    x = [validate_signals(row) for row in rows]
    y = [int(row["missed"]) for row in rows]
    means = [sum(row[j] for row in x) / len(x) for j in range(len(FEATURES))]
    scales = [math.sqrt(sum((row[j] - means[j]) ** 2 for row in x) / len(x)) or 1 for j in range(len(FEATURES))]
    normalized = [[(value - mean) / scale for value, mean, scale in zip(row, means, scales)] for row in x]
    weights, intercept = [0.] * len(FEATURES), 0.
    for _ in range(2500):
        errors = [sigmoid(intercept + sum(w * value for w, value in zip(weights, row))) - target
                  for row, target in zip(normalized, y)]
        intercept -= .05 * sum(errors) / len(x)
        weights = [weight - .05 * (sum(error * row[j] for error, row in zip(errors, normalized)) / len(x) + .01 * weight)
                   for j, weight in enumerate(weights)]
    return {"features": FEATURES, "means": means, "scales": scales, "weights": weights, "intercept": intercept}


def evaluate(model, rows):
    pairs = [(predict(model, row)["probability"], int(row["missed"])) for row in rows]
    bands = {}
    for name, lower, upper in [("low", 0, .3), ("medium", .3, .6), ("high", .6, 1.01)]:
        selected = [(p, target) for p, target in pairs if lower <= p < upper]
        bands[name] = {"cases": len(selected), "observed_miss_rate": sum(y for _, y in selected) / len(selected) if selected else None}
    return {"cases": len(rows), "accuracy_at_half": sum((p >= .5) == bool(y) for p, y in pairs) / len(pairs),
            "brier_score": sum((p - y) ** 2 for p, y in pairs) / len(pairs), "bands": bands}


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("training", type=Path)
    parser.add_argument("validation", type=Path)
    parser.add_argument("--output", type=Path, default=Path(__file__).with_name("model.json"))
    args = parser.parse_args()
    training, validation = read_rows(args.training), read_rows(args.validation)
    if {row["case_id"] for row in training} & {row["case_id"] for row in validation}:
        raise SystemExit("Training and held-out case IDs overlap")
    model = fit(training)
    model["version"] = datetime.now(timezone.utc).strftime("lr-%Y%m%dT%H%M%SZ")
    model["validation"] = evaluate(model, validation)
    model["approved_for_demo"] = False
    model["data_hashes"] = {str(path.name): hashlib.sha256(path.read_bytes()).hexdigest() for path in [args.training, args.validation]}
    args.output.write_text(json.dumps(model, indent=2), encoding="utf-8")
    print(json.dumps(model["validation"], indent=2))
    print("Review the data provenance, leakage and band results before setting approved_for_demo to true.")
