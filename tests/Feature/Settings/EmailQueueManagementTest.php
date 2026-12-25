<?php

use App\Models\EmailLog;
use App\Models\Institution;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

it('enforces system.manage permission on the settings mail queue page', function (): void {
    $institution = Institution::factory()->create();
    $superAdmin = User::factory()->withRole('Super Admin')->create();
    $student = User::factory()->for($institution)->withRole('Student')->create();

    $this->get(route('settings.mail-queue'))->assertRedirect(route('login'));

    $this->actingAs($student)
        ->get(route('settings.mail-queue'))
        ->assertForbidden();

    $this->actingAs($superAdmin)
        ->get(route('settings.mail-queue'))
        ->assertSuccessful()
        ->assertSee('Email Queue & Delivery');
});

it('automatically logs sent emails via MessageSent listener and lets admins view, delete, and clear sent logs', function (): void {
    $superAdmin = User::factory()->withRole('Super Admin')->create();

    // Send a real email via Laravel's array mailer so MessageSent fires
    Mail::raw('Test body content', function ($message): void {
        $message->to('applicant@example.com', 'Aliyu Yusuf')
            ->from('msa@yumitsolutions.com', 'Landmark College')
            ->subject('Admission Offer Notice');
    });

    $log = EmailLog::query()->first();
    expect($log)->not->toBeNull()
        ->and($log->recipient_email)->toBe('applicant@example.com')
        ->and($log->recipient_name)->toBe('Aliyu Yusuf')
        ->and($log->from_name)->toBe('Landmark College')
        ->and($log->subject)->toBe('Admission Offer Notice')
        ->and($log->body_text)->toContain('Test body content');

    $this->actingAs($superAdmin);

    Livewire::test('pages::settings.⚡mail-queue')
        ->call('setTab', 'sent')
        ->assertSee('applicant@example.com')
        ->assertSee('Admission Offer Notice')
        ->call('viewSentEmail', $log->id)
        ->assertSet('viewingEmailId', $log->id)
        ->assertSet('viewingEmailSubject', 'Admission Offer Notice')
        ->assertSet('viewingEmailText', 'Test body content')
        ->call('deleteSentLog', $log->id)
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'success');

    expect(EmailLog::query()->count())->toBe(0);

    EmailLog::create([
        'recipient_email' => 'second@example.com',
        'subject' => 'Second Email',
        'sent_at' => now(),
    ]);

    Livewire::test('pages::settings.⚡mail-queue')
        ->call('clearSentLogs')
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'success');

    expect(EmailLog::query()->count())->toBe(0);
});

it('lists pending jobs, allows deleting a single pending job, and flushes all pending jobs', function (): void {
    $superAdmin = User::factory()->withRole('Super Admin')->create();

    $jobId1 = DB::table('jobs')->insertGetId([
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'App\\Notifications\\AdmissionDecisionNotification']),
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->timestamp,
        'created_at' => now()->timestamp,
    ]);

    DB::table('jobs')->insert([
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'App\\Notifications\\ApplicationSubmittedNotification']),
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->timestamp,
        'created_at' => now()->timestamp,
    ]);

    $this->actingAs($superAdmin);

    Livewire::test('pages::settings.⚡mail-queue')
        ->assertSee('AdmissionDecisionNotification')
        ->assertSee('ApplicationSubmittedNotification')
        ->call('deletePendingJob', $jobId1)
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'success');

    expect(DB::table('jobs')->count())->toBe(1);

    Livewire::test('pages::settings.⚡mail-queue')
        ->call('flushPendingQueue')
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'success');

    expect(DB::table('jobs')->count())->toBe(0);
});

it('displays failed email reasons clearly, inspects full trace, deletes individual failed jobs, and cleans all failed jobs', function (): void {
    $superAdmin = User::factory()->withRole('Super Admin')->create();

    $uuid1 = (string) Str::uuid();
    $uuid2 = (string) Str::uuid();

    $failedId1 = DB::table('failed_jobs')->insertGetId([
        'uuid' => $uuid1,
        'connection' => 'database',
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'App\\Notifications\\AdmissionDecisionNotification']),
        'exception' => "Symfony\\Component\\Mailer\\Exception\\TransportException: Connection to \"ssl://smtp.hostinger.com:465\" timed out.\n#0 vendor/symfony/mailer/Transport/Smtp/Stream/SocketStream.php(154)",
        'failed_at' => now(),
    ]);

    DB::table('failed_jobs')->insert([
        'uuid' => $uuid2,
        'connection' => 'database',
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'App\\Mail\\PaymentApproved']),
        'exception' => "Symfony\\Component\\Mailer\\Exception\\TransportException: 535 Authentication failed.\n#0 stack",
        'failed_at' => now(),
    ]);

    $this->actingAs($superAdmin);

    Livewire::test('pages::settings.⚡mail-queue')
        ->call('setTab', 'failed')
        ->assertSee('AdmissionDecisionNotification')
        ->assertSee('timed out')
        ->call('inspectFailedJob', $failedId1)
        ->assertSet('inspectingFailedUuid', $uuid1)
        ->assertSet('inspectingFailedName', 'App\\Notifications\\AdmissionDecisionNotification')
        ->call('deleteFailedJob', $uuid1)
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'success');

    expect(DB::table('failed_jobs')->count())->toBe(1);

    Livewire::test('pages::settings.⚡mail-queue')
        ->call('flushFailedJobs')
        ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? null) === 'success');

    expect(DB::table('failed_jobs')->count())->toBe(0);
});
