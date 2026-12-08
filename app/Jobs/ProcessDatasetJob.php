<?php

namespace App\Jobs;

use App\Services\DatasetImporter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Mengekstrak ZIP dataset yang di-upload dan menyimpan gambarnya.
 * Dijalankan di queue (bukan di HTTP request) karena bisa memakan waktu lama.
 * Setelah selesai, TrainModelJob dijalankan otomatis (job chain).
 */
class ProcessDatasetJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public $timeout = 1800; // 30 menit

    public $failOnTimeout = true;

    /**
     * @param  string  $zipPath  path relatif di disk default (local)
     */
    public function __construct(public string $zipPath, public int $split)
    {
        $this->onQueue('training');
    }

    public function handle(DatasetImporter $importer): void
    {
        Log::info("Memproses dataset {$this->zipPath} untuk split {$this->split}");

        try {
            $summary = $importer->import(Storage::path($this->zipPath), $this->split);
            Log::info('Dataset selesai diproses: ' . json_encode($summary));
        } finally {
            Storage::delete($this->zipPath);
        }
    }

    public function failed(?Throwable $e): void
    {
        Storage::delete($this->zipPath);
        Log::error("Proses dataset gagal (split {$this->split}): " . $e?->getMessage());
    }
}
