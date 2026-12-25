@use('App\Models\Institution')

<div>
    <x-partials.guest-header :subtitle="__('Admissions Portal')" active="apply" />

    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-10 pb-16">
        <div class="bg-white/95 dark:bg-zinc-900/90 backdrop-blur-md border border-zinc-200/80 dark:border-zinc-800 shadow-xl rounded-2xl overflow-hidden p-5 sm:p-8 lg:p-10">

            @if($showConfirmation)
                {{-- Step 2: Email Sent Confirmation --}}
                <div class="max-w-xl mx-auto text-center py-2 sm:py-4 space-y-6">
                    <div class="flex items-center justify-center">
                        <div class="size-16 rounded-2xl bg-emerald-100 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-800/60 flex items-center justify-center">
                            <flux:icon.envelope-open class="size-8 text-emerald-600 dark:text-emerald-400" />
                        </div>
                    </div>

                    <div class="space-y-2">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-accent/15 text-accent-content border border-accent/25">
                            {{ __('Step 2 of 2 · Payment Ready') }}
                        </span>
                        <flux:heading size="xl">{{ __('Check Your Email') }}</flux:heading>
                    </div>

                    @if($applicant?->application_number)
                        <div
                            x-data="{ copied: false }"
                            class="flex flex-col sm:flex-row items-center justify-between gap-3 p-4 rounded-xl bg-zinc-50 dark:bg-zinc-800/70 border border-zinc-200 dark:border-zinc-700 text-left"
                        >
                            <div class="min-w-0">
                                <span class="block text-[11px] font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                                    {{ __('Application Number') }}
                                </span>
                                <span class="font-mono text-base sm:text-lg font-bold text-zinc-900 dark:text-white break-all">
                                    {{ $applicant->application_number }}
                                </span>
                            </div>
                            <button
                                type="button"
                                @click="navigator.clipboard?.writeText('{{ $applicant->application_number }}'); copied = true; setTimeout(() => copied = false, 2000)"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-700 dark:text-zinc-200 hover:border-accent transition-colors shrink-0"
                            >
                                <flux:icon.clipboard-document x-show="!copied" class="size-4" />
                                <flux:icon.check x-show="copied" x-cloak class="size-4 text-emerald-600" />
                                <span x-text="copied ? '{{ __('Copied') }}' : '{{ __('Copy Ref') }}'"></span>
                            </button>
                        </div>
                    @endif

                    <div class="text-left bg-accent/10 border border-accent/25 rounded-xl p-4 space-y-2 text-sm text-zinc-800 dark:text-zinc-200">
                        <p class="font-semibold text-accent-content">{{ __('What is in the email?') }}</p>
                        <ul class="space-y-1.5 list-disc list-inside text-zinc-700 dark:text-zinc-300">
                            <li>{{ __('Your Application Number:') }} <strong class="font-mono">{{ $applicant?->application_number }}</strong></li>
                            <li>{{ __('A secure link to your Applicant Portal') }}</li>
                            <li>{{ __('Instructions on how to track your application status') }}</li>
                        </ul>
                    </div>

                    <div class="text-left bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800/60 rounded-xl p-4 text-sm text-amber-900 dark:text-amber-200">
                        <p class="font-semibold">{{ __('Why is this important?') }}</p>
                        <p class="mt-1 leading-relaxed">
                            {{ __('After payment, use the link in your email to access your Applicant Portal where you will submit your academic credentials, track your admission review, and receive your admission letter.') }}
                        </p>
                    </div>

                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __("Didn't receive an email? Check your spam folder or contact the admissions office.") }}
                    </p>

                    <div class="pt-1 space-y-3">
                        <flux:button wire:click="proceedToPayment" variant="primary" class="w-full py-2.5" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="proceedToPayment" class="inline-flex items-center justify-center gap-2">
                                {{ __('Proceed to Payment') }}
                                <flux:icon.arrow-right class="size-4" />
                            </span>
                            <span wire:loading wire:target="proceedToPayment" class="inline-flex items-center justify-center gap-2">
                                <flux:icon.arrow-path class="size-4 animate-spin" />
                                {{ __('Redirecting to payment...') }}
                            </span>
                        </flux:button>

                        @if($applicant?->application_number)
                            <a href="{{ route('applicant.portal', ['application_number' => $applicant->application_number]) }}" class="inline-flex items-center justify-center text-xs font-medium text-zinc-500 hover:text-accent-content transition-colors">
                                {{ __('Open Applicant Portal') }} →
                            </a>
                        @endif
                    </div>
                </div>

            @else
                {{-- Step 1: Application Forms, Admission PIN, or Resume --}}
                <div class="text-center max-w-2xl mx-auto mb-6 sm:mb-8 space-y-2">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-accent/15 text-accent-content border border-accent/25">
                        <span class="size-1.5 rounded-full bg-accent animate-pulse"></span>
                        {{ __('Online Admissions') }}
                    </span>
                    <flux:heading size="xl" class="text-2xl sm:text-3xl font-bold tracking-tight">
                        @if($mode === 'pin')
                            {{ __('Apply with Admission PIN') }}
                        @elseif($mode === 'resume')
                            {{ __('Resume Application') }}
                        @else
                            {{ __('Purchase Application Form') }}
                        @endif
                    </flux:heading>
                    <flux:subheading class="text-sm sm:text-base">
                        @if($mode === 'pin')
                            {{ __('Already purchased a physical Admission PIN from the admissions office? Select your form and program, enter your PIN, and continue directly to registration.') }}
                        @elseif($mode === 'resume')
                            {{ __('Enter your application email and phone number to return to your portal.') }}
                        @else
                            {{ __('Select an active admission form below to pay online or apply with a physical Admission PIN.') }}
                        @endif
                    </flux:subheading>
                </div>

                {{-- Mode Switcher --}}
                <div class="max-w-xl mx-auto flex items-center justify-center gap-1.5 mb-8 p-1 bg-zinc-100 dark:bg-zinc-800/80 border border-zinc-200/80 dark:border-zinc-700/80 rounded-xl">
                    <button
                        wire:click="setMode('apply')"
                        type="button"
                        class="flex-1 py-2 px-3 text-sm font-semibold rounded-lg transition-all {{ $mode === 'apply' ? 'bg-accent text-accent-foreground shadow-sm' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' }}"
                    >
                        {{ __('New Application') }}
                    </button>
                    <button
                        wire:click="setMode('pin')"
                        type="button"
                        class="flex-1 py-2 px-3 text-sm font-semibold rounded-lg transition-all {{ $mode === 'pin' ? 'bg-accent text-accent-foreground shadow-sm' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' }}"
                    >
                        {{ __('Use Admission PIN') }}
                    </button>
                    <button
                        wire:click="setMode('resume')"
                        type="button"
                        class="flex-1 py-2 px-3 text-sm font-semibold rounded-lg transition-all {{ $mode === 'resume' ? 'bg-accent text-accent-foreground shadow-sm' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' }}"
                    >
                        {{ __('Resume') }}
                    </button>
                </div>

                @if(in_array($mode, ['apply', 'pin'], true))
                    <div class="space-y-6">
                        @if($scannedPinNotice)
                            <div class="rounded-xl border p-4 text-sm flex items-start gap-3 {{ $scannedPinStatus === 'valid' ? 'bg-emerald-50 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800/70 text-emerald-900 dark:text-emerald-200' : 'bg-amber-50 dark:bg-amber-950/30 border-amber-200 dark:border-amber-800/70 text-amber-900 dark:text-amber-200' }}">
                                @if($scannedPinStatus === 'valid')
                                    <flux:icon.check-circle class="size-5 text-emerald-600 dark:text-emerald-400 shrink-0 mt-0.5" />
                                @else
                                    <flux:icon.exclamation-triangle class="size-5 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" />
                                @endif
                                <div class="font-medium leading-relaxed">{{ $scannedPinNotice }}</div>
                            </div>
                        @endif

                        {{-- Multi-institution filter pills when multiple institutions have open forms --}}
                        @if($formInstitutions->count() > 1)
                            <div class="flex flex-wrap items-center justify-center gap-2">
                                <button
                                    type="button"
                                    wire:click="setInstitutionFilter(null)"
                                    class="px-3.5 py-1.5 rounded-full text-xs font-semibold border transition-colors {{ is_null($filterInstitution) ? 'bg-accent text-accent-foreground border-accent' : 'bg-white dark:bg-zinc-800 border-zinc-200 dark:border-zinc-700 text-zinc-600 dark:text-zinc-300 hover:border-accent/50' }}"
                                >
                                    {{ __('All Institutions') }}
                                </button>
                                @foreach($formInstitutions as $inst)
                                    <button
                                        type="button"
                                        wire:click="setInstitutionFilter({{ $inst->id }})"
                                        class="px-3.5 py-1.5 rounded-full text-xs font-semibold border transition-colors {{ $filterInstitution === $inst->id ? 'bg-accent text-accent-foreground border-accent' : 'bg-white dark:bg-zinc-800 border-zinc-200 dark:border-zinc-700 text-zinc-600 dark:text-zinc-300 hover:border-accent/50' }}"
                                    >
                                        {{ $inst->acronym ?: $inst->name }}
                                    </button>
                                @endforeach
                            </div>
                        @endif

                        {{-- Cards Grid --}}
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5 sm:gap-6">
                            @forelse($forms as $form)
                                <flux:card class="flex flex-col h-full border border-zinc-200/90 dark:border-zinc-700/90 hover:border-accent dark:hover:border-accent hover:-translate-y-0.5 transition-all duration-200 shadow-sm hover:shadow-md group">
                                    <div class="flex-1 space-y-4">
                                        <div class="flex items-start justify-between gap-3">
                                            @if($form->institution?->logo_url)
                                                <div class="size-12 bg-white dark:bg-zinc-800 rounded-xl flex items-center justify-center p-1.5 border border-zinc-200/80 dark:border-zinc-700 shrink-0">
                                                    <img src="{{ $form->institution->logo_url }}" alt="{{ $form->institution->name }}" class="max-w-full max-h-full object-contain rounded-md" />
                                                </div>
                                            @else
                                                <div class="size-12 bg-accent/10 border border-accent/25 rounded-xl flex items-center justify-center text-accent-content shrink-0">
                                                    <flux:icon.document-text class="size-6" />
                                                </div>
                                            @endif

                                            <div class="flex flex-col items-end gap-1">
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ ($form->category ?? 'fresh') === 'fresh' ? 'bg-accent/15 text-accent-content border border-accent/25' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 border border-zinc-200 dark:border-zinc-700' }}">
                                                    {{ ($form->category ?? 'fresh') === 'retrainee' ? __('Retrainee (200L)') : __('Fresh (100L)') }}
                                                </span>
                                                @if($form->institution?->admission_end_date)
                                                    <span class="text-[11px] text-zinc-500 dark:text-zinc-400">
                                                        {{ __('Closes') }} {{ $form->institution->admission_end_date->format('M j') }}
                                                    </span>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="space-y-1">
                                            <flux:heading size="lg" class="group-hover:text-accent-content transition-colors break-words">
                                                {{ $form->name }}
                                            </flux:heading>
                                            <flux:text size="sm" class="text-zinc-600 dark:text-zinc-300 font-medium">
                                                {{ $form->institution?->name }}
                                            </flux:text>
                                            <div class="flex flex-wrap items-center gap-1.5 pt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                <span>{{ $form->academicSession?->name ?? __('Current Session') }}</span>
                                                <span>·</span>
                                                <span>{{ $form->program?->name ?? __('All Programs') }}</span>
                                            </div>
                                        </div>

                                        <div class="pt-3 border-t border-zinc-100 dark:border-zinc-800">
                                            <div class="flex items-baseline justify-between gap-2">
                                                <span class="text-xs uppercase tracking-wider font-semibold text-zinc-400 dark:text-zinc-500">{{ __('Form Fee') }}</span>
                                                <span class="text-2xl font-bold text-zinc-900 dark:text-white">₦{{ number_format($form->amount, 2) }}</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="pt-5 mt-auto">
                                        @if($mode === 'pin')
                                            <flux:button variant="primary" class="w-full" wire:click="selectForm({{ $form->id }}, 'pin')" wire:loading.attr="disabled">
                                                <span wire:loading.remove wire:target="selectForm({{ $form->id }}, 'pin')">{{ __('Apply with PIN') }}</span>
                                                <span wire:loading wire:target="selectForm({{ $form->id }}, 'pin')">{{ __('Loading...') }}</span>
                                            </flux:button>
                                        @else
                                            <flux:button variant="primary" class="w-full" wire:click="selectForm({{ $form->id }}, 'online')" wire:loading.attr="disabled">
                                                <span wire:loading.remove wire:target="selectForm({{ $form->id }}, 'online')">{{ __('Purchase Form') }}</span>
                                                <span wire:loading wire:target="selectForm({{ $form->id }}, 'online')">{{ __('Loading...') }}</span>
                                            </flux:button>
                                        @endif
                                    </div>
                                </flux:card>
                            @empty
                                <div class="col-span-full py-12 px-4 text-center text-zinc-500 dark:text-zinc-400 bg-zinc-50/80 dark:bg-zinc-800/40 rounded-2xl border border-dashed border-zinc-300 dark:border-zinc-700">
                                    <div class="size-12 rounded-xl bg-zinc-100 dark:bg-zinc-800 flex items-center justify-center mx-auto mb-3">
                                        <flux:icon.inbox class="size-6 text-zinc-400" />
                                    </div>
                                    <p class="font-medium text-zinc-700 dark:text-zinc-300">{{ __('No application forms available at the moment.') }}</p>
                                    <p class="text-xs mt-1">{{ __('Check back later or contact the admissions office.') }}</p>
                                </div>
                            @endforelse
                        </div>
                    </div>

                    {{-- Purchase Form / Apply with PIN Modal --}}
                    <flux:modal name="purchase-form" class="w-[calc(100vw-2rem)] max-w-md">
                        <form wire:submit="submit" class="space-y-5">
                            <div>
                                <flux:heading size="lg">
                                    {{ $paymentOption === 'pin' ? __('Apply with Admission PIN') : __('Complete Purchase') }}
                                </flux:heading>
                                <flux:subheading>
                                    @if($selectedFormName)
                                        <span class="font-medium text-zinc-700 dark:text-zinc-200">{{ $selectedFormName }}</span>
                                        @if(!is_null($selectedFormAmount))
                                            <span> · ₦{{ number_format($selectedFormAmount, 2) }}</span>
                                        @endif
                                    @else
                                        {{ __('Provide your details to continue.') }}
                                    @endif
                                </flux:subheading>
                            </div>

                            @if($mode === 'apply')
                                {{-- Payment Option Toggle --}}
                                <div class="grid grid-cols-2 gap-1.5 p-1 rounded-xl bg-zinc-100 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700">
                                    <button
                                        type="button"
                                        wire:click="$set('paymentOption', 'online')"
                                        class="py-2 px-2.5 text-xs font-semibold rounded-lg transition-all {{ $paymentOption === 'online' ? 'bg-white dark:bg-zinc-900 text-zinc-900 dark:text-white shadow-sm' : 'text-zinc-600 dark:text-zinc-400' }}"
                                    >
                                        {{ __('Pay Online') }}
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="$set('paymentOption', 'pin')"
                                        class="py-2 px-2.5 text-xs font-semibold rounded-lg transition-all {{ $paymentOption === 'pin' ? 'bg-white dark:bg-zinc-900 text-zinc-900 dark:text-white shadow-sm' : 'text-zinc-600 dark:text-zinc-400' }}"
                                    >
                                        {{ __('Use General Admission PIN') }}
                                    </button>
                                </div>
                            @endif

                            <div class="space-y-4">
                                @if($isProgramLocked && $selectedProgram)
                                    <div class="p-3 rounded-xl bg-accent/10 border border-accent/25">
                                        <span class="block text-[11px] font-semibold uppercase tracking-wider text-accent-content">{{ __('Selected Program') }}</span>
                                        <span class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $selectedProgram->name }} ({{ $selectedProgram->acronym }})</span>
                                    </div>
                                    <flux:error name="program_id" />
                                @else
                                    <flux:select wire:model.live="program_id" :label="__('Select Program')" required>
                                        <flux:select.option value="">{{ __('Choose a program...') }}</flux:select.option>
                                        @foreach($programs as $prog)
                                            <flux:select.option :value="$prog->id">{{ $prog->name }} ({{ $prog->acronym }})</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                @endif

                                @if($paymentOption === 'pin')
                                    <flux:field>
                                        <flux:label>{{ __('Admission PIN') }}</flux:label>
                                        <flux:input
                                            wire:model="admissionPin"
                                            placeholder="{{ __('e.g. ABCD-EFGH-JKLM') }}"
                                            class="font-mono uppercase"
                                            required
                                        />
                                        <flux:error name="admissionPin" />
                                    </flux:field>
                                @endif

                                <flux:input wire:model="full_name" :label="__('Full Name')" placeholder="John Doe" required />

                                <flux:input wire:model="email" type="email" :label="__('Email Address')" placeholder="john@example.com" required />

                                <flux:input wire:model="phone" :label="__('Phone Number')" placeholder="08012345678" required />
                            </div>

                            <div class="flex flex-col-reverse sm:flex-row sm:items-center justify-end gap-2.5 pt-2">
                                <flux:modal.close>
                                    <flux:button variant="ghost" type="button" class="w-full sm:w-auto">{{ __('Cancel') }}</flux:button>
                                </flux:modal.close>
                                <flux:button type="submit" variant="primary" class="w-full sm:w-auto" wire:loading.attr="disabled">
                                    <span wire:loading.remove wire:target="submit">
                                        {{ $paymentOption === 'pin' ? __('Verify PIN & Continue Registration') : __('Proceed to Payment') }}
                                    </span>
                                    <span wire:loading wire:target="submit">{{ __('Processing...') }}</span>
                                </flux:button>
                            </div>
                        </form>
                    </flux:modal>

                @else
                    <form wire:submit="resumeApplication" class="max-w-lg mx-auto space-y-6">
                        <div class="space-y-4 shadow-sm border border-zinc-200 dark:border-zinc-700/80 bg-zinc-50/70 dark:bg-zinc-800/40 rounded-2xl p-5 sm:p-6">
                            <div>
                                <flux:heading size="lg">{{ __('Applicant Details') }}</flux:heading>
                                <p class="text-sm text-zinc-500 dark:text-zinc-400 mt-1">
                                    {{ __('Enter the email address and phone number you used during your initial application to resume your session.') }}
                                </p>
                            </div>

                            <flux:input wire:model="resumeEmail" type="email" :label="__('Email Address')" placeholder="john@example.com" required />
                            <flux:input wire:model="resumePhone" :label="__('Phone Number')" placeholder="08012345678" required />
                        </div>

                        <flux:button type="submit" variant="primary" class="w-full py-2.5" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="resumeApplication">{{ __('Resume Application') }}</span>
                            <span wire:loading wire:target="resumeApplication">{{ __('Searching...') }}</span>
                        </flux:button>
                    </form>
                @endif
            @endif

        </div>
    </div>
</div>
