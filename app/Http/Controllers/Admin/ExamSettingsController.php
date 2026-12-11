<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GradingScale;
use App\Models\SystemSetting;
use App\Services\AcademicCacheService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ExamSettingsController extends Controller
{
    public function index()
    {
        return Inertia::render('Admin/Exams/Settings', [
            'settings' => [
                'result_max_ca_score' => (float) SystemSetting::get('result_max_ca_score', 30),
                'result_max_exam_score' => (float) SystemSetting::get('result_max_exam_score', 70),
                'lecturers_can_enter_exam_scores' => filter_var(SystemSetting::get('lecturers_can_enter_exam_scores', false), FILTER_VALIDATE_BOOLEAN),
                'ca_upload_enabled' => filter_var(SystemSetting::get('ca_upload_enabled', true), FILTER_VALIDATE_BOOLEAN),
                'ca_upload_starts_at' => SystemSetting::get('ca_upload_starts_at', '') ?: '',
                'ca_upload_ends_at' => SystemSetting::get('ca_upload_ends_at', '') ?: '',
            ],
            'gradingScales' => GradingScale::orderByDesc('is_default')->orderBy('stream')->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'result_max_ca_score' => 'required|numeric|min:0|max:100',
            'result_max_exam_score' => 'required|numeric|min:0|max:100',
            'lecturers_can_enter_exam_scores' => 'required|boolean',
            'ca_upload_enabled' => 'nullable|boolean',
            'ca_upload_starts_at' => 'nullable|date',
            'ca_upload_ends_at' => 'nullable|date|after_or_equal:ca_upload_starts_at',
        ]);

        if ((float) $validated['result_max_ca_score'] + (float) $validated['result_max_exam_score'] !== 100.0) {
            return back()->withErrors([
                'result_max_exam_score' => 'Max Test (CA) Score + Max Exam Score must equal 100.',
            ]);
        }

        SystemSetting::set('result_max_ca_score', (string) $validated['result_max_ca_score']);
        SystemSetting::set('result_max_exam_score', (string) $validated['result_max_exam_score']);
        SystemSetting::set('lecturers_can_enter_exam_scores', $validated['lecturers_can_enter_exam_scores'] ? '1' : '0');
        if (array_key_exists('ca_upload_enabled', $validated)) {
            SystemSetting::set('ca_upload_enabled', $validated['ca_upload_enabled'] ? '1' : '0');
        }
        SystemSetting::set('ca_upload_starts_at', (string) ($validated['ca_upload_starts_at'] ?? ''));
        SystemSetting::set('ca_upload_ends_at', (string) ($validated['ca_upload_ends_at'] ?? ''));
        AcademicCacheService::clearAll();

        activity('exam_settings')
            ->causedBy(auth()->user())
            ->withProperties($validated)
            ->log('Updated Exam & Result Scoring Settings');

        return back()->with('success', 'Exam settings updated successfully.');
    }

    public function storeScale(Request $request)
    {
        $validated = $this->validateScale($request);

        DB::transaction(function () use ($validated) {
            if (! empty($validated['is_default'])) {
                GradingScale::where('stream', $validated['stream'])->update(['is_default' => false]);
            }

            GradingScale::create($validated);
        });

        return back()->with('success', 'Grading scale created successfully.');
    }

    public function updateScale(Request $request, GradingScale $scale)
    {
        $validated = $this->validateScale($request);

        DB::transaction(function () use ($scale, $validated) {
            if (! empty($validated['is_default'])) {
                GradingScale::where('stream', $validated['stream'])
                    ->where('id', '!=', $scale->id)
                    ->update(['is_default' => false]);
            }

            $scale->update($validated);
        });

        return back()->with('success', 'Grading scale updated successfully.');
    }

    public function destroyScale(GradingScale $scale)
    {
        if ($scale->is_default) {
            return back()->with('error', 'Cannot delete the active default grading scale for a stream. Set another default first.');
        }

        $scale->delete();

        return back()->with('success', 'Grading scale deleted successfully.');
    }

    private function validateScale(Request $request): array
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'stream' => 'required|string|in:UG,PG,ALL',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'rules' => 'required|array|min:2',
            'rules.*.grade' => 'required|string|max:10',
            'rules.*.min' => 'required|numeric|min:0|max:100',
            'rules.*.max' => 'required|numeric|min:0|max:100',
            'rules.*.point' => 'required|numeric|min:0|max:10',
        ]);

        // Sort rules descending by min and verify min <= max
        $rules = collect($validated['rules'])
            ->map(fn ($r) => [
                'grade' => strtoupper(trim((string) $r['grade'])),
                'min' => (float) $r['min'],
                'max' => (float) $r['max'],
                'point' => (float) $r['point'],
            ])
            ->sortByDesc('min')
            ->values();

        foreach ($rules as $idx => $rule) {
            if ($rule['min'] > $rule['max']) {
                abort(422, "Grade '{$rule['grade']}': minimum score cannot exceed maximum score.");
            }
            if ($idx > 0 && $rule['max'] >= $rules[$idx - 1]['min']) {
                abort(422, "Grade ranges overlap between '{$rules[$idx - 1]['grade']}' and '{$rule['grade']}'.");
            }
        }

        $validated['rules'] = $rules->all();
        $validated['is_default'] = (bool) ($validated['is_default'] ?? false);
        $validated['is_active'] = (bool) ($validated['is_active'] ?? true);

        return $validated;
    }
}
