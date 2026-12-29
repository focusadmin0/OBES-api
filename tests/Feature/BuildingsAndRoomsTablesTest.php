<?php

/**
 * E2-S4-T3: checks the buildings and rooms tables.
 *
 * Needs PostgreSQL (the check constraints are PostgreSQL rules), and a
 * separate test database: RefreshDatabase wipes the database it runs on.
 * See phpunit.xml: DB_DATABASE must point to the test database.
 */

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/** Inserts (or finds) a building and returns its id; override one field per test. */
function insertBuilding(array $overrides = []): int
{
    $row = array_merge(['code' => 'MH', 'name' => 'Main Hall'], $overrides);

    return DB::table('buildings')->where('code', $row['code'])->value('id')
        ?? DB::table('buildings')->insertGetId($row);
}

/** Inserts a room and returns its id; override one field per test (aliases as a PHP array). */
function insertRoom(array $overrides = []): int
{
    $row = array_merge([
        'building_id' => $overrides['building_id'] ?? insertBuilding(),
        'code' => 'MH501',
    ], $overrides);

    if (array_key_exists('aliases', $row) && is_array($row['aliases'])) {
        $row['aliases'] = json_encode($row['aliases']);
    }

    return DB::table('rooms')->insertGetId($row);
}

// ------------------------------------------------------------------ buildings

it('has the building columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('buildings', ['id', 'code', 'name', 'created_at', 'updated_at']))->toBeTrue();
});

it('saves a building', function () {
    $row = DB::table('buildings')->find(insertBuilding(['code' => 'EB', 'name' => 'Engineering Building']));

    expect($row->code)->toBe('EB')->and($row->name)->toBe('Engineering Building');
});

it('rejects a duplicate building code', function () {
    DB::table('buildings')->insert(['code' => 'MH', 'name' => 'Main Hall']);
    DB::table('buildings')->insert(['code' => 'MH', 'name' => 'Mabini Hall']);
})->throws(UniqueConstraintViolationException::class);

it('rejects a blank or untrimmed building code or name', function (array $bad) {
    DB::table('buildings')->insert(array_merge(['code' => 'MH', 'name' => 'Main Hall'], $bad));
})->with([
    'blank code' => [['code' => '']],
    'spaced code' => [['code' => 'MH ']],
    'blank name' => [['name' => '']],
    'spaced name' => [['name' => ' Main Hall']],
])->throws(QueryException::class);

it('blocks deleting a building that still has rooms', function () {
    $building = insertBuilding();
    insertRoom(['building_id' => $building]);

    DB::table('buildings')->where('id', $building)->delete();
})->throws(QueryException::class);

it('lets an empty building be deleted', function () {
    $building = insertBuilding();

    DB::table('buildings')->where('id', $building)->delete();

    expect(DB::table('buildings')->count())->toBe(0);
});

// ---------------------------------------------------------------------- rooms

it('has the room columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('rooms', [
        'id', 'building_id', 'code', 'name', 'aliases', 'room_type', 'lab_type',
        'capacity', 'floor', 'is_active', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('saves a lecture room with the defaults', function () {
    $row = DB::table('rooms')->find(insertRoom());

    expect($row->code)->toBe('MH501')
        ->and($row->name)->toBeNull()
        ->and(json_decode($row->aliases, true))->toBe([])
        ->and($row->room_type)->toBe('lecture')
        ->and($row->lab_type)->toBeNull()
        ->and($row->capacity)->toBe(40)
        ->and($row->floor)->toBeNull()
        ->and($row->is_active)->toBeTrue();
});

it('saves a computer lab with its aliases from old loading sheets', function () {
    $row = DB::table('rooms')->find(insertRoom([
        'code' => 'EB301',
        'name' => 'Computer Lab 1',
        'aliases' => ['SMART', 'Smart Lab'],
        'room_type' => 'lab',
        'lab_type' => 'computer',
        'capacity' => 35,
        'floor' => 3,
    ]));

    expect(json_decode($row->aliases, true))->toBe(['SMART', 'Smart Lab'])
        ->and($row->room_type)->toBe('lab')
        ->and($row->lab_type)->toBe('computer')
        ->and($row->capacity)->toBe(35)
        ->and($row->floor)->toBe(3);
});

it('finds a room by one of its aliases', function () {
    insertRoom(['code' => 'EB301', 'aliases' => ['SMART', 'Smart Lab']]);
    insertRoom(['code' => 'EB302', 'aliases' => ['Net Lab']]);

    $code = DB::table('rooms')->whereJsonContains('aliases', 'Smart Lab')->value('code');

    expect($code)->toBe('EB301');
});

it('lets a lab have no lab type (a general lab) and a special room exist', function () {
    insertRoom(['code' => 'EB200', 'room_type' => 'lab']);
    insertRoom(['code' => 'GYM', 'room_type' => 'special', 'capacity' => 500, 'floor' => 0]);

    expect(DB::table('rooms')->count())->toBe(2);
});

it('rejects a duplicate room code', function () {
    insertRoom(['code' => 'MH501']);
    insertRoom(['code' => 'MH501']);
})->throws(UniqueConstraintViolationException::class);

it('rejects a room type outside the list', function () {
    insertRoom(['room_type' => 'office']);
})->throws(QueryException::class);

it('only allows a lowercase lab type, and only on a lab', function (array $bad) {
    insertRoom($bad);
})->with([
    'lab type on a lecture room' => [['room_type' => 'lecture', 'lab_type' => 'computer']],
    'lab type on a special room' => [['room_type' => 'special', 'lab_type' => 'computer']],
    'capital letters' => [['room_type' => 'lab', 'lab_type' => 'Computer']],
    'spaces' => [['room_type' => 'lab', 'lab_type' => 'computer lab']],
    'blank' => [['room_type' => 'lab', 'lab_type' => '']],
])->throws(QueryException::class);

it('rejects aliases that are not a list of clean strings', function (string $aliases) {
    insertRoom(['aliases' => $aliases]);
})->with([
    'an object' => ['{"a": "SMART"}'],
    'a plain string' => ['"SMART"'],
    'a number in the list' => ['["SMART", 5]'],
    'a blank alias' => ['["SMART", ""]'],
    'a spaces-only alias' => ['["   "]'],
    'a leading space' => ['[" SMART"]'],
    'a trailing space' => ['["SMART "]'],
])->throws(QueryException::class);

it('rejects a blank or untrimmed room code or name', function (array $bad) {
    insertRoom($bad);
})->with([
    'blank code' => [['code' => '']],
    'spaced code' => [['code' => ' MH501']],
    'blank name' => [['name' => '']],
    'spaced name' => [['name' => 'Computer Lab 1 ']],
])->throws(QueryException::class);

it('rejects a capacity or floor out of range', function (array $bad) {
    insertRoom($bad);
})->with([
    'capacity 0' => [['capacity' => 0]],
    'capacity 1001' => [['capacity' => 1001]],
    'floor -3' => [['floor' => -3]],
    'floor 31' => [['floor' => 31]],
])->throws(QueryException::class);

it('requires a building that exists', function () {
    insertRoom(['building_id' => 999999]);
})->throws(QueryException::class);

// ------------------------------------------------------------------ migration

it('can be rolled back and run again', function () {
    $files = [
        glob(database_path('migrations/*_create_buildings_table.php'))[0],
        glob(database_path('migrations/*_create_rooms_table.php'))[0],
    ];

    Artisan::call('migrate:rollback', ['--path' => $files, '--realpath' => true]);
    expect(Schema::hasTable('rooms'))->toBeFalse()
        ->and(Schema::hasTable('buildings'))->toBeFalse();

    Artisan::call('migrate', ['--path' => $files, '--realpath' => true]);
    expect(Schema::hasTable('buildings'))->toBeTrue()
        ->and(Schema::hasTable('rooms'))->toBeTrue();

    insertRoom(['room_type' => 'lecture', 'lab_type' => 'computer']);
})->throws(QueryException::class);
