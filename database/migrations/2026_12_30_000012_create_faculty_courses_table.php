<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S4-T1: faculty_courses table, the courses each faculty member is qualified to teach.
 *
 * Follows the team's Data Dictionary (Module 3: People & Facilities). A pivot table
 * with no id of its own:
 *   faculty_id  the faculty member
 *   course_id   a course they can teach; the scheduler suggests only qualified faculty
 *
 * Used by Faculty::courses() and Course::faculty() as a belongsToMany (E2-S4-T5).
 * Like the Data Dictionary's other pivots it has no timestamps, so leave
 * ->withTimestamps() off the relationship.
 *
 * Rules:
 *   - (faculty_id, course_id) is the primary key, so a course is listed once per faculty
 *   - deleting a faculty profile deletes their course list, but a course that someone
 *     is qualified to teach can't be deleted (mark it inactive instead)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faculty_courses', function (Blueprint $table) {
            $table->foreignId('faculty_id')->constrained('faculty')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->restrictOnDelete();

            $table->primary(['faculty_id', 'course_id']);
            // "Who can teach this course?" lookups for the scheduler.
            $table->index('course_id');
        });
    }

    public function down(): void
    {
        // Dropping the table also drops its primary key, index and foreign keys.
        Schema::dropIfExists('faculty_courses');
    }
};
