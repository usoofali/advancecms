<?php

use App\Models\Institution;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

it('downloads valid xlsx and csv import templates for staff, students, and courses', function (string $type, string $expectedHeader): void {
    $institution = Institution::factory()->create();
    $admin = User::factory()
        ->for($institution)
        ->withRole('Institutional Admin')
        ->create();

    $xlsxResponse = $this->actingAs($admin)
        ->get(route('cms.import-templates.download', ['type' => $type, 'format' => 'xlsx']));

    $xlsxResponse
        ->assertSuccessful()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertDownload("{$type}-import-template.xlsx");

    expect(substr($xlsxResponse->streamedContent(), 0, 2))->toBe('PK');

    $csvResponse = $this->actingAs($admin)
        ->get(route('cms.import-templates.download', ['type' => $type, 'format' => 'csv']));

    $csvResponse
        ->assertSuccessful()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertDownload("{$type}-import-template.csv");

    expect($csvResponse->streamedContent())->toContain($expectedHeader);
})->with([
    'staff' => ['staff', 'first_name,last_name,email,designation,role_name'],
    'students' => ['students', 'first_name,last_name,email,gender,program_acronym'],
    'courses' => ['courses', 'course_code,title,credit_unit,level,semester'],
]);

it('forbids unauthorized users from downloading import templates', function (): void {
    $institution = Institution::factory()->create();
    $student = User::factory()
        ->for($institution)
        ->withRole('Student')
        ->create();

    $this->actingAs($student)
        ->get(route('cms.import-templates.download', ['type' => 'staff', 'format' => 'xlsx']))
        ->assertForbidden();
});
