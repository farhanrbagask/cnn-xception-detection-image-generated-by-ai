<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Menjalankan script Python (train.py / predict.py / predict_server.py)
 * dan membaca hasil JSON-nya.
 *
 * Protokol: script Python menulis log ke stderr dan HANYA satu baris JSON
 * hasil akhir ke stdout.
 */
class PythonRunner
{
    public const SPLITS = [70, 80, 90];

    public function binary(): string
    {
        return (string) config('services.python.binary');
    }

    public function script(string $name): string
    {
        return base_path('python/' . $name);
    }

    public function modelPath(int $split): string
    {
        return base_path("python/model/xception_model_{$split}.h5");
    }

    /**
     * Daftar model .h5 yang sudah ada.
     *
     * @return array<int, array{split:int, path:string, size:string}>
     */
    public function availableModels(): array
    {
        $models = [];
        foreach (self::SPLITS as $split) {
            $path = $this->modelPath($split);
            if (is_file($path)) {
                $models[] = [
                    'split' => $split,
                    'path' => $path,
                    'size' => round(filesize($path) / (1024 * 1024), 1) . ' MB',
                ];
            }
        }

        return $models;
    }

    /**
     * Environment untuk proses Python: environment sistem (dibutuhkan Windows,
     * mis. SystemRoot), kredensial DB dari config Laravel, dan hyperparameter.
     */
    public function environment(): array
    {
        $env = [];
        foreach (array_merge(getenv() ?: [], $_SERVER) as $key => $value) {
            if (is_string($key) && (is_string($value) || is_numeric($value))) {
                $env[$key] = (string) $value;
            }
        }

        $db = config('database.connections.' . config('database.default'), []);

        $env = array_merge($env, [
            'TF_FORCE_GPU_ALLOW_GROWTH' => 'true',
            'PYTHONIOENCODING' => 'utf-8',
            'DB_HOST' => (string) ($db['host'] ?? '127.0.0.1'),
            'DB_PORT' => (string) ($db['port'] ?? '3306'),
            'DB_DATABASE' => (string) ($db['database'] ?? ''),
            'DB_USERNAME' => (string) ($db['username'] ?? ''),
            'DB_PASSWORD' => (string) ($db['password'] ?? ''),
        ]);

        foreach ((array) config('services.python.training', []) as $key => $value) {
            $env[$key] = is_bool($value) ? (string) (int) $value : (string) $value;
        }

        $pythonPath = config('services.python.pythonpath');
        if (! empty($pythonPath)) {
            $env['PYTHONPATH'] = (string) $pythonPath;
        } else {
            unset($env['PYTHONPATH']);
        }

        return $env;
    }

    /**
     * Jalankan script Python dan kembalikan JSON hasilnya.
     *
     * @throws RuntimeException jika proses gagal atau JSON berisi "error"
     */
    public function run(string $scriptName, array $args, int $timeout): array
    {
        $python = $this->binary();
        $script = $this->script($scriptName);

        if (! is_file($python)) {
            throw new RuntimeException("Python executable tidak ditemukan di: {$python}. Atur PYTHON_VENV_PATH di .env.");
        }
        if (! is_file($script)) {
            throw new RuntimeException("Script tidak ditemukan: {$script}");
        }

        $result = Process::timeout($timeout)
            ->env($this->environment())
            ->path(base_path('python'))
            ->command(array_merge([$python, $script], array_map('strval', $args)))
            ->run();

        $stdout = trim($result->output());
        $stderr = trim($result->errorOutput());

        if ($stderr !== '') {
            Log::info("[{$scriptName}] log:\n" . $stderr);
        }

        $data = self::parseJsonOutput($stdout);

        if ($data === null) {
            throw new RuntimeException(
                "Output {$scriptName} tidak berisi JSON (exit code {$result->exitCode()}). "
                . 'Log terakhir: ' . self::tail($stderr ?: $stdout)
            );
        }

        if (isset($data['error'])) {
            throw new RuntimeException((string) $data['error']);
        }

        if (! $result->successful()) {
            throw new RuntimeException("{$scriptName} gagal (exit code {$result->exitCode()}): " . self::tail($stderr));
        }

        return $data;
    }

    public function serverUrl(): string
    {
        return 'http://127.0.0.1:' . config('services.python.predict_port');
    }

    /**
     * Prediksi lewat predict_server.py yang sudah berjalan.
     * Mengembalikan null jika server tidak aktif (pemanggil memakai fallback CLI).
     *
     * @throws RuntimeException jika server aktif tetapi mengembalikan error
     */
    public function predictViaServer(string $imagePath, int $split): ?array
    {
        try {
            $response = Http::timeout(120)->connectTimeout(1)->get($this->serverUrl() . '/predict', [
                'image_path' => $imagePath,
                'split_ratio' => $split,
            ]);
        } catch (ConnectionException $e) {
            return null;
        }

        $data = $response->json();
        if (! is_array($data)) {
            Log::warning('Prediction server mengembalikan respons tidak valid: ' . $response->body());

            return null;
        }
        if (isset($data['error'])) {
            throw new RuntimeException((string) $data['error']);
        }

        return $data;
    }

    /**
     * Prediksi satu gambar: pakai server jika aktif, jika tidak jalankan predict.py.
     */
    public function predict(string $imagePath, int $split): array
    {
        $data = $this->predictViaServer($imagePath, $split);
        if ($data !== null) {
            return $data;
        }

        Log::info('Prediction server tidak aktif, memakai mode CLI (lebih lambat). Jalankan `php artisan predict:serve` agar prediksi instan.');

        return $this->run('predict.py', [$imagePath, $split], (int) config('services.python.predict_timeout'));
    }

    /**
     * Ambil JSON hasil dari stdout: baris terakhir yang berupa objek JSON valid.
     * Fallback: potongan dari '{' pertama sampai '}' terakhir.
     */
    public static function parseJsonOutput(string $output): ?array
    {
        $output = preg_replace('/\x1b\[[0-9;]*m/', '', $output) ?? $output;

        $lines = preg_split('/\R/', trim($output)) ?: [];
        foreach (array_reverse($lines) as $line) {
            $line = trim($line);
            if ($line !== '' && $line[0] === '{') {
                $decoded = json_decode($line, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        $start = strpos($output, '{');
        $end = strrpos($output, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $decoded = json_decode(substr($output, $start, $end - $start + 1), true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    private static function tail(string $text, int $length = 1500): string
    {
        return strlen($text) > $length ? '...' . substr($text, -$length) : $text;
    }
}
