"""
Training model Xception untuk klasifikasi gambar real vs fake (AI generated).

Dipanggil oleh Laravel (TrainModelJob):
    python train.py <split_ratio>

Aturan output:
    - stdout  : HANYA satu baris JSON hasil akhir (dibaca oleh Laravel)
    - stderr  : semua log/progress

Hyperparameter bisa diatur lewat environment variable (lihat config/services.php):
    TRAIN_BATCH_SIZE, TRAIN_HEAD_EPOCHS, TRAIN_FINE_TUNE_EPOCHS,
    TRAIN_FINE_TUNE_LAYERS, TRAIN_VAL_FRACTION, TRAIN_SAVE_PREPROCESSED
"""
import os

# Kurangi log TensorFlow (harus diset sebelum import tensorflow)
os.environ.setdefault("TF_CPP_MIN_LOG_LEVEL", "2")

import sys
import traceback

import cv2
import numpy as np

from common import (
    IMG_SIZE,
    MODEL_DIR,
    PROJECT_DIR,
    db_config,
    emit_result,
    env_float,
    env_int,
    load_and_preprocess,
    log,
    model_path,
    read_image_rgb,
    resize_rgb,
)

try:
    import mysql.connector
    import tensorflow as tf
    from sklearn.metrics import (
        accuracy_score,
        auc,
        confusion_matrix,
        f1_score,
        precision_score,
        recall_score,
        roc_curve,
    )
    from sklearn.model_selection import train_test_split
    from tensorflow import keras
    from tensorflow.keras import layers
    from tensorflow.keras.applications import Xception
    from tensorflow.keras.callbacks import Callback, EarlyStopping, ReduceLROnPlateau
    from tensorflow.keras.optimizers import Adam
except ImportError as e:
    emit_result({"error": f"Import error: {e}"})
    sys.exit(1)

# ---------------------------------------------------------------------------
# Konfigurasi
# ---------------------------------------------------------------------------
BATCH_SIZE = env_int("TRAIN_BATCH_SIZE", 16)
HEAD_EPOCHS = env_int("TRAIN_HEAD_EPOCHS", 10)          # Tahap 1: hanya classifier head
FINE_TUNE_EPOCHS = env_int("TRAIN_FINE_TUNE_EPOCHS", 10)  # Tahap 2: fine-tuning blok akhir Xception
FINE_TUNE_LAYERS = env_int("TRAIN_FINE_TUNE_LAYERS", 30)  # Jumlah layer akhir Xception yang dibuka
VAL_FRACTION = env_float("TRAIN_VAL_FRACTION", 0.15)      # Porsi data TRAIN untuk validasi
SAVE_PREPROCESSED = os.environ.get("TRAIN_SAVE_PREPROCESSED", "0") == "1"
SEED = 42

STORAGE_PATH = os.path.join(PROJECT_DIR, "storage", "app", "public")
PREPROCESSED_DIR = os.path.join(PROJECT_DIR, "storage", "images")


# ---------------------------------------------------------------------------
# Preprocessing & data
# ---------------------------------------------------------------------------
def calculate_bilinear_interpolation_example():
    """
    Contoh perhitungan interpolasi bilinear (dokumentasi metode upsampling
    32x32 -> 299x299 yang dipakai cv2.INTER_LINEAR).
    """
    pixels = np.array([[50, 70], [30, 90]], dtype=np.float32)
    x, y = 0.5, 0.5
    result = (
        (1 - x) * (1 - y) * pixels[0, 0]
        + x * (1 - y) * pixels[0, 1]
        + (1 - x) * y * pixels[1, 0]
        + x * y * pixels[1, 1]
    )
    log("Contoh perhitungan interpolasi bilinear:")
    log(f"Matriks input 2x2:\n{pixels}")
    log(f"Hasil interpolasi di (0.5, 0.5): {result}")
    return float(result)


def save_preprocessed_image(image_path, split_ratio, img_type, filename):
    """
    (Opsional, TRAIN_SAVE_PREPROCESSED=1) Simpan hasil resize 299x299 ke
    storage/images/<split>/<type>/ untuk keperluan dokumentasi.
    """
    try:
        save_dir = os.path.join(PREPROCESSED_DIR, str(split_ratio), img_type)
        os.makedirs(save_dir, exist_ok=True)
        resized = resize_rgb(read_image_rgb(image_path))
        cv2.imwrite(os.path.join(save_dir, filename), cv2.cvtColor(resized, cv2.COLOR_RGB2BGR))
    except Exception as e:
        log(f"Gagal menyimpan gambar preprocessed {image_path}: {e}")


def fetch_rows(split_ratio):
    """Ambil daftar gambar train & test dari database."""
    cfg = db_config()
    if not cfg["database"]:
        raise RuntimeError("DB_DATABASE tidak diset (environment / .env)")

    conn = mysql.connector.connect(**cfg)
    try:
        cursor = conn.cursor()
        rows = {}
        for split in ("train", "test"):
            cursor.execute(
                "SELECT filename, path, type FROM images WHERE split = %s AND split_ratio = %s",
                (split, split_ratio),
            )
            rows[split] = cursor.fetchall()
        cursor.close()
        return rows["train"], rows["test"]
    finally:
        conn.close()


def collect_items(rows, split_ratio):
    """
    Ubah baris DB menjadi list (path, label, filename). Label: 0 = real, 1 = fake.
    File yang hilang / tidak bisa dibaca dilewati.
    """
    items = []
    for filename, path, typ in rows:
        full_path = os.path.join(STORAGE_PATH, path)
        if not os.path.exists(full_path) or not cv2.haveImageReader(full_path):
            log(f"Lewati file tidak valid: {full_path}")
            continue
        if SAVE_PREPROCESSED:
            save_preprocessed_image(full_path, split_ratio, typ, filename)
        items.append((full_path, 0 if typ == "real" else 1, filename))
    return items


def _load_numpy(path_bytes):
    arr, _ = load_and_preprocess(path_bytes.decode("utf-8"))
    return arr


def make_dataset(items, shuffle=False):
    """
    tf.data pipeline: gambar dibaca per batch dari disk, bukan dimuat
    seluruhnya ke RAM.
    """
    paths = [p for p, _, _ in items]
    labels = np.array([l for _, l, _ in items], dtype=np.float32)
    ds = tf.data.Dataset.from_tensor_slices((paths, labels))
    if shuffle:
        ds = ds.shuffle(len(paths), seed=SEED, reshuffle_each_iteration=True)

    def load(path, label):
        img = tf.numpy_function(_load_numpy, [path], tf.float32)
        img = tf.ensure_shape(img, (*IMG_SIZE, 3))
        return img, label

    return ds.map(load, num_parallel_calls=tf.data.AUTOTUNE).batch(BATCH_SIZE).prefetch(tf.data.AUTOTUNE)


# ---------------------------------------------------------------------------
# Model
# ---------------------------------------------------------------------------
def build_model():
    """
    Xception (ImageNet) + classifier head biner.
    Augmentasi dibuat ringan dan tidak me-resample piksel (flip & kontras),
    supaya artefak halus khas gambar AI tetap utuh.
    Layer augmentasi hanya aktif saat training.
    """
    inputs = keras.Input(shape=(*IMG_SIZE, 3))
    x = layers.RandomFlip("horizontal", seed=SEED)(inputs)
    x = layers.RandomContrast(0.1, seed=SEED)(x)

    base_model = Xception(weights="imagenet", include_top=False, input_shape=(*IMG_SIZE, 3))
    base_model.trainable = False
    # training=False: BatchNorm tetap mode inference, juga saat fine-tuning
    x = base_model(x, training=False)

    x = layers.GlobalAveragePooling2D()(x)
    x = layers.Dropout(0.3)(x)
    x = layers.Dense(128, activation="relu")(x)
    x = layers.Dropout(0.3)(x)
    outputs = layers.Dense(1, activation="sigmoid")(x)

    model = keras.Model(inputs, outputs)
    return model, base_model


def compile_model(model, learning_rate):
    model.compile(
        optimizer=Adam(learning_rate=learning_rate),
        loss="binary_crossentropy",
        metrics=["accuracy", keras.metrics.AUC(name="auc")],
    )


class StderrLogger(Callback):
    """Tulis progress tiap epoch ke stderr (stdout dicadangkan untuk JSON)."""

    def __init__(self, phase):
        super().__init__()
        self.phase = phase

    def on_epoch_end(self, epoch, logs=None):
        logs = logs or {}
        metrics = ", ".join(f"{k}={v:.4f}" for k, v in logs.items() if isinstance(v, (int, float)))
        log(f"[{self.phase}] epoch {epoch + 1}: {metrics}")


def make_callbacks(phase, has_validation):
    monitor = "val_loss" if has_validation else "loss"
    return [
        EarlyStopping(monitor=monitor, patience=3, restore_best_weights=True),
        ReduceLROnPlateau(monitor=monitor, factor=0.5, patience=2, min_lr=1e-7),
        StderrLogger(phase),
    ]


def class_weights(labels):
    """Bobot kelas agar dataset tidak seimbang tetap adil."""
    labels = np.asarray(labels)
    total = len(labels)
    weights = {}
    for cls in (0, 1):
        count = int((labels == cls).sum())
        weights[cls] = total / (2.0 * count) if count else 1.0
    return weights


# ---------------------------------------------------------------------------
# Training
# ---------------------------------------------------------------------------
def train_model(split_ratio):
    keras.utils.set_random_seed(SEED)
    calculate_bilinear_interpolation_example()

    log(f"Memuat data untuk split ratio {split_ratio}...")
    train_rows, test_rows = fetch_rows(split_ratio)
    train_items = collect_items(train_rows, split_ratio)
    test_items = collect_items(test_rows, split_ratio)

    if not train_items or not test_items:
        return {"error": f"Tidak ada gambar yang bisa dimuat untuk split ratio {split_ratio}"}

    # Validasi diambil dari data TRAIN (stratified). Data TEST hanya dipakai
    # sekali di akhir untuk evaluasi, supaya metrik tidak bias.
    val_items = []
    if VAL_FRACTION > 0:
        try:
            train_items, val_items = train_test_split(
                train_items,
                test_size=VAL_FRACTION,
                stratify=[l for _, l, _ in train_items],
                random_state=SEED,
            )
        except ValueError as e:
            log(f"Data terlalu sedikit untuk set validasi, dilewati: {e}")
            val_items = []

    log(f"Data: {len(train_items)} train, {len(val_items)} validasi, {len(test_items)} test")
    log(f"Upsampling scale factor (untuk gambar 32x32): {299 / 32:.2f}x, interpolasi INTER_LINEAR")

    train_ds = make_dataset(train_items, shuffle=True)
    val_ds = make_dataset(val_items) if val_items else None
    test_ds = make_dataset(test_items)
    weights = class_weights([l for _, l, _ in train_items])

    model, base_model = build_model()

    # Tahap 1: latih classifier head, base Xception dibekukan
    log("Tahap 1: training classifier head...")
    compile_model(model, 1e-3)
    h1 = model.fit(
        train_ds,
        validation_data=val_ds,
        epochs=HEAD_EPOCHS,
        class_weight=weights,
        callbacks=make_callbacks("head", val_ds is not None),
        verbose=0,
    )

    # Tahap 2: fine-tuning blok akhir Xception dengan learning rate kecil
    epochs_fine = 0
    if FINE_TUNE_EPOCHS > 0 and FINE_TUNE_LAYERS > 0:
        log(f"Tahap 2: fine-tuning {FINE_TUNE_LAYERS} layer terakhir Xception...")
        base_model.trainable = True
        for layer in base_model.layers[:-FINE_TUNE_LAYERS]:
            layer.trainable = False
        for layer in base_model.layers:
            if isinstance(layer, layers.BatchNormalization):
                layer.trainable = False
        compile_model(model, 1e-5)
        h2 = model.fit(
            train_ds,
            validation_data=val_ds,
            epochs=FINE_TUNE_EPOCHS,
            class_weight=weights,
            callbacks=make_callbacks("fine-tune", val_ds is not None),
            verbose=0,
        )
        epochs_fine = len(h2.history.get("loss", []))

    # Evaluasi pada data test
    log("Evaluasi pada data test...")
    y_test = np.array([l for _, l, _ in test_items], dtype=np.int32)
    prob_fake = model.predict(test_ds, verbose=0).reshape(-1)
    y_pred = (prob_fake > 0.5).astype(np.int32)

    accuracy = accuracy_score(y_test, y_pred)
    precision = precision_score(y_test, y_pred, zero_division=0)
    recall = recall_score(y_test, y_pred, zero_division=0)
    f1 = f1_score(y_test, y_pred, zero_division=0)
    cm = confusion_matrix(y_test, y_pred, labels=[0, 1])
    if len(np.unique(y_test)) > 1:
        fpr, tpr, _ = roc_curve(y_test, prob_fake)
        auc_roc = auc(fpr, tpr)
    else:
        auc_roc = 0.0  # AUC tidak terdefinisi jika test hanya berisi satu kelas

    predictions = []
    for (_, _, filename), p_fake, pred in zip(test_items, prob_fake, y_pred):
        label = "fake" if pred == 1 else "real"
        predictions.append({
            "filename": filename,
            "prediction": label,
            # confidence = keyakinan terhadap label yang diprediksi (0-1)
            "confidence": float(p_fake if label == "fake" else 1.0 - p_fake),
            "prob_fake": float(p_fake),
        })

    # Simpan model ke file sementara lalu ganti model lama secara atomic,
    # supaya model lama tidak hilang jika training gagal.
    os.makedirs(MODEL_DIR, exist_ok=True)
    final_path = model_path(split_ratio)
    tmp_path = os.path.join(MODEL_DIR, f"_tmp_xception_{split_ratio}.h5")
    model.save(tmp_path)
    os.replace(tmp_path, final_path)
    log(f"Model disimpan ke {final_path}")

    return {
        "accuracy": float(accuracy),
        "precision": float(precision),
        "recall": float(recall),
        "f1_score": float(f1),
        "auc_roc": float(auc_roc),
        "confusion_matrix": cm.tolist(),
        "split_ratio": split_ratio,
        "predictions": predictions,
        "training_info": {
            "train_images": len(train_items),
            "val_images": len(val_items),
            "test_images": len(test_items),
            "head_epochs_run": len(h1.history.get("loss", [])),
            "fine_tune_epochs_run": epochs_fine,
            "batch_size": BATCH_SIZE,
        },
        "preprocessing_info": {
            "method": "bilinear_interpolation",
            "output_size": "299x299",
            "scale_factor_32px": 299 / 32,
            "interpolation_type": "INTER_LINEAR",
            "color": "RGB",
            "normalization": "xception preprocess_input ([-1, 1])",
        },
    }


if __name__ == "__main__":
    try:
        split = int(sys.argv[1]) if len(sys.argv) > 1 else 80
        log(f"Mulai training dengan split {split}%")
        result = train_model(split)
        emit_result(result)
        sys.exit(1 if "error" in result else 0)
    except Exception as e:
        error_msg = f"Error saat training: {e}\n{traceback.format_exc()}"
        log(error_msg)
        emit_result({"error": error_msg})
        sys.exit(1)
