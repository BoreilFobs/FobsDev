<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** A cost that comes back on its own (daily Facebook ads, hosting every month). It writes its expenses as the days pass. */
class RecurringExpense extends Model
{
    public const FREQUENCIES = ['jour' => 'Chaque jour', 'semaine' => 'Chaque semaine', 'mois' => 'Chaque mois', 'an' => 'Chaque année'];

    protected $fillable = ['label', 'category', 'amount', 'frequency', 'next_on', 'ends_on', 'active'];

    protected $casts = ['amount' => 'decimal:2', 'next_on' => 'date', 'ends_on' => 'date', 'active' => 'boolean'];

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * Writes every expense that fell due up to today. Runs when the books or the day are opened,
     * so the server needs no scheduled task.
     */
    public static function catchUp(): void
    {
        DB::transaction(function () {
            $due = static::where('active', true)->whereDate('next_on', '<=', today())->lockForUpdate()->get();
            foreach ($due as $recurring) {
                $day = $recurring->next_on->copy();
                // shortcut: at most 800 entries per run (two years of a daily cost), so a typo in a start date cannot flood the books
                for ($i = 0; $i < 800 && $day->lte(today()) && $recurring->runsOn($day); $i++) {
                    $recurring->expenses()->create([
                        'label' => $recurring->label,
                        'category' => $recurring->category,
                        'amount' => $recurring->amount,
                        'spent_on' => $day,
                    ]);
                    $day = $recurring->after($day);
                }
                $recurring->update(['next_on' => $day, 'active' => $recurring->runsOn($day)]);
            }
        });
    }

    public static function rules(): array
    {
        return [
            'label' => 'required|string|max:255',
            'category' => ['required', Rule::in(array_keys(Expense::CATEGORIES))],
            'amount' => 'required|numeric|min:0.01|max:9999999999',
            'frequency' => ['required', Rule::in(array_keys(self::FREQUENCIES))],
            'starts_on' => 'required|date|after_or_equal:'.today()->subYear()->toDateString(),
            'ends_on' => 'nullable|date|after_or_equal:starts_on',
        ];
    }

    /** Starts a cost and writes the days already passed. */
    public static function start(array $data): self
    {
        $recurring = static::create(['next_on' => $data['starts_on'], 'active' => true] + $data);
        static::catchUp();

        return $recurring->fresh();
    }

    /** Pause or resume. Resuming never back-fills the paused days. */
    public function setActive(bool $active): void
    {
        $this->update($active
            ? ['active' => true, 'next_on' => $this->next_on->max(today()), 'ends_on' => $this->ends_on?->lt(today()) ? null : $this->ends_on]
            : ['active' => false]);
    }

    public function runsOn(Carbon $day): bool
    {
        return ! $this->ends_on || $day->lte($this->ends_on);
    }

    public function after(Carbon $day): Carbon
    {
        return match ($this->frequency) {
            'semaine' => $day->copy()->addWeek(),
            'mois' => $day->copy()->addMonthNoOverflow(),
            'an' => $day->copy()->addYearNoOverflow(),
            default => $day->copy()->addDay(),
        };
    }

    public function getFrequencyLabelAttribute(): string
    {
        return self::FREQUENCIES[$this->frequency] ?? $this->frequency;
    }
}
