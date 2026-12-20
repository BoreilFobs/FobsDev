<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money received for a project. Each one gets a receipt number. */
class Payment extends Model
{
    public const METHODS = ['mobile_money' => 'Mobile Money', 'especes' => 'Espèces', 'virement' => 'Virement', 'carte' => 'Carte', 'autre' => 'Autre'];

    protected $fillable = ['project_id', 'number', 'amount', 'paid_on', 'method', 'note'];

    protected $casts = ['amount' => 'decimal:2', 'paid_on' => 'date'];

    protected static function booted(): void
    {
        // R-2026-001, R-2026-002…: numbered per year of payment, never reused
        static::creating(function (Payment $payment) {
            $year = $payment->paid_on->year;
            $last = static::where('number', 'like', "R-{$year}-%")->orderByDesc('number')->value('number');
            $payment->number = sprintf('R-%d-%03d', $year, $last ? (int) substr($last, 7) + 1 : 1);
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public static function rules(): array
    {
        return [
            'amount' => 'required|numeric|min:0.01|max:9999999999',
            'paid_on' => 'required|date|before_or_equal:today',
            'method' => ['required', Rule::in(array_keys(self::METHODS))],
            'note' => 'nullable|string|max:255',
        ];
    }

    public function getMethodLabelAttribute(): string
    {
        return self::METHODS[$this->method] ?? $this->method;
    }
}
