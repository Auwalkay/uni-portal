<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Session extends Model
{
    use HasUuids;

    protected $table = 'academic_sessions';

    protected $guarded = [];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_current' => 'boolean',
        'registration_enabled' => 'boolean',
        'applications_enabled' => 'boolean',
        'admissions_enabled' => 'boolean',
        'type' => 'string',
        'academic_stream' => 'string',
        'calendar_type' => 'string',
        'late_payment_deadline' => 'datetime',
        'school_fee_payment_enabled' => 'boolean',
        'late_fee_amount' => 'double',
        'second_semester_late_payment_deadline' => 'datetime',
        'second_semester_late_fee_type' => 'string',
        'second_semester_late_fee_amount' => 'double',
        'summer_fee_amount' => 'double',
        'summer_max_units' => 'integer',
    ];

    public function semesters()
    {
        return $this->hasMany(Semester::class);
    }

    public function studentSessions()
    {
        return $this->hasMany(StudentSession::class);
    }

    public function feeConfigurations()
    {
        return $this->hasMany(FeeConfiguration::class);
    }

    public static function current()
    {
        return \App\Services\AcademicCacheService::getCurrentSession();
    }

    /**
     * Resolve the active session matching the student's programme stream and calendar mode
     */
    public static function currentForProgram(Programme $program): ?Session
    {
        $stream = $program->academic_stream ?: ($program->isPostgraduate() ? 'PG' : 'UG');
        $calendar = $program->calendar_type ?: 'semester';

        return static::currentForStream($stream, $calendar) ?: static::current();
    }

    /**
     * Resolve active session for a specific academic stream and calendar type
     */
    public static function currentForStream(string $stream = 'UG', string $calendarType = 'semester'): ?Session
    {
        return \App\Services\AcademicCacheService::getCurrentSessionForStream($stream, $calendarType);
    }

    public function scopeStream($query, string $stream)
    {
        return $query->where('academic_stream', strtoupper($stream));
    }

    public function isPostgraduate(): bool
    {
        return strtoupper($this->academic_stream ?? 'UG') === 'PG';
    }

    public function isUndergraduate(): bool
    {
        return ! $this->isPostgraduate();
    }

    /**
     * Resolve the base Summer Semester fee for this session (session override or SystemSetting default).
     */
    public function resolveSummerFeeAmount(): float
    {
        if ($this->summer_fee_amount !== null) {
            return (float) $this->summer_fee_amount;
        }

        return (float) SystemSetting::get('summer_fee_amount', 100000);
    }

    /**
     * Resolve the maximum credit units allowed for Summer Semester (session override or SystemSetting default 20).
     */
    public function resolveSummerMaxUnits(): int
    {
        if ($this->summer_max_units !== null) {
            return (int) $this->summer_max_units;
        }

        return (int) SystemSetting::get('summer_max_units', 20);
    }

    protected static function booted()
    {
        static::creating(function ($model) {
            if (empty($model->academic_stream)) {
                $model->academic_stream = 'UG';
            }
            if (empty($model->calendar_type)) {
                $model->calendar_type = 'semester';
            }
            if (auth()->check()) {
                $model->created_by = auth()->id();
                $model->updated_by = auth()->id();
            }
        });

        static::updating(function ($model) {
            if (auth()->check()) {
                $model->updated_by = auth()->id();
            }
        });

        static::saved(fn() => \App\Services\AcademicCacheService::clearAll());
        static::deleted(fn() => \App\Services\AcademicCacheService::clearAll());
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
