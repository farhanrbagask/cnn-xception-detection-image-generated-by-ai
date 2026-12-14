{{-- Tumpukan feature map. Parameter: $n jumlah bidang, $h tinggi bidang, $gap jarak, $colors daftar warna --}}
@php
    $h = $h ?? 60;
    $gap = $gap ?? 10;
    $colors = $colors ?? ['#6d4bd8'];
    $w = round($h * 0.42);
    $s = round($h * 0.24);
    $vw = $w + ($n - 1) * $gap + 4;
    $vh = $h + $s + 4;
@endphp
<svg viewBox="0 0 {{ $vw }} {{ $vh }}" style="height: {{ $vh }}px" aria-hidden="true">
    @for ($i = 0; $i < $n; $i++)
        @php($x = 2 + $i * $gap)
        <polygon style="--i: {{ $i }}" points="{{ $x }},{{ $s + 2 }} {{ $x + $w }},2 {{ $x + $w }},{{ $h + 2 }} {{ $x }},{{ $h + $s + 2 }}"
            fill="{{ $colors[$i % count($colors)] }}" fill-opacity=".82" stroke="#fff" stroke-width="1.5" stroke-linejoin="round" />
    @endfor
</svg>
