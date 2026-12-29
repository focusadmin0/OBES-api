<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S4-T2: faculty_assignments table, non-teaching roles that take time from teaching.
 *
 * Follows the team's Data Dictionary (Module 3: People & Facilities):
 *   faculty_id         the faculty member
 *   term_id            term of the assignment
 *   role               e.g. Program Head, Dean, Research Coordinator; "Non-teaching
 *                      assignment" on the faculty profile (IQ-28)
 *   load_credit_hours  hours a week it counts as load; lowers the teaching hours the
 *                      scheduler allows (faculty.max_hours_per_week minus these)
 *
 * Rules:
 *   - role can't be blank or start/end with spaces
 *   - load_credit_hours is 0 to 40, in 15-minute steps (0.25 h) like faculty loads
 *   - the same role is listed once per faculty member per term
 *   - deleting a faculty profile deletes its assignments, but a term that still has
 *     assignments can't be deleted (they are the load history for that term)
 *
 * That a faculty member's credits don't exceed their max_hours_per_week needs other
 * rows and tables, so the Faculty API checks it (E4-S5-T4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faculty_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id')->constrained('faculty')->cascadeOnDelete();
            $table->foreignId('term_id')->constrained('terms')->restrictOnDelete();
            $table->string('role', 100);
            $table->decimal('load_credit_hours', 4, 2)->default(0);
            $table->timestamps();

            $table->unique(['faculty_id', 'term_id', 'role']);
            // The scheduler adds up one term's credits per faculty member.
            $table->index('term_id');
        });

        DB::statement("ALTER TABLE faculty_assignments ADD CONSTRAINT faculty_assignments_role_check CHECK (role <> '' AND role = btrim(role))");
        DB::statement(<<<'SQL'
            ALTER TABLE faculty_assignments ADD CONSTRAINT faculty_assignments_load_check CHECK (
                load_credit_hours BETWEEN 0 AND 40
                AND load_credit_hours * 4 = trunc(load_credit_hours * 4)
            )
            SQL);
    }

    public function down(): void
    {
        // Dropping the table also drops its check constraints, indexes and foreign keys.
        Schema::dropIfExists('faculty_assignments');
    }
};
