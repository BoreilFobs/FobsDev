@props(['icon' => null, 'value', 'label', 'href' => null])
<{{ $href ? 'a' : 'div' }} @if($href) href="{{ $href }}" @endif class="stat">
    <span class="stat-label">@if($icon)<i class="bi bi-{{ $icon }}" aria-hidden="true"></i>@endif{{ $label }}</span>
    <span class="stat-value">{{ $value }}</span>
</{{ $href ? 'a' : 'div' }}>
