<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S4-T2: faculty_licenses table, professional licenses (PRC) a faculty member holds.
 *
 * Follows the team's Data Dictionary (Module 3: People & Facilities):
 *   faculty_id    the faculty member
 *   license_type  e.g. Electronics Engineer, Certified Computer Engineer; shows
 *                 "Licensed" on the profile and feeds CHED faculty rules
 *   license_no    license number, for verification
 *   valid_until   expiry date, for a warning before it lapses (empty = not recorded)
 *
 * Rules:
 *   - license_type and license_no can't be blank or start/end with spaces
 *   - one row per license type per faculty member: a renewal updates valid_until
 *   - a license number belongs to one person per license type
 *   - deleting a faculty profile deletes its licenses
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faculty_licenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id')->constrained('faculty')->cascadeOnDelete();
            $table->string('license_type', 100);
            $table->string('license_no', 30);
            $table->date('valid_until')->nullable();
            $table->timestamps();

            $table->unique(['faculty_id', 'license_type']);
            $table->unique(['license_type', 'license_no']);
            // "Which licenses lapse soon?" lookups.
            $table->index('valid_until');
        });

        DB::statement("ALTER TABLE faculty_licenses ADD CONSTRAINT faculty_licenses_type_check CHECK (license_type <> '' AND license_type = btrim(license_type))");
        DB::statement("ALTER TABLE faculty_licenses ADD CONSTRAINT faculty_licenses_no_check CHECK (license_no <> '' AND license_no = btrim(license_no))");
    }

    public function down(): void
    {
        // Dropping the table also drops its check constraints, indexes and foreign key.
        Schema::dropIfExists('faculty_licenses');
    }
};
