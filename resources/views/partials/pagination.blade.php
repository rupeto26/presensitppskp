@if ($pages->hasPages() || (($showSingle ?? false) && !$pages->isEmpty()))
    <nav class="pagination" aria-label="{{ $label }}">
        @if ($pages->previousPageUrl())<a href="{{ $pages->previousPageUrl() }}">Sebelumnya</a>@else <span>Sebelumnya</span> @endif
        @php
            $first = max(1, min($pages->currentPage() - 2, $pages->lastPage() - 4));
            $last = min($pages->lastPage(), $first + 4);
        @endphp
        @for ($number = $first; $number <= $last; $number++)
            @if ($number === $pages->currentPage())
                <span aria-current="page" aria-label="Halaman {{ $number }}">{{ $number }}</span>
            @else
                <a href="{{ $pages->url($number) }}" aria-label="Halaman {{ $number }}">{{ $number }}</a>
            @endif
        @endfor
        @if ($pages->nextPageUrl())<a href="{{ $pages->nextPageUrl() }}">Berikutnya</a>@else <span>Berikutnya</span> @endif
    </nav>
@endif
