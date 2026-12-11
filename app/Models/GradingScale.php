<?php

namespace App\Models;

use App\Services\AcademicCacheService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class GradingScale extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = [
        'rules' => 'array',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saved(function () {
            \Illuminate\Support\Facades\Cache::forget('grading_scales_active');
            AcademicCacheService::clearAll();
        });

        static::deleted(function () {
            \Illuminate\Support\Facades\Cache::forget('grading_scales_active');
            AcademicCacheService::clearAll();
        });
    }

    /**
     * Evaluate a numeric score against this scale's rules.
     *
     * @return array{grade: string, point: float}
     */
    public function evaluate(float|int $score): array
    {
        $rounded = (float) round($score);
        $rules = collect($this->rules ?? [])->sortByDesc('min')->values();

        foreach ($rules as $rule) {
            $min = (float) ($rule['min'] ?? 0);
            $max = (float) ($rule['max'] ?? 100);
            if ($rounded >= $min && $rounded <= $max) {
                return [
                    'grade' => (string) ($rule['grade'] ?? 'F'),
                    'point' => (float) ($rule['point'] ?? 0.0),
                ];
            }
        }

        // Fallback if score is above max or below min
        $highest = $rules->first();
        if ($highest && $rounded >= (float) ($highest['min'] ?? 70)) {
            return [
                'grade' => (string) ($highest['grade'] ?? 'A'),
                'point' => (float) ($highest['point'] ?? 5.0),
            ];
        }

        $lowest = $rules->last();

        return [
            'grade' => (string) ($lowest['grade'] ?? 'F'),
            'point' => (float) ($lowest['point'] ?? 0.0),
        ];
    }
}
