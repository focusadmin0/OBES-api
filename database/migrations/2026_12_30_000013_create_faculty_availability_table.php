<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S4-T1: faculty_availability table (Scheduler), when a faculty member can or prefers to teach.
 *
 * Follows the team's Data Dictionary (Module 3: People & Facilities):
 *   faculty_id    the faculty member
 *   term_id       term it applies to; empty = every term
 *   day_of_week   1 = Monday ... 7 = Sunday (the same numbers as schedule_entries)
 *   start_time,   the time window
 *   end_time
 *   availability  available / preferred / unavailable
 *                   unavailable = hard rule: the conflict check blocks classes here
 *                   preferred   = soft wish: the scheduler tries these first
 *
 * Course and room wishes are not here: they go in faculty_preferences (E2-S5-T5).
 *
 * Rules:
 *   - day_of_week is 1 to 7 and availability is one of the three values above
 *   - end_time comes after start_time, and both sit on the scheduler's 15-minute grid
 *     (e.g. 07:30, 07:45), with no seconds
 *   - one faculty member's windows can't overlap on the same day for the same term,
 *     so a time is never both "preferred" and "unavailable". Rows with no term count
 *     as their own group: an every-term window may overlap a term's window, and the
 *     term's window wins (the Faculty API and the conflict check read it that way)
 *   - deleting a faculty profile or a term deletes its windows
 *
 * The overlap rule is an exclusion constraint, which needs PostgreSQL's btree_gist
 * extension (included with PostgreSQL; a trusted extension since version 13, so the
 * database owner can enable it). down() leaves the extension in place, since other
 * tables, such as schedule_entries, may use it too.
 *
 * Whether a window falls inside the school day (schedule_settings, E2-S5-T1) isn't
 * checked here, because those settings can change; the Faculty API checks it (E4-S5-T3).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('faculty_availability', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id')->constrained('faculty')->cascadeOnDelete();
            $table->foreignId('term_id')->nullable()->constrained('terms')->cascadeOnDelete();
            $table->unsignedSmallInteger('day_of_week');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('availability', 15);
            $table->timestamps();

            // The scheduler reads one faculty member's week for one term.
            $table->index(['faculty_id', 'term_id', 'day_of_week']);
            $table->index('term_id');
        });

        DB::statement('ALTER TABLE faculty_availability ADD CONSTRAINT faculty_availability_day_check CHECK (day_of_week BETWEEN 1 AND 7)');
        DB::statement("ALTER TABLE faculty_availability ADD CONSTRAINT faculty_availability_availability_check CHECK (availability IN ('available', 'preferred', 'unavailable'))");
        DB::statement(<<<'SQL'
            ALTER TABLE faculty_availability ADD CONSTRAINT faculty_availability_time_check CHECK (
                end_time > start_time
                AND date_part('minute', start_time)::int % 15 = 0
                AND date_part('minute', end_time)::int % 15 = 0
                AND date_part('second', start_time) = 0
                AND date_part('second', end_time) = 0
            )
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE faculty_availability ADD CONSTRAINT faculty_availability_no_overlap
            EXCLUDE USING gist (
                faculty_id WITH =,
                (coalesce(term_id, 0)) WITH =,
                day_of_week WITH =,
                tsrange(date '2000-01-01' + start_time, date '2000-01-01' + end_time) WITH &&
            )
            SQL);
    }

    public function down(): void
    {
        // Dropping the table also drops its check and exclusion constraints, indexes and foreign keys.
        Schema::dropIfExists('faculty_availability');
    }
};
