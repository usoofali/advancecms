<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('System Setup')] #[Layout('layouts.auth')] class extends Component {
    public string $step = 'welcome';

    public bool $db_connected = false;

    public bool $storage_linked = false;

    public string $php_version = '';

    public array $folder_perms = [];

    public string $last_output = '';

    // Admin Form
    public string $admin_name = '';

    public string $admin_email = '';

    public string $admin_password = '';

    public string $admin_password_confirmation = '';

    public array $target_folders = [
        'storage',
        'storage/app',
        'storage/framework',
        'storage/logs',
        'bootstrap/cache',
    ];

    public function mount(): void
    {
        // Security Check: If a Super Admin already exists, redirect to login.
        try {
            $hasSuperAdmin = User::whereHas('roles', fn($q) => $q->where('role_name', 'Super Admin'))->exists();
            if ($hasSuperAdmin) {
                redirect()->route('login');
            }
        } catch (Exception $e) {
            // Database might not even be migrated yet, which is fine for setup.
        }

        $this->refreshStats();
    }

    public function refreshStats(): void
    {
        $this->php_version = PHP_VERSION;

        try {
            DB::connection()->getPdo();
            $this->db_connected = true;
        } catch (Exception $e) {
            $this->db_connected = false;
        }

        $this->storage_linked = File::exists(public_path('storage'));

        foreach ($this->target_folders as $folder) {
            $path = base_path($folder);
            if (File::exists($path)) {
                $this->folder_perms[$folder] = substr(sprintf('%o', fileperms($path)), -4);
            } else {
                $this->folder_perms[$folder] = 'missing';
            }
        }
    }

    public function fixPermission(string $folder): void
    {
        $path = base_path($folder);
        if (File::exists($path)) {
            @chmod($path, 0775);
            $this->refreshStats();
        }
    }

    public function createStorageLink(): void
    {
        try {
            Artisan::call('storage:link');
            $this->refreshStats();
            $this->dispatch('notify', [
                'message' => __('Storage symbolic link created successfully.'),
                'variant' => 'success',
            ]);
        } catch (Exception $e) {
            $this->dispatch('notify', [
                'message' => __('Failed to create storage link: ') . $e->getMessage(),
                'variant' => 'error',
            ]);
        }
    }

    public function initializeDatabase(): void
    {
        // Increase timeout to 5 minutes to accommodate intensive password hashing during seeding
        set_time_limit(300);

        try {
            // Use 'migrate' instead of 'migrate:fresh' to avoid production destructive command restrictions
            $migrateExitCode = Artisan::call('migrate', ['--force' => true]);
            if ($migrateExitCode !== 0) {
                throw new Exception('Migration failed: ' . Artisan::output());
            }

            $seedExitCode = Artisan::call('db:seed', ['--force' => true]);
            if ($seedExitCode !== 0) {
                throw new Exception('Database seeding failed: ' . Artisan::output());
            }

            $this->last_output = Artisan::output();
            $this->step = 'admin';
            session()->flash('status', __('Database initialized successfully.'));

            // Hard redirect to clear out the temporary File session driver
            // and seamlessly start using the newly created Database session driver.
            $this->redirect('/setup', navigate: false);
        } catch (Exception $e) {
            $this->last_output = $e->getMessage();
            $this->dispatch('notify', [
                'message' => __('Database initialization failed.'),
                'variant' => 'error',
            ]);
        }
    }

    public function createAdmin(): void
    {
        $this->validate([
            'admin_name' => 'required|string|max:255',
            'admin_email' => 'required|email|unique:users,email',
            'admin_password' => 'required|string|min:8|confirmed',
        ]);

        try {
            $user = User::create([
                'name' => $this->admin_name,
                'email' => $this->admin_email,
                'password' => Hash::make($this->admin_password),
                'email_verified_at' => now(),
            ]);

            $role = Role::where('role_name', 'Super Admin')->first();
            if ($role) {
                $user->roles()->attach($role->role_id);
            }

            $this->dispatch('notify', [
                'message' => __('Super Admin created successfully.'),
                'variant' => 'success',
            ]);

            // Final redirect
            redirect()->route('login')->with('status', __('Setup complete! You can now log in.'));
        } catch (Exception $e) {
            $this->dispatch('notify', [
                'message' => __('Failed to create admin: ') . $e->getMessage(),
                'variant' => 'error',
            ]);
        }
    }
}; ?>

<div class="flex flex-col gap-6">
    <x-auth-header :title="__('System Setup')" :description="__('Initialize your environment, database, and admin account.')" />

    {{-- Compact 3-Step Readiness Strip --}}
    <div class="grid grid-cols-3 gap-2 text-center">
        <div class="p-2 rounded-xl border {{ $db_connected && $storage_linked ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-400' : 'bg-accent/10 border-accent/25 text-accent-content' }}">
            <span class="block text-[10px] font-bold uppercase tracking-wider">1 · {{ __('Env') }}</span>
            <span class="text-xs font-semibold">{{ $db_connected ? __('Ready') : __('Check') }}</span>
        </div>
        <div class="p-2 rounded-xl border {{ $step === 'admin' ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-400' : 'bg-zinc-800/60 border-zinc-700/70 text-zinc-300' }}">
            <span class="block text-[10px] font-bold uppercase tracking-wider">2 · {{ __('Database') }}</span>
            <span class="text-xs font-semibold">{{ $step === 'admin' ? __('Migrated') : __('Setup') }}</span>
        </div>
        <div class="p-2 rounded-xl border bg-zinc-800/60 border-zinc-700/70 text-zinc-300">
            <span class="block text-[10px] font-bold uppercase tracking-wider">3 · {{ __('Admin') }}</span>
            <span class="text-xs font-semibold">{{ __('Account') }}</span>
        </div>
    </div>

    <!-- Step 1: Environment -->
    <div class="flex flex-col gap-4">
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
                <div class="flex items-center justify-center size-6 rounded-lg bg-accent/15 border border-accent/25 text-xs font-bold text-accent-content shrink-0">
                    1
                </div>
                <flux:heading size="sm">{{ __('Environment Audit') }}</flux:heading>
            </div>
            <flux:button wire:click="refreshStats" size="xs" variant="ghost" icon="arrow-path" wire:loading.attr="disabled">
                {{ __('Recheck') }}
            </flux:button>
        </div>

        <div class="flex flex-col gap-3 rounded-xl bg-zinc-50 dark:bg-zinc-950/50 border border-zinc-200/70 dark:border-zinc-800 p-3.5">
            <div class="flex items-center justify-between gap-2 text-sm">
                <span class="text-zinc-500 dark:text-zinc-400">{{ __('PHP Version') }}</span>
                <flux:badge size="sm" color="zinc">{{ $php_version }}</flux:badge>
            </div>

            <div class="flex items-center justify-between gap-2 text-sm">
                <span class="text-zinc-500 dark:text-zinc-400">{{ __('Database Connection') }}</span>
                <flux:badge size="sm" :color="$db_connected ? 'green' : 'red'">
                    {{ $db_connected ? __('Connected') : __('Failed') }}
                </flux:badge>
            </div>

            <div class="flex items-center justify-between gap-2 text-sm">
                <span class="text-zinc-500 dark:text-zinc-400">{{ __('Storage Link') }}</span>
                <div class="flex items-center gap-2">
                    <flux:badge size="sm" :color="$storage_linked ? 'green' : 'amber'">
                        {{ $storage_linked ? __('Linked') : __('Missing') }}
                    </flux:badge>
                    @if(!$storage_linked)
                        <flux:button wire:click="createStorageLink" size="xs" variant="ghost" icon="link" wire:loading.attr="disabled" aria-label="{{ __('Create storage link') }}" />
                    @endif
                </div>
            </div>

            <div class="flex flex-col gap-2 pt-2 border-t border-zinc-200/70 dark:border-zinc-800">
                @foreach($target_folders as $folder)
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs font-mono">
                        <span class="text-zinc-500 dark:text-zinc-400 break-all">{{ $folder }}</span>
                        <div class="flex items-center gap-2 shrink-0">
                            <span
                                class="{{ in_array($folder_perms[$folder], ['0775', '0755']) ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-500' }}">
                                {{ $folder_perms[$folder] }}
                            </span>
                            @if(!in_array($folder_perms[$folder], ['0775', '0755', 'missing']))
                                <flux:button wire:click="fixPermission('{{ $folder }}')" size="xs" variant="ghost" icon="wrench"
                                    class="h-6 w-6" aria-label="{{ __('Fix folder permissions') }}" />
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <flux:separator variant="subtle" />

    <!-- Step 2: Database -->
    <div class="flex flex-col gap-4">
        <div class="flex items-center gap-2.5">
            <div class="flex items-center justify-center size-6 rounded-lg bg-accent/15 border border-accent/25 text-xs font-bold text-accent-content shrink-0">
                2
            </div>
            <flux:heading size="sm">{{ __('Database Initialization') }}</flux:heading>
        </div>

        <div class="flex flex-col gap-3">
            <span class="text-xs text-zinc-500 dark:text-zinc-400 leading-relaxed">
                {{ __('This action will create all necessary tables and insert default roles. Ensure your database is empty to avoid conflicts.') }}
            </span>
            <flux:button wire:click="initializeDatabase" variant="primary" class="w-full" :disabled="!$db_connected" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="initializeDatabase" class="inline-flex items-center justify-center gap-2">
                    <flux:icon.play class="size-4" />
                    {{ __('Initialize Database') }}
                </span>
                <span wire:loading wire:target="initializeDatabase" class="inline-flex items-center justify-center gap-2">
                    <flux:icon.arrow-path class="size-4 animate-spin" />
                    {{ __('Migrating & Seeding...') }}
                </span>
            </flux:button>
            @if($last_output)
                <pre class="p-3 bg-zinc-950 border border-zinc-800 text-emerald-400 rounded-xl text-xs overflow-x-auto max-h-40 whitespace-pre-wrap break-words">{{ $last_output }}</pre>
            @endif
        </div>
    </div>

    <flux:separator variant="subtle" />

    <!-- Step 3: Admin -->
    <div class="flex flex-col gap-4">
        <div class="flex items-center gap-2.5">
            <div class="flex items-center justify-center size-6 rounded-lg bg-accent/15 border border-accent/25 text-xs font-bold text-accent-content shrink-0">
                3
            </div>
            <flux:heading size="sm">{{ __('Super Admin') }}</flux:heading>
        </div>

        <form wire:submit="createAdmin" class="flex flex-col gap-4">
            <flux:input wire:model="admin_name" :label="__('Full Name')" placeholder="System Admin" required />
            <flux:input wire:model="admin_email" type="email" :label="__('Email Address')"
                placeholder="admin@example.com" required />
            <flux:input wire:model="admin_password" type="password" :label="__('Password')" required viewable />
            <flux:input wire:model="admin_password_confirmation" type="password" :label="__('Confirm Password')"
                required viewable />

            <div class="pt-2">
                <flux:button type="submit" variant="primary" class="w-full" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="createAdmin" class="inline-flex items-center justify-center gap-2">
                        <flux:icon.check-badge class="size-4" />
                        {{ __('Complete Setup') }}
                    </span>
                    <span wire:loading wire:target="createAdmin" class="inline-flex items-center justify-center gap-2">
                        <flux:icon.arrow-path class="size-4 animate-spin" />
                        {{ __('Creating Super Admin...') }}
                    </span>
                </flux:button>
            </div>
        </form>
    </div>
</div>