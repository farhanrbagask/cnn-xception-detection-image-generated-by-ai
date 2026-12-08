<?php

namespace App\Console\Commands;

use App\Services\PythonRunner;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * Menjalankan python/predict_server.py di foreground.
 * Biarkan terminal ini tetap terbuka agar prediksi satu gambar instan.
 */
class PredictServe extends Command
{
    protected $signature = 'predict:serve {--port= : Port server (default PREDICT_SERVER_PORT / 8001)}';

    protected $description = 'Jalankan server prediksi Xception (model tetap di memori)';

    public function handle(PythonRunner $python): int
    {
        $port = (string) ($this->option('port') ?: config('services.python.predict_port'));
        $binary = $python->binary();

        if (! is_file($binary)) {
            $this->error("Python tidak ditemukan di {$binary}. Atur PYTHON_VENV_PATH di .env.");

            return self::FAILURE;
        }

        $this->info("Menjalankan prediction server di http://127.0.0.1:{$port} (Ctrl+C untuk berhenti)");

        $process = new Process(
            [$binary, $python->script('predict_server.py'), $port],
            base_path('python'),
            $python->environment(),
            null,
            null // tanpa timeout
        );

        return $process->run(function ($type, $buffer) {
            $this->output->write($buffer);
        });
    }
}
