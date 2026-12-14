@extends('layouts.app')

@section('title', 'Hasil Training')
@section('lead', $results ? 'Training terbaru, ' . $results->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') : 'Skor model dan prediksi setiap gambar uji')
@section('heading', $results ? "Hasil Training Rasio {$results->split_ratio}/" . (100 - $results->split_ratio) : 'Hasil Training')
@section('action')
    @if ($results)
        <a class="btn" href="{{ route('predict.image.page') }}">Uji gambar sendiri</a>
    @endif
@endsection

@section('content')
    @if (! $results)
        <section class="card empty">
            @include('partials.planes', ['n' => 8, 'h' => 70, 'gap' => 12, 'colors' => ['#c5b9f2']])
            <h2>Belum ada hasil training</h2>
            <p>Hasil muncul di sini setelah training selesai. Kalau dataset sudah diunggah, pastikan queue worker berjalan lalu muat ulang halaman ini.</p>
            <a class="btn" href="{{ route('upload.page') }}">Unggah dataset</a>
        </section>
    @else
        @php
            $pct = fn ($v, $d = 2) => number_format($v * 100, $d, ',', '.') . '%';

            ['tn' => $tn, 'fp' => $fp, 'fn' => $fn, 'tp' => $tp] = $results->counts();

            $metrics = [
                ['Accuracy', $results->accuracy, 'Bagian tebakan yang benar', null],
                ['Precision', $results->precision, 'Dari yang ditebak AI, yang memang AI', null],
                ['Recall', $results->recall, 'Dari semua gambar AI, yang berhasil dikenali', null],
                ['F1-Score', $results->f1_score, 'Keseimbangan precision dan recall', $successCriteria['f1_score']['target']],
                ['AUC-ROC', $results->auc_roc, 'Kemampuan membedakan kedua kelas', $successCriteria['auc_roc']['target']],
            ];

            // [jumlah, total kelas sebenarnya, judul, keterangan]
            $cells = [
                'Real' => [[$tn, $tn + $fp, 'True Negative', 'Real ditebak real'], [$fp, $tn + $fp, 'False Positive', 'Real ditebak AI']],
                'AI' => [[$fn, $fn + $tp, 'False Negative', 'AI ditebak real'], [$tp, $fn + $tp, 'True Positive', 'AI ditebak AI']],
            ];
        @endphp
        <div class="grid">
            <section class="card c7">
                <div class="card-head">
                    <div>
                        <h2>Skor model</h2>
                        <p>Dihitung dari {{ number_format($tn + $fp + $fn + $tp, 0, ',', '.') }} gambar uji. Garis hitam menandai target.</p>
                    </div>
                    <a class="btn light" href="{{ route('xception') }}#evaluasi">Lihat rumus</a>
                </div>
                <div class="bars">
                    @foreach ($metrics as [$label, $value, $hint, $target])
                        <div>
                            <div class="bar-top">
                                <span>{{ $label }}
                                    @if ($target && $value >= $target)
                                        <span class="tag good"><i class="fas fa-check"></i>Target {{ number_format($target, 2, ',') }} tercapai</span>
                                    @elseif ($target)
                                        <span class="tag bad"><i class="fas fa-times"></i>Di bawah target {{ number_format($target, 2, ',') }}</span>
                                    @endif
                                </span>
                                <b class="num">{{ $pct($value) }}</b>
                            </div>
                            <div class="track">
                                <div class="fill" style="width: {{ $value * 100 }}%"></div>
                                @if ($target)
                                    <div class="target" style="left: {{ $target * 100 }}%"></div>
                                @endif
                            </div>
                            <p class="hint">{{ $hint }}</p>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="card c5">
                <div class="card-head">
                    <div>
                        <h2>Confusion Matrix</h2>
                        <p>Baris: label sebenarnya. Kolom: tebakan model.</p>
                    </div>
                </div>
                <div class="matrix">
                    <div></div>
                    <div class="ax">Ditebak real</div>
                    <div class="ax">Ditebak AI</div>
                    @foreach ($cells as $actual => $row)
                        <div class="ax">{{ $actual }}</div>
                        @foreach ($row as [$count, $total, $title, $desc])
                            @php
                                // Makin besar porsinya, makin pekat ungunya
                                $share = $total ? $count / $total : 0;
                                $alpha = round(0.08 + $share * 0.92, 2);
                            @endphp
                            <div class="cell" style="background: rgba(77, 47, 176, {{ $alpha }}); color: {{ $share > 0.5 ? '#fff' : 'var(--ink)' }}">
                                <b class="num">{{ number_format($count, 0, ',', '.') }}</b>
                                <span>{{ $title }}, {{ $pct($share, 1) }}</span>
                                <span>{{ $desc }}</span>
                            </div>
                        @endforeach
                    @endforeach
                </div>
                <p class="small muted" style="margin-top: 16px">
                    Persentase dihitung per baris. Pada model yang baik, warna pekat ada di diagonal kiri atas ke kanan bawah.
                </p>
            </section>

            <section class="card c12">
                <div class="card-head">
                    <div>
                        <h2>Prediksi gambar uji</h2>
                        <p>{{ number_format($images->total(), 0, ',', '.') }} gambar. Klik gambar untuk memperbesar.</p>
                    </div>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Gambar</th>
                                <th>Nama file</th>
                                <th>Sebenarnya</th>
                                <th>Tebakan</th>
                                <th>Keyakinan</th>
                                <th>Hasil</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($images as $image)
                                <tr>
                                    <td>
                                        @if (file_exists(public_path('storage/' . $image->path)))
                                            <button type="button" class="thumb" data-src="{{ asset('storage/' . $image->path) }}" data-name="{{ $image->filename }}" aria-label="Perbesar {{ $image->filename }}">
                                                <img src="{{ asset('storage/' . $image->path) }}" alt="" loading="lazy">
                                            </button>
                                        @else
                                            <span class="thumb none" title="File gambar tidak ditemukan"><i class="fas fa-image"></i></span>
                                        @endif
                                    </td>
                                    <td><div class="fname" title="{{ $image->filename }}">{{ $image->filename }}</div></td>
                                    <td><span class="tag {{ $image->type }}">{{ $image->type === 'real' ? 'Real' : 'Buatan AI' }}</span></td>
                                    <td><span class="tag {{ $image->prediction }}">{{ $image->prediction === 'real' ? 'Real' : 'Buatan AI' }}</span></td>
                                    <td>
                                        @if ($image->confidence !== null)
                                            <div class="conf">
                                                <div class="track"><div class="fill {{ $image->prediction }}" style="width: {{ $image->confidence * 100 }}%"></div></div>
                                                <span class="num">{{ $pct($image->confidence, 1) }}</span>
                                            </div>
                                        @else
                                            –
                                        @endif
                                    </td>
                                    <td>
                                        @if ($image->type === $image->prediction)
                                            <span class="tag good"><i class="fas fa-check"></i>Benar</span>
                                        @else
                                            <span class="tag bad"><i class="fas fa-times"></i>Salah</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="muted">Tidak ada prediksi gambar yang tersimpan untuk training ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $images->onEachSide(1)->links('partials.pagination') }}
            </section>
        </div>

        <dialog id="viewer" aria-label="Pratinjau gambar">
            <img src="data:," alt="">
            <div class="row"><span></span><button type="button" class="btn light">Tutup</button></div>
        </dialog>
    @endif
@endsection

@if ($results)
    @push('scripts')
        <script>
            const viewer = document.getElementById('viewer');
            document.querySelectorAll('button.thumb').forEach(b => b.addEventListener('click', () => {
                viewer.querySelector('img').src = b.dataset.src;
                viewer.querySelector('img').alt = b.dataset.name;
                viewer.querySelector('span').textContent = b.dataset.name;
                viewer.showModal();
            }));
            viewer.addEventListener('click', e => { if (e.target === viewer || e.target.closest('button')) viewer.close(); });
        </script>
    @endpush
@endif
