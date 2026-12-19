@props(['items'])
@if($items->hasPages())
    <div class="pager">
        <p class="small text-muted">{{ $items->firstItem() }}–{{ $items->lastItem() }} sur {{ $items->total() }}</p>
        {{ $items->onEachSide(1)->links() }}
    </div>
@endif
