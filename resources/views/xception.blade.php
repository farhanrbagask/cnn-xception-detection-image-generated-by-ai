@extends('layouts.app')

@section('title', 'Tentang Xception')
@section('lead', 'Arsitektur, cara kerja, dan rumus')
@section('heading', 'Mengenal CNN Xception')

@php
    $rgb = ['#e0454f', '#2fa36b', '#2383e2'];
    $train = config('services.python.training');
    $fineTune = (int) $train['TRAIN_FINE_TUNE_LAYERS'];
    $fineEpochs = (int) $train['TRAIN_FINE_TUNE_EPOCHS'];
    // Angka desimal untuk KaTeX: koma dalam kurung kurawal agar tidak diberi spasi
    $tex = fn ($v, $d = 4) => str_replace(',', '{,}', number_format($v, $d, ',', '.'));

    // Bentuk keluaran dibaca dari model Keras (python/train.py, build_model)
    $blocks = [
        ['Entry flow', 'Konvolusi 3 × 3 biasa, dua lapis', '147 × 147 × 64'],
        ['Entry flow', 'Blok separable 1', '74 × 74 × 128'],
        ['Entry flow', 'Blok separable 2', '37 × 37 × 256'],
        ['Entry flow', 'Blok separable 3', '19 × 19 × 728'],
        ['Middle flow', 'Blok separable, diulang 8 kali', '19 × 19 × 728'],
        ['Exit flow', 'Blok separable dengan shortcut', '10 × 10 × 1024'],
        ['Exit flow', 'Dua lapis separable terakhir', '10 × 10 × 2048'],
        ['Classifier', 'Global average pooling', '2048'],
        ['Classifier', 'Dropout 0,3, lalu dense 128 dengan ReLU', '128'],
        ['Classifier', 'Dropout 0,3, lalu dense 1 dengan sigmoid', '1'],
    ];

    // [judul, rumus, penjelasan, contoh (TeX) atau null]
    $groups = [
        'Menyiapkan gambar' => [
            ['Interpolasi bilinear', '\begin{aligned} f(x,y) = {} & (1-x)(1-y)\,Q_{11} + x(1-y)\,Q_{21} \\\\ & + (1-x)y\,Q_{12} + xy\,Q_{22} \end{aligned}',
                'Mengubah ukuran gambar menjadi 299 × 299. Piksel baru dihitung dari empat piksel terdekat Q, dengan x dan y sebagai jaraknya (0 sampai 1).',
                'Q = 50,\,70,\,30,\,90,\quad x = y = 0{,}5 \;\Rightarrow\; f = 60'],
            ['Normalisasi piksel', "x' = \\frac{x}{127{,}5} - 1",
                'Mengubah nilai piksel 0 sampai 255 menjadi -1 sampai 1, sama seperti saat Xception dilatih di ImageNet.',
                "x = 0 \\Rightarrow -1, \\qquad x = 255 \\Rightarrow 1"],
        ],
        'Mengekstrak fitur' => [
            ['Konvolusi depthwise', '\hat{G}_{k,l,m} = \sum_{i,j} \hat{K}_{i,j,m} \cdot F_{k+i-1,\; l+j-1,\; m}',
                'Setiap kanal m dari masukan F disaring oleh kernel K miliknya sendiri. Antar kanal belum dicampur.', null],
            ['Konvolusi pointwise', 'G_{k,l,n} = \sum_{m} P_{m,n} \cdot \hat{G}_{k,l,m}',
                'Kernel P berukuran 1 × 1 menggabungkan semua kanal menjadi fitur baru n.', null],
            ['Penghematan bobot', '\frac{D^2 M + M N}{D^2 M N} = \frac{1}{N} + \frac{1}{D^2}',
                'Perbandingan bobot separable dengan konvolusi biasa. D adalah ukuran kernel, M kanal masuk, dan N kanal keluar.',
                '\frac{1}{728} + \frac{1}{3^2} = 0{,}1125 \;\;(\text{sekitar } 11\%)'],
            ['Batch normalization', '\hat{x} = \frac{x - \mu}{\sqrt{\sigma^2 + \epsilon}}, \qquad y = \gamma \hat{x} + \beta',
                'Menstabilkan nilai setelah setiap konvolusi. Rata-rata μ dan varians σ² memakai nilai bawaan dari ImageNet.', null],
            ['Aktivasi ReLU', '\mathrm{ReLU}(x) = \max(0, x)',
                'Nilai negatif menjadi nol, sehingga model bisa mempelajari pola yang tidak linear.',
                '\mathrm{ReLU}(-2) = 0, \qquad \mathrm{ReLU}(3) = 3'],
            ['Koneksi residual', 'y = \mathcal{F}(x) + x',
                'Masukan blok ditambahkan lagi ke keluarannya supaya informasi tidak hilang di jaringan yang dalam. Kalau ukurannya berubah, x dilewatkan dulu ke konvolusi 1 × 1.', null],
        ],
        'Mengambil keputusan' => [
            ['Global average pooling', 'z_c = \frac{1}{H \cdot W} \sum_{i=1}^{H} \sum_{j=1}^{W} x_{i,j,c}',
                'Setiap peta fitur 10 × 10 dirata-rata menjadi satu angka, sehingga tersisa 2.048 angka.', null],
            ['Dense', 'h = \mathrm{ReLU}(W z + b)',
                'Menggabungkan 2.048 fitur menjadi 128 nilai. W adalah bobot dan b adalah bias yang dilatih dengan dataset Anda.',
                '2048 \times 128 + 128 = 262.272 \text{ parameter}'],
            ['Sigmoid', 'p = \sigma(s) = \frac{1}{1 + e^{-s}}',
                'Mengubah skor akhir s menjadi peluang p bahwa gambar dibuat oleh AI, antara 0 dan 1.',
                's = 0{,}6 \;\Rightarrow\; p = ' . $tex(1 / (1 + exp(-0.6)))],
            ['Batas keputusan', '\hat{y} = \begin{cases} \text{Buatan AI} & p > 0{,}5 \\\\ \text{Real} & p \le 0{,}5 \end{cases}',
                'Keyakinan yang ditampilkan adalah p untuk Buatan AI, atau 1 - p untuk Real.', null],
        ],
        'Melatih model' => [
            ['Binary cross-entropy', 'L = -\frac{1}{N} \sum_{i=1}^{N} w_{y_i} \big[\, y_i \ln p_i + (1 - y_i) \ln (1 - p_i) \,\big]',
                'Besar kesalahan model, dengan y = 1 untuk Buatan AI dan 0 untuk Real. Training berusaha membuat nilai ini sekecil mungkin.',
                'y = 1,\; p = 0{,}9,\; w = 1 \;\Rightarrow\; L = ' . $tex(-log(0.9))],
            ['Bobot kelas', 'w_c = \frac{N}{2 \, N_c}',
                'Kelas yang gambarnya lebih sedikit diberi bobot lebih besar supaya model tidak berat sebelah. Kalau jumlahnya sama, bobotnya 1.', null],
            ['Optimizer Adam', '\theta_t = \theta_{t-1} - \eta \, \frac{\hat{m}_t}{\sqrt{\hat{v}_t} + \epsilon}',
                'Memperbarui bobot θ dari rata-rata gradien m dan rata-rata kuadratnya v. Laju belajar η bernilai 0,001 di tahap pertama dan 0,00001 saat fine-tuning.', null],
        ],
    ];

    $div = fn ($a, $b) => $b ? $a / $b : 0;
    $c = $latest?->counts();
    $evaluation = [
        ['Accuracy', '\frac{TP + TN}{TP + TN + FP + FN}', 'Bagian tebakan yang benar dari semua gambar uji.',
            $c ? sprintf('\frac{%d + %d}{%d} = %s', $c['tp'], $c['tn'], array_sum($c), $tex($div($c['tp'] + $c['tn'], array_sum($c)))) : null],
        ['Precision', '\frac{TP}{TP + FP}', 'Dari gambar yang ditebak buatan AI, berapa yang memang buatan AI.',
            $c ? sprintf('\frac{%d}{%d + %d} = %s', $c['tp'], $c['tp'], $c['fp'], $tex($div($c['tp'], $c['tp'] + $c['fp']))) : null],
        ['Recall', '\frac{TP}{TP + FN}', 'Dari semua gambar buatan AI, berapa yang berhasil dikenali.',
            $c ? sprintf('\frac{%d}{%d + %d} = %s', $c['tp'], $c['tp'], $c['fn'], $tex($div($c['tp'], $c['tp'] + $c['fn']))) : null],
        ['F1-Score', '2 \cdot \frac{\text{Precision} \cdot \text{Recall}}{\text{Precision} + \text{Recall}}', 'Rata-rata harmonik precision dan recall. Targetnya minimal 0,90.',
            $c ? sprintf('\frac{2 \cdot %d}{2 \cdot %d + %d + %d} = %s', $c['tp'], $c['tp'], $c['fp'], $c['fn'], $tex($div(2 * $c['tp'], 2 * $c['tp'] + $c['fp'] + $c['fn']))) : null],
        ['AUC-ROC', '\sum_{i} \frac{(TPR_i + TPR_{i-1})}{2} \, (FPR_i - FPR_{i-1})', 'Luas di bawah kurva ROC, dihitung dari semua batas keputusan. TPR sama dengan recall, dan FPR = FP / (FP + TN). Targetnya minimal 0,95.',
            $latest ? '\text{AUC} = ' . $tex($latest->auc_roc) : null],
    ];
@endphp

@section('action')
    <nav class="nav jump" aria-label="Isi halaman">
        <a href="#arsitektur">Arsitektur</a>
        <a href="#cara-kerja">Cara kerja</a>
        <a href="#rumus">Rumus model</a>
        <a href="#evaluasi">Evaluasi</a>
    </nav>
@endsection

@section('content')
    <div class="grid">
        <section class="card c12" id="arsitektur">
            <div class="card-head">
                <div>
                    <h2>Perjalanan gambar di dalam CNN Xception</h2>
                    <p>Ukuran gambar mengecil di setiap tahap, sedangkan jumlah fitur yang dikenali bertambah.</p>
                </div>
            </div>
            <ol class="arch">
                <li>
                    <div class="pic">@include('partials.planes', ['n' => 3, 'h' => 78, 'gap' => 13, 'colors' => $rgb])</div>
                    <div>
                        <h3>Gambar input</h3>
                        <span class="shape">299 × 299 × 3</span>
                        <p>Kanal merah, hijau, dan biru.</p>
                    </div>
                </li>
                <li class="core">
                    <div class="pic">@include('partials.planes', ['n' => 5, 'h' => 62, 'gap' => 11])</div>
                    <div>
                        <h3>Entry flow</h3>
                        <span class="shape">19 × 19 × 728</span>
                        <p>Mengenali tepi, warna, dan tekstur dasar.</p>
                    </div>
                </li>
                <li class="core">
                    <div class="pic">@include('partials.planes', ['n' => 8, 'h' => 50, 'gap' => 9])</div>
                    <div>
                        <h3>Middle flow, 8 kali</h3>
                        <span class="shape">19 × 19 × 728</span>
                        <p>Blok yang sama diulang untuk memperdalam pola.</p>
                    </div>
                </li>
                <li class="core">
                    <div class="pic">@include('partials.planes', ['n' => 12, 'h' => 36, 'gap' => 7])</div>
                    <div>
                        <h3>Exit flow</h3>
                        <span class="shape">10 × 10 × 2048</span>
                        <p>Menyusun 2.048 fitur tingkat tinggi.</p>
                    </div>
                </li>
                <li>
                    <div class="pic">@include('partials.planes', ['n' => 18, 'h' => 16, 'gap' => 5, 'colors' => ['#566072']])</div>
                    <div>
                        <h3>Pooling dan dense</h3>
                        <span class="shape">2048 → 128 → 1</span>
                        <p>Fitur diringkas menjadi satu nilai peluang.</p>
                    </div>
                </li>
                <li>
                    <div class="pic">
                        <div class="out"><span class="tag real">Real</span><span class="tag fake">Buatan AI</span></div>
                    </div>
                    <div>
                        <h3>Keputusan</h3>
                        <span class="shape">Sigmoid, batas 0,5</span>
                        <p>Di atas 0,5 dinilai sebagai buatan AI.</p>
                    </div>
                </li>
            </ol>
        </section>

        <section class="card c5" id="cara-kerja">
            <h2>Apa itu Xception?</h2>
            <div class="prose">
                <p>Xception adalah singkatan dari <em>Extreme Inception</em>, arsitektur CNN yang diperkenalkan François Chollet pada 2017.</p>
                <p>Idenya: mencari pola di dalam gambar dan menggabungkan informasi antar kanal adalah dua tugas berbeda, jadi keduanya dikerjakan terpisah.</p>
                <p>
                    Sistem ini memakai Xception yang sudah belajar dari ImageNet. Bagian classifier-nya diganti untuk membedakan gambar asli dan buatan AI{{ $fineTune > 0 && $fineEpochs > 0 ? ", lalu {$fineTune} layer terakhirnya dilatih ulang" : '' }}.
                </p>
            </div>
            <dl class="stats">
                <div class="stat"><dt>Lapisan konvolusi</dt><dd class="num">36</dd></div>
                <div class="stat"><dt>Separable</dt><dd class="num">34</dd></div>
                <div class="stat"><dt>Parameter</dt><dd class="num" title="21.123.881 termasuk classifier">21,1 juta</dd></div>
            </dl>
        </section>

        <section class="card c7">
            <div class="card-head">
                <div>
                    <h2>Depthwise separable convolution</h2>
                    <p>Setiap kanal disaring sendiri, baru kemudian digabung</p>
                </div>
            </div>
            <figure class="dsc">
                <svg viewBox="0 0 560 178" role="img" aria-label="Setiap kanal difilter sendiri dengan kernel 3 kali 3, lalu semua kanal digabung dengan kernel 1 kali 1">
                    @foreach ($rgb as $i => $color)
                        @php $y = 10 + $i * 46; @endphp
                        <rect x="24" y="{{ $y }}" width="38" height="38" rx="8" fill="{{ $color }}" />
                        <path d="M68 {{ $y + 19 }} H148 M204 {{ $y + 19 }} H284" stroke="#aab4c5" stroke-width="2" />
                        @for ($k = 0; $k < 9; $k++)
                            <rect x="{{ 157 + ($k % 3) * 13 }}" y="{{ $y + intdiv($k, 3) * 13 }}" width="11" height="11" rx="2.5" fill="{{ $color }}" fill-opacity="{{ [.35, .8, .5, .9, .6, .3, .55, .4, .85][$k] }}" />
                        @endfor
                        <rect x="290" y="{{ $y }}" width="38" height="38" rx="8" fill="{{ $color }}" fill-opacity=".55" />
                        <path d="M334 {{ $y + 19 }} L418 75" stroke="#aab4c5" stroke-width="2" />
                    @endforeach
                    <circle cx="424" cy="75" r="9" fill="#11151c" />
                    <path d="M433 75 H476" stroke="#aab4c5" stroke-width="2" />
                    <rect x="482" y="50" width="50" height="50" rx="11" fill="#6d4bd8" />
                    <text x="43" y="170" text-anchor="middle">Kanal</text>
                    <text x="176" y="170" text-anchor="middle">Depthwise 3 × 3</text>
                    <text x="424" y="170" text-anchor="middle">Pointwise 1 × 1</text>
                </svg>
            </figure>
            {{-- 728 kanal masuk & keluar, kernel 3x3: biasa 9*728*728; separable 9*728 + 728*728 --}}
            <div class="bars" style="margin-top: 18px">
                <div>
                    <div class="bar-top"><span>Konvolusi biasa</span><b class="num">4.769.856 bobot</b></div>
                    <div class="track"><div class="fill plain" style="width: 100%"></div></div>
                </div>
                <div>
                    <div class="bar-top"><span>Konvolusi Xception</span><b class="num">536.536 bobot</b></div>
                    <div class="track"><div class="fill" style="width: 11.2%"></div></div>
                    <p class="hint">Sekitar 9 kali lebih sedikit untuk satu lapisan 3 × 3 dengan 728 kanal.</p>
                </div>
            </div>
        </section>

        <section class="card c12">
            <div class="card-head">
                <div>
                    <h2>Ukuran data di setiap blok</h2>
                    <p>Tinggi × lebar × jumlah fitur, dimulai dari gambar 299 × 299 × 3</p>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Bagian</th><th>Isi</th><th>Keluaran</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($blocks as [$part, $content, $shape])
                            <tr>
                                <td><span class="tag {{ $part === 'Classifier' ? '' : 'xc' }}">{{ $part }}</span></td>
                                <td>{{ $content }}</td>
                                <td class="num">{{ $shape }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="c12" id="rumus">
            <h2 class="big-title">Rumus model</h2>
            <div class="stack">
                @foreach ($groups as $group => $formulas)
                    <div class="card">
                        <h2 style="margin-bottom: 18px">{{ $group }}</h2>
                        <div class="formulas">
                            @foreach ($formulas as [$title, $formula, $text, $example])
                                @include('partials.formula')
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="c12" id="evaluasi">
            <h2 class="big-title">Rumus evaluasi</h2>
            <div class="card">
                <div class="card-head">
                    <div>
                        <h2>Mengukur hasil model</h2>
                        <p>
                            @if ($latest)
                                Contoh memakai training terbaru, rasio {{ $latest->split_ratio }}/{{ 100 - $latest->split_ratio }}.
                            @else
                                Contoh hitungan dari model Anda muncul setelah training pertama selesai.
                            @endif
                        </p>
                    </div>
                </div>
                <dl class="terms">
                    <div><dt>TP</dt><dd>Gambar AI ditebak AI{{ $c ? ": {$c['tp']}" : '' }}</dd></div>
                    <div><dt>TN</dt><dd>Gambar real ditebak real{{ $c ? ": {$c['tn']}" : '' }}</dd></div>
                    <div><dt>FP</dt><dd>Gambar real ditebak AI{{ $c ? ": {$c['fp']}" : '' }}</dd></div>
                    <div><dt>FN</dt><dd>Gambar AI ditebak real{{ $c ? ": {$c['fn']}" : '' }}</dd></div>
                </dl>
                <div class="formulas">
                    @foreach ($evaluation as [$title, $formula, $text, $example])
                        @include('partials.formula')
                    @endforeach
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.css">
    <script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.js"></script>
    <script>
        if (window.katex) {
            document.querySelectorAll('[data-tex]').forEach(el => {
                katex.render(el.dataset.tex, el, { displayMode: el.classList.contains('tex'), throwOnError: false });
            });
        }
    </script>
@endpush
