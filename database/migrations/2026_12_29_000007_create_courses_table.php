<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S3-T3: courses table, the subjects in the catalogue (e.g. CpE 111, NSTP 1).
 *
 * Follows the team's Data Dictionary (Module 2: Academic Structure):
 *   department_id        the owning department; empty for shared courses (e.g. GE, NSTP)
 *   code                 course code, unique
 *   title                course title
 *   description          catalogue description; pre-fills the syllabus
 *   category             math / natural_science / basic_engineering / allied / professional /
 *                        elective / non_technical / institutional (IQ-11, IQ-14)
 *   lec_units, lab_units credit units
 *   is_credit_bearing    false for NSTP and ReEd, whose units show in brackets, e.g. (3),
 *                        and are left out of the credit total
 *   lec_hours_per_week,  contact hours the scheduler must place
 *   lab_hours_per_week
 *   required_lab_type    the kind of lab the lab hours need (e.g. electronics, computer);
 *                        empty = any lab. Must match rooms.lab_type for the conflict check.
 *   is_active            still offered; retired courses are hidden, not deleted
 *
 * Rules:
 *   - code and title can't be blank or start/end with spaces
 *   - category is one of the eight values above
 *   - units are 0 to 12 each, and a course has at least 1 unit in total
 *   - hours are 0 to 40 a week, in 15-minute steps (0.25 h), to fit the scheduler's slots
 *   - a course with lecture units has lecture hours, and one with lab units has lab hours
 *   - required_lab_type is only set when there are lab hours, and is written in
 *     lowercase with underscores (e.g. computer, electronics, drawing) so it matches rooms
 *   - a department that still owns courses can't be deleted (mark it inactive instead)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->string('code', 30)->unique();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('category', 20);
            $table->unsignedSmallInteger('lec_units')->default(0);
            $table->unsignedSmallInteger('lab_units')->default(0);
            $table->boolean('is_credit_bearing')->default(true);
            $table->decimal('lec_hours_per_week', 4, 2)->default(0);
            $table->decimal('lab_hours_per_week', 4, 2)->default(0);
            $table->string('required_lab_type', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('department_id');
            $table->index('category');
        });

        DB::statement("ALTER TABLE courses ADD CONSTRAINT courses_code_check CHECK (code <> '' AND code = btrim(code))");
        DB::statement("ALTER TABLE courses ADD CONSTRAINT courses_title_check CHECK (title <> '' AND title = btrim(title))");
        DB::statement(<<<'SQL'
            ALTER TABLE courses ADD CONSTRAINT courses_category_check CHECK (category IN (
                'math', 'natural_science', 'basic_engineering', 'allied',
                'professional', 'elective', 'non_technical', 'institutional'
            ))
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE courses ADD CONSTRAINT courses_units_check CHECK (
                lec_units BETWEEN 0 AND 12
                AND lab_units BETWEEN 0 AND 12
                AND lec_units + lab_units > 0
            )
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE courses ADD CONSTRAINT courses_hours_check CHECK (
                lec_hours_per_week BETWEEN 0 AND 40
                AND lab_hours_per_week BETWEEN 0 AND 40
                AND lec_hours_per_week * 4 = trunc(lec_hours_per_week * 4)
                AND lab_hours_per_week * 4 = trunc(lab_hours_per_week * 4)
                AND (lec_units = 0 OR lec_hours_per_week > 0)
                AND (lab_units = 0 OR lab_hours_per_week > 0)
            )
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE courses ADD CONSTRAINT courses_required_lab_type_check CHECK (
                required_lab_type IS NULL
                OR (required_lab_type ~ '^[a-z][a-z0-9_]*$' AND lab_hours_per_week > 0)
            )
            SQL);
    }

    public function down(): void
    {
        // Dropping the table also drops its check constraints, indexes and foreign key.
        Schema::dropIfExists('courses');
    }
};
