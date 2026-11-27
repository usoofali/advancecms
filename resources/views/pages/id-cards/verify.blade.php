<?php

use App\Models\Student;
use App\Models\Staff;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('ID Card Verification')] #[Layout('layouts.guest')] class extends Component
{
    public string $idNumber = '';

    public mixed $profile = null;
    public string $type = '';
    public bool $isValid = false;

    public function mount(string $idNumber): void
    {
        $decodedNumber = urldecode($idNumber);
        $this->idNumber = $decodedNumber;

        // Try to find a student
        $student = Student::with(['program.department.institution', 'institution', 'user'])
            ->where('matric_number', $decodedNumber)
            ->first();

        if ($student) {
            $this->profile = $student;
            $this->type = 'student';
            $this->isValid = true;
            return;
        }

        // Try to find a staff
        $staff = Staff::with(['institution', 'user'])
            ->where('staff_number', $decodedNumber)
            ->first();

        if ($staff) {
            $this->profile = $staff;
            $this->type = 'staff';
            $this->isValid = true;
        }
    }
}; ?>

<div>
    <x-partials.guest-header :subtitle="__('ID Verification')" />

    <div class="min-h-[calc(100vh-4rem)] flex flex-col justify-center py-8 sm:py-12 px-4 sm:px-6 lg:px-8">
        @php
            $institution = null;
            if ($isValid) {
                if ($type === 'student') {
                    $institution = $profile->institution ?? $profile->program?->department?->institution;
                } else {
                    $institution = $profile->institution;
                }
            }
        @endphp

        <div class="sm:mx-auto sm:w-full sm:max-w-md text-center">
            @if ($institution && $institution->logo_url)
                <img src="{{ $institution->logo_url }}" alt="{{ $institution->name }}"
                    class="mx-auto size-16 object-contain mb-4 border border-zinc-200 dark:border-zinc-700 rounded-2xl p-1.5 bg-white dark:bg-zinc-900 shadow-sm">
            @else
                <div class="mx-auto size-16 bg-accent/15 border border-accent/25 text-accent-content rounded-2xl flex items-center justify-center mb-4 shadow-sm">
                    <flux:icon.identification class="size-8" />
                </div>
            @endif

            <h1 class="mt-2 text-center text-2xl sm:text-3xl font-extrabold text-zinc-900 dark:text-white uppercase tracking-tight">
                {{ __('ID Verification') }}
            </h1>
            <p class="mt-2 text-center text-sm text-zinc-600 dark:text-zinc-400">
                {{ __('Verify the authenticity of an official identity card.') }}
            </p>
        </div>

        <div class="mt-6 sm:mt-8 sm:mx-auto sm:w-full sm:max-w-xl">
            <div class="bg-white/95 dark:bg-zinc-900/90 backdrop-blur-md py-7 px-5 sm:py-8 sm:px-8 shadow-xl rounded-2xl border border-zinc-200/80 dark:border-zinc-800 border-t-4 border-t-accent">
                @if ($isValid && $profile)
                    @php
                        $isActive = $profile->status === 'active';
                        $user = $profile->user;
                        $name = $user?->name ?? trim(($profile->first_name ?? '').' '.($profile->last_name ?? ''));
                        $photoUrl = $profile->photo_path ? asset('storage/'.$profile->photo_path) : null;
                    @endphp

                    <div class="flex flex-col items-center border-b border-zinc-100 dark:border-zinc-800 pb-6 mb-6 text-center">
                        @if($isActive)
                            <div class="size-16 bg-emerald-100 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-800/60 rounded-2xl flex items-center justify-center mb-4">
                                <flux:icon.check-badge class="size-10 text-emerald-600 dark:text-emerald-400" />
                            </div>
                            <h2 class="text-xl font-bold text-emerald-700 dark:text-emerald-400 uppercase">{{ __('Valid Identity') }}</h2>
                            <p class="text-sm text-zinc-500 dark:text-zinc-400 mt-1">
                                {{ __('This ID card belongs to an active') }} {{ $type === 'student' ? __('student') : __('staff member') }}.
                            </p>
                        @else
                            <div class="size-16 bg-red-100 dark:bg-red-900/30 border border-red-200 dark:border-red-800/60 rounded-2xl flex items-center justify-center mb-4">
                                <flux:icon.exclamation-triangle class="size-10 text-red-600 dark:text-red-400" />
                            </div>
                            <h2 class="text-xl font-bold text-red-700 dark:text-red-400 uppercase">{{ __('Inactive Status') }}</h2>
                            <p class="text-sm text-zinc-500 dark:text-zinc-400 mt-1">
                                {{ __('This individual is currently listed as') }} <strong>{{ strtoupper($profile->status) }}</strong>.
                            </p>
                        @endif
                    </div>

                    <div class="flex flex-col items-center mb-6">
                        @if($photoUrl)
                            <img src="{{ $photoUrl }}" alt="{{ $name }}" class="size-28 sm:size-32 object-cover rounded-2xl shadow-md border-4 border-white dark:border-zinc-800 ring-1 ring-zinc-200 dark:ring-zinc-700">
                        @else
                            <div class="size-28 sm:size-32 bg-zinc-100 dark:bg-zinc-800 rounded-2xl flex items-center justify-center shadow-sm border border-zinc-200 dark:border-zinc-700">
                                <flux:icon.user class="size-12 text-zinc-400 dark:text-zinc-500" />
                            </div>
                        @endif
                        <h3 class="text-xl font-bold text-zinc-900 dark:text-white mt-4 text-center break-words">{{ $name }}</h3>
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-accent/15 text-accent-content mt-2 uppercase tracking-wide border border-accent/25">
                            {{ $type === 'student' ? __('Student') : __('Staff Member') }}
                        </span>
                    </div>

                    <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 bg-zinc-50/80 dark:bg-zinc-800/40 p-4 sm:p-5 rounded-xl border border-zinc-200/70 dark:border-zinc-700/70">
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-bold text-zinc-500 dark:text-zinc-400 uppercase tracking-wider">{{ __('ID Number') }}</dt>
                            <dd class="mt-1.5 text-sm text-zinc-900 dark:text-zinc-100 font-mono font-bold bg-white dark:bg-zinc-900 px-3 py-2 rounded-lg border border-zinc-200 dark:border-zinc-700 inline-flex max-w-full break-all">
                                {{ $idNumber }}
                            </dd>
                        </div>

                        <div class="sm:col-span-2">
                            <dt class="text-xs font-bold text-zinc-500 dark:text-zinc-400 uppercase tracking-wider">
                                {{ $type === 'student' ? __('Department / Program') : __('Designation') }}
                            </dt>
                            <dd class="mt-1 text-base font-semibold text-zinc-900 dark:text-white break-words">
                                {{ $type === 'student' ? ($profile->program?->name ?? 'N/A') : ($profile->designation ?? 'N/A') }}
                            </dd>
                        </div>

                        @if($institution?->name)
                            <div class="sm:col-span-2 pt-3 border-t border-zinc-200/70 dark:border-zinc-700/70">
                                <dt class="text-xs font-bold text-zinc-500 dark:text-zinc-400 uppercase tracking-wider">{{ __('Institution') }}</dt>
                                <dd class="mt-1 text-sm font-medium text-zinc-800 dark:text-zinc-200 break-words">
                                    {{ $institution->name }}
                                </dd>
                            </div>
                        @endif
                    </dl>
                @else
                    <div class="flex flex-col items-center py-4 text-center">
                        <div class="size-16 bg-red-100 dark:bg-red-900/30 border border-red-200 dark:border-red-800/60 rounded-2xl flex items-center justify-center mb-4">
                            <flux:icon.x-circle class="size-10 text-red-600 dark:text-red-400" />
                        </div>
                        <h2 class="text-xl font-bold text-red-700 dark:text-red-400">{{ __('Invalid ID Card') }}</h2>
                        <p class="text-sm text-zinc-600 dark:text-zinc-400 mt-2 max-w-sm">
                            {{ __('We could not find any official records matching the provided ID number. This card may be fraudulent or the number was mistyped.') }}
                        </p>

                        <div class="mt-6 w-full bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-800/60 rounded-xl p-4 text-center">
                            <span class="text-xs font-bold text-red-800 dark:text-red-300 uppercase tracking-wider block mb-1">{{ __('Queried ID Number:') }}</span>
                            <span class="font-mono text-sm text-red-900 dark:text-red-200 break-all">{{ $idNumber }}</span>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <div class="mt-8 text-center text-xs text-zinc-500 dark:text-zinc-400">
            &copy; {{ date('Y') }} {{ config('app.name') }}. {{ __('All rights reserved.') }}
        </div>
    </div>
</div>
