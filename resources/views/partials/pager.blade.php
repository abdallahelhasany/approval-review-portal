@if($paginator->hasPages())
    <div class="pager">
        @if($paginator->onFirstPage())<span>Previous</span>@else<a href="{{ $paginator->previousPageUrl() }}">Previous</a>@endif
        <span class="cur">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
        @if($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}">Next</a>@else<span>Next</span>@endif
    </div>
@endif
