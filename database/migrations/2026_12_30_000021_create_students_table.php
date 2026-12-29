<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S4-T4: students table, a student's profile on top of their user account.
 *
 * Follows the team's Data Dictionary (Module 3: People & Facilities):
 *   user_id             the student's login (one-to-one); name, email and sign-in come from users
 *   student_no          student number, unique; Excel import matching, official records
 *   program_id          program
 *   curriculum_id       curriculum they follow
 *   section_id          current section (empty when not placed yet); gives the schedule
 *   year_level          current year (1 to 6: an irregular student can stay past the
 *                       program's normal years)
 *   entry_type          freshman / shiftee / transferee; admission reports (IQ-23)
 *   academic_standing   regular / irregular / probation_1 / probation_2; retention
 *                       policy reports (IQ-22)
 *   status              enrolled / inactive / graduated; only enrolled students get a schedule
 *   graduation_term_id  term they graduated in (empty until then); picks the graduating
 *                       batch for the PO and Course Analyses
 *   batch_year          year of the graduating batch, e.g. 2027 (may be set before
 *                       graduation); batch filters, alumni surveys five years later
 *
 * enrollments, survey_responses, equipment_borrowings, lab_sanctions and assistant_shifts
 * point here through student_id.
 *
 * Rules:
 *   - one student profile per user, and one per student number
 *   - student_no can't be blank or start/end with spaces
 *   - the curriculum belongs to the student's program, and so does the section:
 *     (curriculum_id, program_id) must match curricula, (section_id, program_id) must
 *     match sections
 *   - year_level is 1 to 6; entry_type, academic_standing and status are one of the
 *     values above
 *   - a graduated student has a graduation term and a batch year, and a student who
 *     hasn't graduated has no graduation term
 *   - batch_year is 1950 to 2100 when given
 *   - a user, program, curriculum, section or term that students point to can't be
 *     deleted (mark it inactive, or move the students first)
 *
 * That the linked user has user_type = 'student', and that the section is in the
 * current term, need other tables; the Students API checks them (E4-S8-T1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('student_no', 20)->unique();
            $table->foreignId('program_id')->constrained('programs')->restrictOnDelete();
            $table->unsignedBigInteger('curriculum_id');
            $table->unsignedBigInteger('section_id')->nullable();
            $table->unsignedSmallInteger('year_level')->default(1);
            $table->string('entry_type', 15)->default('freshman');
            $table->string('academic_standing', 15)->default('regular');
            $table->string('status', 15)->default('enrolled');
            $table->foreignId('graduation_term_id')->nullable()->constrained('terms')->restrictOnDelete();
            $table->unsignedSmallInteger('batch_year')->nullable();
            $table->timestamps();

            $table->foreign(['curriculum_id', 'program_id'], 'students_curriculum_program_foreign')
                ->references(['id', 'program_id'])->on('curricula')->restrictOnDelete();
            $table->foreign(['section_id', 'program_id'], 'students_section_program_foreign')
                ->references(['id', 'program_id'])->on('sections')->restrictOnDelete();
            $table->index(['program_id', 'status']);
            $table->index('curriculum_id');
            $table->index('section_id');
            // Picking a graduating batch for the PO and Course Analyses.
            $table->index(['graduation_term_id', 'program_id']);
            $table->index('batch_year');
        });

        DB::statement("ALTER TABLE students ADD CONSTRAINT students_student_no_check CHECK (student_no <> '' AND student_no = btrim(student_no))");
        DB::statement('ALTER TABLE students ADD CONSTRAINT students_year_level_check CHECK (year_level BETWEEN 1 AND 6)');
        DB::statement("ALTER TABLE students ADD CONSTRAINT students_entry_type_check CHECK (entry_type IN ('freshman', 'shiftee', 'transferee'))");
        DB::statement("ALTER TABLE students ADD CONSTRAINT students_academic_standing_check CHECK (academic_standing IN ('regular', 'irregular', 'probation_1', 'probation_2'))");
        DB::statement("ALTER TABLE students ADD CONSTRAINT students_status_check CHECK (status IN ('enrolled', 'inactive', 'graduated'))");
        DB::statement(<<<'SQL'
            ALTER TABLE students ADD CONSTRAINT students_graduation_check CHECK (
                (status = 'graduated') = (graduation_term_id IS NOT NULL)
                AND (status <> 'graduated' OR batch_year IS NOT NULL)
            )
            SQL);
        DB::statement('ALTER TABLE students ADD CONSTRAINT students_batch_year_check CHECK (batch_year BETWEEN 1950 AND 2100)');
    }

    public function down(): void
    {
        // Dropping the table also drops its check constraints, indexes and foreign keys.
        Schema::dropIfExists('students');
    }
};
