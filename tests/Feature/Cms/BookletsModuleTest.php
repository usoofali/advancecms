<?php

use App\Models\AcademicSession;
use App\Models\BookletBatch;
use App\Models\BookletItem;
use App\Models\BookletTemplate;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Program;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
    Student::$suppressEnrollmentNotification = true;
});

function createBookletsOfficer(?Institution $institution = null, string $roleName = 'Institutional Admin'): User
{
    $user = $institution
        ? User::factory()->for($institution)->create()
        : User::factory()->create(['institution_id' => null]);

    $user->roles()->sync([Role::where('role_name', $roleName)->value('role_id')]);

    return $user;
}

it('forbids unauthorized users from booklets routes', function (): void {
    $institution = Institution::factory()->create();
    $studentUser = createBookletsOfficer($institution, 'Student');

    $this->actingAs($studentUser)
        ->get(route('cms.booklets.index'))
        ->assertForbidden();

    $this->actingAs($studentUser)
        ->get(route('cms.booklets.templates'))
        ->assertForbidden();
});

it('creates color-coded templates, enforces required primary and back logos, and scaffolds program presets', function (): void {
    $institutionWithoutLogo = Institution::factory()->create([
        'name' => 'No Logo College',
        'logo_path' => null,
    ]);

    $institution = Institution::factory()->create([
        'name' => 'Al-Ilmu Science Academy Gusau',
        'address' => 'Janyau Ta Gabas Behind Jumu\'at Mosque, Gusau',
        'logo_path' => 'logos/al-ilmu.png',
    ]);
    $dept = Department::factory()->for($institution)->create(['name' => 'Languages']);
    $progEng = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $dept->id,
        'name' => 'English Education',
        'acronym' => 'ENG',
    ]);
    $progCsc = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $dept->id,
        'name' => 'Computer Science',
        'acronym' => 'CSC',
    ]);

    $superAdmin = createBookletsOfficer(null, 'Super Admin');
    $this->actingAs($superAdmin);

    // Fails if institution has no default logo and user does not upload a custom primary logo
    Livewire::test('pages::cms.booklets.templates')
        ->call('create')
        ->set('institution_id', (string) $institutionWithoutLogo->id)
        ->set('name', 'Missing Logo Booklet')
        ->set('badge_code', 'ENG')
        ->set('primary_logo_source', 'institution')
        ->call('save')
        ->assertHasErrors(['primary_logo']);

    // Works when custom primary logo is uploaded (and secondary affiliate logo stays optional)
    Storage::fake('public');
    $customLogo = UploadedFile::fake()->image('primary-crest.png', 100, 100);

    Livewire::test('pages::cms.booklets.templates')
        ->call('create')
        ->set('institution_id', (string) $institutionWithoutLogo->id)
        ->set('name', 'Custom Logo Booklet')
        ->set('badge_code', 'EDU')
        ->set('primary_logo_source', 'custom')
        ->set('primary_logo', $customLogo)
        ->call('save')
        ->assertHasNoErrors();

    $customTemplate = BookletTemplate::where('name', 'Custom Logo Booklet')->firstOrFail();
    expect($customTemplate->primary_logo_path)->not->toBeNull()
        ->and($customTemplate->secondary_logo_path)->toBeNull()
        ->and($customTemplate->resolvedBackCrestPath())->toBe($customTemplate->primary_logo_path);

    Livewire::test('pages::cms.booklets.templates')
        ->set('filter_institution_id', (string) $institution->id)
        ->call('scaffoldProgramPresets')
        ->assertHasNoErrors();

    expect(BookletTemplate::where('institution_id', $institution->id)->count())->toBe(2)
        ->and(BookletTemplate::where('program_id', $progEng->id)->value('badge_code'))->toBe('ENG')
        ->and(BookletTemplate::where('program_id', $progCsc->id)->value('badge_code'))->toBe('CSC');

    $secondaryBlackLogo = UploadedFile::fake()->image('affiliate.png', 100, 100);

    Livewire::test('pages::cms.booklets.templates')
        ->call('create')
        ->set('institution_id', (string) $institution->id)
        ->set('program_id', '')
        ->set('name', 'General Studies Shared Booklet')
        ->set('badge_code', 'GSE')
        ->set('accent_color', '#10803F')
        ->set('paper_size', 'a3_landscape')
        ->set('affiliation_text', 'COLLEGE OF EDUCATION KURA, KANO STATE')
        ->set('primary_logo_source', 'institution')
        ->set('secondary_logo', $secondaryBlackLogo)
        ->call('save')
        ->assertHasNoErrors();

    $gseTemplate = BookletTemplate::where('badge_code', 'GSE')->firstOrFail();
    expect($gseTemplate)
        ->program_id->toBeNull()
        ->paper_size->toBe('a3_landscape')
        ->accent_color->toBe('#10803F')
        ->and($gseTemplate->resolvedPrimaryLogoPath())->toBe('logos/al-ilmu.png')
        ->and($gseTemplate->secondary_logo_path)->not->toBeNull();

    // Non-super admin cannot edit another institution's template
    $otherInstAdmin = createBookletsOfficer($institutionWithoutLogo, 'Institutional Admin');
    $this->actingAs($otherInstAdmin);

    Livewire::test('pages::cms.booklets.templates')
        ->call('edit', $gseTemplate->id)
        ->assertForbidden();
});

it('loads registered candidates with invoice payment % rules, detects duplicates, allocates sequential serials, and prints covers', function (): void {
    $institution = Institution::factory()->create([
        'name' => 'Al-Ilmu Science Academy Gusau',
        'address' => 'Gusau, Zamfara State',
    ]);
    $dept = Department::factory()->for($institution)->create(['name' => 'Sciences']);
    $program = Program::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $dept->id,
        'name' => 'Computer Science',
        'acronym' => 'CSC',
    ]);
    $session = AcademicSession::create(['name' => '2026/2027', 'status' => 'active']);
    $semester = Semester::create(['academic_session_id' => $session->id, 'name' => 'first', 'status' => 'active']);
    $course = Course::factory()->create([
        'institution_id' => $institution->id,
        'department_id' => $dept->id,
        'program_id' => $program->id,
        'course_code' => 'CSC101',
        'title' => 'Introduction to Computing',
        'level' => 100,
        'semester' => 1,
    ]);

    $invoice = Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'department_id' => $dept->id,
        'program_id' => $program->id,
        'level' => '100',
        'category' => Invoice::CATEGORY_EXAM,
        'title' => 'Tuition Fee 2026',
    ]);

    Invoice::factory()->create([
        'institution_id' => $institution->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'department_id' => $dept->id,
        'program_id' => $program->id,
        'level' => '200',
        'category' => Invoice::CATEGORY_EXAM,
        'title' => 'Level 200 Only Fee',
    ]);

    $studentCleared = Student::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'first_name' => 'Amina',
        'last_name' => 'Bello',
        'gender' => 'female',
        'email' => 'amina.b@example.com',
        'matric_number' => 'CSC/2026/001',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    $studentUnpaid = Student::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'first_name' => 'Musa',
        'last_name' => 'Garba',
        'gender' => 'male',
        'email' => 'musa.g@example.com',
        'matric_number' => 'CSC/2026/002',
        'admission_year' => 2026,
        'entry_level' => 100,
        'status' => 'active',
    ]);

    CourseRegistration::create([
        'institution_id' => $institution->id,
        'student_id' => $studentCleared->id,
        'course_id' => $course->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'status' => 'registered',
        'is_carryover' => false,
    ]);

    CourseRegistration::create([
        'institution_id' => $institution->id,
        'student_id' => $studentUnpaid->id,
        'course_id' => $course->id,
        'academic_session_id' => $session->id,
        'semester_id' => $semester->id,
        'status' => 'registered',
        'is_carryover' => true,
    ]);

    StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $studentCleared->id,
        'invoice_id' => $invoice->id,
        'total_amount' => 100000,
        'amount_paid' => 60000,
        'balance' => 40000,
        'status' => 'partial',
    ]);

    StudentInvoice::create([
        'institution_id' => $institution->id,
        'student_id' => $studentUnpaid->id,
        'invoice_id' => $invoice->id,
        'total_amount' => 100000,
        'amount_paid' => 20000,
        'balance' => 80000,
        'status' => 'partial',
    ]);

    $template = BookletTemplate::create([
        'institution_id' => $institution->id,
        'program_id' => $program->id,
        'name' => 'Computer Science Booklet',
        'badge_code' => 'CSC',
        'accent_color' => '#9E8040',
        'paper_size' => 'a4_landscape',
        'affiliation_text' => 'COLLEGE OF EDUCATION KURA',
        'watermark_text' => 'AL-ILMU SCIENCE ACADEMY GUSAU',
        'serial_prefix' => 'CSC-26-',
        'serial_padding' => 5,
        'next_serial_number' => 1,
    ]);

    $examOfficer = createBookletsOfficer($institution, 'Exam Officer');
    $this->actingAs($examOfficer);

    $component = Livewire::test('pages::cms.booklets.index')
        ->call('openGenerator')
        ->set('gen_template_id', (string) $template->id)
        ->set('academic_session_id', (string) $session->id)
        ->set('semester_id', (string) $semester->id)
        ->set('program_id', (string) $program->id)
        ->set('level', '100')
        ->assertSee('Tuition Fee 2026 (Examination Fee')
        ->assertDontSee('Level 200 Only Fee')
        ->set('course_id', (string) $course->id)
        ->set('invoice_id', (string) $invoice->id)
        ->set('min_payment_percentage', '50')
        ->set('paper', 'Paper I')
        ->set('exam_date', '2026-12-20')
        ->set('exam_time', '09:00 AM')
        ->call('loadSystemCandidates')
        ->assertHasNoErrors();

    $rows = $component->get('candidateRows');
    expect($rows)->toHaveCount(2)
        ->and($rows[0]['admission_number'])->toBe('CSC/2026/001')
        ->and($rows[0]['selected'])->toBeTrue()
        ->and((float) $rows[0]['payment_percentage'])->toBe(60.0)
        ->and($rows[1]['admission_number'])->toBe('CSC/2026/002')
        ->and($rows[1]['selected'])->toBeFalse()
        ->and((float) $rows[1]['payment_percentage'])->toBe(20.0);

    $component->call('generateBatch')->assertHasNoErrors();

    $batch = BookletBatch::firstOrFail();
    $item = BookletItem::firstOrFail();
    expect($batch->total_booklets)->toBe(1)
        ->and($batch->start_serial)->toBe(1)
        ->and($batch->end_serial)->toBe(1)
        ->and($item->serial_number)->toBe('CSC-26-00001')
        ->and($item->admission_number)->toBe('CSC/2026/001')
        ->and($template->fresh()->next_serial_number)->toBe(2);

    // Second pass flags STU 1 as already issued
    $secondLoad = Livewire::test('pages::cms.booklets.index')
        ->call('openGenerator')
        ->set('gen_template_id', (string) $template->id)
        ->set('academic_session_id', (string) $session->id)
        ->set('semester_id', (string) $semester->id)
        ->set('program_id', (string) $program->id)
        ->set('course_id', (string) $course->id)
        ->call('loadSystemCandidates');

    $reloadedRows = $secondLoad->get('candidateRows');
    expect($reloadedRows[0]['already_issued'])->toBeTrue()
        ->and($reloadedRows[0]['existing_serial'])->toBe('CSC-26-00001')
        ->and($reloadedRows[0]['selected'])->toBeFalse();

    // Batches index displays linked invoice title + category and allows editing batch metadata
    Livewire::test('pages::cms.booklets.index')
        ->assertSee('Tuition Fee 2026 (Examination Fee)')
        ->call('editBatch', $batch->id)
        ->set('edit_title', 'CSC101 Updated Exam Batch')
        ->set('edit_paper', 'Paper II')
        ->set('edit_exam_date', '2026-12-21')
        ->set('edit_sync_items', true)
        ->call('updateBatch')
        ->assertHasNoErrors();

    expect($batch->fresh()->title)->toBe('CSC101 Updated Exam Batch')
        ->and($batch->fresh()->paper)->toBe('Paper II')
        ->and($item->fresh()->paper)->toBe('Paper II')
        ->and($item->fresh()->exam_date)->toBe('2026-12-21')
        ->and($item->fresh()->serial_number)->toBe('CSC-26-00001');

    // Printable Booklet Cover renders pre-filled metadata, serial, and watermark
    $this->get(route('cms.booklets.print', $batch))
        ->assertSuccessful()
        ->assertSee('CSC-26-00001')
        ->assertSee('CSC/2026/001')
        ->assertSee('CSC101')
        ->assertSee('Paper II')
        ->assertSee('Introduction to Computing')
        ->assertSee('COLLEGE OF EDUCATION KURA')
        ->assertSee("For Examiner's", false)
        ->assertSee('INSTRUCTION TO CANDIDATES');

    // Course Exam Attendance & Sign-Off Sheet shows course level + program + invoice in header, without Prog / Lvl column
    $this->get(route('cms.booklets.print-attendance', [
        'institution_id' => $institution->id,
        'session_id' => $session->id,
        'semester_id' => $semester->id,
        'course_id' => $course->id,
        'batch_id' => $batch->id,
    ]))
        ->assertSuccessful()
        ->assertSee('Examination Attendance & Booklet Sign-Off Sheet')
        ->assertSee('Computer Science')
        ->assertSee('100L')
        ->assertSee('Tuition Fee 2026 (Examination Fee)')
        ->assertDontSee('Prog / Lvl')
        ->assertSee('CSC/2026/001')
        ->assertSee('Amina Bello')
        ->assertSee('CSC-26-00001')
        ->assertSee('CSC/2026/002')
        ->assertSee('Musa Garba')
        ->assertSee('CO');

    // Void & Reissue via Serial Registry
    Livewire::test('pages::cms.booklets.serials')
        ->call('confirmVoidAndReissue', $item->id)
        ->set('void_reason', 'Smudged ink')
        ->call('executeVoidAndReissue')
        ->assertHasNoErrors();

    expect($item->fresh()->status)->toBe('voided')
        ->and(BookletItem::where('serial_number', 'CSC-26-00002')->first())
        ->not->toBeNull()
        ->admission_number->toBe('CSC/2026/001')
        ->and($template->fresh()->next_serial_number)->toBe(3);
});

it('imports structured csv candidate records and generates serialized booklets', function (): void {
    $institution = Institution::factory()->create(['name' => 'Al-Ilmu Science Academy Gusau']);
    $template = BookletTemplate::create([
        'institution_id' => $institution->id,
        'name' => 'General Studies Booklet',
        'badge_code' => 'GSE',
        'accent_color' => '#10803F',
        'paper_size' => 'a4_landscape',
        'serial_padding' => 5,
        'next_serial_number' => 10,
    ]);

    $csvContent = "admission_number,name,department,exam_code,paper,level_set,course,date,time\n"
        ."ADM/2026/101,Zainab Lawal,Biology Education,GSE 101,Paper I,100L,Use of English,2026-12-22,10:00 AM\n"
        ."ADM/2026/102,Ibrahim Sani,Chemistry Education,GSE 101,Paper I,100L,Use of English,2026-12-22,10:00 AM\n";

    $file = UploadedFile::fake()->createWithContent('candidates.csv', $csvContent);

    $admin = createBookletsOfficer($institution, 'Institutional Admin');
    $this->actingAs($admin);

    Livewire::test('pages::cms.booklets.index')
        ->call('openGenerator')
        ->set('gen_template_id', (string) $template->id)
        ->set('source_type', 'csv')
        ->set('batch_title', 'GSE 101 CSV Import')
        ->set('csvFile', $file)
        ->call('parseCsvCandidates')
        ->assertHasNoErrors()
        ->call('generateBatch')
        ->assertHasNoErrors();

    $batch = BookletBatch::where('title', 'GSE 101 CSV Import')->firstOrFail();
    expect($batch->total_booklets)->toBe(2)
        ->and($batch->start_serial)->toBe(10)
        ->and($batch->end_serial)->toBe(11)
        ->and($template->fresh()->next_serial_number)->toBe(12);

    $this->get(route('cms.booklets.print', $batch))
        ->assertSuccessful()
        ->assertSee('00010')
        ->assertSee('00011')
        ->assertSee('ADM/2026/101')
        ->assertSee('ADM/2026/102')
        ->assertSee('Use of English');
});
