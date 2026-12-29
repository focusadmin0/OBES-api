<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S4-T2: faculty_degrees table, the degrees a faculty member holds or is taking.
 *
 * Follows the team's Data Dictionary (Module 3: People & Facilities):
 *   faculty_id      the faculty member
 *   level           bachelor / master / doctorate; the faculty profile columns and the
 *                   share of master's and doctoral holders (IQ-28)
 *   field           degree name, e.g. Master in Engineering-ECE
 *   school          where it was earned
 *   status          completed / candidate / ongoing; shows "candidate for graduation"
 *                   entries correctly on the profile
 *   year_completed  year finished; empty while still candidate or ongoing
 *
 * Rules:
 *   - level and status are one of the values above
 *   - field and school can't be blank or start/end with spaces
 *   - a completed degree has a year_completed (1950 to 2100); a candidate or ongoing
 *     degree has none
 *   - the same degree (level + field) is listed once per faculty member
 *   - deleting a faculty profile deletes its degrees
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faculty_degrees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id')->constrained('faculty')->cascadeOnDelete();
            $table->string('level', 15);
            $table->string('field', 200);
            $table->string('school', 200);
            $table->string('status', 15)->default('completed');
            $table->unsignedSmallInteger('year_completed')->nullable();
            $table->timestamps();

            $table->unique(['faculty_id', 'level', 'field']);
            // Counting master's and doctoral holders for IQ-28.
            $table->index(['level', 'status']);
        });

        DB::statement("ALTER TABLE faculty_degrees ADD CONSTRAINT faculty_degrees_level_check CHECK (level IN ('bachelor', 'master', 'doctorate'))");
        DB::statement("ALTER TABLE faculty_degrees ADD CONSTRAINT faculty_degrees_status_check CHECK (status IN ('completed', 'candidate', 'ongoing'))");
        DB::statement("ALTER TABLE faculty_degrees ADD CONSTRAINT faculty_degrees_field_check CHECK (field <> '' AND field = btrim(field))");
        DB::statement("ALTER TABLE faculty_degrees ADD CONSTRAINT faculty_degrees_school_check CHECK (school <> '' AND school = btrim(school))");
        DB::statement(<<<'SQL'
            ALTER TABLE faculty_degrees ADD CONSTRAINT faculty_degrees_year_check CHECK (
                (status = 'completed') = (year_completed IS NOT NULL)
                AND (year_completed IS NULL OR year_completed BETWEEN 1950 AND 2100)
            )
            SQL);
    }

    public function down(): void
    {
        // Dropping the table also drops its check constraints, indexes and foreign key.
        Schema::dropIfExists('faculty_degrees');
    }
};
