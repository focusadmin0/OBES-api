<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S4-T3: rooms table, the classrooms and labs.
 *
 * Follows the team's Data Dictionary (Module 3: People & Facilities):
 *   building_id  the building; the kiosk shows where the room is
 *   code         room code, unique (e.g. MH501); schedules and kiosk search
 *   name         friendly name (e.g. Computer Lab 1); optional, display only
 *   aliases      other spellings found in old loading sheets, e.g. ["SMART", "Smart Lab"];
 *                a JSON list of strings, used to match rooms when importing (E4-S11)
 *   room_type    lecture / lab / special (e.g. gym, field); lab classes only in lab rooms
 *   lab_type     kind of lab, e.g. electronics, computer, network, drawing, physics,
 *                chemistry; checked against courses.required_lab_type and used for the
 *                teaching labs list (IQ-33). Empty for lecture rooms, and for a general lab
 *   capacity     seats (40 in a standard classroom); the class size must fit
 *   floor        floor number for kiosk directions (0 = ground, negative = basement)
 *   is_active    usable this term; rooms under repair are hidden, not deleted
 *
 * schedule_entries, lab_bookings, equipment, lab_issue_reports, assistant_shifts and
 * faculty_preferences point here through room_id.
 *
 * Rules:
 *   - code can't be blank and name can't be blank when given; neither starts/ends with spaces
 *   - room_type is lecture, lab or special
 *   - lab_type is only set on a lab, and is written in lowercase with underscores
 *     (e.g. computer, electronics), the same way as courses.required_lab_type
 *   - aliases is a JSON list of strings, none blank or starting/ending with spaces
 *     (an empty list when there are none)
 *   - capacity is 1 to 1000, floor is -2 to 30 when given
 *   - a building that still has rooms can't be deleted
 *
 * The same alias on two rooms would make an import ambiguous, but a single-row rule
 * can't see other rows; the importer reports it (E4-S11-T1). Aliases are matched
 * ignoring case there too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('building_id')->constrained('buildings')->restrictOnDelete();
            $table->string('code', 30)->unique();
            $table->string('name', 100)->nullable();
            $table->jsonb('aliases')->default(new Expression("'[]'::jsonb"));
            $table->string('room_type', 15)->default('lecture');
            $table->string('lab_type', 30)->nullable();
            $table->unsignedSmallInteger('capacity')->default(40);
            $table->smallInteger('floor')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('building_id');
            // The scheduler looks up free rooms of one type (and lab type).
            $table->index(['room_type', 'lab_type', 'is_active']);
        });

        DB::statement("ALTER TABLE rooms ADD CONSTRAINT rooms_code_check CHECK (code <> '' AND code = btrim(code))");
        DB::statement("ALTER TABLE rooms ADD CONSTRAINT rooms_name_check CHECK (name <> '' AND name = btrim(name))");
        DB::statement("ALTER TABLE rooms ADD CONSTRAINT rooms_room_type_check CHECK (room_type IN ('lecture', 'lab', 'special'))");
        DB::statement(<<<'SQL'
            ALTER TABLE rooms ADD CONSTRAINT rooms_lab_type_check CHECK (
                lab_type IS NULL
                OR (lab_type ~ '^[a-z][a-z0-9_]*$' AND room_type = 'lab')
            )
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE rooms ADD CONSTRAINT rooms_aliases_check CHECK (
                jsonb_typeof(aliases) = 'array'
                AND NOT jsonb_path_exists(aliases, '$[*] ? (@.type() != "string")')
                AND NOT jsonb_path_exists(aliases, '$[*] ? (@ like_regex "^\\s*$|^\\s|\\s$")')
            )
            SQL);
        DB::statement('ALTER TABLE rooms ADD CONSTRAINT rooms_capacity_check CHECK (capacity BETWEEN 1 AND 1000)');
        DB::statement('ALTER TABLE rooms ADD CONSTRAINT rooms_floor_check CHECK (floor BETWEEN -2 AND 30)');

        // Fast "which room is called X?" lookups when importing old loading sheets.
        DB::statement('CREATE INDEX rooms_aliases_gin ON rooms USING gin (aliases)');
    }

    public function down(): void
    {
        // Dropping the table also drops its check constraints, indexes and foreign key.
        Schema::dropIfExists('rooms');
    }
};
