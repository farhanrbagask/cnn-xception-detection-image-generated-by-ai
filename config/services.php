<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Python (training & prediksi Xception)
    |--------------------------------------------------------------------------
    |
    | Semua nilai dibaca di sini (bukan env() di controller/job) supaya tetap
    | berfungsi setelah `php artisan config:cache`.
    |
    */

    'python' => [
        // Python dari venv project. Default: python/venv/Scripts/python.exe (Windows)
        // atau python/venv/bin/python (Linux/macOS).
        'binary' => env('PYTHON_VENV_PATH') ?: base_path(
            PHP_OS_FAMILY === 'Windows' ? 'python/venv/Scripts/python.exe' : 'python/venv/bin/python'
        ),

        // Opsional. Biarkan kosong saat memakai venv agar paket global tidak tercampur.
        'pythonpath' => env('PYTHON_PATH'),

        'predict_port' => (int) env('PREDICT_SERVER_PORT', 8001),
        'train_timeout' => (int) env('TRAIN_TIMEOUT', 10800), // detik (3 jam)
        'predict_timeout' => (int) env('PREDICT_TIMEOUT', 300),

        // Hyperparameter training, diteruskan ke train.py sebagai environment variable
        'training' => [
            'TRAIN_BATCH_SIZE' => env('TRAIN_BATCH_SIZE', 16),
            'TRAIN_HEAD_EPOCHS' => env('TRAIN_HEAD_EPOCHS', 10),
            'TRAIN_FINE_TUNE_EPOCHS' => env('TRAIN_FINE_TUNE_EPOCHS', 10),
            'TRAIN_FINE_TUNE_LAYERS' => env('TRAIN_FINE_TUNE_LAYERS', 30),
            'TRAIN_VAL_FRACTION' => env('TRAIN_VAL_FRACTION', 0.15),
            'TRAIN_SAVE_PREPROCESSED' => env('TRAIN_SAVE_PREPROCESSED', 0),
        ],
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
