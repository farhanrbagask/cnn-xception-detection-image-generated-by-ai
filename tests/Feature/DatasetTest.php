<?php

namespace Tests\Feature;

use App\Jobs\ProcessDatasetJob;
use App\Jobs\TrainModelJob;
use App\Models\Image;
use App\Models\TrainingResult;
use App\Services\DatasetImporter;
use App\Services\PythonRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class DatasetTest extends TestCase
{
    use RefreshDatabase;

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir() . '/dataset_test_' . uniqid();
        File::ensureDirectoryExists($this->tmp);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    /** @param array<string, string> $entries */
    private function makeZip(array $entries): string
    {
        $path = $this->tmp . '/' . uniqid() . '.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    }

    public function test_upload_queues_dataset_processing_then_training(): void
    {
        Storage::fake('local');
        Bus::fake();

        $zip = $this->makeZip(['real/a.jpg' => 'x', 'fake/b.jpg' => 'y']);

        $this->post('/upload', [
            'zip' => new UploadedFile($zip, 'dataset.zip', 'application/zip', null, true),
            'split' => '80',
        ])->assertRedirect(route('results'));

        Bus::assertChained([ProcessDatasetJob::class, TrainModelJob::class]);
    }

    public function test_finds_nested_real_fake_folders_and_skips_ambiguous_parent(): void
    {
        foreach (['real_vs_fake/train/REAL', 'real_vs_fake/train/FAKE'] as $dir) {
            File::ensureDirectoryExists("{$this->tmp}/{$dir}");
            File::put("{$this->tmp}/{$dir}/img.png", 'x');
        }
        // file gambar di folder induk ambigu tidak boleh membuatnya terpilih
        File::put("{$this->tmp}/real_vs_fake/stray.jpg", 'x');

        $folders = app(DatasetImporter::class)->findRealFakeFolders($this->tmp);

        $this->assertSame('REAL', basename($folders['real']));
        $this->assertSame('FAKE', basename($folders['fake']));
    }

    public function test_import_splits_images_and_replaces_previous_dataset(): void
    {
        Storage::fake('public');
        Image::create(['filename' => 'old', 'path' => 'old', 'type' => 'real', 'split' => 'train', 'split_ratio' => 80]);
        TrainingResult::create(['split_ratio' => 80]);

        $entries = [];
        for ($i = 0; $i < 10; $i++) {
            $entries["data/real/r{$i}.jpg"] = 'r';
            $entries["data/fake/f {$i}.png"] = 'f';
        }
        $entries['data/fake/readme.txt'] = 'ignored';

        $summary = app(DatasetImporter::class)->import($this->makeZip($entries), 80);

        $this->assertSame(['train' => 8, 'test' => 2], $summary['real']);
        $this->assertSame(['train' => 8, 'test' => 2], $summary['fake']);
        $this->assertSame(20, Image::where('split_ratio', 80)->count());
        $this->assertSame(0, Image::where('filename', 'old')->count());
        $this->assertSame(0, TrainingResult::count());
        $this->assertTrue(Image::where('filename', 'like', 'fake_f_%')->exists());
        Storage::disk('public')->assertExists(Image::first()->path);
    }

    public function test_rejects_zip_with_path_traversal(): void
    {
        $zip = $this->makeZip(['real/a.jpg' => 'x', '../evil.php' => '<?php']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('path tidak aman');

        app(DatasetImporter::class)->import($zip, 80);
    }

    public function test_training_job_stores_metrics_and_predictions(): void
    {
        Image::insert([
            ['filename' => 'real_a.jpg', 'path' => 'p1', 'type' => 'real', 'split' => 'test', 'split_ratio' => 70],
            ['filename' => 'fake_b.jpg', 'path' => 'p2', 'type' => 'fake', 'split' => 'test', 'split_ratio' => 70],
            ['filename' => 'real_a.jpg', 'path' => 'p3', 'type' => 'real', 'split' => 'test', 'split_ratio' => 80],
        ]);

        $runner = $this->createMock(PythonRunner::class);
        $runner->method('run')->willReturn([
            'accuracy' => 0.5, 'precision' => 0.4, 'recall' => 0.3, 'f1_score' => 0.35, 'auc_roc' => 0.6,
            'confusion_matrix' => [[1, 0], [1, 0]],
            'predictions' => [
                ['filename' => 'real_a.jpg', 'prediction' => 'real', 'confidence' => 0.91],
                ['filename' => 'fake_b.jpg', 'prediction' => 'real', 'confidence' => 0.55],
            ],
        ]);

        (new TrainModelJob(70))->handle($runner);

        $result = TrainingResult::sole();
        $this->assertSame([[1, 0], [1, 0]], $result->confusion_matrix);
        $this->assertSame(70, (int) $result->split_ratio);

        $this->assertSame('real', Image::where('path', 'p1')->value('prediction'));
        $this->assertEqualsWithDelta(0.91, Image::where('path', 'p1')->value('confidence'), 1e-6);
        $this->assertSame('real', Image::where('path', 'p2')->value('prediction'));
        // split ratio lain tidak boleh ikut berubah
        $this->assertNull(Image::where('path', 'p3')->value('prediction'));

        $this->get('/results')->assertOk()->assertSee('Confusion Matrix');
    }
}
