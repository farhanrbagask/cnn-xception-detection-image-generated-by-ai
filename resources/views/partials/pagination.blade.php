@if ($paginator->hasPages())
    <nav class="pages" aria-label="Halaman">
        @if ($paginator->onFirstPage())
            <span class="off" aria-hidden="true"><i class="fas fa-angle-left"></i></span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Halaman sebelumnya"><i class="fas fa-angle-left"></i></a>
        @endif
        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="off">{{ $element }}</span>
            @else
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span aria-current="page">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Halaman berikutnya"><i class="fas fa-angle-right"></i></a>
        @else
            <span class="off" aria-hidden="true"><i class="fas fa-angle-right"></i></span>
        @endif
    </nav>
@endif
