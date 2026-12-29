<?php

/**
 * E2-S4-T4: checks the sections and students tables.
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

/** Inserts (or finds) a program in the CET department and returns its id. */
function insertSectionProgram(string $code = 'BSCpE'): int
{
    $departmentId = DB::table('departments')->where('code', 'CET')->value('id')
        ?? DB::table('departments')->insertGetId(['code' => 'CET', 'name' => 'College of Engineering and Technology']);

    return DB::table('programs')->where('code', $code)->value('id')
        ?? DB::table('programs')->insertGetId(['department_id' => $departmentId, 'code' => $code, 'name' => "Bachelor of Science ({$code})"]);
}

/** Inserts (or finds) the 2023 curriculum of a program and returns its id. */
function insertSectionCurriculum(string $programCode = 'BSCpE'): int
{
    $programId = insertSectionProgram($programCode);

    return DB::table('curricula')->where('program_id', $programId)->value('id')
        ?? DB::table('curricula')->insertGetId([
            'program_id' => $programId,
            'code' => "{$programCode}-2023",
            'name' => "{$programCode} Curriculum 2023",
            'effective_school_year' => '2023-2024',
        ]);
}

/** Inserts (or finds) a term of school year 2027-2028 and returns its id. */
function insertSectionTerm(string $semester = 'first'): int
{
    return DB::table('terms')->where('school_year', '2027-2028')->where('semester', $semester)->value('id')
        ?? DB::table('terms')->insertGetId([
            'school_year' => '2027-2028',
            'semester' => $semester,
            'start_date' => $semester === 'first' ? '2027-08-02' : '2028-01-08',
            'end_date' => $semester === 'first' ? '2027-12-18' : '2028-05-20',
        ]);
}

/** Inserts a section (BSCpE, first term, year 1) and returns its id; override one field per test. */
function insertSection(array $overrides = []): int
{
    return DB::table('sections')->insertGetId(array_merge([
        'term_id' => insertSectionTerm(),
        'program_id' => insertSectionProgram(),
        'curriculum_id' => insertSectionCurriculum(),
        'year_level' => 1,
        'name' => 'BSCpE 1-A',
    ], $overrides));
}

/** Inserts a student (with a new student user) in BSCpE and returns its id; override one field per test. */
function insertStudent(array $overrides = []): int
{
    static $number = 0;
    $number++;

    return DB::table('students')->insertGetId(array_merge([
        'user_id' => $overrides['user_id'] ?? User::factory()->create(['user_type' => 'student'])->id,
        'student_no' => sprintf('2027-%05d', $number),
        'program_id' => insertSectionProgram(),
        'curriculum_id' => insertSectionCurriculum(),
    ], $overrides));
}

// ------------------------------------------------------------------- sections

it('has the section columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('sections', [
        'id', 'term_id', 'program_id', 'curriculum_id', 'year_level', 'name',
        'max_students', 'adviser_faculty_id', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('saves a section and defaults it to 40 students with no adviser', function () {
    $row = DB::table('sections')->find(insertSection());

    expect($row->name)->toBe('BSCpE 1-A')
        ->and($row->year_level)->toBe(1)
        ->and($row->max_students)->toBe(40)
        ->and($row->adviser_faculty_id)->toBeNull();
});

it('lets the same section name come back in another term', function () {
    insertSection(['term_id' => insertSectionTerm('first')]);
    insertSection(['term_id' => insertSectionTerm('second')]);

    expect(DB::table('sections')->where('name', 'BSCpE 1-A')->count())->toBe(2);
});

it('rejects the same section name twice in one term', function () {
    insertSection();
    insertSection(['year_level' => 2]);
})->throws(UniqueConstraintViolationException::class);

it('rejects a curriculum from another program', function () {
    insertSection(['program_id' => insertSectionProgram('BSCpE'), 'curriculum_id' => insertSectionCurriculum('BSECE')]);
})->throws(QueryException::class);

it('rejects a bad section name, year level or size', function (array $bad) {
    insertSection($bad);
})->with([
    'blank name' => [['name' => '']],
    'spaced name' => [['name' => 'BSCpE 1-A ']],
    'year 0' => [['year_level' => 0]],
    'year 6' => [['year_level' => 6]],
    'size 0' => [['max_students' => 0]],
    'size 201' => [['max_students' => 201]],
])->throws(QueryException::class);

it('requires a term, program and curriculum that exist', function (array $bad) {
    insertSection($bad);
})->with([
    'missing term' => [['term_id' => 999999]],
    'missing program' => [['program_id' => 999999]],
    'missing curriculum' => [['curriculum_id' => 999999]],
])->throws(QueryException::class);

it('blocks deleting a term, program or curriculum that still has sections', function (string $table) {
    insertSection();

    DB::table($table)->delete();
})->with(['terms', 'curricula', 'programs'])->throws(QueryException::class);

it('only clears the adviser when the adviser\'s faculty profile is deleted', function () {
    $facultyId = DB::table('faculty')->insertGetId([
        'user_id' => User::factory()->faculty()->create()->id,
        'department_id' => DB::table('departments')->insertGetId(['code' => 'CAS', 'name' => 'College of Arts and Sciences']),
        'tenure' => 'permanent',
        'max_units' => 24,
        'max_hours_per_week' => 24,
    ]);
    $section = insertSection(['adviser_faculty_id' => $facultyId]);

    DB::table('faculty')->where('id', $facultyId)->delete();

    expect(DB::table('sections')->where('id', $section)->value('adviser_faculty_id'))->toBeNull();
});

// ------------------------------------------------------------------- students

it('has the student columns from the Data Dictionary', function () {
    expect(Schema::hasColumns('students', [
        'id', 'user_id', 'student_no', 'program_id', 'curriculum_id', 'section_id',
        'year_level', 'entry_type', 'academic_standing', 'status',
        'graduation_term_id', 'batch_year', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('saves a student with the defaults', function () {
    $row = DB::table('students')->find(insertStudent(['student_no' => '2027-00042']));

    expect($row->student_no)->toBe('2027-00042')
        ->and($row->section_id)->toBeNull()
        ->and($row->year_level)->toBe(1)
        ->and($row->entry_type)->toBe('freshman')
        ->and($row->academic_standing)->toBe('regular')
        ->and($row->status)->toBe('enrolled')
        ->and($row->graduation_term_id)->toBeNull()
        ->and($row->batch_year)->toBeNull();
});

it('places a student in a section of their program', function () {
    $section = insertSection();

    $row = DB::table('students')->find(insertStudent(['section_id' => $section, 'batch_year' => 2031]));

    expect($row->section_id)->toBe($section)->and($row->batch_year)->toBe(2031);
});

it('accepts every entry type and academic standing in the Data Dictionary', function (string $entry, string $standing) {
    $row = DB::table('students')->find(insertStudent(['entry_type' => $entry, 'academic_standing' => $standing]));

    expect($row->entry_type)->toBe($entry)->and($row->academic_standing)->toBe($standing);
})->with([
    ['freshman', 'regular'],
    ['shiftee', 'irregular'],
    ['transferee', 'probation_1'],
    ['freshman', 'probation_2'],
]);

it('saves a graduate with their graduation term and batch year', function () {
    $term = insertSectionTerm('second');

    $row = DB::table('students')->find(insertStudent([
        'status' => 'graduated', 'graduation_term_id' => $term, 'batch_year' => 2028, 'year_level' => 4,
    ]));

    expect($row->status)->toBe('graduated')
        ->and($row->graduation_term_id)->toBe($term)
        ->and($row->batch_year)->toBe(2028);
});

it('rejects a second student profile for the same user', function () {
    $user = User::factory()->create(['user_type' => 'student']);

    insertStudent(['user_id' => $user->id]);
    insertStudent(['user_id' => $user->id]);
})->throws(UniqueConstraintViolationException::class);

it('rejects a duplicate student number', function () {
    insertStudent(['student_no' => '2027-00001']);
    insertStudent(['student_no' => '2027-00001']);
})->throws(UniqueConstraintViolationException::class);

it('rejects a curriculum or section from another program', function (string $case) {
    $other = insertSectionProgram('BSECE');

    match ($case) {
        'curriculum' => insertStudent(['curriculum_id' => insertSectionCurriculum('BSECE')]),
        'section' => insertStudent(['section_id' => insertSection([
            'program_id' => $other, 'curriculum_id' => insertSectionCurriculum('BSECE'), 'name' => 'BSECE 1-A',
        ])]),
    };
})->with(['curriculum', 'section'])->throws(QueryException::class);

it('rejects a bad student number, year level or list value', function (array $bad) {
    insertStudent($bad);
})->with([
    'blank student_no' => [['student_no' => '']],
    'spaced student_no' => [['student_no' => '2027-00001 ']],
    'year 0' => [['year_level' => 0]],
    'year 7' => [['year_level' => 7]],
    'entry returnee' => [['entry_type' => 'returnee']],
    'standing dismissed' => [['academic_standing' => 'dismissed']],
    'status dropped' => [['status' => 'dropped']],
    'batch 1949' => [['batch_year' => 1949]],
])->throws(QueryException::class);

it('ties the graduation term and batch year to the graduated status', function (string $case) {
    match ($case) {
        'graduated, no term' => insertStudent(['status' => 'graduated', 'batch_year' => 2028]),
        'graduated, no batch year' => insertStudent(['status' => 'graduated', 'graduation_term_id' => insertSectionTerm()]),
        'enrolled, with a term' => insertStudent(['status' => 'enrolled', 'graduation_term_id' => insertSectionTerm()]),
    };
})->with(['graduated, no term', 'graduated, no batch year', 'enrolled, with a term'])->throws(QueryException::class);

it('blocks deleting a user, section or graduation term that students point to', function (string $case) {
    $user = User::factory()->create(['user_type' => 'student']);
    $section = insertSection();
    $term = insertSectionTerm('second');
    insertStudent(['user_id' => $user->id, 'section_id' => $section]);
    insertStudent(['status' => 'graduated', 'graduation_term_id' => $term, 'batch_year' => 2028]);

    match ($case) {
        'user' => DB::table('users')->where('id', $user->id)->delete(),
        'section' => DB::table('sections')->where('id', $section)->delete(),
        'graduation term' => DB::table('terms')->where('id', $term)->delete(),
    };
})->with(['user', 'section', 'graduation term'])->throws(QueryException::class);

// ------------------------------------------------------------------ migration

it('can be rolled back and run again', function () {
    $files = [
        glob(database_path('migrations/*_create_sections_table.php'))[0],
        glob(database_path('migrations/*_create_students_table.php'))[0],
    ];

    Artisan::call('migrate:rollback', ['--path' => $files, '--realpath' => true]);
    expect(Schema::hasTable('students'))->toBeFalse()
        ->and(Schema::hasTable('sections'))->toBeFalse()
        ->and(Schema::hasIndex('curricula', 'curricula_id_program_id_unique'))->toBeFalse();

    Artisan::call('migrate', ['--path' => $files, '--realpath' => true]);
    expect(Schema::hasTable('sections'))->toBeTrue()
        ->and(Schema::hasTable('students'))->toBeTrue();

    insertSection(['program_id' => insertSectionProgram('BSCpE'), 'curriculum_id' => insertSectionCurriculum('BSECE')]);
})->throws(QueryException::class);
