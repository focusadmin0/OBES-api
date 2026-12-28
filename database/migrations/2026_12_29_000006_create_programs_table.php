<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S3-T2: programs table, one row per degree program (e.g. BSCpE, BSECE).
 *
 * Follows the team's Data Dictionary (Module 2: Academic Structure):
 *   department_id  the owning department; groups programs and finds the dean
 *   code           short code, unique; section names (BSCpE 1-A) and reports
 *   name           full degree name; syllabus and report headers
 *   years          program length in years; limits year_level in sections and curricula
 *   chair_user_id  the program chair's user account; manages outcomes and mapping
 *   is_active      still offered; closed programs are hidden, not deleted
 *
 * curricula, sections, students, peos, program_outcomes and the attainment
 * tables point here through program_id.
 *
 * Rules:
 *   - every program belongs to exactly one department, and a department
 *     that still has programs can't be deleted (mark it inactive instead)
 *   - deleting a user only clears chair_user_id; the program stays
 *   - code and name can't be blank or start/end with spaces
 *   - years is 1 to 6
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->string('code', 20)->unique();
            $table->string('name', 200);
            $table->unsignedSmallInteger('years')->default(4);
            $table->foreignId('chair_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('department_id');
            $table->index('chair_user_id');
        });

        DB::statement("ALTER TABLE programs ADD CONSTRAINT programs_code_check CHECK (code <> '' AND code = btrim(code))");
        DB::statement("ALTER TABLE programs ADD CONSTRAINT programs_name_check CHECK (name <> '' AND name = btrim(name))");
        DB::statement('ALTER TABLE programs ADD CONSTRAINT programs_years_check CHECK (years BETWEEN 1 AND 6)');
    }

    public function down(): void
    {
        // Dropping the table also drops its check constraints, indexes and foreign keys.
        Schema::dropIfExists('programs');
    }
};
