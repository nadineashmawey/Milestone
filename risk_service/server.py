"""Loopback-only HTTP boundary. No paid service or third-party dependency."""

import hmac
import json
import os
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

from model import predict

MODEL_PATH = Path(os.environ.get("RISK_MODEL_PATH", Path(__file__).with_name("model.json")))
TOKEN = os.environ.get("RISK_API_TOKEN", "")


class Handler(BaseHTTPRequestHandler):
    def do_POST(self):
        if self.path != "/predict":
            return self.respond(404, {"state": "unavailable"})
        if not TOKEN or not hmac.compare_digest(self.headers.get("Authorization", ""), "Bearer " + TOKEN):
            return self.respond(401, {"state": "unavailable"})
        try:
            length = int(self.headers.get("Content-Length", "0"))
            if not 0 < length <= 4096:
                return self.respond(400, {"state": "insufficient_data"})
            signals = json.loads(self.rfile.read(length))
            if not MODEL_PATH.is_file():
                return self.respond(200, {"state": "unavailable", "reason": "No reviewed model has been installed"})
            model = json.loads(MODEL_PATH.read_text(encoding="utf-8"))
            if not model.get("validation") or not model.get("approved_for_demo"):
                return self.respond(200, {"state": "unavailable", "reason": "Model evaluation approval is required"})
            return self.respond(200, predict(model, signals))
        except (KeyError, ValueError, TypeError):
            return self.respond(422, {"state": "insufficient_data"})
        except (OSError, ArithmeticError):
            return self.respond(503, {"state": "unavailable"})

    def respond(self, status, payload):
        body = json.dumps(payload, allow_nan=False).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, *_args):
        pass


if __name__ == "__main__":
    if not TOKEN:
        raise SystemExit("Set RISK_API_TOKEN to the same secret used by Laravel.")
    ThreadingHTTPServer(("127.0.0.1", 8765), Handler).serve_forever()
