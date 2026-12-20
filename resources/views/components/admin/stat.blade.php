{{-- A headline number: label, value, an optional line under it ($sub) and an optional trend ($spark: one value per
     period, oldest first; the last one, the current period, gets the dot). --}}
@props(['icon' => null, 'value', 'label', 'href' => null, 'sub' => null, 'spark' => null])
<{{ $href ? 'a' : 'div' }} @if($href) href="{{ $href }}" @endif class="stat">
    <span class="stat-label">@if($icon)<i class="bi bi-{{ $icon }}" aria-hidden="true"></i>@endif{{ $label }}</span>
    <span class="stat-value">{{ $value }}</span>
    @if($sub)<span class="stat-sub">{{ $sub }}</span>@endif
    @if($spark && count($spark) > 1)
        @php
            $lo = min(0, min($spark)); $hi = max($spark); $span = ($hi - $lo) ?: 1; $last = count($spark) - 1;
            $points = collect(array_values($spark))->map(fn ($v, $i) => [round(2 + $i * 116 / $last, 1), round(29 - ($v - $lo) / $span * 25, 1)]);
        @endphp
        <svg class="stat-spark" width="120" height="32" viewBox="0 0 120 32" aria-hidden="true">
            <polyline points="{{ $points->map(fn ($p) => implode(',', $p))->implode(' ') }}" />
            <circle cx="{{ $points->last()[0] }}" cy="{{ $points->last()[1] }}" r="3" />
        </svg>
    @endif
</{{ $href ? 'a' : 'div' }}>
