@extends('layouts.app')

@section('title', 'Upload Dataset')
@section('lead', 'Siapkan data latih untuk CNN Xception')
@section('heading', 'Upload Dataset')

@php
    // Batas efektif: yang terkecil antara php.ini dan validasi controller (1 GB)
    $limitMb = (int) floor(min(Illuminate\Http\UploadedFile::getMaxFilesize(), 1024 ** 3) / 1024 ** 2);
    $headEpochs = (int) config('services.python.training.TRAIN_HEAD_EPOCHS');
    $fineEpochs = (int) config('services.python.training.TRAIN_FINE_TUNE_EPOCHS');
    $fineLayers = (int) config('services.python.training.TRAIN_FINE_TUNE_LAYERS');
@endphp

@section('content')
    <div class="grid">
        <section class="card c7">
            <form id="upload-form" action="{{ route('upload.process') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="field">
                    <label class="label" for="zip">File dataset</label>
                    <div class="drop" id="drop">
                        <input type="file" id="zip" name="zip" accept=".zip" required aria-describedby="zip-info zip-error">
                        <div>
                            <i class="fas fa-file-archive"></i>
                            <strong id="zip-name">Pilih atau seret file ZIP ke sini</strong>
                            <span id="zip-info">Maksimal {{ $limitMb }} MB</span>
                        </div>
                    </div>
                    <p class="field-error" id="zip-error" role="alert" hidden></p>
                </div>

                <fieldset class="field">
                    <legend class="label">Pembagian data latih dan uji</legend>
                    <div class="choices">
                        @foreach ([90, 80, 70] as $ratio)
                            <label class="choice">
                                <input type="radio" name="split" value="{{ $ratio }}" @checked(old('split', '80') == $ratio)>
                                <div>
                                    <b class="num">{{ $ratio }}/{{ 100 - $ratio }}</b>
                                    <span class="small muted">{{ $ratio }}% latih, {{ 100 - $ratio }}% uji</span>
                                    <div class="ratio"><span style="width: {{ $ratio }}%"></span><span style="width: {{ 100 - $ratio }}%"></span></div>
                                </div>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="note warn flush">
                    <i class="fas fa-exclamation-triangle"></i>
                    <span>Dataset dan hasil training lama dengan rasio yang sama akan diganti.</span>
                </div>

                <button type="submit" class="btn block" id="submit" style="margin-top: 18px">Unggah dan mulai training</button>
            </form>
        </section>

        <div class="c5" style="display: grid; gap: var(--gap); align-content: start">
            <section class="card">
                <h2 style="margin-bottom: 14px">Isi file ZIP</h2>
                <div class="tree">
                    dataset.zip<br>
                    ├─ <span class="r">real/</span> foto asli<br>
                    └─ <span class="f">fake/</span> gambar buatan AI
                </div>
                <p class="small muted" style="margin-top: 12px">Format JPG, PNG, WebP, atau BMP. Kedua folder boleh berada di dalam folder lain.</p>
            </section>

            <section class="card">
                <h2 style="margin-bottom: 18px">Yang terjadi setelah diunggah</h2>
                <ol class="steps">
                    <li><span class="n">1</span><div><h3>Data dibagi</h3><p>Gambar diacak lalu dipisah menjadi data latih dan uji.</p></div></li>
                    <li><span class="n">2</span><div><h3>Disesuaikan untuk Xception</h3><p>Ukuran diubah ke 299 × 299, nilai piksel ke rentang -1 sampai 1.</p></div></li>
                    <li><span class="n">3</span><div><h3>Classifier dilatih</h3><p>Xception dibekukan, maksimal {{ $headEpochs }} epoch.</p></div></li>
                    @if ($fineEpochs > 0 && $fineLayers > 0)
                        <li><span class="n">4</span><div><h3>Fine-tuning</h3><p>{{ $fineLayers }} layer terakhir Xception ikut dilatih, maksimal {{ $fineEpochs }} epoch.</p></div></li>
                    @endif
                    <li><span class="n"><i class="fas fa-check"></i></span><div><h3>Diuji</h3><p>Skor dari data uji tampil di halaman Hasil Training.</p></div></li>
                </ol>
            </section>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        const input = document.getElementById('zip');
        const drop = document.getElementById('drop');
        const error = document.getElementById('zip-error');
        const nameEl = document.getElementById('zip-name');
        const infoEl = document.getElementById('zip-info');
        const submit = document.getElementById('submit');
        const limitMb = {{ $limitMb }};
        const emptyName = nameEl.textContent, emptyInfo = infoEl.textContent;

        input.addEventListener('change', () => {
            const file = input.files[0];
            const size = file ? (file.size / 1048576).toFixed(1) : 0;
            let message = '';
            if (file && !file.name.toLowerCase().endsWith('.zip')) {
                message = 'File harus berformat ZIP.';
            } else if (file && file.size > limitMb * 1048576) {
                message = `Ukuran file ${size} MB, melebihi batas ${limitMb} MB. Perbesar upload_max_filesize dan post_max_size di php.ini.`;
            }
            if (message) input.value = '';
            const ok = file && !message;
            error.textContent = message;
            error.hidden = !message;
            nameEl.textContent = ok ? file.name : emptyName;
            infoEl.textContent = ok ? `${size} MB, klik untuk mengganti` : emptyInfo;
        });
        ['dragenter', 'dragover'].forEach(e => drop.addEventListener(e, () => drop.classList.add('over')));
        ['dragleave', 'drop'].forEach(e => drop.addEventListener(e, () => drop.classList.remove('over')));

        document.getElementById('upload-form').addEventListener('submit', () => {
            submit.disabled = true;
            submit.textContent = 'Mengunggah, jangan tutup halaman ini...';
        });
        // Aktifkan lagi tombol saat pengguna menekan tombol kembali di browser
        window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
    </script>
@endpush
