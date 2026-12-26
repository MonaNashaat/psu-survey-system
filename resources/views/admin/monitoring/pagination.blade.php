@if ($paginator->hasPages())
    <nav class="monitoring-pagination" aria-label="التنقل بين صفحات الاستبيانات">
        @if ($paginator->onFirstPage())
            <span class="monitoring-page is-disabled" aria-disabled="true">السابق</span>
        @else
            <a class="monitoring-page" href="{{ $paginator->previousPageUrl() }}" rel="prev">السابق</a>
        @endif
        <span class="monitoring-page-count">صفحة {{ $paginator->currentPage() }} من {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())
            <a class="monitoring-page" href="{{ $paginator->nextPageUrl() }}" rel="next">التالي</a>
        @else
            <span class="monitoring-page is-disabled" aria-disabled="true">التالي</span>
        @endif
    </nav>
@endif
