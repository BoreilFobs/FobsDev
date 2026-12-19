@props(['icon', 'value', 'label', 'tone' => 'amber', 'href' => null, 'badge' => null])
<{{ $href ? 'a' : 'div' }} @if($href) href="{{ $href }}" @endif class="stat tone-{{ $tone }}">
    <span class="stat-icon"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>
    <span>
        <span class="stat-value d-block">{{ $value }}</span>
        <span class="stat-label">{{ $label }}</span>
    </span>
    @if($badge)<span class="badge bg-accent">{{ $badge }}</span>@endif
</{{ $href ? 'a' : 'div' }}>
