<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S4-T4: sections table, a block of students who take classes together (e.g. BSCpE 1-A).
 *
 * Follows the team's Data Dictionary (Module 3: People & Facilities):
 *   term_id             the term the section exists in
 *   program_id          its program
 *   curriculum_id       the curriculum it follows; decides which offerings it gets
 *   year_level          year of the students (1 to 5, like curriculum_courses.year_level);
 *                       picks that year's courses from the curriculum
 *   name                section name, unique per term; schedules, kiosk, reports
 *   max_students        planned size; room capacity check
 *   adviser_faculty_id  class adviser (optional); contact person
 *
 * students, class_offerings, class_offering_sections, schedule_entries and lab_sanctions
 * point here through section_id.
 *
 * Rules:
 *   - the curriculum belongs to the section's program: (curriculum_id, program_id) must
 *     match a row in curricula. This migration adds the unique index on
 *     curricula (id, program_id) that the composite foreign key needs, instead of
 *     editing the curricula migration that is already merged.
 *   - name can't be blank or start/end with spaces, and is unique within a term
 *   - year_level is 1 to 5 and max_students is 1 to 200
 *   - a term, program or curriculum that still has sections can't be deleted;
 *     deleting the adviser's faculty profile only clears adviser_faculty_id
 *
 * (id, program_id) is unique here too, so students can check that their section is in
 * their own program (E2-S4-T4, students table).
 *
 * year_level can't be checked against programs.years from here (that needs another
 * table); the Sections API checks it (E4-S7-T1).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Lets sections and students point at (curriculum, program) pairs.
        DB::statement('CREATE UNIQUE INDEX curricula_id_program_id_unique ON curricula (id, program_id)');

        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained('terms')->restrictOnDelete();
            $table->foreignId('program_id')->constrained('programs')->restrictOnDelete();
            $table->unsignedBigInteger('curriculum_id');
            $table->unsignedSmallInteger('year_level');
            $table->string('name', 50);
            $table->unsignedSmallInteger('max_students')->default(40);
            $table->foreignId('adviser_faculty_id')->nullable()->constrained('faculty')->nullOnDelete();
            $table->timestamps();

            $table->foreign(['curriculum_id', 'program_id'], 'sections_curriculum_program_foreign')
                ->references(['id', 'program_id'])->on('curricula')->restrictOnDelete();
            $table->unique(['term_id', 'name']);
            $table->unique(['id', 'program_id']);
            // Generating offerings: one term's sections per program and year.
            $table->index(['term_id', 'program_id', 'year_level']);
            $table->index('curriculum_id');
            $table->index('adviser_faculty_id');
        });

        DB::statement("ALTER TABLE sections ADD CONSTRAINT sections_name_check CHECK (name <> '' AND name = btrim(name))");
        DB::statement('ALTER TABLE sections ADD CONSTRAINT sections_year_level_check CHECK (year_level BETWEEN 1 AND 5)');
        DB::statement('ALTER TABLE sections ADD CONSTRAINT sections_max_students_check CHECK (max_students BETWEEN 1 AND 200)');
    }

    public function down(): void
    {
        // Dropping the table also drops its check constraints, indexes and foreign keys.
        Schema::dropIfExists('sections');
        DB::statement('DROP INDEX IF EXISTS curricula_id_program_id_unique');
    }
};
