<?php

namespace App\Imports;

use App\Models\Course;
use App\Models\Session;
use App\Models\CourseRegistration;
use App\Services\GradingService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class ResultImport implements ToCollection, WithChunkReading, WithHeadingRow
{
    protected $course;
    protected $session;
    protected $gradingService;
    protected float $maxCa;
    protected float $maxExam;
    protected bool $canEditExamScores;

    public function __construct(
        Course $course,
        Session $session,
        GradingService $gradingService,
        ?float $maxCa = null,
        ?float $maxExam = null,
        bool $canEditExamScores = true
    ) {
        $this->course = $course;
        $this->session = $session;
        $this->gradingService = $gradingService;
        $this->maxCa = $maxCa ?? ($course->isResearchOrProject() ? 100.0 : (float) \App\Models\SystemSetting::get('result_max_ca_score', 30));
        $this->maxExam = $maxExam ?? ($course->isResearchOrProject() ? 100.0 : (float) \App\Models\SystemSetting::get('result_max_exam_score', 70));
        $this->canEditExamScores = $canEditExamScores;
    }

    /**
     * @param Collection $rows
     */
    public function collection(Collection $rows)
    {
        $maxCa = $this->maxCa;
        $maxExam = $this->maxExam;

        foreach ($rows as $index => $row) {
            if (!isset($row['matric_number']))
                continue;

            $rowNum = $index + 2;
            $matric = trim($row['matric_number']);
            $ca = isset($row['ca']) && $row['ca'] !== '' ? floatval($row['ca']) : 0;
            $exam = isset($row['exam']) && $row['exam'] !== '' ? floatval($row['exam']) : 0;

            if ($ca < 0 || $ca > $maxCa) {
                throw new \Exception("Row {$rowNum}: The CA score for student with matric number '{$matric}' must be between 0 and {$maxCa} (currently {$row['ca']}).");
            }

            if ($this->canEditExamScores && ($exam < 0 || $exam > $maxExam)) {
                throw new \Exception("Row {$rowNum}: The Exam score for student with matric number '{$matric}' must be between 0 and {$maxExam} (currently {$row['exam']}).");
            }

            // Find Student Registration
            // We join students to check matriculation_number
            $registration = CourseRegistration::where('course_id', $this->course->id)
                ->where('session_id', $this->session->id)
                ->whereHas('student', function ($q) use ($matric) {
                    $q->where('matriculation_number', $matric);
                })
                ->with(['course.programme', 'student.program'])
                ->first();

            if ($registration) {
                $effectiveExam = $this->canEditExamScores ? $exam : floatval($registration->exam_score ?? 0);

                if ($ca + $effectiveExam > 100) {
                    throw new \Exception("Row {$rowNum}: The total score (CA + Exam) for student with matric number '{$matric}' must not exceed 100 (currently " . ($ca + $effectiveExam) . ").");
                }

                if (! $this->canEditExamScores && $registration->is_absent) {
                    continue;
                }

                $total = $ca + $effectiveExam;
                $grading = $this->gradingService->calculate($total, $registration);

                $registration->update([
                    'ca_score' => $ca,
                    'exam_score' => $effectiveExam,
                    'score' => $total,
                    'grade' => $grading['grade'],
                    'grade_point' => $grading['point'],
                    'is_absent' => false,
                ]);
            }
        }
    }

    public function chunkSize(): int
    {
        return 500;
    }
}
