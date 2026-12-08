<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * PSB (Penerimaan Santri Baru) period information.
 */
class PsbPeriod extends Model
{
    use LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'year',
        'is_active',
        'is_open',
        'show_banner',
        'banner_image',
        'schedule',
        'requirements',
        'fees',
        'flow',
        'brochure_path',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_open' => 'boolean',
            'show_banner' => 'boolean',
            'schedule' => 'array',
            'fees' => 'array',
        ];
    }

    /**
     * Configure activity logging for PSB changes.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['year', 'is_active', 'is_open', 'show_banner', 'banner_image', 'schedule', 'requirements', 'fees', 'flow', 'brochure_path'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('psb');
    }

    /**
     * Scope the currently active PSB period.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
