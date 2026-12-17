import unittest

from model import predict, validate_signals
from train import fit, evaluate


class ModelTest(unittest.TestCase):
    def test_band_boundaries_and_factors(self):
        import math
        signals = dict(overdue_tasks=2, remaining_days=3, unresolved_blockers=1, progress=.4, recent_activity=5)
        model = dict(weights=[0] * 5, means=[0] * 5, scales=[1] * 5, intercept=0, version="test")
        for probability, expected in [(.1, "low"), (.3, "medium"), (.59, "medium"), (.6, "high")]:
            model["intercept"] = math.log(probability / (1 - probability))
            self.assertEqual(predict(model, signals)["level"], expected)

    def test_nonfinite_and_invalid_progress_rejected(self):
        signals = dict(overdue_tasks=0, remaining_days=float("nan"), unresolved_blockers=0, progress=.2, recent_activity=1)
        with self.assertRaises(ValueError):
            validate_signals(signals)
        signals.update(remaining_days=3, progress=2)
        with self.assertRaises(ValueError):
            validate_signals(signals)

    def test_training_learns_on_synthetic_test_fixture_only(self):
        # Algorithm test only. This fixture is never installed as a usable model.
        rows = [dict(overdue_tasks=i % 5, remaining_days=10 - i % 10, unresolved_blockers=i % 3,
                     progress=.2 if i % 2 else .8, recent_activity=1 if i % 2 else 8,
                     missed=str(i % 2)) for i in range(40)]
        model = fit(rows)
        model["version"] = "unit-test-only"
        self.assertGreater(evaluate(model, rows)["accuracy_at_half"], .9)


if __name__ == "__main__":
    unittest.main()
