"""
Fungsi bersama untuk train.py, predict.py dan predict_server.py.

Preprocessing WAJIB identik antara training dan prediksi. Karena itu
semuanya diambil dari modul ini.
"""
import json
import os
import sys

import cv2
import numpy as np

# Ukuran input standar Xception
IMG_SIZE = (299, 299)

BASE_DIR = os.path.dirname(os.path.abspath(__file__))
PROJECT_DIR = os.path.abspath(os.path.join(BASE_DIR, ".."))
MODEL_DIR = os.path.join(BASE_DIR, "model")
VALID_SPLITS = (70, 80, 90)


def log(*args):
    """Log ke stderr. stdout hanya dipakai untuk hasil JSON akhir."""
    print(*args, file=sys.stderr, flush=True)


def emit_result(data):
    """Cetak hasil akhir sebagai satu baris JSON di stdout (dibaca oleh Laravel)."""
    sys.stdout.write(json.dumps(data) + "\n")
    sys.stdout.flush()


def model_path(split_ratio):
    return os.path.join(MODEL_DIR, f"xception_model_{int(split_ratio)}.h5")


def read_image_rgb(image_path):
    """
    Membaca gambar sebagai RGB uint8.
    cv2.imread menghasilkan BGR, sedangkan bobot ImageNet Xception dilatih dengan RGB.
    """
    img = cv2.imread(image_path, cv2.IMREAD_COLOR)
    if img is None:
        raise ValueError(f"Gagal membaca gambar: {image_path}")
    return cv2.cvtColor(img, cv2.COLOR_BGR2RGB)


def resize_rgb(img_rgb):
    """
    Resize ke 299x299 dengan interpolasi bilinear (INTER_LINEAR).
    Gambar 32x32 (mis. dataset CIFAKE) di-upsample sebesar 299/32 = 9.34x.
    """
    return cv2.resize(img_rgb, IMG_SIZE, interpolation=cv2.INTER_LINEAR)


def xception_preprocess(img_rgb_uint8):
    """
    Normalisasi sesuai tensorflow.keras.applications.xception.preprocess_input:
    piksel [0, 255] -> [-1, 1], tipe float32.
    """
    return img_rgb_uint8.astype(np.float32) / 127.5 - 1.0


def load_and_preprocess(image_path):
    """
    Pipeline lengkap untuk satu gambar.

    Returns:
        (array float32 [299, 299, 3], (tinggi_asli, lebar_asli))
    """
    img = read_image_rgb(image_path)
    original_size = img.shape[:2]
    return xception_preprocess(resize_rgb(img)), original_size


def build_prediction(prob_fake, split_ratio, original_size, path):
    """Format hasil prediksi satu gambar (dipakai predict.py & predict_server.py)."""
    prob_fake = float(prob_fake)
    prob_real = 1.0 - prob_fake
    label = "fake" if prob_fake > 0.5 else "real"
    confidence = prob_fake if label == "fake" else prob_real
    return {
        "prediction": label,
        "confidence": round(confidence * 100, 2),
        "confidence_fake": round(prob_fake * 100, 2),
        "confidence_real": round(prob_real * 100, 2),
        "split_ratio": int(split_ratio),
        "original_size": {"width": int(original_size[1]), "height": int(original_size[0])},
        "processed_size": {"width": IMG_SIZE[0], "height": IMG_SIZE[1]},
        "model_path": path,
    }


def _read_dotenv():
    """Parser .env sederhana, dipakai jika script dijalankan manual (bukan dari Laravel)."""
    values = {}
    env_file = os.path.join(PROJECT_DIR, ".env")
    if not os.path.exists(env_file):
        return values
    with open(env_file, encoding="utf-8") as fh:
        for line in fh:
            line = line.strip()
            if not line or line.startswith("#") or "=" not in line:
                continue
            key, value = line.split("=", 1)
            value = value.strip()
            if len(value) >= 2 and value[0] == value[-1] and value[0] in "\"'":
                value = value[1:-1]
            values[key.strip()] = value
    return values


def db_config():
    """
    Konfigurasi MySQL. Laravel mengirim DB_* lewat environment variable;
    jika tidak ada (script dijalankan manual), nilainya dibaca dari file .env.
    """
    dotenv = _read_dotenv()

    def get(key, default=""):
        return os.environ.get(key) or dotenv.get(key) or default

    return {
        "host": get("DB_HOST", "127.0.0.1"),
        "port": int(get("DB_PORT", "3306")),
        "user": get("DB_USERNAME", "root"),
        "password": os.environ.get("DB_PASSWORD", dotenv.get("DB_PASSWORD", "")),
        "database": get("DB_DATABASE"),
    }


def env_int(key, default):
    try:
        return int(os.environ.get(key, default))
    except (TypeError, ValueError):
        return default


def env_float(key, default):
    try:
        return float(os.environ.get(key, default))
    except (TypeError, ValueError):
        return default
