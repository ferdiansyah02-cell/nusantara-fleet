@if($paginator instanceof \Illuminate\Pagination\LengthAwarePaginator && $paginator->hasPages())
<div class="pager">
    <span>
        Menampilkan <strong class="strong">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</strong>
        dari <strong class="strong">{{ $paginator->total() }}</strong> data
    </span>
    <nav class="pager__nav" aria-label="Navigasi halaman">
        @if($paginator->onFirstPage())
            <span class="pager__btn is-disabled" aria-disabled="true">&lsaquo; Sebelumnya</span>
        @else
            <a class="pager__btn" href="{{ $paginator->previousPageUrl() }}" rel="prev">&lsaquo; Sebelumnya</a>
        @endif

        @php
            $current = $paginator->currentPage();
            $last = $paginator->lastPage();
            $start = max(1, $current - 2);
            $end = min($last, $current + 2);
        @endphp

        @for($page = $start; $page <= $end; $page++)
            @if($page === $current)
                <span class="pager__btn is-active" aria-current="page">{{ $page }}</span>
            @else
                <a class="pager__btn" href="{{ $paginator->url($page) }}">{{ $page }}</a>
            @endif
        @endfor

        @if($paginator->hasMorePages())
            <a class="pager__btn" href="{{ $paginator->nextPageUrl() }}" rel="next">Berikutnya &rsaquo;</a>
        @else
            <span class="pager__btn is-disabled" aria-disabled="true">Berikutnya &rsaquo;</span>
        @endif
    </nav>
</div>
@endif
