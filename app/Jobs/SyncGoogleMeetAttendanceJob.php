<?php

namespace App\Jobs;

use App\Models\CourseLectureSession;
use App\Services\GoogleMeetService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SyncGoogleMeetAttendanceJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $lectureSessionId)
    {
    }

    public function handle(GoogleMeetService $googleMeetService): void
    {
        $lectureSession = CourseLectureSession::find($this->lectureSessionId);
        if (! $lectureSession || ! $lectureSession->is_virtual) {
            return;
        }

        try {
            $googleMeetService->syncParticipants($lectureSession);
        } catch (\Throwable $e) {
            Log::warning("Scheduled Google Meet attendance sync failed for session {$this->lectureSessionId}: {$e->getMessage()}");
        }
    }
}
