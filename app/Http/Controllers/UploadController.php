<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessDatasetJob;
use App\Jobs\TrainModelJob;
use App\Models\Image;
use App\Models\TrainingResult;
use App\Services\PythonRunner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class UploadController extends Controller
{
    /**
     * Dashboard: statistik training, jumlah model & gambar, serta metrik terbaik.
     */
    public function dashboard()
    {
        $trainingResults = TrainingResult::orderBy('created_at', 'desc')->get();

        $totalModels = TrainingResult::count();
        $totalImages = Image::count();

        $bestAccuracyModel = TrainingResult::orderByDesc('accuracy')->first();
        $bestF1ScoreModel = TrainingResult::orderByDesc('f1_score')->first();
        $bestAucRocModel = TrainingResult::orderByDesc('auc_roc')->first();

        $bestAccuracy = $bestAccuracyModel?->accuracy;
        $bestAccuracyRatio = $bestAccuracyModel?->split_ratio;
        $bestF1Score = $bestF1ScoreModel?->f1_score;
        $bestF1ScoreRatio = $bestF1ScoreModel?->split_ratio;
        $bestAucRoc = $bestAucRocModel?->auc_roc;
        $bestAucRocRatio = $bestAucRocModel?->split_ratio;

        $latestTraining = TrainingResult::latest()->first();

        return view('home', compact(
            'trainingResults',
            'totalModels',
            'totalImages',
            'bestAccuracy',
            'bestAccuracyRatio',
            'bestF1Score',
            'bestF1ScoreRatio',
            'bestAucRoc',
            'bestAucRocRatio',
            'latestTraining'
        ));
    }

    /**
     * Menerima ZIP dataset. Ekstraksi dan training dijalankan di queue
     * (ProcessDatasetJob -> TrainModelJob) agar request tidak timeout.
     */
    public function upload(Request $request)
    {
        $request->validate([
            'zip' => 'required|file|mimes:zip|max:1048576', // maks 1 GB (juga dibatasi upload_max_filesize PHP)
            'split' => 'required|in:90,80,70',
        ]);

        try {
            $split = (int) $request->input('split');
            $zipPath = $request->file('zip')->storeAs('private/uploads', 'dataset_' . $split . '_' . uniqid() . '.zip');

            Bus::chain([
                new ProcessDatasetJob($zipPath, $split),
                new TrainModelJob($split),
            ])->onQueue('training')->dispatch();

            return redirect()->route('results')->with(
                'success',
                'Dataset diterima. Ekstraksi dan training berjalan di background. Muat ulang halaman ini beberapa saat lagi.'
            );
        } catch (Throwable $e) {
            Log::error('Upload error: ' . $e->getMessage());

            return back()->with('error', 'Upload gagal: ' . $e->getMessage());
        }
    }

    /**
     * Hasil training terbaru beserta prediksi per gambar.
     */
    public function results()
    {
        $results = TrainingResult::latest()->first();

        $matrix90 = TrainingResult::where('split_ratio', 90)->latest()->first();
        $matrix80 = TrainingResult::where('split_ratio', 80)->latest()->first();
        $matrix70 = TrainingResult::where('split_ratio', 70)->latest()->first();

        $images = Image::whereNotNull('prediction')
            ->when($results, fn ($q) => $q->where('split_ratio', $results->split_ratio))
            ->paginate(50);

        $successCriteria = [
            'f1_score' => [
                'target' => 0.90,
                'achieved' => $results ? $results->f1_score >= 0.90 : false,
                'value' => $results ? $results->f1_score : 0,
            ],
            'auc_roc' => [
                'target' => 0.95,
                'achieved' => $results ? $results->auc_roc >= 0.95 : false,
                'value' => $results ? $results->auc_roc : 0,
            ],
        ];

        return view('results', compact('results', 'images', 'matrix90', 'matrix80', 'matrix70', 'successCriteria'));
    }

    /**
     * Penjelasan CNN Xception beserta rumusnya. Contoh hitungan memakai training terbaru.
     */
    public function xception()
    {
        return view('xception', ['latest' => TrainingResult::latest()->first()]);
    }

    /**
     * Halaman uji satu gambar.
     */
    public function predictPage(PythonRunner $python)
    {
        $availableModels = $python->availableModels();

        return view('predict_image', compact('availableModels'));
    }

    /**
     * Prediksi satu gambar. Memakai predict_server.py jika sedang berjalan
     * (instan), jika tidak memakai predict.py (lambat, model dimuat ulang).
     */
    public function predictSingle(Request $request, PythonRunner $python)
    {
        set_time_limit((int) config('services.python.predict_timeout') + 60);

        $request->validate([
            'image' => 'required|image|mimes:jpg,jpeg,png,bmp,webp|max:10240',
            'split_ratio' => 'required|in:70,80,90',
        ]);

        $split = (int) $request->input('split_ratio');
        $imageFile = $request->file('image');
        $extension = strtolower($imageFile->getClientOriginalExtension() ?: $imageFile->extension());
        $tempPath = $imageFile->storeAs('private/predict_temp', 'predict_' . uniqid() . '.' . $extension);

        try {
            $resultData = $python->predict(Storage::path($tempPath), $split);

            // Simpan preview ke public storage untuk ditampilkan
            /** @var \Illuminate\Filesystem\FilesystemAdapter $publicDisk */
            $publicDisk = Storage::disk('public');
            $previewPath = 'predict_previews/' . basename($tempPath);
            $publicDisk->put($previewPath, Storage::get($tempPath));

            $resultData['preview_url'] = $publicDisk->url($previewPath);
            $resultData['original_filename'] = $imageFile->getClientOriginalName();
            $resultData['selected_split'] = $split;

            $availableModels = $python->availableModels();

            return view('predict_image', compact('availableModels', 'resultData'));
        } catch (Throwable $e) {
            Log::error('Predict error: ' . $e->getMessage());

            return back()->with('error', 'Prediksi gagal: ' . $e->getMessage());
        } finally {
            Storage::delete($tempPath);
        }
    }
}
