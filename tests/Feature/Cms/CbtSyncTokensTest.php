<?php

use App\Models\Institution;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

it('renders copy token input and button in the generate modal without a copy button in the table', function (): void {
    $institution = Institution::factory()->create();
    $admin = User::factory()->for($institution)->withRole('Institutional Admin')->create([
        'email_verified_at' => now(),
    ]);

    $this->actingAs($admin);

    $this->get(route('cms.cbt.sync'))->assertSuccessful();

    $component = Livewire::test('pages::cms.cbt.sync')
        ->call('openNewTokenModal')
        ->assertSet('showTokenModal', true)
        ->set('tokenName', 'Lab Server 1')
        ->call('generateToken')
        ->assertSet('showTokenModal', true)
        ->assertSee('Token Generated Successfully')
        ->assertSee('aria-label="Generated Access Token"', false)
        ->assertSee('x-on:click="copyGeneratedToken()"', false);

    $plainToken = $component->get('generatedToken');
    expect($plainToken)->not->toBeEmpty();

    $dbToken = $admin->tokens()->where('name', 'cbt_lab_Lab Server 1')->first();
    expect($dbToken)->not->toBeNull();

    $component->assertSee('wire:click="confirmRegenerateToken('.$dbToken->id.')"', false)
        ->assertDontSee('wire:click="copyToken('.$dbToken->id.')"', false);
});

it('confirms regeneration via a responsive flux modal and issues a new token', function (): void {
    $institution = Institution::factory()->create();
    $admin = User::factory()->for($institution)->withRole('Institutional Admin')->create([
        'email_verified_at' => now(),
    ]);

    $existingToken = $admin->createToken('cbt_lab_Legacy Server', ['cbt:sync'])->accessToken;

    $this->actingAs($admin);

    $component = Livewire::test('pages::cms.cbt.sync')
        ->call('confirmRegenerateToken', $existingToken->id)
        ->assertSet('showRegenerateModal', true)
        ->assertSet('regeneratingTokenId', $existingToken->id)
        ->assertSee('Regenerate this access token? The previous token will stop working immediately.')
        ->call('regenerateToken')
        ->assertSet('showRegenerateModal', false)
        ->assertSet('showTokenModal', true)
        ->assertDispatched('notify', fn ($name, $params) => ($params[0]['type'] ?? $params['type'] ?? null) === 'success');

    expect($admin->tokens()->where('id', $existingToken->id)->exists())->toBeFalse();

    $newToken = $admin->tokens()->where('name', 'cbt_lab_Legacy Server')->first();
    $newPlainText = $component->get('generatedToken');

    expect($newToken)->not->toBeNull()
        ->and($newPlainText)->not->toBeEmpty();
});

it('forbids users without cbt_sync.manage_tokens from generating or regenerating tokens', function (): void {
    $institution = Institution::factory()->create();
    $viewRole = Role::create([
        'role_name' => 'CBT Sync Viewer',
        'description' => 'Read-only sync viewer',
    ]);
    $viewPermission = Permission::where('permission_name', 'cbt_sync.view')->firstOrFail();
    $viewRole->permissions()->sync([$viewPermission->permission_id]);

    $viewer = User::factory()->for($institution)->create([
        'email_verified_at' => now(),
    ]);
    $viewer->roles()->sync([$viewRole->role_id]);

    $token = $viewer->createToken('cbt_lab_Viewer Lab', ['cbt:sync'])->accessToken;

    $this->actingAs($viewer);

    Livewire::test('pages::cms.cbt.sync')
        ->set('tokenName', 'Unauthorized Lab')
        ->call('generateToken')
        ->assertForbidden();

    Livewire::test('pages::cms.cbt.sync')
        ->call('confirmRegenerateToken', $token->id)
        ->assertForbidden();

    Livewire::test('pages::cms.cbt.sync')
        ->call('regenerateToken', $token->id)
        ->assertForbidden();
});
