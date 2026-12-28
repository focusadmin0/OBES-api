<?php

/**
 * E2-S3-T4: checks the curricula and curriculum_courses tables.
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

/** Inserts the CET department and the BSCpE program, and returns the program id. */
function insertProgram(string $code = 'BSCpE'): int
{
    $departmentId = DB::table('departments')->where('code', 'CET')->value('id')
        ?? DB::table('departments')->insertGetId(['code' => 'CET', 'name' => 'College of Engineering and Technology']);

    return DB::table('programs')->insertGetId([
        'department_id' => $departmentId,
        'code' => $code,
        'name' => "Bachelor of Science ({$code})",
    ]);
}

/** Inserts a curriculum and returns its id; override one field per test. */
function insertCurriculum(?int $programId = null, array $overrides = []): int
{
    return DB::table('curricula')->insertGetId(array_merge([
        'program_id' => $programId ?? insertProgram(),
        'code' => 'BSCpE-2023',
        'name' => 'BS Computer Engineering Curriculum 2023',
        'effective_school_year' => '2023-2024',
    ], $overrides));
}

/** Inserts a course and returns its id. */
function insertCatalogueCourse(string $code = 'CpE 111'): int
{
    return DB::table('courses')->insertGetId([
        'code' => $code,
        'title' => "Course {$code}",
        'category' => 'professional',
        'lec_units' => 3,
        'lec_hours_per_week' => 3,
    ]);
}

/** Inserts a curriculum_courses row and returns its id; override one field per test. */
function insertCurriculumCourse(int $curriculumId, int $courseId, array $overrides = []): int
{
    return DB::table('curriculum_courses')->insertGetId(array_merge([
        'curriculum_id' => $curriculumId,
        'course_id' => $courseId,
        'year_level' => 1,
        'semester' => 'first',
    ], $overrides));
}

// ------------------------------------------------------------------ curricula

it('has the curriculum columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('curricula', [
        'id', 'program_id', 'code', 'name', 'effective_school_year', 'status',
        'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('saves a curriculum and starts it as a draft', function () {
    $row = DB::table('curricula')->find(insertCurriculum());

    expect($row->code)->toBe('BSCpE-2023')
        ->and($row->effective_school_year)->toBe('2023-2024')
        ->and($row->status)->toBe('draft');
});

it('lets one program keep several active curricula from different years', function () {
    $program = insertProgram();

    insertCurriculum($program, ['code' => 'BSCpE-2018', 'effective_school_year' => '2018-2019', 'status' => 'active']);
    insertCurriculum($program, ['code' => 'BSCpE-2023', 'effective_school_year' => '2023-2024', 'status' => 'active']);

    expect(DB::table('curricula')->where('program_id', $program)->where('status', 'active')->count())->toBe(2);
});

it('rejects two curricula for the same program and effective school year', function () {
    $program = insertProgram();

    insertCurriculum($program, ['code' => 'BSCpE-2023']);
    insertCurriculum($program, ['code' => 'BSCpE-2023B']);
})->throws(UniqueConstraintViolationException::class);

it('rejects a duplicate curriculum code', function () {
    insertCurriculum(insertProgram('BSCpE'));
    insertCurriculum(insertProgram('BSECE'));
})->throws(UniqueConstraintViolationException::class);

it('requires a program that exists', function () {
    insertCurriculum(999999);
})->throws(QueryException::class);

it('rejects a status other than draft, active or retired', function () {
    insertCurriculum(null, ['status' => 'archived']);
})->throws(QueryException::class);

it('rejects a badly written effective school year', function (string $year) {
    insertCurriculum(null, ['effective_school_year' => $year]);
})->with(['2023', '2023-2025', '2023/2024'])->throws(QueryException::class);

it('rejects a blank or untrimmed curriculum code or name', function (array $bad) {
    insertCurriculum(null, $bad);
})->with([
    'blank code' => [['code' => '']],
    'spaced code' => [['code' => 'BSCpE-2023 ']],
    'blank name' => [['name' => '']],
])->throws(QueryException::class);

it('blocks deleting a program that still has curricula', function () {
    $program = insertProgram();
    insertCurriculum($program);

    DB::table('programs')->where('id', $program)->delete();
})->throws(QueryException::class);

// --------------------------------------------------------- curriculum_courses

it('has the curriculum course columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('curriculum_courses', [
        'id', 'curriculum_id', 'course_id', 'year_level', 'semester',
        'map_code', 'sort_order', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('places a course in a curriculum with its map code', function () {
    $id = insertCurriculumCourse(insertCurriculum(), insertCatalogueCourse(), [
        'year_level' => 2, 'semester' => 'second', 'map_code' => 'P-27',
    ]);

    $row = DB::table('curriculum_courses')->find($id);

    expect($row->year_level)->toBe(2)
        ->and($row->semester)->toBe('second')
        ->and($row->map_code)->toBe('P-27')
        ->and($row->sort_order)->toBe(0);
});

it('allows courses with no map code', function () {
    $curriculum = insertCurriculum();

    insertCurriculumCourse($curriculum, insertCatalogueCourse('NSTP 1'));
    insertCurriculumCourse($curriculum, insertCatalogueCourse('NSTP 2'), ['semester' => 'second']);

    expect(DB::table('curriculum_courses')->whereNull('map_code')->count())->toBe(2);
});

it('lets the same course sit in different curricula', function () {
    $program = insertProgram();
    $course = insertCatalogueCourse();

    insertCurriculumCourse(insertCurriculum($program, ['code' => 'BSCpE-2018', 'effective_school_year' => '2018-2019']), $course);
    insertCurriculumCourse(insertCurriculum($program, ['code' => 'BSCpE-2023', 'effective_school_year' => '2023-2024']), $course);

    expect(DB::table('curriculum_courses')->where('course_id', $course)->count())->toBe(2);
});

it('rejects the same course twice in one curriculum', function () {
    $curriculum = insertCurriculum();
    $course = insertCatalogueCourse();

    insertCurriculumCourse($curriculum, $course);
    insertCurriculumCourse($curriculum, $course, ['year_level' => 2]);
})->throws(UniqueConstraintViolationException::class);

it('rejects the same map code twice in one curriculum', function () {
    $curriculum = insertCurriculum();

    insertCurriculumCourse($curriculum, insertCatalogueCourse('CpE 111'), ['map_code' => 'P-27']);
    insertCurriculumCourse($curriculum, insertCatalogueCourse('CpE 121'), ['map_code' => 'P-27']);
})->throws(UniqueConstraintViolationException::class);

it('rejects a badly written map code', function (string $mapCode) {
    insertCurriculumCourse(insertCurriculum(), insertCatalogueCourse(), ['map_code' => $mapCode]);
})->with(['p-27', 'P27', 'P-', '', 'P-27 '])->throws(QueryException::class);

it('rejects a year level outside 1 to 5 or an unknown semester', function (array $bad) {
    insertCurriculumCourse(insertCurriculum(), insertCatalogueCourse(), $bad);
})->with([
    'year 0' => [['year_level' => 0]],
    'year 6' => [['year_level' => 6]],
    'semester third' => [['semester' => 'third']],
])->throws(QueryException::class);

it('rejects a course that does not exist', function () {
    insertCurriculumCourse(insertCurriculum(), 999999);
})->throws(QueryException::class);

it('deletes a curriculum together with its course list', function () {
    $curriculum = insertCurriculum();
    insertCurriculumCourse($curriculum, insertCatalogueCourse('CpE 111'));
    insertCurriculumCourse($curriculum, insertCatalogueCourse('CpE 121'));

    DB::table('curricula')->where('id', $curriculum)->delete();

    expect(DB::table('curriculum_courses')->count())->toBe(0);
});

it('blocks deleting a course that is in a curriculum', function () {
    $course = insertCatalogueCourse();
    insertCurriculumCourse(insertCurriculum(), $course);

    DB::table('courses')->where('id', $course)->delete();
})->throws(QueryException::class);

// ------------------------------------------------------------------ migration

it('can be rolled back and run again', function () {
    $files = [
        glob(database_path('migrations/*_create_curricula_table.php'))[0],
        glob(database_path('migrations/*_create_curriculum_courses_table.php'))[0],
    ];

    Artisan::call('migrate:rollback', ['--path' => $files, '--realpath' => true]);
    expect(Schema::hasTable('curriculum_courses'))->toBeFalse()
        ->and(Schema::hasTable('curricula'))->toBeFalse();

    Artisan::call('migrate', ['--path' => $files, '--realpath' => true]);
    expect(Schema::hasTable('curricula'))->toBeTrue()
        ->and(Schema::hasTable('curriculum_courses'))->toBeTrue();

    insertCurriculum(null, ['status' => 'archived']);
})->throws(QueryException::class);
