{{-- A chart card: columns or lines drawn by resources/js/charts.js, a legend when there are several series,
     and the same figures in a table under "Voir les chiffres".
     $series: [['name' => 'Encaissé', 'values' => [...], 'color' => 1], ...]; $labels short (axis), $full long (tooltip, table). --}}
@props(['title', 'icon' => 'bar-chart', 'type' => 'bars', 'labels', 'full' => null, 'series', 'unit' => 'money', 'summary' => null])
@php
    $full ??= $labels;
    $currency = App\Models\Setting::get('currency', 'FCFA');
    $data = ['type' => $type, 'labels' => array_values($labels), 'full' => array_values($full), 'unit' => $unit, 'currency' => $currency,
        'series' => collect($series)->map(fn ($s) => ['name' => $s['name'], 'values' => array_map('floatval', array_values($s['values'])), 'color' => $s['color'] ?? 1])->all()];
    $show = fn ($v) => $unit === 'money' ? money($v) : number_format($v, 0, ',', "\u{202F}");
@endphp
<section {{ $attributes->class('card chart') }} data-chart="{{ json_encode($data) }}" data-label="{{ $summary ?? $title }}">
    <div class="card-header">
        <h5><i class="bi bi-{{ $icon }}" aria-hidden="true"></i>{{ $title }}</h5>
        {{ $actions ?? '' }}
    </div>
    <div class="card-body">
        @if(count($series) > 1)
            <ul class="chart-legend">
                @foreach($series as $s)<li><i @class(['chart-key', 's'.($s['color'] ?? 1), 'is-line' => $type === 'lines']) aria-hidden="true"></i>{{ $s['name'] }}</li>@endforeach
            </ul>
        @endif
        <div class="chart-plot"><div class="chart-tip" hidden aria-live="polite"></div></div>
        <details class="chart-table">
            <summary><i class="bi bi-table" aria-hidden="true"></i>Voir les chiffres</summary>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">{{ $unit === 'money' ? 'Mois' : 'Période' }}</th>@foreach($series as $s)<th scope="col" class="text-end">{{ $s['name'] }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach($full as $i => $label)
                            <tr><th scope="row">{{ $label }}</th>@foreach($series as $s)<td class="text-end">{{ $show(array_values($s['values'])[$i]) }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                    @if(isset($foot))<tfoot>{{ $foot }}</tfoot>@endif
                </table>
            </div>
        </details>
    </div>
</section>
