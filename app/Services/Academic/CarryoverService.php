<?php

namespace App\Services\Academic;

use App\Models\CourseRegistration;
use App\Models\Student;
use App\Services\GradingService;

class CarryoverService
{
    public function __construct(protected GradingService $gradingService) {}

    /**
     * Compute a student's passed course IDs and outstanding carryover courses in a single query.
     *
     * @return array{
     *     passedCourseIds: array<int, string>,
     *     carryoverCourseIds: array<int, string>,
     *     carryoverCourses: \Illuminate\Support\Collection
     * }
     */
    public function getStudentOutcomeSummary(Student $student): array
    {
        $passMark = $this->gradingService->getPassMark($student);

        $publishedRegs = CourseRegistration::where('student_id', $student->id)
            ->where('is_published', true)
            ->whereHas('course', fn ($q) => $q->where('is_active', true))
            ->with(['course.department', 'course.allocations.staff.user'])
            ->orderByDesc('created_at')
            ->get();

        $passedCourseIds = [];
        $failedByCourse = [];

        foreach ($publishedRegs->groupBy('course_id') as $courseId => $attempts) {
            $hasPassed = $attempts->contains(function ($reg) use ($passMark) {
                if ($reg->is_absent || strtoupper((string) $reg->grade) === 'F' || strtoupper((string) $reg->grade) === 'ABS') {
                    return false;
                }

                if ($reg->score !== null) {
                    return (float) $reg->score >= $passMark;
                }

                return ! empty($reg->grade);
            });

            if ($hasPassed) {
                $passedCourseIds[] = (string) $courseId;
            } else {
                $firstCourse = $attempts->first()?->course;
                if ($firstCourse) {
                    $failedByCourse[(string) $courseId] = $firstCourse;
                }
            }
        }

        $carryoverCourses = collect(array_values($failedByCourse));

        return [
            'passedCourseIds' => $passedCourseIds,
            'carryoverCourseIds' => array_keys($failedByCourse),
            'carryoverCourses' => $carryoverCourses,
        ];
    }
}
