@extends('layouts.app')

@section('title', 'Uji Gambar')
@section('lead', 'Asli atau buatan AI?')
@section('heading', 'Uji Gambar dengan Xception')

@php
    $result = $resultData ?? null;
    $isReal = $result && $result['prediction'] === 'real';
    $selected = (int) ($result['selected_split'] ?? old('split_ratio', $availableModels[0]['split'] ?? 0));
    $rgb = ['#e0454f', '#2fa36b', '#2383e2'];
    $pctText = fn ($v) => number_format($v, 2, ',', '.') . '%';
@endphp

@section('content')
    {{-- Filter untuk memisahkan kanal merah, hijau, dan biru dari gambar yang diuji --}}
    <svg width="0" height="0" style="position: absolute" aria-hidden="true">
        <filter id="ch-r" color-interpolation-filters="sRGB"><feColorMatrix values="1 0 0 0 0  0 0 0 0 0  0 0 0 0 0  0 0 0 1 0" /></filter>
        <filter id="ch-g" color-interpolation-filters="sRGB"><feColorMatrix values="0 0 0 0 0  0 1 0 0 0  0 0 0 0 0  0 0 0 1 0" /></filter>
        <filter id="ch-b" color-interpolation-filters="sRGB"><feColorMatrix values="0 0 0 0 0  0 0 0 0 0  0 0 1 0 0  0 0 0 1 0" /></filter>
    </svg>

    <div class="grid">
        <section class="card c5" style="align-self: start">
            @if (empty($availableModels))
                <div class="empty">
                    @include('partials.planes', ['n' => 6, 'h' => 60, 'gap' => 12, 'colors' => ['#c5b9f2']])
                    <h2>Belum ada model</h2>
                    <p>Latih model Xception dulu dengan mengunggah dataset. Setelah itu gambar bisa diuji di sini.</p>
                    <a class="btn" href="{{ route('upload.page') }}">Unggah dataset</a>
                </div>
            @else
                <form id="predict-form" action="{{ route('predict.image.single') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="field">
                        <label class="label" for="image">Gambar</label>
                        <div class="drop" id="drop">
                            <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/bmp,image/webp" required aria-describedby="image-info image-error">
                            <div>
                                <img id="preview" alt="" hidden>
                                <i class="fas fa-image" id="drop-icon"></i>
                                <strong id="image-name">Pilih atau seret gambar ke sini</strong>
                                <span id="image-info">JPG, PNG, BMP, atau WebP, maksimal 10 MB</span>
                            </div>
                        </div>
                        <p class="field-error" id="image-error" role="alert" hidden></p>
                    </div>

                    <fieldset class="field">
                        <legend class="label">Model</legend>
                        <div class="choices">
                            @foreach ($availableModels as $model)
                                <label class="choice">
                                    <input type="radio" name="split_ratio" value="{{ $model['split'] }}" @checked($model['split'] === $selected)>
                                    <div>
                                        <b>Xception {{ $model['split'] }}/{{ 100 - $model['split'] }}</b>
                                        <span class="small muted">{{ $model['split'] }}% data latih, {{ $model['size'] }}</span>
                                    </div>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    <button type="submit" class="btn block" id="submit" style="margin-top: 24px" disabled>Analisis gambar</button>
                </form>
                <p class="small muted" style="margin-top: 16px">
                    Hasil bersifat eksperimental. Model hanya mengenal jenis gambar yang ada di dataset latihnya,
                    jadi gambar dari Midjourney, DALL-E, atau Stable Diffusion bisa salah dinilai.
                </p>
            @endif
        </section>

        <section class="card c7" id="panel">
            <div id="panel-content">
                @if ($result)
                    <div class="verdict {{ $isReal ? 'real' : 'fake' }}" role="status">
                        <img src="{{ $result['preview_url'] }}" alt="{{ $result['original_filename'] }}">
                        <div>
                            <div class="big">{{ $isReal ? 'Kemungkinan gambar asli' : 'Kemungkinan buatan AI' }}</div>
                            <p>Keyakinan model {{ $pctText($result['confidence']) }}</p>
                            @if ($result['confidence'] < 60)
                                <p class="small">Nilainya dekat 50%, jadi model sebenarnya masih ragu.</p>
                            @endif
                        </div>
                    </div>

                    <div class="bars">
                        <div>
                            <div class="bar-top"><span>Real</span><b class="num">{{ $pctText($result['confidence_real']) }}</b></div>
                            <div class="track"><div class="fill real" style="width: {{ $result['confidence_real'] }}%"></div></div>
                        </div>
                        <div>
                            <div class="bar-top"><span>Buatan AI</span><b class="num">{{ $pctText($result['confidence_fake']) }}</b></div>
                            <div class="track"><div class="fill fake" style="width: {{ $result['confidence_fake'] }}%"></div></div>
                        </div>
                    </div>

                    <h2 class="section-title">Yang dilalui gambar Anda</h2>
                @else
                    <div class="card-head">
                        <div>
                            <h2>Yang akan dilalui gambar Anda</h2>
                            <p>Setelah dianalisis, hasilnya muncul di sini.</p>
                        </div>
                    </div>
                @endif

                <ol class="flow {{ $result ? '' : 'big' }}">
                    <li>
                        <div class="pic">
                            @if ($result)
                                <img src="{{ $result['preview_url'] }}" alt="">
                            @else
                                @include('partials.planes', ['n' => 1, 'h' => 70, 'colors' => ['#9aa5b6']])
                            @endif
                        </div>
                        <h3>Ubah ukuran</h3>
                        <p>
                            @if ($result)
                                {{ $result['original_size']['width'] }} × {{ $result['original_size']['height'] }} menjadi 299 × 299
                            @else
                                Semua gambar menjadi 299 × 299 piksel
                            @endif
                        </p>
                    </li>
                    <li>
                        <div class="pic">
                            @if ($result)
                                <div class="channels">
                                    @for ($i = 0; $i < 3; $i++)
                                        <img src="{{ $result['preview_url'] }}" alt="">
                                    @endfor
                                </div>
                            @else
                                @include('partials.planes', ['n' => 3, 'h' => 70, 'gap' => 16, 'colors' => $rgb])
                            @endif
                        </div>
                        <h3>Kanal RGB</h3>
                        <p>Merah, hijau, biru, dengan nilai -1 sampai 1</p>
                    </li>
                    <li>
                        <div class="pic">@include('partials.planes', ['n' => 10, 'h' => 48, 'gap' => 7])</div>
                        <h3>Ekstraksi fitur</h3>
                        <p>Xception menghasilkan 2.048 fitur</p>
                    </li>
                    <li>
                        <div class="pic">
                            <div class="out"><span class="tag real">Real</span><span class="tag fake">Buatan AI</span></div>
                        </div>
                        <h3>Klasifikasi</h3>
                        <p>
                            @if ($result)
                                Peluang buatan AI {{ number_format($result['confidence_fake'] / 100, 4, ',') }}, batasnya 0,5
                            @else
                                Peluang di atas 0,5 berarti buatan AI
                            @endif
                        </p>
                    </li>
                </ol>

                @if ($result)
                    <dl class="facts">
                        <div class="stat"><dt>Model</dt><dd class="num">Xception {{ $result['split_ratio'] }}/{{ 100 - $result['split_ratio'] }}</dd></div>
                        <div class="stat"><dt>Metode resize</dt><dd>Bilinear</dd></div>
                        <div class="stat"><dt>File</dt><dd class="fname" title="{{ $result['original_filename'] }}">{{ $result['original_filename'] }}</dd></div>
                    </dl>
                    <div class="actions">
                        <a class="btn light" href="{{ route('predict.image.page') }}">Uji gambar lain</a>
                        <a class="btn light" href="{{ route('results') }}">Lihat skor model</a>
                    </div>
                @endif
            </div>

            <div class="wait" id="wait" role="status" hidden>
                @include('partials.planes', ['n' => 9, 'h' => 84, 'gap' => 14])
                <h2>Xception sedang memeriksa gambar</h2>
                <p class="muted">Biasanya beberapa detik. Lebih lama kalau model baru dimuat ke memori.</p>
            </div>
        </section>
    </div>
@endsection

@if (! empty($availableModels))
    @push('scripts')
        <script>
            const input = document.getElementById('image');
            const drop = document.getElementById('drop');
            const preview = document.getElementById('preview');
            const icon = document.getElementById('drop-icon');
            const nameEl = document.getElementById('image-name');
            const infoEl = document.getElementById('image-info');
            const error = document.getElementById('image-error');
            const submit = document.getElementById('submit');
            const types = ['image/jpeg', 'image/png', 'image/bmp', 'image/webp'];
            const emptyName = nameEl.textContent, emptyInfo = infoEl.textContent;

            input.addEventListener('change', () => {
                const file = input.files[0];
                let message = '';
                if (file && !types.includes(file.type)) message = 'Format tidak didukung. Gunakan JPG, PNG, BMP, atau WebP.';
                else if (file && file.size > 10 * 1048576) message = 'Ukuran gambar melebihi 10 MB.';
                if (message) input.value = '';
                const ok = !!file && !message;
                if (preview.src) URL.revokeObjectURL(preview.src);
                if (ok) preview.src = URL.createObjectURL(file);
                else preview.removeAttribute('src');
                preview.hidden = !ok;
                icon.hidden = ok;
                nameEl.textContent = ok ? file.name : emptyName;
                infoEl.textContent = ok ? 'Klik untuk mengganti' : emptyInfo;
                error.textContent = message;
                error.hidden = !message;
                submit.disabled = !ok;
            });
            ['dragenter', 'dragover'].forEach(e => drop.addEventListener(e, () => drop.classList.add('over')));
            ['dragleave', 'drop'].forEach(e => drop.addEventListener(e, () => drop.classList.remove('over')));

            document.getElementById('predict-form').addEventListener('submit', () => {
                submit.disabled = true;
                submit.textContent = 'Menganalisis...';
                document.getElementById('panel-content').hidden = true;
                document.getElementById('wait').hidden = false;
                document.getElementById('panel').scrollIntoView({ block: 'nearest' });
            });
            // Aktifkan lagi tombol saat pengguna menekan tombol kembali di browser
            window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
        </script>
    @endpush
@endif
