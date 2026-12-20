<?php

use App\Models\Setting;

if (! function_exists('money')) {
    /** 150 000 FCFA, 1 250,50 €: the currency chosen in Comptabilité. Spaces never break inside an amount. */
    function money($amount): string
    {
        $currency = once(fn () => Setting::get('currency', 'FCFA'));
        $amount = (float) $amount;

        return number_format($amount, fmod($amount, 1) ? 2 : 0, ',', "\u{202F}")."\u{00A0}".$currency;
    }
}

if (! function_exists('day_label')) {
    /** Aujourd’hui, Demain, Lundi, En retard (18/12)… for due dates in lists. */
    function day_label(Carbon\CarbonInterface $day): string
    {
        return match (true) {
            $day->isToday() => 'Aujourd’hui',
            $day->isTomorrow() => 'Demain',
            $day->isYesterday() => 'En retard, hier',
            $day->lt(today()) => 'En retard, '.$day->format('d/m'),
            $day->lte(today()->addDays(6)) => ucfirst($day->locale('fr')->isoFormat('dddd D')),
            default => $day->format('d/m/Y'),
        };
    }
}

if (! function_exists('whatsapp_url')) {
    /** wa.me link from a phone typed any way; a 9-digit Cameroonian mobile gets +237. */
    function whatsapp_url(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (strlen($digits) === 9 && $digits[0] === '6') {
            $digits = '237'.$digits;
        }

        return strlen($digits) >= 8 ? "https://wa.me/{$digits}" : null;
    }
}

if (! function_exists('monthly_totals')) {
    /**
     * One figure per month for $months months from $from (oldest first): the sum of $sum, or the number of rows,
     * by the month of $dateColumn. Grouped in PHP, so it works the same on MySQL and SQLite.
     */
    function monthly_totals(Illuminate\Database\Eloquent\Builder $query, string $dateColumn, Carbon\CarbonInterface $from, int $months, ?string $sum = null): array
    {
        $from = $from->copy()->startOfMonth();
        $totals = array_fill(0, $months, 0.0);
        $query->whereBetween($dateColumn, [$from, $from->copy()->addMonths($months)->subSecond()])
            ->get(array_filter([$dateColumn, $sum]))
            ->each(function ($row) use (&$totals, $from, $dateColumn, $sum) {
                $day = Carbon\Carbon::parse($row->getRawOriginal($dateColumn));
                $totals[($day->year - $from->year) * 12 + $day->month - $from->month] += $sum ? (float) $row->{$sum} : 1;
            });

        return $totals;
    }
}
