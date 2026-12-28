<?php

/**
 * E2-S3-T2: checks the departments and programs tables.
 *
 * Needs PostgreSQL (the check constraints are PostgreSQL rules), and a
 * separate test database: RefreshDatabase wipes the database it runs on.
 * See phpunit.xml: DB_DATABASE must point to the test database.
 */

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/** Inserts a department and returns its id; override one field per test. */
function insertDepartment(array $overrides = []): int
{
    return DB::table('departments')->insertGetId(array_merge([
        'code' => 'CET',
        'name' => 'College of Engineering and Technology',
    ], $overrides));
}

/** A valid program row for raw inserts; override one field per test. */
function programRow(int $departmentId, array $overrides = []): array
{
    return array_merge([
        'department_id' => $departmentId,
        'code' => 'BSCpE',
        'name' => 'Bachelor of Science in Computer Engineering',
    ], $overrides);
}

// ---------------------------------------------------------------- departments

it('has the department columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('departments', [
        'id', 'code', 'name', 'dean_user_id', 'is_active', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('saves a department with no dean yet and defaults it to active', function () {
    $row = DB::table('departments')->find(insertDepartment());

    expect($row->code)->toBe('CET')
        ->and($row->dean_user_id)->toBeNull()
        ->and($row->is_active)->toBeTrue();
});

it('rejects a duplicate department code', function () {
    insertDepartment();
    insertDepartment(['name' => 'Another College']);
})->throws(UniqueConstraintViolationException::class);

it('rejects a blank or untrimmed department code or name', function (array $bad) {
    insertDepartment($bad);
})->with([
    'blank code' => [['code' => '']],
    'spaced code' => [['code' => ' CET ']],
    'blank name' => [['name' => '']],
    'spaced name' => [['name' => 'College of Engineering ']],
])->throws(QueryException::class);

it('rejects a dean who is not a user', function () {
    insertDepartment(['dean_user_id' => 999999]);
})->throws(QueryException::class);

it('clears dean_user_id but keeps the department when the dean user is deleted', function () {
    $dean = User::factory()->create();
    $id = insertDepartment(['dean_user_id' => $dean->id]);

    $dean->delete();

    expect(DB::table('departments')->find($id)->dean_user_id)->toBeNull();
});

// ------------------------------------------------------------------- programs

it('has the program columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('programs', [
        'id', 'department_id', 'code', 'name', 'years', 'chair_user_id',
        'is_active', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('saves a program and defaults it to 4 years and active', function () {
    $id = DB::table('programs')->insertGetId(programRow(insertDepartment()));

    $row = DB::table('programs')->find($id);

    expect($row->code)->toBe('BSCpE')
        ->and($row->years)->toBe(4)
        ->and($row->chair_user_id)->toBeNull()
        ->and($row->is_active)->toBeTrue();
});

it('lets one department own several programs', function () {
    $cet = insertDepartment();

    DB::table('programs')->insert([
        programRow($cet, ['code' => 'BSCpE']),
        programRow($cet, ['code' => 'BSECE', 'name' => 'Bachelor of Science in Electronics Engineering']),
    ]);

    expect(DB::table('programs')->where('department_id', $cet)->count())->toBe(2);
});

it('requires a department', function () {
    DB::table('programs')->insert(programRow(insertDepartment(), ['department_id' => null]));
})->throws(QueryException::class);

it('rejects a department that does not exist', function () {
    DB::table('programs')->insert(programRow(999999));
})->throws(QueryException::class);

it('rejects a duplicate program code', function () {
    $cet = insertDepartment();

    DB::table('programs')->insert(programRow($cet));
    DB::table('programs')->insert(programRow($cet, ['name' => 'Another Program']));
})->throws(UniqueConstraintViolationException::class);

it('rejects a blank or untrimmed program code or name', function (array $bad) {
    DB::table('programs')->insert(programRow(insertDepartment(), $bad));
})->with([
    'blank code' => [['code' => '']],
    'spaced code' => [['code' => 'BSCpE ']],
    'blank name' => [['name' => '']],
    'spaced name' => [['name' => ' Bachelor of Science']],
])->throws(QueryException::class);

it('rejects a program length outside 1 to 6 years', function (int $years) {
    DB::table('programs')->insert(programRow(insertDepartment(), ['years' => $years]));
})->with([0, 7])->throws(QueryException::class);

it('blocks deleting a department that still has programs', function () {
    $cet = insertDepartment();
    DB::table('programs')->insert(programRow($cet));

    DB::table('departments')->where('id', $cet)->delete();
})->throws(QueryException::class);

it('clears chair_user_id but keeps the program when the chair user is deleted', function () {
    $chair = User::factory()->create();
    $id = DB::table('programs')->insertGetId(programRow(insertDepartment(), ['chair_user_id' => $chair->id]));

    $chair->delete();

    expect(DB::table('programs')->find($id)->chair_user_id)->toBeNull();
});

// ------------------------------------------------------------------ migration

it('can be rolled back and run again', function () {
    $files = [
        glob(database_path('migrations/*_create_departments_table.php'))[0],
        glob(database_path('migrations/*_create_programs_table.php'))[0],
    ];

    Artisan::call('migrate:rollback', ['--path' => $files, '--realpath' => true]);
    expect(Schema::hasTable('programs'))->toBeFalse()
        ->and(Schema::hasTable('departments'))->toBeFalse();

    Artisan::call('migrate', ['--path' => $files, '--realpath' => true]);
    expect(Schema::hasTable('departments'))->toBeTrue()
        ->and(Schema::hasTable('programs'))->toBeTrue();

    DB::table('programs')->insert(programRow(insertDepartment(), ['years' => 9]));
})->throws(QueryException::class);
