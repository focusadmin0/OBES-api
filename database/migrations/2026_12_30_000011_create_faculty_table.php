<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S4-T1: faculty table, a teacher's profile on top of their user account.
 *
 * Follows the team's Data Dictionary (Module 3: People & Facilities):
 *   user_id             the faculty member's login (one-to-one); name, email and sign-in
 *                       come from users
 *   employee_no         HR employee number, unique; Excel import matching, official reports
 *                       (empty until HR gives one, e.g. a new part-timer)
 *   department_id       home department; filters faculty lists, names the approving dean
 *   academic_rank       the college's rank, e.g. F, J, RF5, Associate Professor (IQ-28)
 *   tenure              permanent / non_permanent (P / NP on the faculty profile, IQ-28)
 *   employment_type     status in the department: full_time / part_time / adjunct (IQ-27)
 *   institution_status  status in the institution: full_time / part_time / affiliate (IQ-28)
 *   max_units           most units they may teach in a term
 *   max_hours_per_week  most contact hours a week (loads are counted in hours, e.g. 24 hrs)
 *   specialization      fields of expertise; helps chairs assign courses
 *   is_active           still teaching; only active faculty appear in pickers
 *
 * faculty_courses, faculty_availability, faculty_degrees, faculty_licenses,
 * faculty_assignments, faculty_trainings, schedule_entries, syllabi, rubrics and
 * sections.adviser_faculty_id point here through faculty_id.
 *
 * The table is named `faculty`, not `faculties`, so the Faculty model (E2-S4-T5)
 * needs `protected $table = 'faculty';`.
 *
 * Rules:
 *   - one faculty profile per user, and one per employee number
 *   - employee_no, academic_rank and specialization can't be blank or start/end with spaces
 *   - tenure, employment_type and institution_status are one of the values above
 *   - max_units is 0 to 40 and max_hours_per_week is 0 to 60, in 15-minute steps (0.25 h)
 *     like courses' hours, so the overload check adds them up exactly
 *   - a user or department that still has faculty can't be deleted
 *     (mark the user inactive or the faculty is_active = false instead)
 *
 * That the linked user has user_type = 'faculty' can't be checked by a single-row rule
 * (it needs the users table); the Faculty API checks it when a profile is saved (E4-S5-T1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faculty', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('employee_no', 30)->nullable()->unique();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->string('academic_rank', 50)->nullable();
            $table->string('tenure', 15);
            $table->string('employment_type', 15)->default('full_time');
            $table->string('institution_status', 15)->default('full_time');
            $table->unsignedSmallInteger('max_units');
            $table->decimal('max_hours_per_week', 4, 2);
            $table->text('specialization')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['department_id', 'is_active']);
            $table->index('employment_type');
        });

        DB::statement("ALTER TABLE faculty ADD CONSTRAINT faculty_employee_no_check CHECK (employee_no <> '' AND employee_no = btrim(employee_no))");
        DB::statement("ALTER TABLE faculty ADD CONSTRAINT faculty_academic_rank_check CHECK (academic_rank <> '' AND academic_rank = btrim(academic_rank))");
        DB::statement("ALTER TABLE faculty ADD CONSTRAINT faculty_specialization_check CHECK (specialization <> '' AND specialization = btrim(specialization))");
        DB::statement("ALTER TABLE faculty ADD CONSTRAINT faculty_tenure_check CHECK (tenure IN ('permanent', 'non_permanent'))");
        DB::statement("ALTER TABLE faculty ADD CONSTRAINT faculty_employment_type_check CHECK (employment_type IN ('full_time', 'part_time', 'adjunct'))");
        DB::statement("ALTER TABLE faculty ADD CONSTRAINT faculty_institution_status_check CHECK (institution_status IN ('full_time', 'part_time', 'affiliate'))");
        DB::statement(<<<'SQL'
            ALTER TABLE faculty ADD CONSTRAINT faculty_max_load_check CHECK (
                max_units BETWEEN 0 AND 40
                AND max_hours_per_week BETWEEN 0 AND 60
                AND max_hours_per_week * 4 = trunc(max_hours_per_week * 4)
            )
            SQL);
    }

    public function down(): void
    {
        // Dropping the table also drops its check constraints, indexes and foreign keys.
        Schema::dropIfExists('faculty');
    }
};
