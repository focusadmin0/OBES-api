<?php

/**
 * E2-S3-T3: checks the courses and course_prerequisites tables.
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

/** Inserts a course and returns its id; override one field per test. */
function insertCourse(array $overrides = []): int
{
    return DB::table('courses')->insertGetId(array_merge([
        'code' => 'CpE 111',
        'title' => 'Programming Logic and Design',
        'category' => 'professional',
        'lec_units' => 2,
        'lab_units' => 1,
        'lec_hours_per_week' => 2,
        'lab_hours_per_week' => 3,
    ], $overrides));
}

/** Inserts a prerequisite rule and returns its id. */
function insertRule(int $courseId, array $rule): int
{
    return DB::table('course_prerequisites')->insertGetId(array_merge(['course_id' => $courseId], $rule));
}

// -------------------------------------------------------------------- courses

it('has the course columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('courses', [
        'id', 'department_id', 'code', 'title', 'description', 'category',
        'lec_units', 'lab_units', 'is_credit_bearing',
        'lec_hours_per_week', 'lab_hours_per_week', 'required_lab_type',
        'is_active', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('saves a course with no department and defaults it to credit-bearing and active', function () {
    $row = DB::table('courses')->find(insertCourse());

    expect($row->department_id)->toBeNull()
        ->and($row->is_credit_bearing)->toBeTrue()
        ->and($row->is_active)->toBeTrue()
        ->and((float) $row->lab_hours_per_week)->toBe(3.0)
        ->and($row->required_lab_type)->toBeNull();
});

it('saves a department-owned lab course that needs a computer lab', function () {
    $cet = DB::table('departments')->insertGetId(['code' => 'CET', 'name' => 'College of Engineering and Technology']);

    $row = DB::table('courses')->find(insertCourse([
        'department_id' => $cet, 'required_lab_type' => 'computer',
    ]));

    expect($row->department_id)->toBe($cet)
        ->and($row->required_lab_type)->toBe('computer');
});

it('saves a non-credit course like NSTP', function () {
    $row = DB::table('courses')->find(insertCourse([
        'code' => 'NSTP 1', 'title' => 'National Service Training Program 1',
        'category' => 'institutional', 'lec_units' => 3, 'lab_units' => 0,
        'lec_hours_per_week' => 3, 'lab_hours_per_week' => 0, 'is_credit_bearing' => false,
    ]));

    expect($row->is_credit_bearing)->toBeFalse();
});

it('accepts every category in the Data Dictionary', function (string $category) {
    insertCourse(['code' => "X {$category}", 'category' => $category]);

    expect(DB::table('courses')->where('category', $category)->count())->toBe(1);
})->with([
    'math', 'natural_science', 'basic_engineering', 'allied',
    'professional', 'elective', 'non_technical', 'institutional',
]);

it('rejects a category that is not in the list', function () {
    insertCourse(['category' => 'general']);
})->throws(QueryException::class);

it('rejects a duplicate course code', function () {
    insertCourse();
    insertCourse(['title' => 'Another Course']);
})->throws(UniqueConstraintViolationException::class);

it('rejects a blank or untrimmed course code or title', function (array $bad) {
    insertCourse($bad);
})->with([
    'blank code' => [['code' => '']],
    'spaced code' => [['code' => 'CpE 111 ']],
    'blank title' => [['title' => '']],
    'spaced title' => [['title' => ' Programming']],
])->throws(QueryException::class);

it('rejects units that are out of range or add up to zero', function (array $bad) {
    insertCourse($bad);
})->with([
    'too many lecture units' => [['lec_units' => 13]],
    'no units at all' => [['lec_units' => 0, 'lab_units' => 0]],
])->throws(QueryException::class);

it('rejects hours that do not fit 15-minute slots or are out of range', function (array $bad) {
    insertCourse($bad);
})->with([
    'lecture hours 2.1' => [['lec_hours_per_week' => 2.1]],
    'lab hours 41' => [['lab_hours_per_week' => 41]],
    'negative hours' => [['lec_hours_per_week' => -1]],
])->throws(QueryException::class);

it('accepts hours in quarter-hour steps', function () {
    $row = DB::table('courses')->find(insertCourse(['lec_hours_per_week' => 1.5, 'lab_hours_per_week' => 2.75]));

    expect((float) $row->lec_hours_per_week)->toBe(1.5)
        ->and((float) $row->lab_hours_per_week)->toBe(2.75);
});

it('rejects units with no matching contact hours', function (array $bad) {
    insertCourse($bad);
})->with([
    'lecture units, no lecture hours' => [['lec_hours_per_week' => 0]],
    'lab units, no lab hours' => [['lab_hours_per_week' => 0]],
])->throws(QueryException::class);

it('rejects a lab type on a course with no lab hours, or written the wrong way', function (array $bad) {
    insertCourse($bad);
})->with([
    'no lab hours' => [['lab_units' => 0, 'lab_hours_per_week' => 0, 'required_lab_type' => 'computer']],
    'capital letters' => [['required_lab_type' => 'Computer']],
    'spaces' => [['required_lab_type' => 'computer lab']],
    'blank' => [['required_lab_type' => '']],
])->throws(QueryException::class);

it('blocks deleting a department that still owns courses', function () {
    $cet = DB::table('departments')->insertGetId(['code' => 'CET', 'name' => 'College of Engineering and Technology']);
    insertCourse(['department_id' => $cet]);

    DB::table('departments')->where('id', $cet)->delete();
})->throws(QueryException::class);

// ------------------------------------------------------- course_prerequisites

it('has the prerequisite columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('course_prerequisites', [
        'id', 'course_id', 'required_course_id', 'required_year_level',
        'condition', 'type', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('saves each of the three kinds of rule, defaulting to prerequisite', function () {
    $first = insertCourse();
    $second = insertCourse(['code' => 'CpE 121', 'title' => 'Object-Oriented Programming']);

    insertRule($second, ['required_course_id' => $first]);
    insertRule($second, ['required_year_level' => 3]);
    insertRule($second, ['condition' => 'Unreached cut-off score in English Qualifying Exam']);

    $types = DB::table('course_prerequisites')->where('course_id', $second)->pluck('type')->unique()->all();

    expect(DB::table('course_prerequisites')->where('course_id', $second)->count())->toBe(3)
        ->and($types)->toBe(['prerequisite']);
});

it('saves a corequisite on another course', function () {
    $lecture = insertCourse(['code' => 'PHYS 1', 'title' => 'Physics for Engineers', 'category' => 'natural_science']);
    $lab = insertCourse(['code' => 'PHYS 1L', 'title' => 'Physics for Engineers Laboratory', 'category' => 'natural_science']);

    $row = DB::table('course_prerequisites')->find(
        insertRule($lab, ['required_course_id' => $lecture, 'type' => 'corequisite'])
    );

    expect($row->type)->toBe('corequisite');
});

it('rejects a rule with none, or more than one, of course, year standing and condition', function (array $rule) {
    $first = insertCourse();
    $second = insertCourse(['code' => 'CpE 121', 'title' => 'Object-Oriented Programming']);

    insertRule($second, array_map(fn ($value) => $value === 'FIRST' ? $first : $value, $rule));
})->with([
    'nothing' => [[]],
    'course and year' => [['required_course_id' => 'FIRST', 'required_year_level' => 3]],
    'year and condition' => [['required_year_level' => 3, 'condition' => 'Dean approval']],
])->throws(QueryException::class);

it('rejects a course that requires itself', function () {
    $course = insertCourse();

    insertRule($course, ['required_course_id' => $course]);
})->throws(QueryException::class);

it('rejects a required course that does not exist', function () {
    insertRule(insertCourse(), ['required_course_id' => 999999]);
})->throws(QueryException::class);

it('rejects a corequisite that names no course', function () {
    insertRule(insertCourse(), ['required_year_level' => 3, 'type' => 'corequisite']);
})->throws(QueryException::class);

it('rejects a type other than prerequisite or corequisite', function () {
    $first = insertCourse();
    $second = insertCourse(['code' => 'CpE 121', 'title' => 'Object-Oriented Programming']);

    insertRule($second, ['required_course_id' => $first, 'type' => 'recommended']);
})->throws(QueryException::class);

it('rejects a year standing outside 1 to 6, or a blank condition', function (array $rule) {
    insertRule(insertCourse(), $rule);
})->with([
    'year 0' => [['required_year_level' => 0]],
    'year 7' => [['required_year_level' => 7]],
    'blank condition' => [['condition' => '']],
    'spaced condition' => [['condition' => ' Dean approval']],
])->throws(QueryException::class);

it('rejects the same rule twice', function (array $rule) {
    $first = insertCourse();
    $second = insertCourse(['code' => 'CpE 121', 'title' => 'Object-Oriented Programming']);
    $rule = array_map(fn ($value) => $value === 'FIRST' ? $first : $value, $rule);

    insertRule($second, $rule);
    insertRule($second, $rule);
})->with([
    'same course' => [['required_course_id' => 'FIRST']],
    'same condition' => [['condition' => 'Dean approval']],
])->throws(UniqueConstraintViolationException::class);

it('allows only one year standing rule per course', function () {
    $course = insertCourse();

    insertRule($course, ['required_year_level' => 3]);
    insertRule($course, ['required_year_level' => 4]);
})->throws(UniqueConstraintViolationException::class);

it('deletes a course together with its own rules', function () {
    $first = insertCourse();
    $second = insertCourse(['code' => 'CpE 121', 'title' => 'Object-Oriented Programming']);
    insertRule($second, ['required_course_id' => $first]);
    insertRule($second, ['required_year_level' => 2]);

    DB::table('courses')->where('id', $second)->delete();

    expect(DB::table('course_prerequisites')->count())->toBe(0);
});

it('blocks deleting a course that another course requires', function () {
    $first = insertCourse();
    $second = insertCourse(['code' => 'CpE 121', 'title' => 'Object-Oriented Programming']);
    insertRule($second, ['required_course_id' => $first]);

    DB::table('courses')->where('id', $first)->delete();
})->throws(QueryException::class);

// ------------------------------------------------------------------ migration

it('can be rolled back and run again', function () {
    $files = [
        glob(database_path('migrations/*_create_courses_table.php'))[0],
        glob(database_path('migrations/*_create_course_prerequisites_table.php'))[0],
    ];

    Artisan::call('migrate:rollback', ['--path' => $files, '--realpath' => true]);
    expect(Schema::hasTable('course_prerequisites'))->toBeFalse()
        ->and(Schema::hasTable('courses'))->toBeFalse();

    Artisan::call('migrate', ['--path' => $files, '--realpath' => true]);
    expect(Schema::hasTable('courses'))->toBeTrue()
        ->and(Schema::hasTable('course_prerequisites'))->toBeTrue();

    insertRule(insertCourse(), []);
})->throws(QueryException::class);
