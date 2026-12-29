<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S4-T2: faculty_trainings table (optional in the Data Dictionary), seminars and
 * trainings a faculty member attended.
 *
 * Follows the team's Data Dictionary (Module 3: People & Facilities). Every field feeds
 * the faculty development report (IQ-31), grouped per school year:
 *   faculty_id   the faculty member
 *   title        seminar or training title
 *   kind         seminar / workshop / congress / training
 *   level        local / national / international
 *   start_date,  when it ran (a one-day seminar has the same start and end date)
 *   end_date
 *   venue        where (optional)
 *   sponsor      sponsoring agency, e.g. IECEP, CHED XI (optional)
 *
 * Rules:
 *   - kind and level are one of the values above
 *   - title can't be blank, and title, venue and sponsor can't start/end with spaces
 *   - end_date is on or after start_date
 *   - deleting a faculty profile deletes its trainings
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faculty_trainings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id')->constrained('faculty')->cascadeOnDelete();
            $table->string('title', 255);
            $table->string('kind', 15);
            $table->string('level', 15);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('venue', 200)->nullable();
            $table->string('sponsor', 200)->nullable();
            $table->timestamps();

            // The IQ-31 report lists one faculty member's trainings by date.
            $table->index(['faculty_id', 'start_date']);
        });

        DB::statement("ALTER TABLE faculty_trainings ADD CONSTRAINT faculty_trainings_kind_check CHECK (kind IN ('seminar', 'workshop', 'congress', 'training'))");
        DB::statement("ALTER TABLE faculty_trainings ADD CONSTRAINT faculty_trainings_level_check CHECK (level IN ('local', 'national', 'international'))");
        DB::statement("ALTER TABLE faculty_trainings ADD CONSTRAINT faculty_trainings_title_check CHECK (title <> '' AND title = btrim(title))");
        DB::statement("ALTER TABLE faculty_trainings ADD CONSTRAINT faculty_trainings_venue_check CHECK (venue <> '' AND venue = btrim(venue))");
        DB::statement("ALTER TABLE faculty_trainings ADD CONSTRAINT faculty_trainings_sponsor_check CHECK (sponsor <> '' AND sponsor = btrim(sponsor))");
        DB::statement('ALTER TABLE faculty_trainings ADD CONSTRAINT faculty_trainings_dates_check CHECK (end_date >= start_date)');
    }

    public function down(): void
    {
        // Dropping the table also drops its check constraints, indexes and foreign key.
        Schema::dropIfExists('faculty_trainings');
    }
};
