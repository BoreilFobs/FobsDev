@props(['title', 'subtitle' => null, 'back' => null])
<div class="page-head">
    <div>
        @if($back)
            <a href="{{ $back }}" class="btn btn-sm btn-outline-secondary mb-3"><i class="bi bi-arrow-left" aria-hidden="true"></i>Retour</a>
        @endif
        <h2>{{ $title }}</h2>
        @if($subtitle)<p>{{ $subtitle }}</p>@endif
        {{ $meta ?? '' }}
    </div>
    @isset($actions)
        <div class="actions">{{ $actions }}</div>
    @endisset
</div>
