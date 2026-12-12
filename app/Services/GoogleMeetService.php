<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\Course;
use App\Models\CourseLectureSession;
use App\Models\CourseRegistration;
use App\Models\Student;
use App\Models\StudentCourseAttendance;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\VirtualClassAttendance;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class GoogleMeetService
{
    public const SCOPES = [
        'https://www.googleapis.com/auth/calendar.events',
        'https://www.googleapis.com/auth/meetings.space.created',
        'https://www.googleapis.com/auth/meetings.space.readonly',
        'https://www.googleapis.com/auth/userinfo.email',
    ];

    public function isConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'));
    }

    public function isConnected(): bool
    {
        return filled(SystemSetting::get('google_meet_refresh_token'))
            || filled(SystemSetting::get('google_meet_access_token'));
    }

    public function getStatus(): array
    {
        return [
            'configured' => $this->isConfigured(),
            'connected' => $this->isConnected(),
            'email' => SystemSetting::get('google_meet_connected_email'),
        ];
    }

    public function getAuthorizationUrl(string $redirectUri): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Google OAuth client credentials (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET) are not configured.');
        }

        $query = http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
        ]);

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.$query;
    }

    public function handleCallback(string $code, string $redirectUri): array
    {
        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Failed to exchange Google OAuth code: '.$response->body());
        }

        $payload = $response->json();
        $accessToken = $payload['access_token'] ?? null;
        if (! $accessToken) {
            throw new RuntimeException('Google OAuth response did not include an access_token.');
        }

        $this->storeTokens(
            $accessToken,
            $payload['refresh_token'] ?? null,
            (int) ($payload['expires_in'] ?? 3600)
        );

        $email = null;
        $userInfo = Http::withToken($accessToken)->get('https://www.googleapis.com/oauth2/v2/userinfo');
        if ($userInfo->successful()) {
            $email = $userInfo->json('email');
            if ($email) {
                SystemSetting::set('google_meet_connected_email', $email);
            }
        }

        AcademicCacheService::clearAll();

        return [
            'email' => $email,
            'connected' => true,
        ];
    }

    public function disconnect(): void
    {
        SystemSetting::set('google_meet_connected_email', '');
        SystemSetting::set('google_meet_access_token', '');
        SystemSetting::set('google_meet_refresh_token', '');
        SystemSetting::set('google_meet_token_expires_at', '');
        AcademicCacheService::clearAll();
    }

    public function getValidAccessToken(): string
    {
        $expiresAtRaw = SystemSetting::get('google_meet_token_expires_at');
        $accessToken = $this->decryptSetting('google_meet_access_token');

        if ($accessToken && $expiresAtRaw) {
            $expiresAt = Carbon::parse($expiresAtRaw);
            if ($expiresAt->isFuture() && $expiresAt->gt(now()->addMinute())) {
                return $accessToken;
            }
        }

        $refreshToken = $this->decryptSetting('google_meet_refresh_token');
        if (! $refreshToken) {
            if ($accessToken) {
                return $accessToken;
            }
            throw new RuntimeException('No Google Workspace account is connected. Please connect one in Admin → System Settings.');
        }

        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Failed to refresh Google Workspace token: '.$response->body());
        }

        $payload = $response->json();
        $newToken = $payload['access_token'] ?? null;
        if (! $newToken) {
            throw new RuntimeException('Google token refresh returned no access_token.');
        }

        $this->storeTokens($newToken, $payload['refresh_token'] ?? null, (int) ($payload['expires_in'] ?? 3600));

        return $newToken;
    }

    /**
     * Create a Google Meet space (OPEN access so lecturers/students are not blocked in a lobby)
     * and optionally a Google Calendar event on the connected single Workspace account.
     *
     * @return array{meeting_url: string, google_event_id: ?string, meet_space_name: ?string}
     */
    public function createVirtualClassSpace(Course $course, array $data): array
    {
        $token = $this->getValidAccessToken();

        // 1. Prefer Google Meet REST API v2 so we can explicitly set accessType = OPEN
        $meetResponse = Http::withToken($token)->post('https://meet.googleapis.com/v2/spaces', [
            'config' => [
                'accessType' => 'OPEN',
                'entryPointAccess' => 'ALL',
            ],
        ]);

        if ($meetResponse->successful()) {
            $space = $meetResponse->json();
            $meetingUrl = $space['meetingUri'] ?? null;
            $spaceName = $space['name'] ?? null;

            if ($meetingUrl) {
                $eventId = $this->createCalendarEvent($token, $course, $data, $meetingUrl);

                return [
                    'meeting_url' => $meetingUrl,
                    'google_event_id' => $eventId,
                    'meet_space_name' => $spaceName,
                ];
            }
        }

        // 2. Fallback to Google Calendar Event with conferenceData.createRequest
        $dateStr = $data['lecture_date'];
        $startTime = $data['start_time'] ?? '09:00';
        $endTime = $data['end_time'] ?? '11:00';
        $tz = config('app.timezone', 'Africa/Lagos');

        $calResponse = Http::withToken($token)->post(
            'https://www.googleapis.com/calendar/v3/calendars/primary/events?conferenceDataVersion=1',
            [
                'summary' => trim("{$course->code}: ".($data['topic'] ?: $course->title)),
                'description' => "Virtual class for {$course->code} ({$course->title})",
                'start' => [
                    'dateTime' => Carbon::parse("{$dateStr} {$startTime}", $tz)->toIso8601String(),
                    'timeZone' => $tz,
                ],
                'end' => [
                    'dateTime' => Carbon::parse("{$dateStr} {$endTime}", $tz)->toIso8601String(),
                    'timeZone' => $tz,
                ],
                'conferenceData' => [
                    'createRequest' => [
                        'requestId' => (string) Str::uuid(),
                        'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
                    ],
                ],
            ]
        );

        if (! $calResponse->successful()) {
            throw new RuntimeException('Could not create Google Meet room: '.$calResponse->body());
        }

        $event = $calResponse->json();
        $meetingUrl = $event['hangoutLink']
            ?? ($event['conferenceData']['entryPoints'][0]['uri'] ?? null);

        if (! $meetingUrl) {
            throw new RuntimeException('Google Calendar event created, but no Google Meet URL was returned.');
        }

        return [
            'meeting_url' => $meetingUrl,
            'google_event_id' => $event['id'] ?? null,
            'meet_space_name' => null,
        ];
    }

    /**
     * Sync participants from Google Meet REST API v2 into virtual_class_attendances
     * and mark matched enrolled students present in student_course_attendances.
     *
     * @return array{synced: int, matched_students: int, message: string, restricted: bool}
     */
    public function syncParticipants(CourseLectureSession $lectureSession): array
    {
        if (! $lectureSession->meet_space_name) {
            return [
                'synced' => 0,
                'matched_students' => 0,
                'restricted' => false,
                'message' => 'This session has no Google Meet space ID; portal join attendance is still active.',
            ];
        }

        $token = $this->getValidAccessToken();
        $filter = 'space.name="'.$lectureSession->meet_space_name.'"';

        $recordsResponse = Http::withToken($token)->get('https://meet.googleapis.com/v2/conferenceRecords', [
            'filter' => $filter,
        ]);

        if ($recordsResponse->status() === 403) {
            return [
                'synced' => 0,
                'matched_students' => 0,
                'restricted' => true,
                'message' => 'Google Workspace plan does not allow reading Meet conferenceRecords (403). Portal Join attendance remains active.',
            ];
        }

        if (! $recordsResponse->successful()) {
            throw new RuntimeException('Failed to fetch Google Meet conference records: '.$recordsResponse->body());
        }

        $records = $recordsResponse->json('conferenceRecords', []);
        if (empty($records)) {
            $lectureSession->update(['attendance_synced_at' => now()]);

            return [
                'synced' => 0,
                'matched_students' => 0,
                'restricted' => false,
                'message' => 'No completed Google Meet conference records found yet for this room.',
            ];
        }

        $registrations = CourseRegistration::with('student.user')
            ->where('course_id', $lectureSession->course_id)
            ->where('session_id', $lectureSession->session_id)
            ->get();

        $emailToReg = [];
        $nameToReg = [];
        foreach ($registrations as $reg) {
            if ($reg->student?->user?->email) {
                $emailToReg[strtolower($reg->student->user->email)] = $reg;
            }
            if ($reg->student?->user?->name) {
                $nameToReg[strtolower(trim($reg->student->user->name))] = $reg;
            }
        }

        $synced = 0;
        $matchedStudents = 0;

        foreach ($records as $record) {
            $recordName = $record['name'] ?? null;
            if (! $recordName) {
                continue;
            }

            $participantsResponse = Http::withToken($token)
                ->get("https://meet.googleapis.com/v2/{$recordName}/participants");

            if (! $participantsResponse->successful()) {
                continue;
            }

            foreach ($participantsResponse->json('participants', []) as $participant) {
                $signedInUser = $participant['signedinUser'] ?? [];
                $anonymousUser = $participant['anonymousUser'] ?? [];

                $displayName = $signedInUser['displayName']
                    ?? $anonymousUser['displayName']
                    ?? 'Meet Participant';

                $email = null;
                if (! empty($signedInUser['user'])) {
                    // user resource name or email if present
                    $email = $signedInUser['email'] ?? null;
                }

                $earliestStart = isset($participant['earliestStartTime'])
                    ? Carbon::parse($participant['earliestStartTime'])
                    : null;
                $latestEnd = isset($participant['latestEndTime'])
                    ? Carbon::parse($participant['latestEndTime'])
                    : null;

                $durationMinutes = ($earliestStart && $latestEnd)
                    ? max(1, (int) $earliestStart->diffInMinutes($latestEnd))
                    : null;

                // Match student by email or display name
                $matchedReg = null;
                if ($email && isset($emailToReg[strtolower($email)])) {
                    $matchedReg = $emailToReg[strtolower($email)];
                } elseif (isset($nameToReg[strtolower(trim($displayName))])) {
                    $matchedReg = $nameToReg[strtolower(trim($displayName))];
                } elseif ($email) {
                    $user = User::whereRaw('LOWER(email) = ?', [strtolower($email)])->first();
                    if ($user) {
                        $student = Student::where('user_id', $user->id)->first();
                        if ($student) {
                            $matchedReg = $registrations->firstWhere('student_id', $student->id);
                        }
                    }
                }

                $studentId = $matchedReg?->student_id;

                $existing = null;
                if ($studentId) {
                    $existing = VirtualClassAttendance::where('course_lecture_session_id', $lectureSession->id)
                        ->where('student_id', $studentId)
                        ->first();
                } elseif ($email) {
                    $existing = VirtualClassAttendance::where('course_lecture_session_id', $lectureSession->id)
                        ->where('participant_email', $email)
                        ->first();
                }

                if ($existing) {
                    $existing->update([
                        'participant_name' => $existing->participant_name ?: $displayName,
                        'participant_email' => $existing->participant_email ?: $email,
                        'joined_at' => $existing->joined_at ?? $earliestStart,
                        'left_at' => $latestEnd ?? $existing->left_at,
                        'duration_minutes' => $durationMinutes ?? $existing->duration_minutes,
                        'source' => $existing->source === 'portal_join' ? 'both' : 'google_meet_api',
                    ]);
                } else {
                    VirtualClassAttendance::create([
                        'course_lecture_session_id' => $lectureSession->id,
                        'student_id' => $studentId,
                        'participant_name' => $displayName,
                        'participant_email' => $email,
                        'joined_at' => $earliestStart,
                        'left_at' => $latestEnd,
                        'duration_minutes' => $durationMinutes,
                        'source' => 'google_meet_api',
                    ]);
                }

                $synced++;

                if ($matchedReg) {
                    $matchedStudents++;
                    StudentCourseAttendance::updateOrCreate(
                        [
                            'course_registration_id' => $matchedReg->id,
                            'attendance_date' => $lectureSession->lecture_date->format('Y-m-d'),
                        ],
                        [
                            'course_lecture_session_id' => $lectureSession->id,
                            'student_id' => $matchedReg->student_id,
                            'course_id' => $lectureSession->course_id,
                            'session_id' => $lectureSession->session_id,
                            'status' => AttendanceStatus::PRESENT,
                            'recorded_by' => $lectureSession->recorded_by,
                        ]
                    );
                }
            }
        }

        $lectureSession->update(['attendance_synced_at' => now()]);

        return [
            'synced' => $synced,
            'matched_students' => $matchedStudents,
            'restricted' => false,
            'message' => "Synced {$synced} participant(s) ({$matchedStudents} matched to enrolled students).",
        ];
    }

    protected function createCalendarEvent(string $token, Course $course, array $data, string $meetingUrl): ?string
    {
        $dateStr = $data['lecture_date'];
        $startTime = $data['start_time'] ?? '09:00';
        $endTime = $data['end_time'] ?? '11:00';
        $tz = config('app.timezone', 'Africa/Lagos');

        $calResponse = Http::withToken($token)->post(
            'https://www.googleapis.com/calendar/v3/calendars/primary/events',
            [
                'summary' => trim("{$course->code}: ".($data['topic'] ?: $course->title)),
                'description' => "Virtual class for {$course->code} ({$course->title})\nJoin Google Meet: {$meetingUrl}",
                'location' => $meetingUrl,
                'start' => [
                    'dateTime' => Carbon::parse("{$dateStr} {$startTime}", $tz)->toIso8601String(),
                    'timeZone' => $tz,
                ],
                'end' => [
                    'dateTime' => Carbon::parse("{$dateStr} {$endTime}", $tz)->toIso8601String(),
                    'timeZone' => $tz,
                ],
            ]
        );

        return $calResponse->successful() ? ($calResponse->json('id') ?? null) : null;
    }

    protected function storeTokens(string $accessToken, ?string $refreshToken, int $expiresIn): void
    {
        SystemSetting::set('google_meet_access_token', Crypt::encryptString($accessToken));
        if ($refreshToken) {
            SystemSetting::set('google_meet_refresh_token', Crypt::encryptString($refreshToken));
        }
        SystemSetting::set('google_meet_token_expires_at', now()->addSeconds($expiresIn)->toIso8601String());
    }

    protected function decryptSetting(string $key): ?string
    {
        $raw = SystemSetting::get($key);
        if (! $raw) {
            return null;
        }

        try {
            return Crypt::decryptString($raw);
        } catch (\Throwable) {
            return null;
        }
    }
}
