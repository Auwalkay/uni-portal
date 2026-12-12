<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('course_lecture_sessions', function (Blueprint $table) {
            $table->boolean('is_virtual')->default(false)->after('lecture_date');
            $table->string('topic')->nullable()->after('is_virtual');
            $table->time('start_time')->nullable()->after('topic');
            $table->time('end_time')->nullable()->after('start_time');
            $table->text('meeting_url')->nullable()->after('end_time');
            $table->string('google_event_id')->nullable()->after('meeting_url');
            $table->string('meet_space_name')->nullable()->after('google_event_id');
            $table->timestamp('attendance_synced_at')->nullable()->after('meet_space_name');
        });

        Schema::create('virtual_class_attendances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_lecture_session_id')->constrained('course_lecture_sessions')->cascadeOnDelete();
            $table->foreignUuid('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->string('participant_name')->nullable();
            $table->string('participant_email')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->integer('duration_minutes')->nullable();
            $table->string('source')->default('portal_join');
            $table->string('ip_address')->nullable();
            $table->timestamps();

            $table->index(['course_lecture_session_id', 'student_id'], 'idx_vca_session_student');
            $table->index(['course_lecture_session_id', 'participant_email'], 'idx_vca_session_email');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('virtual_class_attendances');

        Schema::table('course_lecture_sessions', function (Blueprint $table) {
            $table->dropColumn([
                'is_virtual',
                'topic',
                'start_time',
                'end_time',
                'meeting_url',
                'google_event_id',
                'meet_space_name',
                'attendance_synced_at',
            ]);
        });
    }
};
