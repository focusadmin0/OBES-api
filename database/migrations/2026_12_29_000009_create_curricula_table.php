<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S3-T4: curricula table, a versioned plan of study for a program (e.g. BSCpE-2023).
 *
 * Follows the team's Data Dictionary (Module 2: Academic Structure):
 *   program_id             the program
 *   code                   version code, unique; picks the right curriculum for a section or student
 *   name                   display name for lists and reports
 *   effective_school_year  first school year it applies to, written like terms.school_year (2027-2028)
 *   status                 draft / active / retired; only active curricula generate offerings
 *
 * A program can have several active curricula at once (older batches keep the
 * curriculum they started with), but only one per effective school year.
 *
 * Rules:
 *   - code and name can't be blank or start/end with spaces
 *   - effective_school_year looks like YYYY-YYYY and the second year is the first year + 1
 *   - status is draft, active or retired, and a new curriculum starts as draft
 *   - a program that still has curricula can't be deleted (mark it inactive instead)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curricula', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained('programs')->restrictOnDelete();
            $table->string('code', 30)->unique();
            $table->string('name', 200);
            $table->string('effective_school_year', 9);
            $table->string('status', 10)->default('draft');
            $table->timestamps();

            $table->unique(['program_id', 'effective_school_year']);
            $table->index('status');
        });

        DB::statement("ALTER TABLE curricula ADD CONSTRAINT curricula_code_check CHECK (code <> '' AND code = btrim(code))");
        DB::statement("ALTER TABLE curricula ADD CONSTRAINT curricula_name_check CHECK (name <> '' AND name = btrim(name))");
        DB::statement(<<<'SQL'
            ALTER TABLE curricula ADD CONSTRAINT curricula_effective_school_year_check CHECK (
                CASE
                    WHEN effective_school_year ~ '^[0-9]{4}-[0-9]{4}$'
                        THEN split_part(effective_school_year, '-', 2)::int = split_part(effective_school_year, '-', 1)::int + 1
                    ELSE false
                END
            )
            SQL);
        DB::statement("ALTER TABLE curricula ADD CONSTRAINT curricula_status_check CHECK (status IN ('draft', 'active', 'retired'))");
    }

    public function down(): void
    {
        // Dropping the table also drops its check constraints, indexes and foreign key.
        Schema::dropIfExists('curricula');
    }
};
