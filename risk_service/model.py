"""Small, dependency-free logistic regression for the local risk service."""

import math

FEATURES = ("overdue_tasks", "remaining_days", "unresolved_blockers", "progress", "recent_activity")


def sigmoid(value):
    return 1 / (1 + math.exp(-max(-40, min(40, value))))


def validate_signals(signals):
    values = [float(signals[key]) for key in FEATURES]
    if not all(math.isfinite(value) for value in values):
        raise ValueError("Signals must be finite")
    if any(values[index] < 0 for index in (0, 2, 4)) or not 0 <= values[3] <= 1:
        raise ValueError("Signals are outside their allowed range")
    return values


def predict(model, signals):
    values = validate_signals(signals)
    terms = [weight * (value - mean) / scale for weight, value, mean, scale in
             zip(model["weights"], values, model["means"], model["scales"])]
    probability = sigmoid(model["intercept"] + sum(terms))
    factors = [{"feature": key, "value": value, "log_odds_contribution": round(term, 5),
                "description": f"{key.replace('_', ' ')}: {value:g}; "
                               f"{'raises' if term > 0 else 'reduces'} the model estimate relative to its training baseline"}
               for key, value, term in zip(FEATURES, values, terms) if abs(term) > .001]
    return {"state": "available", "probability": probability,
            "level": "low" if probability < .3 else "medium" if probability < .6 else "high",
            "factors": sorted(factors, key=lambda factor: abs(factor["log_odds_contribution"]), reverse=True),
            "model_version": model["version"]}
