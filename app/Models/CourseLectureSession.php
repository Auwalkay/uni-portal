<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseLectureSession extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = [
        'lecture_date' => 'date:Y-m-d',
        'department_ids' => 'array',
        'department_names' => 'array',
        'is_virtual' => 'boolean',
        'attendance_synced_at' => 'datetime',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class, 'session_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(StudentCourseAttendance::class, 'course_lecture_session_id');
    }

    public function virtualAttendances(): HasMany
    {
        return $this->hasMany(VirtualClassAttendance::class, 'course_lecture_session_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * Determine if this virtual lecture session is currently live (including 15-min grace buffer).
     */
    public function isLiveNow(): bool
    {
        if (! $this->lecture_date) {
            return false;
        }

        $dateStr = $this->lecture_date instanceof \Carbon\CarbonInterface
            ? $this->lecture_date->format('Y-m-d')
            : substr((string) $this->lecture_date, 0, 10);

        if (! $this->start_time || ! $this->end_time) {
            return $dateStr === now()->format('Y-m-d');
        }

        $start = \Carbon\Carbon::parse("{$dateStr} {$this->start_time}")->subMinutes(15);
        $end = \Carbon\Carbon::parse("{$dateStr} {$this->end_time}")->addMinutes(15);

        return now()->between($start, $end);
    }

    /**
     * Determine if this lecture session was scheduled for a given department.
     */
    public function appliesToDepartment(?string $departmentId): bool
    {
        if (empty($this->department_ids)) {
            return true; // All departments
        }

        if (empty($departmentId)) {
            return false;
        }

        return in_array($departmentId, $this->department_ids, true);
    }
}
