<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class FeeType extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    protected static function booted()
    {
        static::creating(function ($feeType) {
            if (empty($feeType->slug) && !empty($feeType->name)) {
                $feeType->slug = \Illuminate\Support\Str::slug($feeType->name);
            }
        });

        static::saved(fn () => \App\Services\AcademicCacheService::clearAll());
        static::deleted(fn () => \App\Services\AcademicCacheService::clearAll());
    }

    protected $fillable = ['name', 'slug', 'description', 'is_one_time', 'is_per_course'];

    protected $casts = [
        'is_one_time' => 'boolean',
        'is_per_course' => 'boolean',
    ];

    public function configurations()
    {
        return $this->hasMany(FeeConfiguration::class);
    }
}
