<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S4-T3: buildings table, the campus buildings.
 *
 * Follows the team's Data Dictionary (Module 3: People & Facilities):
 *   code  short code, unique (e.g. MH); used in room codes and kiosk directions
 *   name  full name; shown by the kiosk room finder
 *
 * rooms points here through building_id.
 *
 * Rules:
 *   - code and name can't be blank or start/end with spaces
 *   - a building that still has rooms can't be deleted
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buildings', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->timestamps();
        });

        DB::statement("ALTER TABLE buildings ADD CONSTRAINT buildings_code_check CHECK (code <> '' AND code = btrim(code))");
        DB::statement("ALTER TABLE buildings ADD CONSTRAINT buildings_name_check CHECK (name <> '' AND name = btrim(name))");
    }

    public function down(): void
    {
        // Dropping the table also drops its check constraints and indexes.
        Schema::dropIfExists('buildings');
    }
};
