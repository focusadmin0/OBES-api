<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S3-T4: curriculum_courses table, which courses are in a curriculum, and when.
 *
 * Follows the team's Data Dictionary (Module 2: Academic Structure):
 *   curriculum_id  the curriculum
 *   course_id      the course
 *   year_level     year it is taken (1 to 5); generates offerings for each year's sections
 *   semester       first / second / summer, the same words as terms.semester
 *   map_code       the course's code on the curriculum map, e.g. M-01, P-27; the column
 *                  headers of the Course Analysis and the curriculum map (empty if it has none)
 *   sort_order     display order on the curriculum builder screen
 *
 * curriculum_course_po (the curriculum map, E2-S6) points here through curriculum_course_id.
 *
 * Rules:
 *   - a course appears at most once in a curriculum
 *   - year_level is 1 to 5, and semester is first, second or summer
 *   - map_code is written like M-01 or P-27 (capital letters, a dash, digits)
 *     and is unique within its curriculum
 *   - deleting a curriculum deletes its course list, but a course that is in
 *     any curriculum can't be deleted (mark it inactive instead)
 *
 * year_level can't be checked against programs.years from here (that needs another
 * table); the Curriculum API checks it when courses are added (E4-S4-T2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('curriculum_id')->constrained('curricula')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->restrictOnDelete();
            $table->unsignedSmallInteger('year_level');
            $table->string('semester', 10);
            $table->string('map_code', 10)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['curriculum_id', 'course_id']);
            $table->unique(['curriculum_id', 'map_code']);
            $table->index(['curriculum_id', 'year_level', 'semester']);
            $table->index('course_id');
        });

        DB::statement('ALTER TABLE curriculum_courses ADD CONSTRAINT curriculum_courses_year_level_check CHECK (year_level BETWEEN 1 AND 5)');
        DB::statement("ALTER TABLE curriculum_courses ADD CONSTRAINT curriculum_courses_semester_check CHECK (semester IN ('first', 'second', 'summer'))");
        DB::statement("ALTER TABLE curriculum_courses ADD CONSTRAINT curriculum_courses_map_code_check CHECK (map_code ~ '^[A-Z]{1,4}-[0-9]{1,3}$')");
    }

    public function down(): void
    {
        // Dropping the table also drops its check constraints, indexes and foreign keys.
        Schema::dropIfExists('curriculum_courses');
    }
};
