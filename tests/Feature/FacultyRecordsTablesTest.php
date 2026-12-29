<?php

/**
 * E2-S4-T2: checks the faculty_degrees, faculty_licenses, faculty_assignments and
 * faculty_trainings tables.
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

/** Inserts a faculty profile (with a new faculty user and the CET department) and returns its id. */
function insertRecordsFaculty(): int
{
    $departmentId = DB::table('departments')->where('code', 'CET')->value('id')
        ?? DB::table('departments')->insertGetId(['code' => 'CET', 'name' => 'College of Engineering and Technology']);

    return DB::table('faculty')->insertGetId([
        'user_id' => User::factory()->faculty()->create()->id,
        'department_id' => $departmentId,
        'tenure' => 'permanent',
        'max_units' => 24,
        'max_hours_per_week' => 24,
    ]);
}

/** Inserts a term of school year 2027-2028 and returns its id. */
function insertRecordsTerm(string $semester = 'first'): int
{
    return DB::table('terms')->insertGetId([
        'school_year' => '2027-2028',
        'semester' => $semester,
        'start_date' => $semester === 'first' ? '2027-08-02' : '2028-01-08',
        'end_date' => $semester === 'first' ? '2027-12-18' : '2028-05-20',
    ]);
}

/** Inserts a degree and returns its id; override one field per test. */
function insertDegree(int $facultyId, array $overrides = []): int
{
    return DB::table('faculty_degrees')->insertGetId(array_merge([
        'faculty_id' => $facultyId,
        'level' => 'master',
        'field' => 'Master in Engineering-ECE',
        'school' => 'Sample State University',
        'status' => 'completed',
        'year_completed' => 2015,
    ], $overrides));
}

/** Inserts a license and returns its id; override one field per test. */
function insertLicense(int $facultyId, array $overrides = []): int
{
    return DB::table('faculty_licenses')->insertGetId(array_merge([
        'faculty_id' => $facultyId,
        'license_type' => 'Electronics Engineer',
        'license_no' => '0012345',
        'valid_until' => '2029-06-30',
    ], $overrides));
}

/** Inserts a non-teaching assignment and returns its id; override one field per test. */
function insertAssignment(int $facultyId, int $termId, array $overrides = []): int
{
    return DB::table('faculty_assignments')->insertGetId(array_merge([
        'faculty_id' => $facultyId,
        'term_id' => $termId,
        'role' => 'Program Head',
        'load_credit_hours' => 9,
    ], $overrides));
}

/** Inserts a training and returns its id; override one field per test. */
function insertTraining(int $facultyId, array $overrides = []): int
{
    return DB::table('faculty_trainings')->insertGetId(array_merge([
        'faculty_id' => $facultyId,
        'title' => 'Outcome-Based Education Workshop',
        'kind' => 'workshop',
        'level' => 'national',
        'start_date' => '2027-10-14',
        'end_date' => '2027-10-15',
    ], $overrides));
}

// ------------------------------------------------------------ faculty_degrees

it('has the degree columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('faculty_degrees', [
        'id', 'faculty_id', 'level', 'field', 'school', 'status', 'year_completed',
        'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('saves a completed degree and a candidate degree with no year', function () {
    $faculty = insertRecordsFaculty();

    $completed = DB::table('faculty_degrees')->find(insertDegree($faculty));
    $candidate = DB::table('faculty_degrees')->find(insertDegree($faculty, [
        'level' => 'doctorate', 'field' => 'Doctor of Engineering', 'status' => 'candidate', 'year_completed' => null,
    ]));

    expect($completed->status)->toBe('completed')
        ->and($completed->year_completed)->toBe(2015)
        ->and($candidate->status)->toBe('candidate')
        ->and($candidate->year_completed)->toBeNull();
});

it('rejects a level or status outside the lists', function (array $bad) {
    insertDegree(insertRecordsFaculty(), $bad);
})->with([
    'level associate' => [['level' => 'associate']],
    'status dropped' => [['status' => 'dropped']],
])->throws(QueryException::class);

it('ties year_completed to the status', function (array $bad) {
    insertDegree(insertRecordsFaculty(), $bad);
})->with([
    'completed, no year' => [['status' => 'completed', 'year_completed' => null]],
    'ongoing, with a year' => [['status' => 'ongoing', 'year_completed' => 2020]],
    'year 1949' => [['year_completed' => 1949]],
    'year 2101' => [['year_completed' => 2101]],
])->throws(QueryException::class);

it('rejects a blank or untrimmed field or school', function (array $bad) {
    insertDegree(insertRecordsFaculty(), $bad);
})->with([
    'blank field' => [['field' => '']],
    'spaced field' => [['field' => ' Master in Engineering-ECE']],
    'blank school' => [['school' => '']],
    'spaced school' => [['school' => 'Sample State University ']],
])->throws(QueryException::class);

it('rejects the same degree twice for one faculty member', function () {
    $faculty = insertRecordsFaculty();

    insertDegree($faculty);
    insertDegree($faculty, ['school' => 'Another University']);
})->throws(UniqueConstraintViolationException::class);

it('lets one faculty member hold two master\'s degrees in different fields', function () {
    $faculty = insertRecordsFaculty();

    insertDegree($faculty);
    insertDegree($faculty, ['field' => 'Master of Science in Computer Science']);

    expect(DB::table('faculty_degrees')->where('faculty_id', $faculty)->count())->toBe(2);
});

// ----------------------------------------------------------- faculty_licenses

it('has the license columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('faculty_licenses', [
        'id', 'faculty_id', 'license_type', 'license_no', 'valid_until', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('saves a license, with or without an expiry date', function () {
    $faculty = insertRecordsFaculty();

    $withExpiry = DB::table('faculty_licenses')->find(insertLicense($faculty));
    $noExpiry = DB::table('faculty_licenses')->find(insertLicense($faculty, [
        'license_type' => 'Certified Computer Engineer', 'license_no' => 'CCPE-0099', 'valid_until' => null,
    ]));

    expect($withExpiry->valid_until)->toBe('2029-06-30')
        ->and($noExpiry->valid_until)->toBeNull();
});

it('rejects the same license type twice for one faculty member', function () {
    $faculty = insertRecordsFaculty();

    insertLicense($faculty);
    insertLicense($faculty, ['license_no' => '0099999']);
})->throws(UniqueConstraintViolationException::class);

it('rejects one license number for two people', function () {
    insertLicense(insertRecordsFaculty());
    insertLicense(insertRecordsFaculty());
})->throws(UniqueConstraintViolationException::class);

it('rejects a blank or untrimmed license type or number', function (array $bad) {
    insertLicense(insertRecordsFaculty(), $bad);
})->with([
    'blank type' => [['license_type' => '']],
    'spaced type' => [['license_type' => 'Electronics Engineer ']],
    'blank number' => [['license_no' => '']],
    'spaced number' => [['license_no' => ' 0012345']],
])->throws(QueryException::class);

// -------------------------------------------------------- faculty_assignments

it('has the assignment columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('faculty_assignments', [
        'id', 'faculty_id', 'term_id', 'role', 'load_credit_hours', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('saves non-teaching assignments and keeps the same role in another term', function () {
    $faculty = insertRecordsFaculty();

    $row = DB::table('faculty_assignments')->find(insertAssignment($faculty, insertRecordsTerm('first'), ['load_credit_hours' => 9.75]));
    insertAssignment($faculty, insertRecordsTerm('second'));

    expect($row->role)->toBe('Program Head')
        ->and((float) $row->load_credit_hours)->toBe(9.75)
        ->and(DB::table('faculty_assignments')->where('faculty_id', $faculty)->count())->toBe(2);
});

it('defaults the load credit to zero', function () {
    $faculty = insertRecordsFaculty();
    $id = DB::table('faculty_assignments')->insertGetId([
        'faculty_id' => $faculty, 'term_id' => insertRecordsTerm(), 'role' => 'Adviser, Student Council',
    ]);

    expect((float) DB::table('faculty_assignments')->where('id', $id)->value('load_credit_hours'))->toBe(0.0);
});

it('rejects the same role twice for one faculty member in one term', function () {
    $faculty = insertRecordsFaculty();
    $term = insertRecordsTerm();

    insertAssignment($faculty, $term);
    insertAssignment($faculty, $term, ['load_credit_hours' => 3]);
})->throws(UniqueConstraintViolationException::class);

it('rejects a bad role or load credit', function (array $bad) {
    insertAssignment(insertRecordsFaculty(), insertRecordsTerm(), $bad);
})->with([
    'blank role' => [['role' => '']],
    'spaced role' => [['role' => 'Dean ']],
    'credit -1' => [['load_credit_hours' => -1]],
    'credit 40.25' => [['load_credit_hours' => 40.25]],
    'credit 3.10' => [['load_credit_hours' => 3.10]],
])->throws(QueryException::class);

it('requires a term that exists', function () {
    insertAssignment(insertRecordsFaculty(), 999999);
})->throws(QueryException::class);

it('blocks deleting a term that still has assignments', function () {
    $term = insertRecordsTerm();
    insertAssignment(insertRecordsFaculty(), $term);

    DB::table('terms')->where('id', $term)->delete();
})->throws(QueryException::class);

// ---------------------------------------------------------- faculty_trainings

it('has the training columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('faculty_trainings', [
        'id', 'faculty_id', 'title', 'kind', 'level', 'start_date', 'end_date',
        'venue', 'sponsor', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('saves a training, including a one-day seminar with no venue or sponsor', function () {
    $faculty = insertRecordsFaculty();

    $workshop = DB::table('faculty_trainings')->find(insertTraining($faculty, ['venue' => 'Davao City', 'sponsor' => 'CHED XI']));
    $seminar = DB::table('faculty_trainings')->find(insertTraining($faculty, [
        'title' => 'Research Ethics Seminar', 'kind' => 'seminar', 'level' => 'local',
        'start_date' => '2027-11-05', 'end_date' => '2027-11-05',
    ]));

    expect($workshop->sponsor)->toBe('CHED XI')
        ->and($seminar->start_date)->toBe($seminar->end_date)
        ->and($seminar->venue)->toBeNull();
});

it('accepts every kind and level in the Data Dictionary', function (string $kind, string $level) {
    $row = DB::table('faculty_trainings')->find(insertTraining(insertRecordsFaculty(), ['kind' => $kind, 'level' => $level]));

    expect($row->kind)->toBe($kind)->and($row->level)->toBe($level);
})->with([
    ['seminar', 'local'],
    ['workshop', 'national'],
    ['congress', 'international'],
    ['training', 'local'],
]);

it('rejects a bad kind, level, text or date range', function (array $bad) {
    insertTraining(insertRecordsFaculty(), $bad);
})->with([
    'kind webinar' => [['kind' => 'webinar']],
    'level regional' => [['level' => 'regional']],
    'blank title' => [['title' => '']],
    'spaced title' => [['title' => 'OBE Workshop ']],
    'blank venue' => [['venue' => '']],
    'spaced sponsor' => [['sponsor' => ' IECEP']],
    'ends before it starts' => [['start_date' => '2027-10-15', 'end_date' => '2027-10-14']],
])->throws(QueryException::class);

// ------------------------------------------------------- shared faculty rules

it('requires a faculty member that exists for every record', function (string $table) {
    match ($table) {
        'faculty_degrees' => insertDegree(999999),
        'faculty_licenses' => insertLicense(999999),
        'faculty_assignments' => insertAssignment(999999, insertRecordsTerm()),
        'faculty_trainings' => insertTraining(999999),
    };
})->with(['faculty_degrees', 'faculty_licenses', 'faculty_assignments', 'faculty_trainings'])
    ->throws(QueryException::class);

it('deletes all four kinds of records together with the faculty profile', function () {
    $faculty = insertRecordsFaculty();
    $other = insertRecordsFaculty();
    $term = insertRecordsTerm();

    insertDegree($faculty);
    insertLicense($faculty);
    insertAssignment($faculty, $term);
    insertTraining($faculty);
    insertDegree($other);

    DB::table('faculty')->where('id', $faculty)->delete();

    expect(DB::table('faculty_degrees')->count())->toBe(1)
        ->and(DB::table('faculty_licenses')->count())->toBe(0)
        ->and(DB::table('faculty_assignments')->count())->toBe(0)
        ->and(DB::table('faculty_trainings')->count())->toBe(0);
});

// ------------------------------------------------------------------ migration

it('can be rolled back and run again', function () {
    $files = [
        glob(database_path('migrations/*_create_faculty_degrees_table.php'))[0],
        glob(database_path('migrations/*_create_faculty_licenses_table.php'))[0],
        glob(database_path('migrations/*_create_faculty_assignments_table.php'))[0],
        glob(database_path('migrations/*_create_faculty_trainings_table.php'))[0],
    ];
    $tables = ['faculty_degrees', 'faculty_licenses', 'faculty_assignments', 'faculty_trainings'];

    Artisan::call('migrate:rollback', ['--path' => $files, '--realpath' => true]);
    foreach ($tables as $table) {
        expect(Schema::hasTable($table))->toBeFalse();
    }

    Artisan::call('migrate', ['--path' => $files, '--realpath' => true]);
    foreach ($tables as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }

    insertDegree(insertRecordsFaculty(), ['status' => 'ongoing']);
})->throws(QueryException::class);
