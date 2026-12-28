<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S3-T1: terms table, one row per school year + semester.
 *
 * Follows the team's Data Dictionary (Module 2: Academic Structure):
 *   school_year  e.g. 2027-2028
 *   semester     first / second / summer
 *   start_date   first day of the term
 *   end_date     last day of the term
 *   is_active    true for the current term only (the default term on every screen and the kiosk)
 *
 * Many tables point here through term_id (sections, schedules, class_offerings,
 * schedule_entries, syllabi, faculty_availability, attainment tables, ...).
 *
 * PostgreSQL itself enforces the rules, so a bad row fails even outside the API:
 *   - school_year looks like YYYY-YYYY and the second year is the first year + 1
 *   - semester is first, second or summer
 *   - end_date comes after start_date
 *   - only one row per school_year + semester
 *   - at most one active term
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terms', function (Blueprint $table) {
            $table->id();
            $table->string('school_year', 9);
            $table->string('semester', 10);
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_active')->default(false);
            $table->timestamps();

            $table->unique(['school_year', 'semester']);
            $table->index('start_date');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE terms ADD CONSTRAINT terms_school_year_check CHECK (
                CASE
                    WHEN school_year ~ '^[0-9]{4}-[0-9]{4}$'
                        THEN split_part(school_year, '-', 2)::int = split_part(school_year, '-', 1)::int + 1
                    ELSE false
                END
            )
            SQL);
        DB::statement("ALTER TABLE terms ADD CONSTRAINT terms_semester_check CHECK (semester IN ('first', 'second', 'summer'))");
        DB::statement('ALTER TABLE terms ADD CONSTRAINT terms_dates_check CHECK (end_date > start_date)');

        // Partial unique index: any number of inactive terms, but only one row may have is_active = true.
        DB::statement('CREATE UNIQUE INDEX terms_one_active_unique ON terms (is_active) WHERE is_active');
    }

    public function down(): void
    {
        // Dropping the table also drops its check constraints and indexes.
        Schema::dropIfExists('terms');
    }
};
