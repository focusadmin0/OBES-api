<?php

/**
 * E2-S4-T5: checks the Eloquent models and relationships for people and facilities
 * (Faculty, FacultyAvailability, FacultyDegree, FacultyLicense, FacultyAssignment,
 * FacultyTraining, Building, Room, Section, Student) and the links added to
 * User, Department, Program, Curriculum, Course and Term.
 *
 * Needs PostgreSQL and a separate test database: RefreshDatabase wipes the
 * database it runs on. See phpunit.xml: DB_DATABASE must point to the test database.
 */

use App\Enums\AcademicStanding;
use App\Enums\Availability;
use App\Enums\CourseCategory;
use App\Enums\DegreeLevel;
use App\Enums\DegreeStatus;
use App\Enums\EmploymentType;
use App\Enums\EntryType;
use App\Enums\FacultyTenure;
use App\Enums\InstitutionStatus;
use App\Enums\RoomType;
use App\Enums\Semester;
use App\Enums\StudentStatus;
use App\Enums\TrainingKind;
use App\Enums\TrainingLevel;
use App\Models\Building;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\FacultyAssignment;
use App\Models\FacultyAvailability;
use App\Models\FacultyDegree;
use App\Models\FacultyLicense;
use App\Models\FacultyTraining;
use App\Models\Program;
use App\Models\Room;
use App\Models\Section;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * A small school: CET, BSCpE with its 2023 curriculum, two terms, two courses,
 * and one faculty member (Ana Reyes). Returns the models by name.
 *
 * @return array{cet: Department, cpe: Program, curriculum: Curriculum, first: Term, second: Term, cpe111: Course, cpe121: Course, user: User, faculty: Faculty}
 */
function seedPeopleAndFacilities(): array
{
    $cet = Department::create(['code' => 'CET', 'name' => 'College of Engineering and Technology']);
    $cpe = Program::create(['department_id' => $cet->id, 'code' => 'BSCpE', 'name' => 'Bachelor of Science in Computer Engineering']);
    $curriculum = Curriculum::create([
        'program_id' => $cpe->id, 'code' => 'BSCpE-2023',
        'name' => 'BS Computer Engineering Curriculum 2023', 'effective_school_year' => '2023-2024',
    ]);
    $first = Term::create(['school_year' => '2027-2028', 'semester' => Semester::First, 'start_date' => '2027-08-02', 'end_date' => '2027-12-18']);
    $second = Term::create(['school_year' => '2027-2028', 'semester' => Semester::Second, 'start_date' => '2028-01-08', 'end_date' => '2028-05-20']);

    $cpe111 = Course::create([
        'department_id' => $cet->id, 'code' => 'CpE 111', 'title' => 'Programming Logic and Design',
        'category' => CourseCategory::Professional, 'lec_units' => 2, 'lab_units' => 1,
        'lec_hours_per_week' => 2, 'lab_hours_per_week' => 3, 'required_lab_type' => 'computer',
    ]);
    $cpe121 = Course::create([
        'department_id' => $cet->id, 'code' => 'CpE 121', 'title' => 'Object-Oriented Programming',
        'category' => CourseCategory::Professional, 'lec_units' => 2, 'lab_units' => 1,
        'lec_hours_per_week' => 2, 'lab_hours_per_week' => 3,
    ]);

    $user = User::factory()->faculty()->create(['first_name' => 'Ana', 'middle_name' => null, 'last_name' => 'Reyes']);
    $faculty = Faculty::create([
        'user_id' => $user->id, 'department_id' => $cet->id, 'employee_no' => 'E-0001',
        'academic_rank' => 'RF5', 'tenure' => FacultyTenure::Permanent,
        'max_units' => 24, 'max_hours_per_week' => 24,
    ]);

    return compact('cet', 'cpe', 'curriculum', 'first', 'second', 'cpe111', 'cpe121', 'user', 'faculty');
}

// -------------------------------------------------------------------- Faculty

it('uses the faculty table and casts its fields', function () {
    ['faculty' => $faculty] = seedPeopleAndFacilities();
    $faculty->refresh();

    expect($faculty->getTable())->toBe('faculty')
        ->and($faculty->tenure)->toBe(FacultyTenure::Permanent)
        ->and($faculty->tenure->shortLabel())->toBe('P')
        ->and($faculty->employment_type)->toBe(EmploymentType::FullTime)
        ->and($faculty->institution_status)->toBe(InstitutionStatus::FullTime)
        ->and($faculty->max_units)->toBe(24)
        ->and($faculty->max_hours_per_week)->toBe('24.00')
        ->and($faculty->is_active)->toBeTrue()
        ->and($faculty->full_name)->toBe('Ana Reyes');
});

it('reads faculty column defaults on a new model before it is saved', function () {
    $faculty = new Faculty;

    expect($faculty->employment_type)->toBe(EmploymentType::FullTime)
        ->and($faculty->institution_status)->toBe(InstitutionStatus::FullTime)
        ->and($faculty->is_active)->toBeTrue();
});

it('links a faculty profile to its user and department, both ways', function () {
    ['cet' => $cet, 'user' => $user, 'faculty' => $faculty] = seedPeopleAndFacilities();

    expect($faculty->user->is($user))->toBeTrue()
        ->and($faculty->department->is($cet))->toBeTrue()
        ->and($user->facultyProfile->is($faculty))->toBeTrue()
        ->and($user->studentProfile)->toBeNull()
        ->and($cet->faculty->pluck('id')->all())->toBe([$faculty->id]);
});

it('lists the courses a faculty member can teach, and who can teach a course', function () {
    ['faculty' => $faculty, 'cpe111' => $cpe111, 'cpe121' => $cpe121] = seedPeopleAndFacilities();

    $faculty->courses()->attach($cpe111);

    expect($faculty->courses->pluck('code')->all())->toBe(['CpE 111'])
        ->and($cpe111->qualifiedFaculty->pluck('id')->all())->toBe([$faculty->id])
        ->and($faculty->canTeach($cpe111))->toBeTrue()
        ->and($faculty->canTeach($cpe121))->toBeFalse();
});

it('lists only active faculty with active()', function () {
    ['faculty' => $faculty, 'cet' => $cet] = seedPeopleAndFacilities();
    Faculty::create([
        'user_id' => User::factory()->faculty()->create()->id, 'department_id' => $cet->id,
        'tenure' => FacultyTenure::NonPermanent, 'max_units' => 6, 'max_hours_per_week' => 6, 'is_active' => false,
    ]);

    expect(Faculty::active()->pluck('id')->all())->toBe([$faculty->id]);
});

// -------------------------------------------------------- FacultyAvailability

it('lists availability by day and time, and casts it to an enum', function () {
    ['faculty' => $faculty] = seedPeopleAndFacilities();

    $faculty->availability()->createMany([
        ['day_of_week' => 3, 'start_time' => '13:00', 'end_time' => '17:00', 'availability' => Availability::Preferred],
        ['day_of_week' => 1, 'start_time' => '13:00', 'end_time' => '17:00', 'availability' => Availability::Available],
        ['day_of_week' => 1, 'start_time' => '07:30', 'end_time' => '12:00', 'availability' => Availability::Unavailable],
    ]);

    $windows = $faculty->availability()->get();

    expect($windows->map(fn ($w) => "{$w->day_of_week} {$w->start_time}")->all())
        ->toBe(['1 07:30:00', '1 13:00:00', '3 13:00:00'])
        ->and($windows->first()->availability)->toBe(Availability::Unavailable)
        ->and((new FacultyAvailability)->getTable())->toBe('faculty_availability');
});

it('gives a term its own windows first, then the every-term ones', function () {
    ['faculty' => $faculty, 'first' => $first, 'second' => $second] = seedPeopleAndFacilities();

    $everyTerm = $faculty->availability()->create(['day_of_week' => 1, 'start_time' => '07:30', 'end_time' => '12:00', 'availability' => 'available']);
    $firstOnly = $faculty->availability()->create(['term_id' => $first->id, 'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '10:00', 'availability' => 'unavailable']);
    $faculty->availability()->create(['term_id' => $second->id, 'day_of_week' => 2, 'start_time' => '08:00', 'end_time' => '10:00', 'availability' => 'unavailable']);

    $forFirst = FacultyAvailability::forTerm($first)->get();

    expect($forFirst->pluck('id')->all())->toBe([$firstOnly->id, $everyTerm->id])
        ->and($everyTerm->appliesToEveryTerm())->toBeTrue()
        ->and($firstOnly->appliesToEveryTerm())->toBeFalse()
        ->and($firstOnly->term->is($first))->toBeTrue();
});

// ------------------------------------------------ degrees, licenses, trainings

it('lists degrees highest level first and counts only completed ones', function () {
    ['faculty' => $faculty] = seedPeopleAndFacilities();

    $faculty->degrees()->createMany([
        ['level' => DegreeLevel::Bachelor, 'field' => 'BS Computer Engineering', 'school' => 'Sample State University', 'year_completed' => 2008],
        ['level' => DegreeLevel::Doctorate, 'field' => 'Doctor of Engineering', 'school' => 'Sample State University', 'status' => DegreeStatus::Candidate],
        ['level' => DegreeLevel::Master, 'field' => 'Master in Engineering-ECE', 'school' => 'Sample State University', 'year_completed' => 2015],
    ]);

    $degrees = $faculty->degrees()->get();

    expect($degrees->map(fn ($d) => $d->level)->all())->toBe([DegreeLevel::Doctorate, DegreeLevel::Master, DegreeLevel::Bachelor])
        ->and($degrees->first()->status->label())->toBe('Candidate for graduation')
        ->and(DegreeLevel::Master->label())->toBe("Master's")
        ->and(FacultyDegree::completed()->count())->toBe(2)
        ->and((new FacultyDegree)->status)->toBe(DegreeStatus::Completed);
});

it('tells expired licenses from ones about to lapse', function () {
    ['faculty' => $faculty] = seedPeopleAndFacilities();
    $this->travelTo(Carbon::parse('2027-07-01'));

    $expired = $faculty->licenses()->create(['license_type' => 'Electronics Engineer', 'license_no' => '0012345', 'valid_until' => '2027-06-30']);
    $soon = $faculty->licenses()->create(['license_type' => 'Electronics Technician', 'license_no' => '0054321', 'valid_until' => '2027-08-15']);
    $later = $faculty->licenses()->create(['license_type' => 'Certified Computer Engineer', 'license_no' => 'CCPE-0099', 'valid_until' => '2029-01-01']);
    $noDate = FacultyLicense::create(['faculty_id' => $faculty->id, 'license_type' => 'Registered Electrical Engineer', 'license_no' => 'REE-0001']);

    expect($expired->isExpired())->toBeTrue()
        ->and($soon->isExpired())->toBeFalse()
        ->and($noDate->isExpired())->toBeFalse()
        ->and($later->valid_until)->toBeInstanceOf(Carbon::class)
        ->and(FacultyLicense::expiringWithin(60)->pluck('id')->all())->toBe([$soon->id]);
});

it('lists trainings latest first and picks those of one school year', function () {
    ['faculty' => $faculty] = seedPeopleAndFacilities();

    $faculty->trainings()->createMany([
        ['title' => 'OBE Workshop', 'kind' => TrainingKind::Workshop, 'level' => TrainingLevel::National, 'start_date' => '2027-10-14', 'end_date' => '2027-10-15'],
        ['title' => 'IECEP Convention', 'kind' => TrainingKind::Congress, 'level' => TrainingLevel::National, 'start_date' => '2028-02-20', 'end_date' => '2028-02-22'],
        ['title' => 'Old Seminar', 'kind' => TrainingKind::Seminar, 'level' => TrainingLevel::Local, 'start_date' => '2026-09-01', 'end_date' => '2026-09-01'],
    ]);

    expect($faculty->trainings()->pluck('title')->all())->toBe(['IECEP Convention', 'OBE Workshop', 'Old Seminar'])
        ->and(FacultyTraining::between('2027-06-01', '2028-05-31')->pluck('title')->all())->toBe(['OBE Workshop', 'IECEP Convention'])
        ->and(FacultyTraining::first()->kind)->toBeInstanceOf(TrainingKind::class)
        ->and(FacultyTraining::first()->start_date)->toBeInstanceOf(Carbon::class);
});

// ------------------------------------------------------- FacultyAssignment

it('lowers the teaching hours by that term\'s non-teaching assignments', function () {
    ['faculty' => $faculty, 'first' => $first, 'second' => $second] = seedPeopleAndFacilities();

    $faculty->assignments()->createMany([
        ['term_id' => $first->id, 'role' => 'Program Head', 'load_credit_hours' => 9],
        ['term_id' => $first->id, 'role' => 'Research Coordinator', 'load_credit_hours' => 3.5],
        ['term_id' => $second->id, 'role' => 'Program Head', 'load_credit_hours' => 30],
    ]);

    expect($faculty->teachingHoursFor($first))->toBe(11.5)
        ->and($faculty->teachingHoursFor($second))->toBe(0.0)
        ->and(FacultyAssignment::first()->load_credit_hours)->toBe('9.00')
        ->and(FacultyAssignment::first()->term->is($first))->toBeTrue()
        ->and((new FacultyAssignment)->load_credit_hours)->toBe('0.00');
});

// ----------------------------------------------------------- Building, Room

it('links rooms to their building and reads their defaults', function () {
    $building = Building::create(['code' => 'MH', 'name' => 'Main Hall']);
    $building->rooms()->create(['code' => 'MH502']);
    $room = $building->rooms()->create(['code' => 'MH501'])->refresh();

    expect($building->rooms->pluck('code')->all())->toBe(['MH501', 'MH502'])
        ->and($room->building->is($building))->toBeTrue()
        ->and($room->aliases)->toBe([])
        ->and($room->room_type)->toBe(RoomType::Lecture)
        ->and($room->capacity)->toBe(40)
        ->and($room->display_name)->toBe('MH501')
        ->and((new Room)->aliases)->toBe([]);
});

it('saves aliases as a list and finds a room by code or alias, ignoring case', function () {
    $building = Building::create(['code' => 'EB', 'name' => 'Engineering Building']);
    $lab = Room::create([
        'building_id' => $building->id, 'code' => 'EB301', 'name' => 'Computer Lab 1',
        'aliases' => ['SMART', 'Smart Lab'], 'room_type' => RoomType::Lab, 'lab_type' => 'computer',
    ]);
    Room::create(['building_id' => $building->id, 'code' => 'EB302', 'aliases' => ['Net Lab']]);

    expect($lab->fresh()->aliases)->toBe(['SMART', 'Smart Lab'])
        ->and($lab->display_name)->toBe('EB301 (Computer Lab 1)')
        ->and(Room::matching('  smart lab ')->pluck('code')->all())->toBe(['EB301'])
        ->and(Room::matching('eb301')->pluck('code')->all())->toBe(['EB301'])
        ->and(Room::matching('net lab')->pluck('code')->all())->toBe(['EB302'])
        ->and(Room::matching('Library')->exists())->toBeFalse();
});

it('tells whether a room can hold a course\'s lab hours', function () {
    ['cpe111' => $needsComputerLab, 'cpe121' => $anyLab] = seedPeopleAndFacilities();
    $building = Building::create(['code' => 'EB', 'name' => 'Engineering Building']);

    $computerLab = Room::create(['building_id' => $building->id, 'code' => 'EB301', 'room_type' => 'lab', 'lab_type' => 'computer']);
    $electronicsLab = Room::create(['building_id' => $building->id, 'code' => 'EB302', 'room_type' => 'lab', 'lab_type' => 'electronics']);
    $generalLab = Room::create(['building_id' => $building->id, 'code' => 'EB303', 'room_type' => 'lab']);
    $lectureRoom = Room::create(['building_id' => $building->id, 'code' => 'EB304']);

    expect($computerLab->suitsLabOf($needsComputerLab))->toBeTrue()
        ->and($electronicsLab->suitsLabOf($needsComputerLab))->toBeFalse()
        ->and($generalLab->suitsLabOf($needsComputerLab))->toBeFalse()
        ->and($generalLab->suitsLabOf($anyLab))->toBeTrue()
        ->and($electronicsLab->suitsLabOf($anyLab))->toBeTrue()
        ->and($lectureRoom->suitsLabOf($anyLab))->toBeFalse();
});

it('lists only active rooms with active()', function () {
    $building = Building::create(['code' => 'MH', 'name' => 'Main Hall']);
    Room::create(['building_id' => $building->id, 'code' => 'MH501']);
    Room::create(['building_id' => $building->id, 'code' => 'MH502', 'is_active' => false]);

    expect(Room::active()->pluck('code')->all())->toBe(['MH501']);
});

// ---------------------------------------------------------- Section, Student

it('links a section to its term, program, curriculum, adviser and students, both ways', function () {
    ['cpe' => $cpe, 'curriculum' => $curriculum, 'first' => $first, 'faculty' => $faculty] = seedPeopleAndFacilities();

    $section = Section::create([
        'term_id' => $first->id, 'program_id' => $cpe->id, 'curriculum_id' => $curriculum->id,
        'year_level' => 1, 'name' => 'BSCpE 1-A', 'adviser_faculty_id' => $faculty->id,
    ]);
    $student = Student::create([
        'user_id' => User::factory()->student()->create()->id, 'student_no' => '2027-00001',
        'program_id' => $cpe->id, 'curriculum_id' => $curriculum->id, 'section_id' => $section->id,
    ]);

    expect($section->term->is($first))->toBeTrue()
        ->and($section->program->is($cpe))->toBeTrue()
        ->and($section->curriculum->is($curriculum))->toBeTrue()
        ->and($section->adviser->is($faculty))->toBeTrue()
        ->and($section->students->pluck('id')->all())->toBe([$student->id])
        ->and($section->max_students)->toBe(40)
        ->and($faculty->advisedSections->pluck('id')->all())->toBe([$section->id])
        ->and($first->sections->pluck('id')->all())->toBe([$section->id])
        ->and($cpe->sections->pluck('id')->all())->toBe([$section->id])
        ->and($curriculum->sections->pluck('id')->all())->toBe([$section->id]);
});

it('lists one term\'s sections by year and name', function () {
    ['cpe' => $cpe, 'curriculum' => $curriculum, 'first' => $first, 'second' => $second] = seedPeopleAndFacilities();
    $make = fn (Term $term, int $year, string $name) => Section::create([
        'term_id' => $term->id, 'program_id' => $cpe->id, 'curriculum_id' => $curriculum->id, 'year_level' => $year, 'name' => $name,
    ]);
    $make($first, 2, 'BSCpE 2-A');
    $make($first, 1, 'BSCpE 1-B');
    $make($first, 1, 'BSCpE 1-A');
    $make($second, 1, 'BSCpE 1-C');

    expect(Section::inTerm($first)->pluck('name')->all())->toBe(['BSCpE 1-A', 'BSCpE 1-B', 'BSCpE 2-A']);
});

it('casts a student\'s fields and links them to their user, program, curriculum and graduation term', function () {
    ['cpe' => $cpe, 'curriculum' => $curriculum, 'second' => $second] = seedPeopleAndFacilities();
    $user = User::factory()->student()->create(['first_name' => 'Ben', 'middle_name' => null, 'last_name' => 'Cruz']);

    $student = Student::create([
        'user_id' => $user->id, 'student_no' => '2024-00007', 'program_id' => $cpe->id, 'curriculum_id' => $curriculum->id,
        'year_level' => 4, 'entry_type' => EntryType::Transferee, 'academic_standing' => AcademicStanding::Irregular,
        'status' => StudentStatus::Graduated, 'graduation_term_id' => $second->id, 'batch_year' => 2028,
    ])->refresh();

    expect($student->entry_type)->toBe(EntryType::Transferee)
        ->and($student->academic_standing->label())->toBe('Irregular')
        ->and($student->status)->toBe(StudentStatus::Graduated)
        ->and($student->isGraduated())->toBeTrue()
        ->and($student->batch_year)->toBe(2028)
        ->and($student->full_name)->toBe('Ben Cruz')
        ->and($student->user->is($user))->toBeTrue()
        ->and($user->studentProfile->is($student))->toBeTrue()
        ->and($student->program->is($cpe))->toBeTrue()
        ->and($student->curriculum->is($curriculum))->toBeTrue()
        ->and($student->section)->toBeNull()
        ->and($student->graduationTerm->is($second))->toBeTrue()
        ->and($cpe->students->pluck('id')->all())->toBe([$student->id])
        ->and($curriculum->students->pluck('id')->all())->toBe([$student->id]);
});

it('reads student column defaults on a new model before it is saved', function () {
    $student = new Student;

    expect($student->year_level)->toBe(1)
        ->and($student->entry_type)->toBe(EntryType::Freshman)
        ->and($student->academic_standing)->toBe(AcademicStanding::Regular)
        ->and($student->status)->toBe(StudentStatus::Enrolled);
});

it('picks enrolled students and a program\'s graduating batch for a term', function () {
    ['cpe' => $cpe, 'curriculum' => $curriculum, 'first' => $first, 'second' => $second] = seedPeopleAndFacilities();
    $make = fn (string $no, array $extra = []) => Student::create(array_merge([
        'user_id' => User::factory()->student()->create()->id, 'student_no' => $no,
        'program_id' => $cpe->id, 'curriculum_id' => $curriculum->id,
    ], $extra));

    $enrolled = $make('2027-00001');
    $make('2027-00002', ['status' => StudentStatus::Inactive]);
    $grad = $make('2024-00001', ['status' => StudentStatus::Graduated, 'graduation_term_id' => $second->id, 'batch_year' => 2028]);
    $make('2023-00001', ['status' => StudentStatus::Graduated, 'graduation_term_id' => $first->id, 'batch_year' => 2027]);

    expect(Student::enrolled()->pluck('id')->all())->toBe([$enrolled->id])
        ->and(Student::graduatingBatch($cpe, $second)->pluck('id')->all())->toBe([$grad->id]);
});

// ------------------------------------------------------------------ queries

it('eager-loads faculty and sections in one query per relation', function () {
    ['cpe' => $cpe, 'curriculum' => $curriculum, 'first' => $first, 'faculty' => $faculty, 'cpe111' => $cpe111] = seedPeopleAndFacilities();
    $faculty->courses()->attach($cpe111);
    $faculty->degrees()->create(['level' => 'master', 'field' => 'Master in Engineering-ECE', 'school' => 'Sample State University', 'year_completed' => 2015]);
    $section = Section::create(['term_id' => $first->id, 'program_id' => $cpe->id, 'curriculum_id' => $curriculum->id, 'year_level' => 1, 'name' => 'BSCpE 1-A', 'adviser_faculty_id' => $faculty->id]);
    Student::create(['user_id' => User::factory()->student()->create()->id, 'student_no' => '2027-00001', 'program_id' => $cpe->id, 'curriculum_id' => $curriculum->id, 'section_id' => $section->id]);

    DB::enableQueryLog();
    $loaded = Faculty::with(['user', 'department', 'courses', 'degrees', 'advisedSections.students.user'])->get();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBe(8)
        ->and($loaded->first()->advisedSections->first()->students->first()->user)->not->toBeNull();
});
