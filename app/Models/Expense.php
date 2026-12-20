<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    public const CATEGORIES = [
        'publicite' => 'Publicité',
        'hebergement' => 'Hébergement et domaines',
        'logiciels' => 'Logiciels et abonnements',
        'materiel' => 'Matériel',
        'internet' => 'Internet et téléphone',
        'transport' => 'Transport',
        'sous_traitance' => 'Sous-traitance',
        'autre' => 'Autre',
    ];

    protected $fillable = ['label', 'category', 'amount', 'spent_on', 'project_id', 'recurring_expense_id', 'note'];

    protected $casts = ['amount' => 'decimal:2', 'spent_on' => 'date'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function recurring(): BelongsTo
    {
        return $this->belongsTo(RecurringExpense::class, 'recurring_expense_id');
    }

    public static function rules(): array
    {
        return [
            'label' => 'required|string|max:255',
            'category' => ['required', Rule::in(array_keys(self::CATEGORIES))],
            'amount' => 'required|numeric|min:0.01|max:9999999999',
            'spent_on' => 'required|date',
            'project_id' => 'nullable|exists:projects,id',
            'note' => 'nullable|string|max:255',
        ];
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }
}
