<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S3-T3: course_prerequisites table, what a course needs first.
 *
 * Follows the team's Data Dictionary (Module 2: Academic Structure). Each row is ONE rule,
 * of exactly one of three kinds:
 *   required_course_id   another course that must come first (e.g. CpE 111 before CpE 121)
 *   required_year_level  a year standing, e.g. 3 for "3rd Year Standing" (the * courses, IQ-12)
 *   condition            any other rule in words, e.g. "Unreached cut-off score in
 *                        English Qualifying Exam"; shown on the program of study
 * plus
 *   course_id            the course that has the rule
 *   type                 prerequisite (before) or corequisite (at the same time)
 *
 * A course with two rules (e.g. Physics 1 AND 3rd Year Standing) has two rows.
 *
 * Rules:
 *   - exactly one of required_course_id, required_year_level, condition is filled in
 *   - a course can't require itself
 *   - a corequisite must name a course
 *   - required_year_level is 1 to 6; condition can't be blank or start/end with spaces
 *   - no duplicate rules: the same course, the same year standing or the same condition twice
 *   - deleting a course deletes its own rules, but a course that other courses
 *     require can't be deleted (mark it inactive instead)
 *
 * Loops (A needs B, B needs A) can't be checked by a single-row rule; the
 * Courses API checks them when prerequisites are saved (E4-S3-T2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_prerequisites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('required_course_id')->nullable()->constrained('courses')->restrictOnDelete();
            $table->unsignedSmallInteger('required_year_level')->nullable();
            $table->string('condition', 255)->nullable();
            $table->string('type', 15)->default('prerequisite');
            $table->timestamps();

            $table->unique(['course_id', 'required_course_id']);
            $table->unique(['course_id', 'condition']);
            $table->index('required_course_id');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE course_prerequisites ADD CONSTRAINT course_prerequisites_one_rule_check CHECK (
                num_nonnulls(required_course_id, required_year_level, condition) = 1
            )
            SQL);
        DB::statement('ALTER TABLE course_prerequisites ADD CONSTRAINT course_prerequisites_not_self_check CHECK (required_course_id <> course_id)');
        DB::statement("ALTER TABLE course_prerequisites ADD CONSTRAINT course_prerequisites_type_check CHECK (type IN ('prerequisite', 'corequisite'))");
        DB::statement("ALTER TABLE course_prerequisites ADD CONSTRAINT course_prerequisites_corequisite_check CHECK (type = 'prerequisite' OR required_course_id IS NOT NULL)");
        DB::statement('ALTER TABLE course_prerequisites ADD CONSTRAINT course_prerequisites_year_level_check CHECK (required_year_level BETWEEN 1 AND 6)');
        DB::statement("ALTER TABLE course_prerequisites ADD CONSTRAINT course_prerequisites_condition_check CHECK (condition <> '' AND condition = btrim(condition))");

        // One year-standing rule per course at most.
        DB::statement('CREATE UNIQUE INDEX course_prerequisites_one_year_level_unique ON course_prerequisites (course_id) WHERE required_year_level IS NOT NULL');
    }

    public function down(): void
    {
        // Dropping the table also drops its check constraints, indexes and foreign keys.
        Schema::dropIfExists('course_prerequisites');
    }
};
