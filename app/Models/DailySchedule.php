<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Daily activity schedule item (general pondok or per-program).
 */
class DailySchedule extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'program_id',
        'time_range',
        'activity',
        'description',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'program_id' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Optional program/jenjang this schedule belongs to.
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * Scope general pondok schedules (not tied to a specific program).
     */
    public function scopeGeneral(Builder $query): Builder
    {
        return $query->whereNull('program_id')->orderBy('sort_order');
    }
}
