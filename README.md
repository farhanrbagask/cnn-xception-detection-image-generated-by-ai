# Deteksi Gambar Buatan AI dengan CNN Xception

Aplikasi web (Laravel 12 + Python/TensorFlow) untuk melatih dan menguji model
**Xception** yang membedakan gambar **asli (real)** dan **buatan AI (fake)**.

## Alur kerja

```
Upload ZIP dataset (folder real/ & fake/) + pilih split 70/80/90
  └─ ProcessDatasetJob   ekstrak ZIP, acak, bagi train/test, simpan ke storage + tabel images
      └─ TrainModelJob   python/train.py <split>
            ├─ validasi diambil 15% dari data train (stratified)
            ├─ tahap 1: latih classifier head (Xception dibekukan)
            ├─ tahap 2: fine-tuning 30 layer terakhir Xception
            ├─ evaluasi di data test: accuracy, precision, recall, F1, AUC-ROC, confusion matrix
            └─ simpan python/model/xception_model_<split>.h5

Uji satu gambar → predict_server.py (instan, jika berjalan) atau predict.py (fallback CLI)
```

Preprocessing (sama persis untuk training & prediksi, lihat `python/common.py`):
baca gambar → BGR ke **RGB** → resize **299×299** (bilinear, gambar 32×32 di-upsample 9,34×)
→ normalisasi `xception.preprocess_input` ke rentang **[-1, 1]**.

## Kebutuhan

- PHP 8.2+ dengan ekstensi `zip`, `pdo_mysql`
- Composer, Node.js (untuk `npm run dev`)
- MySQL / MariaDB
- Python 3.11 (venv di `python/venv`)

## Instalasi

```bash
composer install
npm install
cp env.example .env
php artisan key:generate

# atur DB_* di .env, lalu:
php artisan migrate
php artisan storage:link

# lingkungan Python
python -m venv python/venv
python/venv/Scripts/pip install -r python/requirements.txt      # Windows
# python/venv/bin/pip install -r python/requirements.txt        # Linux/macOS
```

`PYTHON_VENV_PATH` boleh dikosongkan; default-nya `python/venv/Scripts/python.exe`
(Windows) atau `python/venv/bin/python`. Biarkan `PYTHON_PATH` kosong.

## Menjalankan

Cara termudah (server web, queue worker, prediction server, log & Vite sekaligus):

```bash
composer run dev
```

Atau jalankan manual di terminal terpisah:

```bash
php artisan serve
php artisan queue:work --queue=training,default --tries=1 --timeout=11000
php artisan predict:serve        # opsional, membuat prediksi satu gambar instan
```

> **Penting:** `DB_QUEUE_RETRY_AFTER` di `.env` harus **lebih besar** dari `TRAIN_TIMEOUT`
> (default 11500 > 10800). Jika tidak, job training yang masih berjalan akan diambil lagi
> oleh worker dan training berjalan ganda.

## Format dataset ZIP

ZIP harus berisi satu folder untuk gambar asli dan satu untuk gambar AI. Nama folder
cukup mengandung kata `real` / `fake` (huruf besar/kecil bebas), di kedalaman berapa pun:

```
dataset.zip
└── train/
    ├── REAL/   *.jpg|png|...
    └── FAKE/   *.jpg|png|...
```

Folder yang namanya mengandung keduanya (mis. `real_vs_fake/`) diabaikan.
Upload ulang untuk split yang sama akan menghapus dataset, file gambar, dan hasil training lama untuk split tersebut.

## Konfigurasi (`.env`)

| Variabel | Default | Keterangan |
|---|---|---|
| `PYTHON_VENV_PATH` | `python/venv/...` | Path python.exe dari venv |
| `PREDICT_SERVER_PORT` | 8001 | Port `predict:serve` |
| `TRAIN_TIMEOUT` | 10800 | Batas waktu training (detik) |
| `DB_QUEUE_RETRY_AFTER` | 11500 | Harus > `TRAIN_TIMEOUT` |
| `TRAIN_BATCH_SIZE` | 16 | Turunkan jika RAM/VRAM kurang |
| `TRAIN_HEAD_EPOCHS` | 10 | Epoch maksimal tahap 1 (ada early stopping) |
| `TRAIN_FINE_TUNE_EPOCHS` | 10 | Epoch maksimal tahap 2, `0` untuk menonaktifkan |
| `TRAIN_FINE_TUNE_LAYERS` | 30 | Jumlah layer akhir Xception yang dilatih ulang |
| `TRAIN_VAL_FRACTION` | 0.15 | Porsi data train untuk validasi |
| `TRAIN_SAVE_PREPROCESSED` | 0 | `1` = simpan hasil resize 299×299 ke `storage/images/` |

## Struktur kode

| Lokasi | Isi |
|---|---|
| `app/Http/Controllers/UploadController.php` | Dashboard, upload, hasil, prediksi satu gambar |
| `app/Services/DatasetImporter.php` | Ekstraksi ZIP (dengan proteksi zip-slip), pembagian train/test |
| `app/Services/PythonRunner.php` | Menjalankan script Python dan membaca hasil JSON |
| `app/Jobs/ProcessDatasetJob.php`, `TrainModelJob.php` | Job queue `training` |
| `app/Console/Commands/PredictServe.php` | `php artisan predict:serve` |
| `python/common.py` | Preprocessing & utilitas bersama |
| `python/train.py`, `predict.py`, `predict_server.py` | Training & inference |

Protokol Python ↔ Laravel: script menulis log ke **stderr** dan tepat **satu baris JSON** ke **stdout**.

## Testing

```bash
php artisan test
```

## Catatan

- Model yang dilatih sebelum perbaikan preprocessing (BGR, normalisasi /255) **tidak kompatibel**
  dengan pipeline sekarang. Latih ulang setiap split.
- Aplikasi belum memiliki autentikasi; jalankan hanya di lingkungan lokal / terpercaya.
