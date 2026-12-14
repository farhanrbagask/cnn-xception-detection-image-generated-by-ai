@extends('layouts.app')

@section('title', 'Dashboard')
@section('lead', 'Hasil training untuk membedakan gambar asli dan buatan AI')
@section('heading', 'Dashboard Model Xception')
@section('action')
    <a class="btn" href="{{ route('upload.page') }}"><i class="fas fa-plus"></i>Latih model baru</a>
@endsection

@php
    $pct = fn ($v, $d = 2) => number_format($v * 100, $d, ',', '.') . '%';
    $metrics = ['accuracy' => 'Accuracy', 'precision' => 'Precision', 'recall' => 'Recall', 'f1_score' => 'F1-Score', 'auc_roc' => 'AUC-ROC'];
    // Hasil terbaru per rasio. Warna mengikuti rasio: makin gelap makin banyak data latih.
    $ratioColors = [70 => '#a792f0', 80 => '#6d4bd8', 90 => '#34197f'];
    $perRatio = collect($ratioColors)->map(fn ($c, $r) => $trainingResults->firstWhere('split_ratio', $r));
    $available = $perRatio->filter();
    // Porsi salah tebak per kelas: FP dari semua gambar real, FN dari semua gambar AI
    $mistakes = $available->map(function ($row) {
        $c = $row->counts();

        return [
            'real' => round(100 * $c['fp'] / max(1, $c['fp'] + $c['tn']), 2),
            'fake' => round(100 * $c['fn'] / max(1, $c['fn'] + $c['tp']), 2),
        ];
    });
    $errors_text = $mistakes->map(fn ($m, $r) => "Rasio {$r}/" . (100 - $r) . ": gambar real ditebak AI {$m['real']}%, gambar AI ditebak real {$m['fake']}%")->implode('. ');
@endphp

@section('content')
    <div class="grid">
        <section class="card c4">
            <div class="card-head">
                <div>
                    <h2>Skor terbaik</h2>
                    <p>Dari semua training yang tersimpan</p>
                </div>
            </div>
            <ul class="best">
                @foreach ([['Accuracy', $bestAccuracy, $bestAccuracyRatio], ['F1-Score', $bestF1Score, $bestF1ScoreRatio], ['AUC-ROC', $bestAucRoc, $bestAucRocRatio]] as [$label, $value, $ratio])
                    <li>
                        <div>
                            <div>{{ $label }}</div>
                            <div class="small muted">{{ $ratio ? "Rasio {$ratio}/" . (100 - $ratio) : 'Belum ada training' }}</div>
                        </div>
                        <strong class="num">{{ $value === null ? '–' : $pct($value) }}</strong>
                    </li>
                @endforeach
            </ul>
            <dl class="stats" style="margin-top: 10px">
                <div class="stat"><dt>Training</dt><dd class="num">{{ number_format($totalModels, 0, ',', '.') }}</dd></div>
                <div class="stat"><dt>Gambar</dt><dd class="num">{{ number_format($totalImages, 0, ',', '.') }}</dd></div>
                <div class="stat"><dt>Terakhir</dt><dd class="num">{{ $latestTraining ? $latestTraining->split_ratio . '/' . (100 - $latestTraining->split_ratio) : '–' }}</dd></div>
            </dl>
        </section>

        <section class="card c8">
            <div class="card-head">
                <div>
                    <h2>Perbandingan antar rasio data</h2>
                    <p>Hasil training terbaru untuk setiap pembagian data latih dan uji</p>
                </div>
            </div>
            @if ($available->isEmpty())
                <div class="empty">
                    @include('partials.planes', ['n' => 7, 'h' => 60, 'gap' => 11, 'colors' => ['#c5b9f2']])
                    <h3>Belum ada hasil untuk dibandingkan</h3>
                    <p>Unggah dataset gambar real dan fake. Grafik muncul setelah training pertama selesai.</p>
                    <a class="btn" href="{{ route('upload.page') }}">Unggah dataset</a>
                </div>
            @else
                <div class="chart"><canvas id="ratio-chart" role="img" aria-label="Grafik batang metrik per rasio. Angka lengkap ada di tabel riwayat training."></canvas></div>
            @endif
        </section>

        <section class="card c7">
            <div class="card-head">
                <div>
                    <h2>Kesalahan model per rasio</h2>
                    <p>Persentase gambar uji yang salah ditebak, makin pendek makin baik</p>
                </div>
            </div>
            @if ($available->isEmpty())
                <p class="muted">Grafik muncul setelah training pertama selesai.</p>
            @else
                <div class="chart short"><canvas id="error-chart" role="img" aria-label="{{ $errors_text }}"></canvas></div>
            @endif
        </section>

        <section class="card c5">
            <div class="card-head">
                <div>
                    <h2>Target per rasio</h2>
                    <p>F1-Score minimal 0,90 dan AUC-ROC minimal 0,95</p>
                </div>
            </div>
            <div class="bars">
                @foreach ($perRatio->reverse() as $ratio => $row)
                    <div>
                        <div class="bar-top">
                            <b>Rasio {{ $ratio }}/{{ 100 - $ratio }}</b>
                            @if (! $row)
                                <span class="tag">Belum dilatih</span>
                            @elseif ($row->f1_score >= 0.90 && $row->auc_roc >= 0.95)
                                <span class="tag good"><i class="fas fa-check"></i>Tercapai</span>
                            @else
                                <span class="tag bad"><i class="fas fa-times"></i>Belum tercapai</span>
                            @endif
                        </div>
                        <div class="track">
                            @if ($row)
                                <div class="fill" style="width: {{ $row->f1_score * 100 }}%; background: {{ $ratioColors[$ratio] }}"></div>
                            @endif
                            <div class="target" style="left: 90%" title="Target F1-Score 0,90"></div>
                        </div>
                        <p class="hint num">{{ $row ? 'F1-Score ' . $pct($row->f1_score) . ', AUC-ROC ' . $pct($row->auc_roc) : 'Belum ada skor' }}</p>
                    </div>
                @endforeach
            </div>
            <p class="small muted" style="margin-top: 20px">
                Batang menunjukkan F1-Score, garis hitam menandai targetnya.
            </p>
        </section>

        @if ($trainingResults->isNotEmpty())
            <section class="card c12">
                <div class="card-head">
                    <div>
                        <h2>Riwayat training</h2>
                        <p>{{ $trainingResults->count() }} hasil, terbaru di atas</p>
                    </div>
                    <a class="btn light" href="{{ route('results') }}">Lihat detail terbaru</a>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Rasio latih/uji</th>
                                @foreach ($metrics as $label)
                                    <th>{{ $label }}</th>
                                @endforeach
                                <th>Waktu</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($trainingResults as $row)
                                <tr>
                                    <td><span class="tag xc num">{{ $row->split_ratio }}/{{ 100 - $row->split_ratio }}</span></td>
                                    @foreach ($metrics as $key => $label)
                                        <td class="num">{{ $pct($row->$key) }}</td>
                                    @endforeach
                                    <td class="num muted">{{ $row->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
@endsection

@if ($available->isNotEmpty())
    @push('scripts')
        @php
            $datasets = $available->map(fn ($row, $ratio) => [
                'label' => "Rasio {$ratio}/" . (100 - $ratio),
                'data' => array_map(fn ($key) => round($row->$key * 100, 2), array_keys($metrics)),
                'backgroundColor' => $ratioColors[$ratio],
            ])->values();
            $labels = array_values($metrics);
            $ratioLabels = $mistakes->keys()->map(fn ($r) => "Rasio {$r}/" . (100 - $r));
        @endphp
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
        <script>
            Chart.defaults.font.family = "'Plus Jakarta Sans', 'Segoe UI', sans-serif";
            Chart.defaults.color = '#566072';
            // Tunggu font siap supaya lebar label dihitung dengan benar
            document.fonts.load('12px "Plus Jakarta Sans"').catch(() => {}).then(() => {
            new Chart(document.getElementById('ratio-chart'), {
                type: 'bar',
                data: { labels: @json($labels), datasets: @json($datasets) },
                options: {
                    maintainAspectRatio: false,
                    locale: 'id-ID',
                    interaction: { mode: 'index', intersect: false },
                    datasets: { bar: { maxBarThickness: 26, categoryPercentage: .62, barPercentage: .9, borderRadius: 4 } },
                    scales: {
                        y: { beginAtZero: true, max: 100, border: { display: false }, grid: { color: '#e9edf4' }, ticks: { stepSize: 25, callback: v => v + '%' } },
                        x: { grid: { display: false }, border: { color: '#cfd7e3' } }
                    },
                    plugins: {
                        legend: { position: 'bottom', labels: { usePointStyle: true, pointStyle: 'rectRounded', padding: 18 } },
                        tooltip: { padding: 12, cornerRadius: 10, callbacks: { label: c => ` ${c.dataset.label}: ${c.formattedValue}%` } }
                    }
                }
            });
            new Chart(document.getElementById('error-chart'), {
                type: 'bar',
                data: {
                    labels: @json($ratioLabels),
                    datasets: [
                        { label: 'Gambar real ditebak AI', data: @json($mistakes->pluck('real')), backgroundColor: '#2383e2' },
                        { label: 'Gambar AI ditebak real', data: @json($mistakes->pluck('fake')), backgroundColor: '#eb6834' }
                    ]
                },
                options: {
                    indexAxis: 'y',
                    maintainAspectRatio: false,
                    locale: 'id-ID',
                    interaction: { mode: 'index', axis: 'y', intersect: false },
                    datasets: { bar: { maxBarThickness: 18, categoryPercentage: .62, barPercentage: .88, borderRadius: 4 } },
                    scales: {
                        x: { beginAtZero: true, border: { display: false }, grid: { color: '#e9edf4' }, ticks: { maxTicksLimit: 6, callback: v => v + '%' } },
                        y: { grid: { display: false }, border: { color: '#cfd7e3' } }
                    },
                    plugins: {
                        legend: { position: 'bottom', labels: { usePointStyle: true, pointStyle: 'rectRounded', padding: 18 } },
                        tooltip: { padding: 12, cornerRadius: 10, callbacks: { label: c => ` ${c.dataset.label}: ${c.formattedValue}%` } }
                    }
                }
            });
            });
        </script>
    @endpush
@endif
