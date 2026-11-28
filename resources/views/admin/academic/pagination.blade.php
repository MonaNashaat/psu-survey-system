@if($records->hasPages())
    <nav class="academic-pagination" aria-label="صفحات النتائج">
        <span>صفحة {{ $records->currentPage() }} من {{ $records->lastPage() }}</span>

        <div class="academic-actions">
            @if($records->previousPageUrl())
                <a href="{{ $records->previousPageUrl() }}" rel="prev" class="btn btn-secondary">السابق</a>
            @endif
            @if($records->nextPageUrl())
                <a href="{{ $records->nextPageUrl() }}" rel="next" class="btn btn-secondary">التالي</a>
            @endif
        </div>
    </nav>
@endif
