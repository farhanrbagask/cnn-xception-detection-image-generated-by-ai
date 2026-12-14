<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | Xception AI Detector</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="{{ asset('css/xception.css') }}?v={{ filemtime(public_path('css/xception.css')) }}" rel="stylesheet">
</head>

<body>
    @php
        $menu = [
            ['home', 'Dashboard', 'home', ''],
            ['upload.page', 'Upload', 'upload.*', 'Dataset'],
            ['results', 'Hasil', 'results', 'Training'],
            ['predict.image.page', 'Uji', 'predict.image.*', 'Gambar'],
            ['xception', 'Xception', 'xception', ''],
        ];
    @endphp
    <div class="shell">
        <header class="topbar">
            <a class="brand" href="{{ route('home') }}">
                {{-- Logo: tiga kanal terpisah digabung menjadi satu (depthwise separable convolution) --}}
                <svg viewBox="0 0 38 34" aria-hidden="true">
                    <path d="M8 5 L28 17 M8 17 H28 M8 29 L28 17" stroke="#11151c" stroke-width="2" fill="none" />
                    <circle cx="6" cy="5" r="5" fill="#e0454f" />
                    <circle cx="6" cy="17" r="5" fill="#2fa36b" />
                    <circle cx="6" cy="29" r="5" fill="#2383e2" />
                    <rect x="22" y="9" width="16" height="16" rx="5" fill="#6d4bd8" />
                </svg>
                Xception AI Detector
            </a>
            <nav class="nav" aria-label="Menu utama">
                @foreach ($menu as [$name, $label, $pattern, $rest])
                    <a href="{{ route($name) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}@if ($rest)<span class="long"> {{ $rest }}</span>@endif</a>
                @endforeach
            </nav>
            <span class="spec">Input 299 × 299</span>
        </header>

        <main>
            <div class="head">
                <div>
                    <p>@yield('lead')</p>
                    <h1>@yield('heading')</h1>
                </div>
                @yield('action')
            </div>

            @if (session('success'))
                <div class="note good" role="status"><i class="fas fa-check-circle"></i><span>{{ session('success') }}</span></div>
            @endif
            @if (session('error'))
                <div class="note bad" role="alert"><i class="fas fa-exclamation-circle"></i><span>{{ session('error') }}</span></div>
            @endif
            @if ($errors->any())
                <div class="note bad" role="alert"><i class="fas fa-exclamation-circle"></i><span>{{ $errors->first() }}</span></div>
            @endif

            @yield('content')
        </main>
    </div>
    @stack('scripts')
</body>

</html>
