<?php

namespace Tests\Feature\Console;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class PruneAuditLogsTest extends TestCase
{
    use RefreshDatabase;

    public function test_prune_command_deletes_logs_older_than_three_months_and_keeps_recent_ones(): void
    {
        $oldDate = now()->subMonths(3)->subDays(5);
        $recentDate = now()->subMonths(2);

        $oldActivity = Activity::create([
            'log_name' => 'default',
            'description' => 'old activity',
        ]);
        DB::table('activity_log')->where('id', $oldActivity->id)->update(['created_at' => $oldDate]);

        $recentActivity = Activity::create([
            'log_name' => 'default',
            'description' => 'recent activity',
        ]);
        DB::table('activity_log')->where('id', $recentActivity->id)->update(['created_at' => $recentDate]);

        // Dry run keeps everything
        $this->artisan('audit:prune', ['--dry-run' => true])
            ->assertSuccessful();

        $this->assertDatabaseHas('activity_log', ['id' => $oldActivity->id]);

        // Actual run prunes in chunks of 100 and keeps recent logs
        $this->artisan('audit:prune', ['--chunk' => 100])
            ->assertSuccessful();

        $this->assertDatabaseMissing('activity_log', ['id' => $oldActivity->id]);
        $this->assertDatabaseHas('activity_log', ['id' => $recentActivity->id]);
    }

    public function test_audit_prune_command_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('audit:prune')
            ->assertSuccessful();
    }
}
