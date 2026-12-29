<?php

/**
 * E2-S4-T1: checks the faculty, faculty_courses and faculty_availability tables.
 *
 * Needs PostgreSQL (the check and exclusion constraints are PostgreSQL rules), and a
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

/** Inserts (or finds) the CET department and returns its id. */
function insertFacultyDepartment(string $code = 'CET'): int
{
    return DB::table('departments')->where('code', $code)->value('id')
        ?? DB::table('departments')->insertGetId(['code' => $code, 'name' => "Department {$code}"]);
}

/** Inserts a faculty profile (with a new faculty user) and returns its id; override one field per test. */
function insertFaculty(array $overrides = []): int
{
    return DB::table('faculty')->insertGetId(array_merge([
        'user_id' => $overrides['user_id'] ?? User::factory()->faculty()->create()->id,
        'department_id' => insertFacultyDepartment(),
        'employee_no' => null,
        'tenure' => 'permanent',
        'max_units' => 24,
        'max_hours_per_week' => 24,
    ], $overrides));
}

/** Inserts a course and returns its id. */
function insertTeachableCourse(string $code = 'CpE 111'): int
{
    return DB::table('courses')->insertGetId([
        'code' => $code,
        'title' => "Course {$code}",
        'category' => 'professional',
        'lec_units' => 3,
        'lec_hours_per_week' => 3,
    ]);
}

/** Inserts a term of school year 2027-2028 and returns its id. */
function insertFacultyTerm(string $semester = 'first'): int
{
    return DB::table('terms')->insertGetId([
        'school_year' => '2027-2028',
        'semester' => $semester,
        'start_date' => $semester === 'first' ? '2027-08-02' : '2028-01-08',
        'end_date' => $semester === 'first' ? '2027-12-18' : '2028-05-20',
    ]);
}

/** Inserts an availability window and returns its id; override one field per test. */
function insertAvailability(int $facultyId, array $overrides = []): int
{
    return DB::table('faculty_availability')->insertGetId(array_merge([
        'faculty_id' => $facultyId,
        'term_id' => null,
        'day_of_week' => 1,
        'start_time' => '07:30',
        'end_time' => '12:00',
        'availability' => 'available',
    ], $overrides));
}

// -------------------------------------------------------------------- faculty

it('has the faculty columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('faculty', [
        'id', 'user_id', 'employee_no', 'department_id', 'academic_rank', 'tenure',
        'employment_type', 'institution_status', 'max_units', 'max_hours_per_week',
        'specialization', 'is_active', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('saves a faculty profile and defaults it to full time and active', function () {
    $row = DB::table('faculty')->find(insertFaculty([
        'employee_no' => 'E-0001',
        'academic_rank' => 'RF5',
        'max_hours_per_week' => 24.5,
    ]));

    expect($row->employee_no)->toBe('E-0001')
        ->and($row->academic_rank)->toBe('RF5')
        ->and($row->tenure)->toBe('permanent')
        ->and($row->employment_type)->toBe('full_time')
        ->and($row->institution_status)->toBe('full_time')
        ->and($row->max_units)->toBe(24)
        ->and((float) $row->max_hours_per_week)->toBe(24.5)
        ->and($row->is_active)->toBeTrue();
});

it('lets several part-timers have no employee number yet', function () {
    insertFaculty(['tenure' => 'non_permanent', 'employment_type' => 'part_time', 'institution_status' => 'part_time', 'max_units' => 6, 'max_hours_per_week' => 6]);
    insertFaculty(['tenure' => 'non_permanent', 'employment_type' => 'adjunct', 'institution_status' => 'affiliate', 'max_units' => 3, 'max_hours_per_week' => 3]);

    expect(DB::table('faculty')->whereNull('employee_no')->count())->toBe(2);
});

it('rejects a second faculty profile for the same user', function () {
    $user = User::factory()->faculty()->create();

    insertFaculty(['user_id' => $user->id]);
    insertFaculty(['user_id' => $user->id]);
})->throws(UniqueConstraintViolationException::class);

it('rejects a duplicate employee number', function () {
    insertFaculty(['employee_no' => 'E-0001']);
    insertFaculty(['employee_no' => 'E-0001']);
})->throws(UniqueConstraintViolationException::class);

it('rejects a tenure, employment type or institution status outside the lists', function (array $bad) {
    insertFaculty($bad);
})->with([
    'tenure tenured' => [['tenure' => 'tenured']],
    'employment contract' => [['employment_type' => 'contract']],
    'institution adjunct' => [['institution_status' => 'adjunct']],
])->throws(QueryException::class);

it('accepts every tenure, employment type and institution status in the Data Dictionary', function (string $tenure, string $employment, string $institution) {
    $row = DB::table('faculty')->find(insertFaculty([
        'tenure' => $tenure,
        'employment_type' => $employment,
        'institution_status' => $institution,
    ]));

    expect($row->tenure)->toBe($tenure);
})->with([
    ['permanent', 'full_time', 'full_time'],
    ['non_permanent', 'part_time', 'part_time'],
    ['non_permanent', 'adjunct', 'affiliate'],
]);

it('rejects a maximum load out of range or off the 15-minute steps', function (array $bad) {
    insertFaculty($bad);
})->with([
    'units -1' => [['max_units' => -1]],
    'units 41' => [['max_units' => 41]],
    'hours -0.25' => [['max_hours_per_week' => -0.25]],
    'hours 60.25' => [['max_hours_per_week' => 60.25]],
    'hours 24.10' => [['max_hours_per_week' => 24.10]],
])->throws(QueryException::class);

it('accepts the edges of the load ranges', function () {
    insertFaculty(['max_units' => 0, 'max_hours_per_week' => 0]);
    insertFaculty(['max_units' => 40, 'max_hours_per_week' => 60]);

    expect(DB::table('faculty')->count())->toBe(2);
});

it('rejects a blank or untrimmed employee number, rank or specialization', function (array $bad) {
    insertFaculty($bad);
})->with([
    'blank employee_no' => [['employee_no' => '']],
    'spaced employee_no' => [['employee_no' => ' E-0001']],
    'blank academic_rank' => [['academic_rank' => '']],
    'spaced academic_rank' => [['academic_rank' => 'RF5 ']],
    'blank specialization' => [['specialization' => '']],
])->throws(QueryException::class);

it('requires a user and a department that exist', function (array $bad) {
    insertFaculty($bad);
})->with([
    'missing user' => [['user_id' => 999999]],
    'missing department' => [['department_id' => 999999]],
])->throws(QueryException::class);

it('blocks deleting a user who has a faculty profile', function () {
    $user = User::factory()->faculty()->create();
    insertFaculty(['user_id' => $user->id]);

    DB::table('users')->where('id', $user->id)->delete();
})->throws(QueryException::class);

it('blocks deleting a department that still has faculty', function () {
    insertFaculty();

    DB::table('departments')->where('code', 'CET')->delete();
})->throws(QueryException::class);

// ------------------------------------------------------------ faculty_courses

it('has only the two faculty course columns, with no id or timestamps', function () {
    expect(Schema::getColumnListing('faculty_courses'))->toEqualCanonicalizing(['faculty_id', 'course_id']);
});

it('lists the courses a faculty member can teach', function () {
    $faculty = insertFaculty();
    $other = insertFaculty();
    $course = insertTeachableCourse('CpE 111');

    DB::table('faculty_courses')->insert([
        ['faculty_id' => $faculty, 'course_id' => $course],
        ['faculty_id' => $faculty, 'course_id' => insertTeachableCourse('CpE 121')],
        ['faculty_id' => $other, 'course_id' => $course],
    ]);

    expect(DB::table('faculty_courses')->where('faculty_id', $faculty)->count())->toBe(2)
        ->and(DB::table('faculty_courses')->where('course_id', $course)->count())->toBe(2);
});

it('rejects the same course twice for one faculty member', function () {
    $faculty = insertFaculty();
    $course = insertTeachableCourse();

    DB::table('faculty_courses')->insert(['faculty_id' => $faculty, 'course_id' => $course]);
    DB::table('faculty_courses')->insert(['faculty_id' => $faculty, 'course_id' => $course]);
})->throws(UniqueConstraintViolationException::class);

it('requires a faculty member and a course that exist', function () {
    DB::table('faculty_courses')->insert(['faculty_id' => insertFaculty(), 'course_id' => 999999]);
})->throws(QueryException::class);

it('deletes a faculty member\'s course list together with the profile', function () {
    $faculty = insertFaculty();
    DB::table('faculty_courses')->insert(['faculty_id' => $faculty, 'course_id' => insertTeachableCourse()]);

    DB::table('faculty')->where('id', $faculty)->delete();

    expect(DB::table('faculty_courses')->count())->toBe(0);
});

it('blocks deleting a course that someone is qualified to teach', function () {
    $course = insertTeachableCourse();
    DB::table('faculty_courses')->insert(['faculty_id' => insertFaculty(), 'course_id' => $course]);

    DB::table('courses')->where('id', $course)->delete();
})->throws(QueryException::class);

// ------------------------------------------------------- faculty_availability

it('has the availability columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('faculty_availability', [
        'id', 'faculty_id', 'term_id', 'day_of_week', 'start_time', 'end_time',
        'availability', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('saves a window for one term and one for every term', function () {
    $faculty = insertFaculty();

    $termRow = DB::table('faculty_availability')->find(insertAvailability($faculty, [
        'term_id' => insertFacultyTerm(), 'day_of_week' => 6, 'start_time' => '13:00', 'end_time' => '17:30', 'availability' => 'preferred',
    ]));
    $everyTermRow = DB::table('faculty_availability')->find(insertAvailability($faculty));

    expect($termRow->day_of_week)->toBe(6)
        ->and($termRow->start_time)->toBe('13:00:00')
        ->and($termRow->end_time)->toBe('17:30:00')
        ->and($termRow->availability)->toBe('preferred')
        ->and($everyTermRow->term_id)->toBeNull();
});

it('accepts every availability in the Data Dictionary', function (string $availability) {
    $row = DB::table('faculty_availability')->find(insertAvailability(insertFaculty(), ['availability' => $availability]));

    expect($row->availability)->toBe($availability);
})->with(['available', 'preferred', 'unavailable']);

it('allows windows that touch, and the same time on another day, term or faculty', function () {
    $faculty = insertFaculty();
    $first = insertFacultyTerm('first');

    insertAvailability($faculty, ['term_id' => $first, 'start_time' => '07:30', 'end_time' => '12:00']);
    insertAvailability($faculty, ['term_id' => $first, 'start_time' => '12:00', 'end_time' => '13:00', 'availability' => 'unavailable']);
    insertAvailability($faculty, ['term_id' => $first, 'day_of_week' => 2]);
    insertAvailability($faculty, ['term_id' => insertFacultyTerm('second')]);
    insertAvailability(insertFaculty(), ['term_id' => $first]);

    expect(DB::table('faculty_availability')->count())->toBe(5);
});

it('rejects overlapping windows for the same faculty, day and term', function () {
    $faculty = insertFaculty();
    $term = insertFacultyTerm();

    insertAvailability($faculty, ['term_id' => $term, 'start_time' => '07:30', 'end_time' => '12:00']);
    insertAvailability($faculty, ['term_id' => $term, 'start_time' => '11:00', 'end_time' => '12:30', 'availability' => 'unavailable']);
})->throws(QueryException::class);

it('rejects overlapping every-term windows for the same faculty and day', function () {
    $faculty = insertFaculty();

    insertAvailability($faculty, ['start_time' => '08:00', 'end_time' => '09:00']);
    insertAvailability($faculty, ['start_time' => '08:30', 'end_time' => '10:00']);
})->throws(QueryException::class);

it('lets a term window overlap an every-term window, so the term can override it', function () {
    $faculty = insertFaculty();

    insertAvailability($faculty, ['start_time' => '07:30', 'end_time' => '12:00']);
    insertAvailability($faculty, ['term_id' => insertFacultyTerm(), 'start_time' => '08:00', 'end_time' => '10:00', 'availability' => 'unavailable']);

    expect(DB::table('faculty_availability')->count())->toBe(2);
});

it('rejects a bad day, availability or time window', function (array $bad) {
    insertAvailability(insertFaculty(), $bad);
})->with([
    'day 0' => [['day_of_week' => 0]],
    'day 8' => [['day_of_week' => 8]],
    'availability maybe' => [['availability' => 'maybe']],
    'end before start' => [['start_time' => '10:00', 'end_time' => '09:00']],
    'end equals start' => [['start_time' => '10:00', 'end_time' => '10:00']],
    'start off the grid' => [['start_time' => '07:40']],
    'end off the grid' => [['end_time' => '12:05']],
    'seconds' => [['start_time' => '07:30:30']],
])->throws(QueryException::class);

it('requires a faculty member and a term that exist', function (array $bad) {
    insertAvailability(insertFaculty(), $bad);
})->with([
    'missing faculty' => [['faculty_id' => 999999]],
    'missing term' => [['term_id' => 999999]],
])->throws(QueryException::class);

it('deletes windows together with their faculty profile or term', function () {
    $faculty = insertFaculty();
    $term = insertFacultyTerm();
    insertAvailability($faculty, ['term_id' => $term]);
    insertAvailability($faculty, ['day_of_week' => 2]);
    insertAvailability(insertFaculty(), ['term_id' => $term]);

    DB::table('terms')->where('id', $term)->delete();
    expect(DB::table('faculty_availability')->count())->toBe(1);

    DB::table('faculty')->where('id', $faculty)->delete();
    expect(DB::table('faculty_availability')->count())->toBe(0);
});

// ------------------------------------------------------------------ migration

it('can be rolled back and run again', function () {
    $files = [
        glob(database_path('migrations/*_create_faculty_table.php'))[0],
        glob(database_path('migrations/*_create_faculty_courses_table.php'))[0],
        glob(database_path('migrations/*_create_faculty_availability_table.php'))[0],
    ];

    Artisan::call('migrate:rollback', ['--path' => $files, '--realpath' => true]);
    expect(Schema::hasTable('faculty_availability'))->toBeFalse()
        ->and(Schema::hasTable('faculty_courses'))->toBeFalse()
        ->and(Schema::hasTable('faculty'))->toBeFalse();

    Artisan::call('migrate', ['--path' => $files, '--realpath' => true]);
    expect(Schema::hasTable('faculty'))->toBeTrue()
        ->and(Schema::hasTable('faculty_courses'))->toBeTrue()
        ->and(Schema::hasTable('faculty_availability'))->toBeTrue();

    $faculty = insertFaculty();
    insertAvailability($faculty, ['start_time' => '08:00', 'end_time' => '09:00']);
    insertAvailability($faculty, ['start_time' => '08:30', 'end_time' => '10:00']);
})->throws(QueryException::class);
