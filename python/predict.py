"""
Prediksi satu gambar dengan model Xception yang sudah ditraining (mode CLI).

    python predict.py <image_path> <split_ratio>

stdout berisi satu baris JSON hasil prediksi, log ditulis ke stderr.
Untuk prediksi cepat, gunakan predict_server.py (model tetap di memori).
"""
import os

os.environ.setdefault("TF_CPP_MIN_LOG_LEVEL", "2")

import sys
import traceback

import numpy as np

from common import VALID_SPLITS, build_prediction, emit_result, load_and_preprocess, log, model_path

try:
    from tensorflow.keras.models import load_model
except ImportError as e:
    emit_result({"error": f"Import error: {e}"})
    sys.exit(1)


def predict_image(image_path, split_ratio):
    path = model_path(split_ratio)
    if not os.path.exists(path):
        return {
            "error": f"Model untuk split ratio {split_ratio} tidak ditemukan. Pastikan model sudah ditraining terlebih dahulu.",
            "model_path": path,
        }
    if not os.path.exists(image_path):
        return {"error": f"File gambar tidak ditemukan: {image_path}"}

    log(f"Loading model dari: {path}")
    model = load_model(path)

    img, original_size = load_and_preprocess(image_path)
    log(f"Ukuran asli: {original_size[1]}x{original_size[0]}, setelah resize: 299x299")

    prob_fake = model.predict(np.expand_dims(img, 0), verbose=0)[0][0]
    result = build_prediction(prob_fake, split_ratio, original_size, path)
    log(f"Prediksi: {result['prediction']} (confidence: {result['confidence']}%)")
    return result


if __name__ == "__main__":
    try:
        if len(sys.argv) < 3:
            emit_result({"error": "Argumen tidak lengkap. Penggunaan: python predict.py <image_path> <split_ratio>"})
            sys.exit(1)

        split = int(sys.argv[2])
        if split not in VALID_SPLITS:
            emit_result({"error": f"Split ratio tidak valid: {split}. Gunakan 70, 80, atau 90."})
            sys.exit(1)

        result = predict_image(sys.argv[1], split)
        emit_result(result)
        sys.exit(1 if "error" in result else 0)
    except Exception as e:
        error_msg = f"Error saat prediksi: {e}\n{traceback.format_exc()}"
        log(error_msg)
        emit_result({"error": error_msg})
        sys.exit(1)
