<?php

/**
 * E2-S3-T5: checks the Eloquent models and relationships for the academic structure
 * (Term, Department, Program, Course, CoursePrerequisite, Curriculum, CurriculumCourse).
 *
 * Needs PostgreSQL and a separate test database: RefreshDatabase wipes the
 * database it runs on. See phpunit.xml: DB_DATABASE must point to the test database.
 */

use App\Enums\CourseCategory;
use App\Enums\CurriculumStatus;
use App\Enums\PrerequisiteType;
use App\Enums\Semester;
use App\Models\Course;
use App\Models\CoursePrerequisite;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Department;
use App\Models\Program;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * A small catalogue: CET with a dean, BSCpE with a chair, three courses,
 * and the BSCpE-2023 curriculum. Returns the models by name.
 *
 * @return array{dean: User, chair: User, cet: Department, cpe: Program, cpe111: Course, cpe121: Course, nstp: Course, curriculum: Curriculum}
 */
function seedCatalogue(): array
{
    $dean = User::factory()->create();
    $chair = User::factory()->faculty()->create();

    $cet = Department::create(['code' => 'CET', 'name' => 'College of Engineering and Technology', 'dean_user_id' => $dean->id]);
    $cpe = Program::create(['department_id' => $cet->id, 'code' => 'BSCpE', 'name' => 'Bachelor of Science in Computer Engineering', 'years' => 4, 'chair_user_id' => $chair->id]);

    $cpe111 = Course::create([
        'department_id' => $cet->id, 'code' => 'CpE 111', 'title' => 'Programming Logic and Design',
        'category' => CourseCategory::Professional, 'lec_units' => 2, 'lab_units' => 1,
        'lec_hours_per_week' => 2, 'lab_hours_per_week' => 3, 'required_lab_type' => 'computer',
    ]);
    $cpe121 = Course::create([
        'department_id' => $cet->id, 'code' => 'CpE 121', 'title' => 'Object-Oriented Programming',
        'category' => CourseCategory::Professional, 'lec_units' => 2, 'lab_units' => 1,
        'lec_hours_per_week' => 1.5, 'lab_hours_per_week' => 3,
    ]);
    $nstp = Course::create([
        'code' => 'NSTP 1', 'title' => 'National Service Training Program 1',
        'category' => CourseCategory::Institutional, 'lec_units' => 3,
        'lec_hours_per_week' => 3, 'is_credit_bearing' => false,
    ]);

    $curriculum = Curriculum::create([
        'program_id' => $cpe->id, 'code' => 'BSCpE-2023',
        'name' => 'BS Computer Engineering Curriculum 2023', 'effective_school_year' => '2023-2024',
    ]);

    return compact('dean', 'chair', 'cet', 'cpe', 'cpe111', 'cpe121', 'nstp', 'curriculum');
}

// ----------------------------------------------------------------------- Term

it('casts a term to an enum semester and real dates, and builds its label', function () {
    $term = Term::create([
        'school_year' => '2027-2028', 'semester' => Semester::First,
        'start_date' => '2027-08-09', 'end_date' => '2027-12-18',
    ])->refresh();

    expect($term->semester)->toBe(Semester::First)
        ->and($term->start_date)->toBeInstanceOf(Carbon::class)
        ->and($term->start_date->toDateString())->toBe('2027-08-09')
        ->and($term->is_active)->toBeFalse()
        ->and($term->label)->toBe('2027-2028 First Semester');
});

it('switches the old term off when another term is activated', function () {
    $first = Term::create(['school_year' => '2027-2028', 'semester' => 'first', 'start_date' => '2027-08-09', 'end_date' => '2027-12-18']);
    $second = Term::create(['school_year' => '2027-2028', 'semester' => 'second', 'start_date' => '2028-01-10', 'end_date' => '2028-05-20']);

    $first->activate();
    expect(Term::current()->id)->toBe($first->id);

    $second->activate();

    expect(Term::current()->id)->toBe($second->id)
        ->and($first->refresh()->is_active)->toBeFalse()
        ->and(Term::active()->count())->toBe(1);
});

it('returns no current term before one is activated', function () {
    expect(Term::current())->toBeNull();
});

it('does not let is_active be mass-assigned', function () {
    $term = Term::create([
        'school_year' => '2027-2028', 'semester' => 'first',
        'start_date' => '2027-08-09', 'end_date' => '2027-12-18', 'is_active' => true,
    ]);

    expect($term->refresh()->is_active)->toBeFalse();
});

it('lists terms in calendar order', function () {
    foreach ([['2028-2029', 'first'], ['2027-2028', 'summer'], ['2027-2028', 'first'], ['2027-2028', 'second']] as $i => [$year, $semester]) {
        Term::create(['school_year' => $year, 'semester' => $semester, 'start_date' => "203{$i}-01-01", 'end_date' => "203{$i}-02-01"]);
    }

    expect(Term::chronological()->get()->map(fn (Term $t) => $t->label)->all())->toBe([
        '2027-2028 First Semester', '2027-2028 Second Semester', '2027-2028 Summer', '2028-2029 First Semester',
    ]);
});

// -------------------------------------------------- Department, Program, User

it('links a department to its dean, programs and courses', function () {
    ['dean' => $dean, 'cet' => $cet, 'cpe' => $cpe] = seedCatalogue();

    expect($cet->dean->is($dean))->toBeTrue()
        ->and($cet->programs->pluck('id')->all())->toBe([$cpe->id])
        ->and($cet->courses()->count())->toBe(2)
        ->and($cet->is_active)->toBeTrue();
});

it('links a program to its department, chair and curricula', function () {
    ['chair' => $chair, 'cet' => $cet, 'cpe' => $cpe, 'curriculum' => $curriculum] = seedCatalogue();

    expect($cpe->department->is($cet))->toBeTrue()
        ->and($cpe->chair->is($chair))->toBeTrue()
        ->and($cpe->curricula->pluck('id')->all())->toBe([$curriculum->id])
        ->and($cpe->years)->toBe(4);
});

it('finds the departments a user is dean of and the programs they chair', function () {
    ['dean' => $dean, 'chair' => $chair, 'cet' => $cet, 'cpe' => $cpe] = seedCatalogue();

    expect($dean->deanOfDepartments->pluck('id')->all())->toBe([$cet->id])
        ->and($chair->chairedPrograms->pluck('id')->all())->toBe([$cpe->id])
        ->and($chair->deanOfDepartments)->toHaveCount(0);
});

it('lists only active departments and programs with active()', function () {
    ['cet' => $cet, 'cpe' => $cpe] = seedCatalogue();
    Department::create(['code' => 'OLD', 'name' => 'Closed College', 'is_active' => false]);
    Program::create(['department_id' => $cet->id, 'code' => 'BSOLD', 'name' => 'Closed Program', 'is_active' => false]);

    expect(Department::active()->pluck('id')->all())->toBe([$cet->id])
        ->and(Program::active()->pluck('id')->all())->toBe([$cpe->id]);
});

it('reads column defaults on a new model before it is reloaded', function () {
    ['cet' => $cet] = seedCatalogue();
    $program = Program::create(['department_id' => $cet->id, 'code' => 'BSECE', 'name' => 'Bachelor of Science in Electronics Engineering']);
    $course = Course::create(['code' => 'GE 1', 'title' => 'Understanding the Self', 'category' => 'institutional', 'lec_units' => 3, 'lec_hours_per_week' => 3]);

    expect($cet->is_active)->toBeTrue()
        ->and($program->years)->toBe(4)
        ->and($program->is_active)->toBeTrue()
        ->and($course->is_credit_bearing)->toBeTrue()
        ->and($course->lab_units)->toBe(0)
        ->and($course->lab_hours_per_week)->toBe('0.00')
        ->and((new Term)->is_active)->toBeFalse();
});

// --------------------------------------------------------------------- Course

it('casts course fields and works out units for the program of study', function () {
    ['cpe121' => $cpe121, 'nstp' => $nstp] = seedCatalogue();
    $cpe121->refresh();
    $nstp->refresh();

    expect($cpe121->category)->toBe(CourseCategory::Professional)
        ->and($cpe121->category->label())->toBe('Professional Courses')
        ->and($cpe121->lec_hours_per_week)->toBe('1.50')
        ->and($cpe121->total_units)->toBe(3)
        ->and($cpe121->credit_units)->toBe(3)
        ->and($cpe121->units_label)->toBe('3')
        ->and($nstp->is_credit_bearing)->toBeFalse()
        ->and($nstp->total_units)->toBe(3)
        ->and($nstp->credit_units)->toBe(0)
        ->and($nstp->units_label)->toBe('(3)')
        ->and($nstp->department)->toBeNull();
});

// ---------------------------------------------------------- CoursePrerequisite

it('links prerequisite rules both ways', function () {
    ['cpe111' => $cpe111, 'cpe121' => $cpe121] = seedCatalogue();

    $rule = $cpe121->prerequisites()->create(['required_course_id' => $cpe111->id]);
    $cpe121->prerequisites()->create(['required_year_level' => 2]);

    expect($rule->type)->toBe(PrerequisiteType::Prerequisite)
        ->and($rule->course->is($cpe121))->toBeTrue()
        ->and($rule->requiredCourse->is($cpe111))->toBeTrue()
        ->and($cpe121->prerequisites)->toHaveCount(2)
        ->and($cpe121->requiredCourses->pluck('code')->all())->toBe(['CpE 111'])
        ->and($cpe111->requiredBy->pluck('course_id')->all())->toBe([$cpe121->id]);
});

it('describes each kind of rule the way the program of study shows it', function () {
    ['cpe111' => $cpe111, 'cpe121' => $cpe121, 'nstp' => $nstp] = seedCatalogue();

    $course = $cpe121->prerequisites()->create(['required_course_id' => $cpe111->id]);
    $year = $cpe121->prerequisites()->create(['required_year_level' => 3]);
    $condition = $cpe121->prerequisites()->create(['condition' => 'Unreached cut-off score in English Qualifying Exam']);
    $coreq = $nstp->prerequisites()->create(['required_course_id' => $cpe111->id, 'type' => PrerequisiteType::Corequisite]);

    expect($course->description)->toBe('CpE 111')
        ->and($year->description)->toBe('3rd Year Standing')
        ->and($condition->description)->toBe('Unreached cut-off score in English Qualifying Exam')
        ->and($coreq->description)->toBe('CpE 111 (co-requisite)')
        ->and((new CoursePrerequisite(['required_year_level' => 1]))->description)->toBe('1st Year Standing')
        ->and((new CoursePrerequisite(['required_year_level' => 2]))->description)->toBe('2nd Year Standing')
        ->and((new CoursePrerequisite(['required_year_level' => 4]))->description)->toBe('4th Year Standing');
});

// --------------------------------------------------- Curriculum and its courses

it('uses the curricula table and starts a new curriculum as a draft', function () {
    ['curriculum' => $curriculum, 'cpe' => $cpe] = seedCatalogue();

    expect((new Curriculum)->getTable())->toBe('curricula')
        ->and((new Curriculum)->status)->toBe(CurriculumStatus::Draft)
        ->and($curriculum->refresh()->status)->toBe(CurriculumStatus::Draft)
        ->and($curriculum->isActive())->toBeFalse()
        ->and($curriculum->program->is($cpe))->toBeTrue();
});

it('lists only the active curricula of a program', function () {
    ['cpe' => $cpe, 'curriculum' => $draft] = seedCatalogue();
    $old = Curriculum::create(['program_id' => $cpe->id, 'code' => 'BSCpE-2018', 'name' => 'Old', 'effective_school_year' => '2018-2019', 'status' => CurriculumStatus::Active]);

    expect($cpe->activeCurricula->pluck('id')->all())->toBe([$old->id])
        ->and(Curriculum::active()->pluck('id')->all())->toBe([$old->id])
        ->and($cpe->curricula->pluck('code')->all())->toBe(['BSCpE-2018', 'BSCpE-2023']);
});

it('places courses in a curriculum and reads the placement back from both sides', function () {
    ['curriculum' => $curriculum, 'cpe111' => $cpe111, 'nstp' => $nstp] = seedCatalogue();

    $curriculum->courses()->attach($cpe111->id, ['year_level' => 1, 'semester' => 'first', 'map_code' => 'P-01']);
    $curriculum->courses()->attach($nstp->id, ['year_level' => 1, 'semester' => 'first']);

    $placed = $curriculum->courses()->where('courses.id', $cpe111->id)->first();

    expect($placed->pivot)->toBeInstanceOf(CurriculumCourse::class)
        ->and($placed->pivot->map_code)->toBe('P-01')
        ->and($placed->pivot->semester)->toBe(Semester::First)
        ->and($placed->pivot->id)->toBeInt()
        ->and($cpe111->curricula->first()->pivot->map_code)->toBe('P-01')
        ->and($curriculum->courses)->toHaveCount(2);
});

it('lists a curriculum in plan-of-study order: year, semester, then sort order', function () {
    ['curriculum' => $curriculum, 'cpe111' => $cpe111, 'cpe121' => $cpe121, 'nstp' => $nstp] = seedCatalogue();

    CurriculumCourse::create(['curriculum_id' => $curriculum->id, 'course_id' => $cpe121->id, 'year_level' => 1, 'semester' => 'second', 'map_code' => 'P-02']);
    CurriculumCourse::create(['curriculum_id' => $curriculum->id, 'course_id' => $nstp->id, 'year_level' => 1, 'semester' => 'first', 'sort_order' => 2]);
    CurriculumCourse::create(['curriculum_id' => $curriculum->id, 'course_id' => $cpe111->id, 'year_level' => 1, 'semester' => 'first', 'sort_order' => 1, 'map_code' => 'P-01']);

    $rows = $curriculum->curriculumCourses()->with('course')->get();

    expect($rows->map(fn (CurriculumCourse $row) => $row->course->code)->all())->toBe(['CpE 111', 'NSTP 1', 'CpE 121'])
        ->and($rows->first()->curriculum->is($curriculum))->toBeTrue()
        ->and($rows->first()->semester)->toBe(Semester::First)
        ->and($rows->first()->year_level)->toBe(1);
});

it('eager-loads the whole structure in one query per relation', function () {
    ['curriculum' => $curriculum, 'cpe111' => $cpe111, 'cpe121' => $cpe121] = seedCatalogue();
    $curriculum->courses()->attach($cpe111->id, ['year_level' => 1, 'semester' => 'first']);
    $curriculum->courses()->attach($cpe121->id, ['year_level' => 1, 'semester' => 'second']);
    $cpe121->prerequisites()->create(['required_course_id' => $cpe111->id]);

    DB::enableQueryLog();
    $departments = Department::with('dean', 'programs.chair', 'programs.curricula.curriculumCourses.course.prerequisites.requiredCourse')->get();
    $codes = $departments->first()->programs->first()->curricula->first()->curriculumCourses
        ->map(fn ($row) => $row->course->code.': '.$row->course->prerequisites->map->description->join(', '));
    $queries = count(DB::getQueryLog());

    expect($codes->all())->toBe(['CpE 111: ', 'CpE 121: CpE 111'])
        ->and($queries)->toBe(9);
});
