<?php

namespace App\Jobs;

use App\Models\TrainingResult;
use App\Services\PythonRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Menjalankan python/train.py untuk satu split ratio lalu menyimpan metrik
 * dan prediksi per gambar ke database.
 *
 * Worker harus dijalankan dengan timeout yang cukup, contoh:
 *   php artisan queue:work --queue=training,default --timeout=11000
 * dan DB_QUEUE_RETRY_AFTER di .env harus lebih besar dari timeout tersebut.
 */
class TrainModelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Training tidak boleh diulang otomatis (mahal & bisa berjalan ganda). */
    public $tries = 1;

    public $timeout;

    public $failOnTimeout = true;

    public function __construct(public int $split)
    {
        // Sedikit lebih lama dari timeout proses Python agar job tidak dihentikan duluan
        $this->timeout = (int) config('services.python.train_timeout') + 300;
        $this->onQueue('training');
    }

    public function handle(PythonRunner $python): void
    {
        Log::info("Mulai training split {$this->split}");

        $result = $python->run('train.py', [$this->split], (int) config('services.python.train_timeout'));

        DB::transaction(function () use ($result) {
            $training = TrainingResult::create([
                'accuracy' => $result['accuracy'] ?? 0,
                'precision' => $result['precision'] ?? 0,
                'recall' => $result['recall'] ?? 0,
                'f1_score' => $result['f1_score'] ?? 0,
                'auc_roc' => $result['auc_roc'] ?? 0,
                'confusion_matrix' => $result['confusion_matrix'] ?? [],
                'split_ratio' => $this->split,
            ]);

            $this->updatePredictions($result['predictions'] ?? []);

            Log::info("Training split {$this->split} selesai. Result ID {$training->id}", $result['training_info'] ?? []);
        });
    }

    public function failed(?Throwable $e): void
    {
        Log::error("Training split {$this->split} gagal: " . $e?->getMessage());
    }

    /**
     * Update prediksi & confidence per gambar dengan satu query per 500 gambar
     * (sebelumnya satu query per gambar).
     */
    private function updatePredictions(array $predictions): void
    {
        $valid = array_filter($predictions, fn ($p) => isset($p['filename'], $p['prediction'], $p['confidence'])
            && in_array($p['prediction'], ['real', 'fake'], true));

        foreach (array_chunk($valid, 500) as $chunk) {
            $predictionCase = $confidenceCase = '';
            $predictionBindings = $confidenceBindings = $filenames = [];

            foreach ($chunk as $p) {
                $predictionCase .= ' WHEN ? THEN ?';
                $confidenceCase .= ' WHEN ? THEN ?';
                array_push($predictionBindings, $p['filename'], $p['prediction']);
                array_push($confidenceBindings, $p['filename'], (float) $p['confidence']);
                $filenames[] = $p['filename'];
            }

            $placeholders = implode(',', array_fill(0, count($filenames), '?'));

            DB::update(
                "UPDATE images SET
                    prediction = CASE filename{$predictionCase} END,
                    confidence = CASE filename{$confidenceCase} END,
                    updated_at = ?
                 WHERE split_ratio = ? AND filename IN ({$placeholders})",
                array_merge($predictionBindings, $confidenceBindings, [now(), $this->split], $filenames)
            );
        }

        Log::info('Prediksi diperbarui untuk ' . count($valid) . ' gambar');
    }
}
