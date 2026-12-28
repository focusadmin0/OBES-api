<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S3-T2: departments table, one row per college or department (e.g. CET).
 *
 * Follows the team's Data Dictionary (Module 2: Academic Structure):
 *   code          short code, unique; shown in lists and room codes
 *   name          full name; headers on reports
 *   dean_user_id  the dean's user account; approves schedules and syllabi
 *   is_active     still in use; closed departments are hidden, not deleted
 *
 * programs, courses, faculty, schedules and institutional_outcomes point here
 * through department_id.
 *
 * Rules:
 *   - code and name can't be blank or start/end with spaces
 *   - deleting a user only clears dean_user_id; the department stays
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->foreignId('dean_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('dean_user_id');
        });

        DB::statement("ALTER TABLE departments ADD CONSTRAINT departments_code_check CHECK (code <> '' AND code = btrim(code))");
        DB::statement("ALTER TABLE departments ADD CONSTRAINT departments_name_check CHECK (name <> '' AND name = btrim(name))");
    }

    public function down(): void
    {
        // Dropping the table also drops its check constraints, indexes and foreign key.
        Schema::dropIfExists('departments');
    }
};
