"""
Server HTTP prediksi: model tetap di memori sehingga prediksi berikutnya instan.

Jalankan sebagai proses tersendiri (bukan dari web request):
    php artisan predict:serve
    # atau langsung:
    python predict_server.py 8001

Endpoint:
    GET /ping                                   -> status & model yang dimuat
    GET /predict?image_path=...&split_ratio=80  -> hasil prediksi (JSON)

Model dimuat ulang otomatis jika file .h5 berubah (mis. setelah training ulang).
Server hanya listen di 127.0.0.1.
"""
import os

os.environ.setdefault("TF_CPP_MIN_LOG_LEVEL", "2")

import json
import sys
import traceback
import urllib.parse
from http.server import BaseHTTPRequestHandler, HTTPServer

import numpy as np

from common import VALID_SPLITS, build_prediction, load_and_preprocess, log, model_path

try:
    from tensorflow.keras.models import load_model
    log("TensorFlow berhasil di-import.")
except ImportError as e:
    log(f"Import error: {e}")
    sys.exit(1)

# split_ratio -> (model, mtime file saat dimuat)
MODELS = {}


def get_model(split_ratio):
    """
    Ambil model dari cache; muat (ulang) jika belum ada atau file .h5 berubah.
    Mengembalikan None jika file model tidak ada.
    """
    path = model_path(split_ratio)
    if not os.path.exists(path):
        MODELS.pop(split_ratio, None)
        return None

    mtime = os.path.getmtime(path)
    cached = MODELS.get(split_ratio)
    if cached is None or cached[1] != mtime:
        log(f"Memuat model split {split_ratio} dari {path}...")
        MODELS[split_ratio] = (load_model(path), mtime)
        log(f"Model split {split_ratio} siap.")
    return MODELS[split_ratio][0]


def preload_models():
    for split in VALID_SPLITS:
        try:
            get_model(split)
        except Exception as e:
            log(f"Gagal memuat model {split}: {e}")


class PredictHandler(BaseHTTPRequestHandler):
    def log_message(self, format, *args):
        log(f"[Server] {format % args}")

    def _json(self, status, payload):
        body = json.dumps(payload).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_GET(self):
        parsed = urllib.parse.urlparse(self.path)

        if parsed.path == "/ping":
            return self._json(200, {"status": "ok", "loaded_models": sorted(MODELS.keys())})

        if parsed.path != "/predict":
            return self._json(404, {"error": "Endpoint not found"})

        params = urllib.parse.parse_qs(parsed.query)
        image_path = params.get("image_path", [None])[0]
        split_str = params.get("split_ratio", [None])[0]

        if not image_path or not split_str:
            return self._json(400, {"error": "Missing image_path or split_ratio"})
        try:
            split = int(split_str)
        except ValueError:
            return self._json(400, {"error": "Invalid split_ratio"})
        if split not in VALID_SPLITS:
            return self._json(400, {"error": f"Split ratio tidak valid: {split}"})
        if not os.path.isfile(image_path):
            return self._json(404, {"error": f"File gambar tidak ditemukan: {image_path}"})

        try:
            model = get_model(split)
            if model is None:
                return self._json(404, {"error": f"Model untuk split ratio {split} belum ditraining."})

            img, original_size = load_and_preprocess(image_path)
            prob_fake = model.predict(np.expand_dims(img, 0), verbose=0)[0][0]
            return self._json(200, build_prediction(prob_fake, split, original_size, model_path(split)))
        except Exception as e:
            return self._json(500, {"error": str(e), "traceback": traceback.format_exc()})


def run(port):
    preload_models()
    httpd = HTTPServer(("127.0.0.1", port), PredictHandler)
    log(f"Prediction server berjalan di http://127.0.0.1:{port}")
    try:
        httpd.serve_forever()
    except KeyboardInterrupt:
        log("Server dihentikan.")
    finally:
        httpd.server_close()


if __name__ == "__main__":
    port = 8001
    if len(sys.argv) > 1:
        try:
            port = int(sys.argv[1])
        except ValueError:
            pass
    run(port)
