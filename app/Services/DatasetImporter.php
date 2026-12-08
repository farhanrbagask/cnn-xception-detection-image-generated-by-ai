<?php

namespace App\Services;

use App\Models\Image;
use App\Models\TrainingResult;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Mengekstrak ZIP dataset (berisi folder real/ dan fake/), membagi train/test
 * sesuai split ratio, menyalin gambar ke storage public, dan mencatatnya di tabel images.
 */
class DatasetImporter
{
    public const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'];

    /**
     * @return array{real: array{train:int, test:int}, fake: array{train:int, test:int}}
     */
    public function import(string $zipPath, int $split): array
    {
        $extractPath = storage_path('app/private/extracted_' . uniqid());

        try {
            $this->extract($zipPath, $extractPath);

            $folders = $this->findRealFakeFolders($extractPath);
            if (! isset($folders['real'], $folders['fake'])) {
                throw new RuntimeException("Tidak ditemukan folder 'real' dan 'fake' (berisi gambar) di dalam ZIP.");
            }

            $this->clearSplit($split);

            $summary = [];
            foreach ($folders as $type => $folder) {
                $summary[$type] = $this->importFolder($folder, $type, $split);
                Log::info("Dataset {$type} (split {$split}): {$summary[$type]['train']} train, {$summary[$type]['test']} test");
            }

            return $summary;
        } finally {
            File::deleteDirectory($extractPath);
        }
    }

    /**
     * Ekstrak ZIP setelah memastikan tidak ada entry yang keluar dari folder tujuan (zip-slip).
     */
    private function extract(string $zipPath, string $extractPath): void
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException("Gagal membuka file ZIP: {$zipPath}");
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
                if (str_starts_with($name, '/') || preg_match('#(^|/)\.\.(/|$)#', $name) || preg_match('#^[A-Za-z]:#', $name)) {
                    throw new RuntimeException("ZIP berisi path tidak aman: {$name}");
                }
            }

            File::ensureDirectoryExists($extractPath);
            if (! $zip->extractTo($extractPath)) {
                throw new RuntimeException('Gagal mengekstrak ZIP.');
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Cari folder real & fake di kedalaman berapa pun. Kandidat harus berisi
     * gambar secara langsung. Nama persis "real"/"fake" diutamakan, lalu yang paling dangkal.
     *
     * @return array<string, string>
     */
    public function findRealFakeFolders(string $basePath): array
    {
        $candidates = ['real' => [], 'fake' => []];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($basePath, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            if (! $item->isDir() || str_contains($item->getPathname(), '__MACOSX')) {
                continue;
            }

            $name = strtolower($item->getFilename());
            $isReal = str_contains($name, 'real');
            $isFake = str_contains($name, 'fake');
            if ($isReal === $isFake) {
                continue; // tidak relevan, atau ambigu seperti "real_vs_fake"
            }
            if (! $this->containsImages($item->getPathname())) {
                continue;
            }

            $type = $isReal ? 'real' : 'fake';
            $candidates[$type][] = [
                'path' => $item->getPathname(),
                'exact' => $name === $type,
                'depth' => $iterator->getDepth(),
            ];
        }

        $folders = [];
        foreach ($candidates as $type => $list) {
            if ($list === []) {
                continue;
            }
            usort($list, fn ($a, $b) => [$b['exact'], $a['depth']] <=> [$a['exact'], $b['depth']]);
            $folders[$type] = $list[0]['path'];
        }

        return $folders;
    }

    private function containsImages(string $dir): bool
    {
        foreach (new FilesystemIterator($dir) as $file) {
            if ($file->isFile() && $this->isImageFile($file->getFilename())) {
                return true;
            }
        }

        return false;
    }

    private function isImageFile(string $filename): bool
    {
        return in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), self::IMAGE_EXTENSIONS, true);
    }

    /**
     * Hapus dataset, file gambar, dan hasil training lama untuk split ratio ini.
     */
    private function clearSplit(int $split): void
    {
        DB::transaction(function () use ($split) {
            Image::where('split_ratio', $split)->delete();
            TrainingResult::where('split_ratio', $split)->delete();
        });
        Storage::disk('public')->deleteDirectory("images/{$split}");
    }

    /**
     * @return array{train:int, test:int}
     */
    private function importFolder(string $folder, string $type, int $split): array
    {
        $files = [];
        foreach (new FilesystemIterator($folder) as $file) {
            if ($file->isFile() && $this->isImageFile($file->getFilename())) {
                $files[] = $file->getFilename();
            }
        }

        shuffle($files);
        $splitPoint = (int) floor(count($files) * $split / 100);

        return [
            'train' => $this->storeBatch($folder, array_slice($files, 0, $splitPoint), $type, 'train', $split),
            'test' => $this->storeBatch($folder, array_slice($files, $splitPoint), $type, 'test', $split),
        ];
    }

    private function storeBatch(string $folder, array $files, string $type, string $splitType, int $split): int
    {
        $disk = Storage::disk('public');
        $stored = 0;

        foreach (array_chunk($files, 200) as $chunk) {
            $rows = [];
            $now = now();

            foreach ($chunk as $file) {
                $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $file);
                $storagePath = "images/{$split}/{$splitType}/{$type}/{$safeName}";

                $stream = @fopen($folder . DIRECTORY_SEPARATOR . $file, 'rb');
                $saved = $stream !== false && $disk->put($storagePath, $stream);
                if (is_resource($stream)) {
                    fclose($stream);
                }
                if (! $saved) {
                    Log::warning("Gagal menyimpan gambar: {$folder}/{$file}");
                    continue;
                }

                $rows[] = [
                    'filename' => "{$type}_{$safeName}",
                    'path' => $storagePath,
                    'type' => $type,
                    'split' => $splitType,
                    'split_ratio' => $split,
                    'prediction' => null,
                    'confidence' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows !== []) {
                Image::insert($rows);
                $stored += count($rows);
            }
        }

        return $stored;
    }
}
