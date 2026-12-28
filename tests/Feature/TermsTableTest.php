<?php

/**
 * E2-S3-T1: checks the terms table.
 *
 * Needs PostgreSQL (the check constraints and the partial unique index are
 * PostgreSQL rules), and a separate test database: RefreshDatabase wipes the
 * database it runs on. See phpunit.xml: DB_DATABASE must point to the test database.
 */

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/** A valid row for raw inserts; override one field per test. */
function termRow(array $overrides = []): array
{
    return array_merge([
        'school_year' => '2027-2028',
        'semester' => 'first',
        'start_date' => '2027-08-09',
        'end_date' => '2027-12-18',
    ], $overrides);
}

it('has the columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('terms', [
        'id', 'school_year', 'semester', 'start_date', 'end_date',
        'is_active', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('saves a valid term and defaults it to inactive', function () {
    $id = DB::table('terms')->insertGetId(termRow());

    $row = DB::table('terms')->find($id);

    expect($row->school_year)->toBe('2027-2028')
        ->and($row->semester)->toBe('first')
        ->and($row->is_active)->toBeFalse();
});

it('accepts first, second and summer for the same school year', function () {
    DB::table('terms')->insert([
        termRow(['semester' => 'first', 'start_date' => '2027-08-09', 'end_date' => '2027-12-18']),
        termRow(['semester' => 'second', 'start_date' => '2028-01-10', 'end_date' => '2028-05-20']),
        termRow(['semester' => 'summer', 'start_date' => '2028-06-05', 'end_date' => '2028-07-15']),
    ]);

    expect(DB::table('terms')->count())->toBe(3);
});

it('rejects a semester other than first, second or summer', function () {
    DB::table('terms')->insert(termRow(['semester' => 'third']));
})->throws(QueryException::class);

it('rejects a school year that is not written as YYYY-YYYY', function (string $schoolYear) {
    DB::table('terms')->insert(termRow(['school_year' => $schoolYear]));
})->with(['2027', '27-28', '2027/2028', 'abcd-efgh'])->throws(QueryException::class);

it('rejects a school year whose second year is not the next year', function (string $schoolYear) {
    DB::table('terms')->insert(termRow(['school_year' => $schoolYear]));
})->with(['2027-2029', '2027-2027', '2028-2027'])->throws(QueryException::class);

it('rejects an end date on or before the start date', function (string $endDate) {
    DB::table('terms')->insert(termRow(['start_date' => '2027-08-09', 'end_date' => $endDate]));
})->with(['2027-08-09', '2027-08-01'])->throws(QueryException::class);

it('rejects the same school year and semester twice', function () {
    DB::table('terms')->insert(termRow());
    DB::table('terms')->insert(termRow());
})->throws(UniqueConstraintViolationException::class);

it('allows the same semester in different school years', function () {
    DB::table('terms')->insert(termRow(['school_year' => '2027-2028']));
    DB::table('terms')->insert(termRow([
        'school_year' => '2028-2029', 'start_date' => '2028-08-07', 'end_date' => '2028-12-16',
    ]));

    expect(DB::table('terms')->count())->toBe(2);
});

it('allows many inactive terms but only one active term', function () {
    DB::table('terms')->insert(termRow(['semester' => 'first', 'is_active' => true]));
    DB::table('terms')->insert(termRow([
        'semester' => 'second', 'start_date' => '2028-01-10', 'end_date' => '2028-05-20',
    ]));
    DB::table('terms')->insert(termRow([
        'semester' => 'summer', 'start_date' => '2028-06-05', 'end_date' => '2028-07-15',
    ]));

    expect(DB::table('terms')->where('is_active', true)->count())->toBe(1);

    DB::table('terms')->where('semester', 'second')->update(['is_active' => true]);
})->throws(UniqueConstraintViolationException::class);

it('can be rolled back and run again', function () {
    $file = glob(database_path('migrations/*_create_terms_table.php'))[0];

    Artisan::call('migrate:rollback', ['--path' => $file, '--realpath' => true]);
    expect(Schema::hasTable('terms'))->toBeFalse();

    Artisan::call('migrate', ['--path' => $file, '--realpath' => true]);
    expect(Schema::hasTable('terms'))->toBeTrue();

    DB::table('terms')->insert(termRow(['semester' => 'third']));
})->throws(QueryException::class);
