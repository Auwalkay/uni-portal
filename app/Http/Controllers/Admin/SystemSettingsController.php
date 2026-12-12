<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use App\Models\SystemSetting;
use App\Services\GoogleMeetService;

class SystemSettingsController extends Controller
{
    public function index(GoogleMeetService $googleMeetService)
    {
        return Inertia::render('Admin/Settings/Index', [
            'googleMeetStatus' => $googleMeetService->getStatus(),
            'stats' => [
                'roles_count' => Role::count(),
                'permissions_count' => Permission::count(),
                'admin_users' => User::role('admin')->count(),
                'staff_users' => User::role('staff')->count(),
            ],
            'settings' => [
                'matric_format' => SystemSetting::get('matric_format', 'MIU{YEAR}{SEQUENCE}'),
                'matric_format_pg' => SystemSetting::get('matric_format_pg', 'MIU/{PROG_CODE}/{YEAR}/{SEQUENCE}'),
                'admin_charge_amount' => SystemSetting::get('admin_charge_amount', 250000),
                'admin_charge_enabled' => SystemSetting::get('admin_charge_enabled', true),
                'admin_charge_splittable' => SystemSetting::get('admin_charge_splittable', true),
                'summer_fee_amount' => SystemSetting::get('summer_fee_amount', 100000),
                'summer_per_course_fee' => SystemSetting::get('summer_per_course_fee', 0),
                'summer_max_units' => intval(SystemSetting::get('summer_max_units', 20)),
                'payment_gateway' => SystemSetting::get('payment_gateway', env('PAYMENT_GATEWAY', 'paystack')),
                'application_fee' => SystemSetting::get('application_fee', 100000),
                'pg_application_fee' => SystemSetting::get('pg_application_fee', 50000),
                'enforce_school_fee_for_results' => filter_var(SystemSetting::get('enforce_school_fee_for_results', false), FILTER_VALIDATE_BOOLEAN),
                'enforce_hostel_fee_for_results' => filter_var(SystemSetting::get('enforce_hostel_fee_for_results', false), FILTER_VALIDATE_BOOLEAN),
                'enable_exam_card_download' => filter_var(SystemSetting::get('enable_exam_card_download', true), FILTER_VALIDATE_BOOLEAN),
                'enable_hostel_booking' => filter_var(SystemSetting::get('enable_hostel_booking', true), FILTER_VALIDATE_BOOLEAN),
                'hostel_booking_expiry_days' => intval(SystemSetting::get('hostel_booking_expiry_days', 2)),
                'promote_pending_payments' => filter_var(SystemSetting::get('promote_pending_payments', false), FILTER_VALIDATE_BOOLEAN),
                'late_fee_enabled' => filter_var(SystemSetting::get('late_fee_enabled', true), FILTER_VALIDATE_BOOLEAN),
                'publish_class_timetable' => filter_var(SystemSetting::get('publish_class_timetable', false), FILTER_VALIDATE_BOOLEAN),
                'publish_exam_timetable' => filter_var(SystemSetting::get('publish_exam_timetable', false), FILTER_VALIDATE_BOOLEAN),
                'enable_lecturer_self_course_allocation' => filter_var(SystemSetting::get('enable_lecturer_self_course_allocation', true), FILTER_VALIDATE_BOOLEAN),
                'lecturer_self_allocation_min_units' => intval(SystemSetting::get('lecturer_self_allocation_min_units', 6)),
                'lecturer_self_allocation_max_units' => intval(SystemSetting::get('lecturer_self_allocation_max_units', 24)),
                'lecturer_self_allocation_max_courses' => intval(SystemSetting::get('lecturer_self_allocation_max_courses', 5)),
                'enforce_attendance_for_exam_docket' => filter_var(SystemSetting::get('enforce_attendance_for_exam_docket', false), FILTER_VALIDATE_BOOLEAN),
                'attendance_exam_docket_min_percentage' => intval(SystemSetting::get('attendance_exam_docket_min_percentage', 75)),
            ]
        ]);
    }

    public function updateSetting(Request $request)
    {
        $request->validate([
            'key' => 'required|string',
            'value' => 'nullable',
        ]);

        $key = $request->key;
        $newValue = is_bool($request->value) ? ($request->value ? '1' : '0') : (string) $request->value;
        $oldValue = (string) SystemSetting::get($key, '');

        if ($oldValue !== $newValue) {
            SystemSetting::set($key, $newValue);
            \App\Services\AcademicCacheService::clearAll();

            activity('system_settings')
                ->causedBy(auth()->user())
                ->withProperties([
                    'key' => $key,
                    'old_value' => $oldValue,
                    'new_value' => $newValue,
                    'ip_address' => $request->ip(),
                ])
                ->log("Updated system setting [{$key}] from '{$oldValue}' to '{$newValue}'");
        }

        return back()->with('success', 'Setting updated successfully.');
    }

    public function connectGoogleMeet(GoogleMeetService $googleMeetService)
    {
        try {
            $redirectUri = config('services.google.redirect') ?: route('admin.settings.google_meet.callback');
            $url = $googleMeetService->getAuthorizationUrl($redirectUri);

            return Inertia::location($url);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function googleMeetCallback(Request $request, GoogleMeetService $googleMeetService)
    {
        if ($request->filled('error')) {
            return redirect()->route('admin.settings.index')
                ->with('error', 'Google authorization was cancelled or denied: ' . $request->input('error'));
        }

        $code = $request->input('code');
        if (!$code) {
            return redirect()->route('admin.settings.index')
                ->with('error', 'Missing authorization code from Google.');
        }

        try {
            $redirectUri = config('services.google.redirect') ?: route('admin.settings.google_meet.callback');
            $result = $googleMeetService->handleCallback($code, $redirectUri);
            $email = $result['email'] ?? 'Workspace account';

            activity('system_settings')
                ->causedBy(auth()->user())
                ->withProperties(['email' => $email, 'ip_address' => $request->ip()])
                ->log("Connected Google Workspace account [{$email}] for Virtual Classes");

            return redirect()->route('admin.settings.index')
                ->with('success', "Connected Google Workspace account ({$email}) for Google Meet virtual classes.");
        } catch (\Throwable $e) {
            return redirect()->route('admin.settings.index')
                ->with('error', 'Failed to connect Google Workspace: ' . $e->getMessage());
        }
    }

    public function disconnectGoogleMeet(Request $request, GoogleMeetService $googleMeetService)
    {
        $googleMeetService->disconnect();

        activity('system_settings')
            ->causedBy(auth()->user())
            ->withProperties(['ip_address' => $request->ip()])
            ->log('Disconnected Google Workspace account for Virtual Classes');

        return back()->with('success', 'Google Workspace account disconnected.');
    }
}
