{{-- Satu rumus. Parameter: $title, $formula (TeX), $text, $example (TeX atau null) --}}
<article class="formula">
    <h3>{{ $title }}</h3>
    <div class="tex" data-tex="{{ $formula }}">{{ $formula }}</div>
    <p>{{ $text }}</p>
    @if ($example)
        <div class="example"><span>Contoh</span><span data-tex="{{ $example }}">{{ $example }}</span></div>
    @endif
</article>
