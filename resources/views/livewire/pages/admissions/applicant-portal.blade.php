<div>
    <x-partials.guest-header :subtitle="__('Applicant Portal')" />

    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-10 pb-20 space-y-6 sm:space-y-8">
        @php
            $institution = $applicant->institution;
            $isActive = $institution->isAdmissionActive();
            $endDate = $institution->admission_end_date;
            $isClosingSoon = $isActive && $endDate && $endDate->diffInHours(now()) < 48;

            $step1Done = $applicant->payment_status === 'paid';
            $step2Done = $step1Done && $applicant->admission_status !== 'pending';
            $step3Done = in_array($applicant->admission_status, ['admitted', 'rejected'], true);
            $step4Done = (bool) $applicant->enrolled_at;
        @endphp

        {{-- Applicant Hero Summary Card --}}
        <div class="bg-white/95 dark:bg-zinc-900/90 backdrop-blur-md border border-zinc-200/80 dark:border-zinc-800 rounded-2xl shadow-sm p-5 sm:p-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-start sm:items-center gap-3.5 min-w-0">
                    @if($applicant->photo)
                        <div class="size-12 sm:size-14 rounded-xl bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 overflow-hidden shrink-0">
                            <img src="{{ $applicant->photo }}" alt="{{ $applicant->full_name }}" class="size-full object-cover" />
                        </div>
                    @elseif($institution?->logo_url)
                        <div class="size-12 sm:size-14 rounded-xl bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 p-1.5 flex items-center justify-center shrink-0">
                            <img src="{{ $institution->logo_url }}" alt="{{ $institution->name }}" class="max-w-full max-h-full object-contain rounded" />
                        </div>
                    @else
                        <div class="size-12 sm:size-14 rounded-xl bg-accent/15 border border-accent/25 flex items-center justify-center text-accent-content shrink-0">
                            <flux:icon.academic-cap class="size-6 sm:size-7" />
                        </div>
                    @endif
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wider text-accent-content">{{ __('Applicant Portal') }}</span>
                            <span class="text-zinc-300 dark:text-zinc-700">•</span>
                            <span class="font-mono text-xs font-semibold text-zinc-600 dark:text-zinc-300 break-all">{{ $applicant->application_number }}</span>
                        </div>
                        <h1 class="text-xl sm:text-2xl font-bold text-zinc-900 dark:text-white truncate mt-0.5">
                            {{ $applicant->full_name }}
                        </h1>
                        <p class="text-xs sm:text-sm text-zinc-500 dark:text-zinc-400 truncate">
                            {{ $institution->name }} · {{ $applicant->program?->name }}
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <flux:badge color="{{ $applicant->payment_status === 'paid' ? 'success' : 'warning' }}" size="sm">
                        {{ __('Fee:') }} {{ ucfirst($applicant->payment_status) }}
                    </flux:badge>
                    <flux:badge color="{{ match($applicant->admission_status) {
                        'admitted' => 'success',
                        'rejected' => 'danger',
                        'under_review' => 'blue',
                        default => 'zinc',
                    } }}" size="sm">
                        {{ str_replace('_', ' ', ucfirst($applicant->admission_status)) }}
                    </flux:badge>
                </div>
            </div>

            {{-- 4-Step Application Tracker --}}
            <div class="mt-5 pt-5 border-t border-zinc-100 dark:border-zinc-800 grid grid-cols-2 sm:grid-cols-4 gap-3">
                @foreach([
                    ['num' => 1, 'label' => __('Form Fee'), 'done' => $step1Done, 'active' => !$step1Done],
                    ['num' => 2, 'label' => __('Credentials'), 'done' => $step2Done, 'active' => $step1Done && !$step2Done],
                    ['num' => 3, 'label' => __('Review'), 'done' => $step3Done, 'active' => $step2Done && !$step3Done],
                    ['num' => 4, 'label' => __('Enrollment'), 'done' => $step4Done, 'active' => $applicant->admission_status === 'admitted' && !$step4Done],
                ] as $step)
                    <div class="flex items-center gap-2.5 p-2.5 rounded-xl border {{ $step['done'] ? 'bg-emerald-50/70 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800/60' : ($step['active'] ? 'bg-accent/10 border-accent/35' : 'bg-zinc-50 dark:bg-zinc-800/40 border-zinc-200/70 dark:border-zinc-800') }}">
                        <span class="size-6 rounded-full text-xs font-bold flex items-center justify-center shrink-0 {{ $step['done'] ? 'bg-emerald-600 text-white' : ($step['active'] ? 'bg-accent text-accent-foreground' : 'bg-zinc-200 dark:bg-zinc-700 text-zinc-600 dark:text-zinc-300') }}">
                            @if($step['done'])
                                ✓
                            @else
                                {{ $step['num'] }}
                            @endif
                        </span>
                        <span class="text-xs font-semibold truncate {{ $step['done'] ? 'text-emerald-800 dark:text-emerald-300' : ($step['active'] ? 'text-accent-content' : 'text-zinc-500 dark:text-zinc-400') }}">
                            {{ $step['label'] }}
                        </span>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Deadline Alerts --}}
        @if(!$isActive)
            <div class="p-4 sm:p-5 bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-800/70 rounded-2xl flex items-start gap-3">
                <flux:icon.exclamation-triangle class="size-6 text-red-600 dark:text-red-400 shrink-0 mt-0.5" />
                <div>
                    <flux:heading size="lg" class="text-red-900 dark:text-red-100">{{ __('Admissions Closed') }}</flux:heading>
                    <flux:text class="text-red-800 dark:text-red-300 text-sm">
                        {{ __('The admission window for this institution closed on ') }} <strong>{{ $endDate?->format('F j, Y, g:i a') ?? __('a specific date') }}</strong>.
                        {{ __('New applications, credential submissions, and payments are strictly disabled.') }}
                    </flux:text>
                </div>
            </div>
        @elseif($isClosingSoon)
            <div class="p-4 sm:p-5 bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/70 rounded-2xl flex items-start gap-3">
                <flux:icon.clock class="size-6 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" />
                <div>
                    <flux:heading size="lg" class="text-amber-900 dark:text-amber-100">{{ __('Closing Soon') }}</flux:heading>
                    <flux:text class="text-amber-800 dark:text-amber-300 text-sm">
                        {{ __('Admissions for this institution will close in ') }} <strong>{{ $endDate->diffForHumans() }}</strong> ({{ $endDate->format('F j, Y, g:i a') }}).
                        {{ __('Ensure all payments and credentials are submitted before the deadline.') }}
                    </flux:text>
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- Left Sidebar: Status, Program Details, Offer/Invoice --}}
            <div class="lg:col-span-1 space-y-6">
                @if($applicant->admission_status === 'admitted')
                    @php
                        $admissionInvoice = $applicant->studentInvoices()->where('status', '!=', 'cancelled')->with('invoice')->latest()->first();
                    @endphp
                    <flux:card class="border-t-4 border-t-accent bg-white/95 dark:bg-zinc-900/90">
                        <div class="flex items-center gap-3 mb-4">
                            <div class="shrink-0 size-10 rounded-xl bg-emerald-100 dark:bg-emerald-900/30 flex items-center justify-center">
                                <flux:icon.academic-cap class="size-5 text-emerald-600 dark:text-emerald-400" />
                            </div>
                            <div>
                                <flux:heading size="sm">{{ __('Admission Offer') }}</flux:heading>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Congratulations!') }}</p>
                            </div>
                        </div>

                        <div class="space-y-2.5 mb-4">
                            <flux:button variant="primary" class="w-full" icon="document-text"
                                href="{{ route($applicant->enrolled_at ? 'applicant.admission-letter': 'applicant.notification-letter', $applicant) }}" target="_blank">
                                @if($applicant->enrolled_at)
                                    {{ __('Print Offer of Admission') }}
                                @else
                                    {{ __('Print Admission Notification') }}
                                @endif
                            </flux:button>

                            @if($admissionInvoice)
                                <flux:button variant="subtle" class="w-full" icon="printer"
                                    href="{{ route('applicant.invoice.print', $admissionInvoice) }}" target="_blank">
                                    {{ __('Print Invoice') }}
                                </flux:button>
                            @endif
                        </div>

                        @if($admissionInvoice)
                            <div class="border border-zinc-200 dark:border-zinc-700 rounded-xl p-3.5 bg-zinc-50/70 dark:bg-zinc-800/40">
                                <div class="flex justify-between items-center gap-2 mb-2.5">
                                    <span class="text-sm font-medium text-zinc-800 dark:text-zinc-200 break-words">{{ $admissionInvoice->invoice->title }}</span>
                                    <flux:badge
                                        color="{{ match($admissionInvoice->status) { 'paid' => 'green', 'partial' => 'blue', default => 'warning' } }}" size="sm">
                                        {{ ucfirst($admissionInvoice->status) }}
                                    </flux:badge>
                                </div>
                                <div class="text-xs text-zinc-500 dark:text-zinc-400 space-y-1.5 mb-3">
                                    <div class="flex justify-between">
                                        <span>{{ __('Total:') }}</span>
                                        <span class="font-semibold text-zinc-800 dark:text-zinc-200">₦{{ number_format($admissionInvoice->total_amount, 2) }}</span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span>{{ __('Paid:') }}</span>
                                        <span class="font-semibold text-emerald-600 dark:text-emerald-400">₦{{ number_format($admissionInvoice->amount_paid, 2) }}</span>
                                    </div>
                                    <div class="flex justify-between pt-1 border-t border-zinc-200/70 dark:border-zinc-700/70">
                                        <span>{{ __('Balance:') }}</span>
                                        <span class="font-bold text-red-600 dark:text-red-400">₦{{ number_format($admissionInvoice->balance, 2) }}</span>
                                    </div>
                                </div>

                                @if(in_array($admissionInvoice->status, ['pending', 'partial']))
                                    @php
                                        $paidPct = $admissionInvoice->total_amount > 0
                                            ? round(($admissionInvoice->amount_paid / $admissionInvoice->total_amount) * 100)
                                            : 0;
                                    @endphp
                                    @if($admissionInvoice->status === 'partial')
                                        <div class="mb-3">
                                            <div class="w-full bg-zinc-200 dark:bg-zinc-700 rounded-full h-1.5 mb-1">
                                                <div class="bg-accent h-1.5 rounded-full" style="width: {{ $paidPct }}%"></div>
                                            </div>
                                            <p class="text-[11px] text-zinc-500 text-right">{{ $paidPct }}% paid</p>
                                        </div>
                                    @endif
                                    <flux:modal.trigger name="pay-admission-fee">
                                        <flux:button variant="primary" class="w-full text-sm" :disabled="!$isActive">
                                            {{ __('Pay Admission Fees') }}
                                        </flux:button>
                                    </flux:modal.trigger>
                                @elseif($admissionInvoice->status === 'paid' && !$applicant->enrolled_at)
                                    <div class="mt-2 p-3 bg-accent/10 border border-accent/25 rounded-lg">
                                        <div class="flex items-center gap-2 mb-1">
                                            <flux:icon.clock class="size-4 text-accent-content shrink-0" />
                                            <span class="text-xs font-semibold text-accent-content">{{ __('Payment Received — Awaiting Enrollment') }}</span>
                                        </div>
                                        <p class="text-xs text-zinc-600 dark:text-zinc-300 leading-relaxed">
                                            {{ __('Your fees are fully paid. The admissions office will complete your enrollment shortly. You will receive an email with your matric number and login credentials once enrolled.') }}
                                        </p>
                                    </div>
                                @elseif($applicant->enrolled_at)
                                    <div class="mt-1 flex items-start gap-2 text-xs text-emerald-600 dark:text-emerald-400 font-medium">
                                        <flux:icon.check-circle class="size-4 shrink-0 mt-0.5" />
                                        <span>{{ __('Enrolled as a student. Check your email for login credentials.') }}</span>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </flux:card>
                @endif

                <flux:card class="bg-white/95 dark:bg-zinc-900/90">
                    <flux:heading size="lg" class="mb-4">{{ __('Application Status') }}</flux:heading>

                    <div class="space-y-3 text-sm">
                        <div class="flex justify-between items-center">
                            <span class="text-zinc-600 dark:text-zinc-400">{{ __('Payment') }}</span>
                            <flux:badge color="{{ $applicant->payment_status === 'paid' ? 'success' : 'warning' }}">
                                {{ ucfirst($applicant->payment_status) }}
                            </flux:badge>
                        </div>

                        <div class="flex justify-between items-center">
                            <span class="text-zinc-600 dark:text-zinc-400">{{ __('Admission') }}</span>
                            <flux:badge color="{{ match($applicant->admission_status) {
                                'admitted' => 'success',
                                'rejected' => 'danger',
                                'under_review' => 'blue',
                                default => 'zinc',
                            } }}">
                                {{ str_replace('_', ' ', ucfirst($applicant->admission_status)) }}
                            </flux:badge>
                        </div>
                    </div>

                    @if($applicant->payment_status === 'pending')
                        <div class="mt-5 pt-5 border-t border-zinc-200 dark:border-zinc-700 space-y-4">
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                                {{ __('Your application fee payment is still pending. You cannot complete your profile until the fee is paid.') }}
                            </p>
                            <flux:button variant="primary" class="w-full" wire:click="retryPayment" :disabled="!$isActive" wire:loading.attr="disabled">
                                <span wire:loading.remove wire:target="retryPayment">{{ __('Retry Payment') }}</span>
                                <span wire:loading wire:target="retryPayment">{{ __('Connecting...') }}</span>
                            </flux:button>

                            <div class="pt-4 border-t border-zinc-200 dark:border-zinc-700 space-y-3">
                                <p class="text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                                    {{ __('Or enter General Admission PIN') }}
                                </p>
                                <form wire:submit="redeemPin" class="space-y-3">
                                    <flux:field>
                                        <flux:input
                                            wire:model="admissionPin"
                                            placeholder="{{ __('e.g. ABCD-EFGH-JKLM') }}"
                                            class="font-mono uppercase"
                                            :disabled="!$isActive"
                                            required
                                        />
                                        <flux:error name="admissionPin" />
                                    </flux:field>
                                    <flux:button type="submit" variant="outline" class="w-full" :disabled="!$isActive" wire:loading.attr="disabled">
                                        <span wire:loading.remove wire:target="redeemPin">{{ __('Verify PIN & Unlock Form') }}</span>
                                        <span wire:loading wire:target="redeemPin">{{ __('Verifying PIN...') }}</span>
                                    </flux:button>
                                </form>
                            </div>
                        </div>
                    @else
                        <div class="mt-5 pt-5 border-t border-zinc-200 dark:border-zinc-700">
                            <p class="text-sm text-emerald-600 dark:text-emerald-400 font-medium flex items-start gap-2">
                                <flux:icon.check-circle class="size-4 shrink-0 mt-0.5" />
                                <span>{{ __('Payment verified.') }} {{ $applicant->admission_status === 'pending' ? __('Please complete your academic credentials.') : '' }}</span>
                            </p>
                        </div>
                    @endif
                </flux:card>

                <flux:card class="bg-white/95 dark:bg-zinc-900/90">
                    <flux:heading size="lg" class="mb-4">{{ __('Program Details') }}</flux:heading>
                    <dl class="space-y-2.5 text-sm">
                        <div class="flex flex-col">
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Institution') }}</dt>
                            <dd class="font-medium text-zinc-900 dark:text-zinc-100 break-words">{{ $applicant->institution->name }}</dd>
                        </div>
                        <div class="flex flex-col">
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Program') }}</dt>
                            <dd class="font-medium text-zinc-900 dark:text-zinc-100 break-words">{{ $applicant->program->name }}</dd>
                        </div>
                        <div class="flex flex-col">
                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Form Type') }}</dt>
                            <dd class="font-medium text-zinc-900 dark:text-zinc-100 break-words">{{ $applicant->applicationForm->name }}</dd>
                        </div>
                    </dl>

                    @if($applicant->payment_status === 'paid' && ($receipt = $applicant->payments()->where('status', 'success')->latest()->first()?->receipt))
                        <div class="mt-5 pt-5 border-t border-zinc-200 dark:border-zinc-700">
                            <flux:button variant="ghost" class="w-full" icon="receipt-percent"
                                href="{{ route('applicant.receipt.print', ['receipt' => $receipt->receipt_number]) }}"
                                target="_blank">
                                {{ __('Download Receipt') }}
                            </flux:button>
                        </div>
                    @endif
                </flux:card>
            </div>

            {{-- Main Content --}}
            <div class="lg:col-span-2 space-y-6">
                <flux:card class="bg-white/95 dark:bg-zinc-900/90">
                    @if($applicant->payment_status === 'paid')
                        <flux:heading size="lg" class="mb-4">{{ __('Academic Credentials') }}</flux:heading>

                        @if($applicant->admission_status === 'pending')
                            <p class="text-sm text-zinc-600 dark:text-zinc-400 mb-6">
                                {{ __('Please provide your O-Level exam results and upload clear scanned copies of your supporting documents for admission review.') }}
                            </p>

                            <form wire:submit="submitCredentials" class="space-y-6">
                                @php
                                    $examTypes = ['NECO', 'WAEC', 'NABTEB', 'NBAIS'];
                                    $validGrades = ['A', 'A1', 'B2', 'B3', 'C4', 'C5', 'C6', 'D7', 'E8', 'F9'];
                                @endphp

                                {{-- Passport Photograph (Mobile Camera + Interactive Cropper + < 50 KB Auto-Compression) --}}
                                <div
                                    wire:ignore.self
                                    x-data="{
                                        croppedDataUri: @js($applicant->photo ?? ''),
                                        croppedSizeKb: null,
                                        isCropping: false,
                                        cropError: '',
                                        imgEl: null,
                                        viewport: 260,
                                        zoom: 1,
                                        minZoom: 1,
                                        rotation: 0,
                                        offsetX: 0,
                                        offsetY: 0,
                                        dragging: false,
                                        dragStartX: 0,
                                        dragStartY: 0,
                                        startOffsetX: 0,
                                        startOffsetY: 0,

                                        handleFile(event) {
                                            const file = event.target.files?.[0];
                                            event.target.value = '';
                                            if (!file) return;
                                            if (!file.type.startsWith('image/')) {
                                                this.cropError = 'Please select a valid image file (JPG, PNG, or WEBP).';
                                                return;
                                            }
                                            this.cropError = '';
                                            const reader = new FileReader();
                                            reader.onload = (e) => {
                                                const img = new Image();
                                                img.onload = () => {
                                                    this.imgEl = img;
                                                    this.rotation = 0;
                                                    this.offsetX = 0;
                                                    this.offsetY = 0;
                                                    this.minZoom = Math.max(this.viewport / img.naturalWidth, this.viewport / img.naturalHeight);
                                                    this.zoom = this.minZoom;
                                                    this.isCropping = true;
                                                    this.$nextTick(() => this.drawPreview());
                                                };
                                                img.onerror = () => {
                                                    this.cropError = 'Could not load this image. Please try another photo.';
                                                };
                                                img.src = e.target.result;
                                            };
                                            reader.readAsDataURL(file);
                                        },

                                        rotate90() {
                                            this.rotation = (this.rotation + 90) % 360;
                                            this.offsetX = 0;
                                            this.offsetY = 0;
                                            if (this.imgEl) {
                                                const swapped = this.rotation % 180 !== 0;
                                                const w = swapped ? this.imgEl.naturalHeight : this.imgEl.naturalWidth;
                                                const h = swapped ? this.imgEl.naturalWidth : this.imgEl.naturalHeight;
                                                this.minZoom = Math.max(this.viewport / w, this.viewport / h);
                                                if (this.zoom < this.minZoom) this.zoom = this.minZoom;
                                            }
                                            this.drawPreview();
                                        },

                                        startDrag(e) {
                                            this.dragging = true;
                                            this.dragStartX = e.clientX;
                                            this.dragStartY = e.clientY;
                                            this.startOffsetX = this.offsetX;
                                            this.startOffsetY = this.offsetY;
                                            e.target.setPointerCapture?.(e.pointerId);
                                        },

                                        onDrag(e) {
                                            if (!this.dragging) return;
                                            this.offsetX = this.startOffsetX + (e.clientX - this.dragStartX);
                                            this.offsetY = this.startOffsetY + (e.clientY - this.dragStartY);
                                            this.drawPreview();
                                        },

                                        endDrag() {
                                            this.dragging = false;
                                        },

                                        drawToCanvas(canvas, outputSize) {
                                            if (!this.imgEl) return;
                                            const ctx = canvas.getContext('2d');
                                            const ratio = outputSize / this.viewport;
                                            canvas.width = outputSize;
                                            canvas.height = outputSize;

                                            ctx.fillStyle = '#ffffff';
                                            ctx.fillRect(0, 0, outputSize, outputSize);

                                            ctx.save();
                                            ctx.translate((outputSize / 2) + (this.offsetX * ratio), (outputSize / 2) + (this.offsetY * ratio));
                                            ctx.rotate((this.rotation * Math.PI) / 180);
                                            const drawW = this.imgEl.naturalWidth * this.zoom * ratio;
                                            const drawH = this.imgEl.naturalHeight * this.zoom * ratio;
                                            ctx.drawImage(this.imgEl, -drawW / 2, -drawH / 2, drawW, drawH);
                                            ctx.restore();
                                        },

                                        drawPreview() {
                                            if (!this.$refs.cropCanvas || !this.imgEl) return;
                                            this.drawToCanvas(this.$refs.cropCanvas, this.viewport);
                                        },

                                        applyCrop() {
                                            if (!this.imgEl) return;
                                            const offscreen = document.createElement('canvas');
                                            const maxBytes = 50000;
                                            let dataUrl = '';
                                            let byteSize = Infinity;

                                            for (const dim of [320, 260, 220]) {
                                                this.drawToCanvas(offscreen, dim);
                                                for (const q of [0.85, 0.75, 0.65, 0.55, 0.45, 0.35, 0.28]) {
                                                    dataUrl = offscreen.toDataURL('image/jpeg', q);
                                                    const base64Part = dataUrl.split(',')[1] || '';
                                                    byteSize = Math.floor((base64Part.length * 3) / 4);
                                                    if (byteSize < maxBytes) break;
                                                }
                                                if (byteSize < maxBytes) break;
                                            }

                                            if (byteSize >= 51200) {
                                                this.cropError = 'Could not compress photo below 50 KB. Please choose a simpler background.';
                                                return;
                                            }

                                            this.croppedDataUri = dataUrl;
                                            this.croppedSizeKb = (byteSize / 1024).toFixed(1);
                                            this.isCropping = false;
                                            this.cropError = '';
                                            $wire.set('photoDataUri', dataUrl);
                                        },

                                        cancelCrop() {
                                            this.isCropping = false;
                                            this.cropError = '';
                                        },

                                        clearPhoto() {
                                            this.croppedDataUri = '';
                                            this.croppedSizeKb = null;
                                            this.cropError = '';
                                            $wire.set('photoDataUri', '');
                                        }
                                    }"
                                    class="rounded-2xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50/70 dark:bg-zinc-800/40 p-4 sm:p-5 space-y-4"
                                >
                                    <div class="flex flex-col sm:flex-row sm:items-center gap-4">
                                        <div class="size-24 sm:size-28 rounded-2xl bg-white dark:bg-zinc-900 border-2 border-dashed border-zinc-300 dark:border-zinc-700 overflow-hidden flex items-center justify-center shrink-0 mx-auto sm:mx-0">
                                            <template x-if="croppedDataUri">
                                                <img :src="croppedDataUri" alt="{{ __('Applicant Passport Photo') }}" class="size-full object-cover" />
                                            </template>
                                            <template x-if="!croppedDataUri">
                                                <flux:icon.camera class="size-8 text-zinc-400" />
                                            </template>
                                        </div>

                                        <div class="flex-1 space-y-2.5 text-center sm:text-left min-w-0">
                                            <div>
                                                <div class="text-sm font-semibold text-zinc-900 dark:text-white">
                                                    {{ __('Passport Photograph') }} <span class="text-red-500">*</span>
                                                </div>
                                                <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">
                                                    {{ __('Required. Snap with your phone camera or upload a photo—the cropper automatically sizes it below 50 KB.') }}
                                                </p>
                                            </div>

                                            <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2">
                                                <label class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-semibold bg-accent text-accent-foreground hover:opacity-90 transition cursor-pointer">
                                                    <flux:icon.camera class="size-4" />
                                                    <span>{{ __('Take Photo (Camera)') }}</span>
                                                    <input type="file" accept="image/*" capture="user" class="sr-only" @change="handleFile($event)" />
                                                </label>

                                                <label class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-semibold bg-white dark:bg-zinc-900 border border-zinc-300 dark:border-zinc-600 text-zinc-700 dark:text-zinc-200 hover:border-accent transition cursor-pointer">
                                                    <flux:icon.arrow-up-tray class="size-4" />
                                                    <span>{{ __('Upload Photo') }}</span>
                                                    <input type="file" accept="image/*" class="sr-only" @change="handleFile($event)" />
                                                </label>

                                                <button
                                                    type="button"
                                                    x-show="croppedDataUri"
                                                    x-cloak
                                                    @click="clearPhoto()"
                                                    class="inline-flex items-center gap-1 px-2.5 py-2 rounded-lg text-xs font-medium text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/30 transition"
                                                >
                                                    {{ __('Remove') }}
                                                </button>
                                            </div>

                                            <div x-show="croppedSizeKb" x-cloak class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-700 dark:text-emerald-400">
                                                <flux:icon.check-circle class="size-4" />
                                                <span>{{ __('Passport photo ready') }} (<span x-text="croppedSizeKb"></span> KB)</span>
                                            </div>

                                            <p x-show="cropError" x-cloak x-text="cropError" class="text-xs text-red-600 dark:text-red-400 font-medium"></p>
                                            <flux:error name="photoDataUri" />
                                            <flux:error name="photo" />
                                        </div>
                                    </div>

                                    {{-- Interactive Cropper Panel --}}
                                    <div x-show="isCropping" x-cloak class="pt-4 border-t border-zinc-200 dark:border-zinc-700 space-y-4">
                                        <div class="flex flex-col items-center gap-3">
                                            <p class="text-xs font-medium text-zinc-600 dark:text-zinc-300 text-center">
                                                {{ __('Drag to position your face inside the frame, zoom, or rotate, then tap "Crop & Use Photo".') }}
                                            </p>

                                            <div class="relative rounded-2xl overflow-hidden border-2 border-accent shadow-md bg-zinc-900 select-none touch-none" style="width: 260px; height: 260px;">
                                                <canvas
                                                    x-ref="cropCanvas"
                                                    width="260"
                                                    height="260"
                                                    class="block w-full h-full cursor-grab active:cursor-grabbing touch-none"
                                                    @pointerdown="startDrag($event)"
                                                    @pointermove="onDrag($event)"
                                                    @pointerup="endDrag()"
                                                    @pointercancel="endDrag()"
                                                ></canvas>
                                                {{-- Subtle passport framing guide --}}
                                                <div class="pointer-events-none absolute inset-0 border border-white/40">
                                                    <div class="absolute inset-5 rounded-full border-2 border-dashed border-white/60"></div>
                                                </div>
                                            </div>

                                            <div class="w-full max-w-xs flex items-center gap-3">
                                                <span class="text-xs text-zinc-500 shrink-0">{{ __('Zoom') }}</span>
                                                <input
                                                    type="range"
                                                    :min="minZoom"
                                                    :max="minZoom * 3"
                                                    step="0.01"
                                                    x-model.number="zoom"
                                                    @input="drawPreview()"
                                                    class="flex-1 accent-amber-500"
                                                />
                                                <button
                                                    type="button"
                                                    @click="rotate90()"
                                                    class="px-2.5 py-1.5 rounded-lg text-xs font-semibold border border-zinc-300 dark:border-zinc-600 bg-white dark:bg-zinc-900 text-zinc-700 dark:text-zinc-200 hover:border-accent shrink-0"
                                                >
                                                    {{ __('Rotate 90°') }}
                                                </button>
                                            </div>

                                            <div class="flex flex-wrap items-center justify-center gap-2 pt-1">
                                                <flux:button type="button" variant="ghost" size="sm" @click="cancelCrop()">
                                                    {{ __('Cancel') }}
                                                </flux:button>
                                                <flux:button type="button" variant="primary" size="sm" icon="check" @click="applyCrop()">
                                                    {{ __('Crop & Use Photo') }}
                                                </flux:button>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <flux:field>
                                    <flux:label>{{ __('First Sitting') }}</flux:label>
                                    <div class="grid grid-cols-1 sm:grid-cols-5 gap-3">
                                        <div class="sm:col-span-1">
                                            <flux:select wire:model="sitting_1_exam_type" placeholder="{{ __('Type') }}" required>
                                                <flux:select.option value="">...</flux:select.option>
                                                @foreach($examTypes as $type)
                                                    <flux:select.option :value="$type">{{ $type }}</flux:select.option>
                                                @endforeach
                                            </flux:select>
                                        </div>
                                        <div class="sm:col-span-3">
                                            <flux:input wire:model="sitting_1_exam_number"
                                                placeholder="{{ __('Exam Number (e.g. 2510406620BE)') }}" required />
                                        </div>
                                        <div class="sm:col-span-1">
                                            <flux:input wire:model="sitting_1_exam_year" placeholder="{{ __('Year') }}" required />
                                        </div>
                                    </div>
                                    <flux:error name="sitting_1_exam_type" />
                                    <flux:error name="sitting_1_exam_number" />
                                    <flux:error name="sitting_1_exam_year" />
                                </flux:field>

                                <flux:field>
                                    <flux:label>{{ __('Second Sitting (Optional)') }}</flux:label>
                                    <div class="grid grid-cols-1 sm:grid-cols-5 gap-3">
                                        <div class="sm:col-span-1">
                                            <flux:select wire:model="sitting_2_exam_type" placeholder="{{ __('Type') }}">
                                                <flux:select.option value="">...</flux:select.option>
                                                @foreach($examTypes as $type)
                                                    <flux:select.option :value="$type">{{ $type }}</flux:select.option>
                                                @endforeach
                                            </flux:select>
                                        </div>
                                        <div class="sm:col-span-3">
                                            <flux:input wire:model="sitting_2_exam_number" placeholder="{{ __('Exam Number') }}" />
                                        </div>
                                        <div class="sm:col-span-1">
                                            <flux:input wire:model="sitting_2_exam_year" placeholder="{{ __('Year') }}" />
                                        </div>
                                    </div>
                                    <flux:error name="sitting_2_exam_number" />
                                    <flux:error name="sitting_2_exam_year" />
                                </flux:field>

                                <div class="space-y-4 pt-4 border-t border-zinc-200 dark:border-zinc-700">
                                    <flux:heading size="sm" class="text-zinc-700 dark:text-zinc-300 font-medium">
                                        {{ __('Core Subject Grades (Best of Sittings)') }}
                                    </flux:heading>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                                        <flux:select wire:model="subject_english" :label="__('English')" required>
                                            <flux:select.option value="">{{ __('Grade') }}</flux:select.option>
                                            @foreach($validGrades as $grade)
                                                <flux:select.option :value="$grade">{{ $grade }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                        <flux:select wire:model="subject_mathematics" :label="__('Mathematics')" required>
                                            <flux:select.option value="">{{ __('Grade') }}</flux:select.option>
                                            @foreach($validGrades as $grade)
                                                <flux:select.option :value="$grade">{{ $grade }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                        <flux:select wire:model="subject_biology" :label="__('Biology')" required>
                                            <flux:select.option value="">{{ __('Grade') }}</flux:select.option>
                                            @foreach($validGrades as $grade)
                                                <flux:select.option :value="$grade">{{ $grade }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                        <flux:select wire:model="subject_chemistry" :label="__('Chemistry')" required>
                                            <flux:select.option value="">{{ __('Grade') }}</flux:select.option>
                                            @foreach($validGrades as $grade)
                                                <flux:select.option :value="$grade">{{ $grade }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                        <flux:select wire:model="subject_physics" :label="__('Physics')" required>
                                            <flux:select.option value="">{{ __('Grade') }}</flux:select.option>
                                            @foreach($validGrades as $grade)
                                                <flux:select.option :value="$grade">{{ $grade }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                    </div>
                                </div>

                                <div class="space-y-4 pt-4 border-t border-zinc-200 dark:border-zinc-700">
                                    <flux:heading size="sm" class="text-zinc-700 dark:text-zinc-300 font-medium">
                                        {{ __('Supporting Documents (PDF/JPG/PNG, Max 2MB)') }}
                                    </flux:heading>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <flux:field>
                                            <flux:label>{{ __('Primary Certificate (Required)') }}</flux:label>
                                            <label class="flex flex-col gap-2 p-3.5 rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700 bg-zinc-50/70 dark:bg-zinc-800/40 hover:border-accent transition-colors cursor-pointer">
                                                <span class="inline-flex items-center gap-2 text-xs font-medium text-zinc-700 dark:text-zinc-200">
                                                    <flux:icon.arrow-up-tray class="size-4 text-accent-content shrink-0" />
                                                    <span class="truncate">{{ $primary_document ? $primary_document->getClientOriginalName() : __('Choose PDF, JPG, or PNG') }}</span>
                                                </span>
                                                <input type="file" wire:model="primary_document" accept=".pdf,.jpg,.jpeg,.png" class="sr-only" />
                                            </label>
                                            <flux:error name="primary_document" />
                                        </flux:field>

                                        <flux:field>
                                            <flux:label>{{ __('Secondary Document (Optional)') }}</flux:label>
                                            <label class="flex flex-col gap-2 p-3.5 rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700 bg-zinc-50/70 dark:bg-zinc-800/40 hover:border-accent transition-colors cursor-pointer">
                                                <span class="inline-flex items-center gap-2 text-xs font-medium text-zinc-700 dark:text-zinc-200">
                                                    <flux:icon.arrow-up-tray class="size-4 text-accent-content shrink-0" />
                                                    <span class="truncate">{{ $secondary_document ? $secondary_document->getClientOriginalName() : __('Choose PDF, JPG, or PNG') }}</span>
                                                </span>
                                                <input type="file" wire:model="secondary_document" accept=".pdf,.jpg,.jpeg,.png" class="sr-only" />
                                            </label>
                                            <flux:error name="secondary_document" />
                                        </flux:field>

                                        @if($applicant->applicationForm->category === 'retrainee')
                                            <flux:field class="sm:col-span-2">
                                                <flux:label>{{ __('Retrainee Document (Required)') }}</flux:label>
                                                <label class="flex flex-col gap-2 p-3.5 rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700 bg-zinc-50/70 dark:bg-zinc-800/40 hover:border-accent transition-colors cursor-pointer">
                                                    <span class="inline-flex items-center gap-2 text-xs font-medium text-zinc-700 dark:text-zinc-200">
                                                        <flux:icon.arrow-up-tray class="size-4 text-accent-content shrink-0" />
                                                        <span class="truncate">{{ $retrainee_document ? $retrainee_document->getClientOriginalName() : __('Choose PDF, JPG, or PNG') }}</span>
                                                    </span>
                                                    <input type="file" wire:model="retrainee_document" accept=".pdf,.jpg,.jpeg,.png" class="sr-only" />
                                                </label>
                                                <flux:error name="retrainee_document" />
                                            </flux:field>
                                        @endif
                                    </div>
                                    <div wire:loading wire:target="primary_document, secondary_document, retrainee_document"
                                        class="inline-flex items-center gap-2 text-xs sm:text-sm text-accent-content font-medium">
                                        <flux:icon.arrow-path class="size-4 animate-spin" />
                                        {{ __('Uploading document...') }}
                                    </div>
                                </div>

                                <div class="pt-4">
                                    <flux:button type="submit" variant="primary" class="w-full py-2.5" :disabled="!$isActive" wire:loading.attr="disabled">
                                        <span wire:loading.remove wire:target="submitCredentials">{{ __('Submit Application for Review') }}</span>
                                        <span wire:loading wire:target="submitCredentials">{{ __('Submitting...') }}</span>
                                    </flux:button>
                                </div>
                            </form>

                        @elseif($applicant->admission_status === 'rejected')
                            <div class="p-6 sm:p-10 text-center">
                                <div class="inline-flex items-center justify-center size-12 rounded-2xl bg-red-100 dark:bg-red-900/30 text-red-600 dark:text-red-400 mb-4">
                                    <flux:icon.x-circle class="size-6" />
                                </div>
                                <h3 class="text-lg font-semibold text-zinc-900 dark:text-white">{{ __('Application Not Approved') }}</h3>
                                <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400 max-w-md mx-auto">
                                    {{ __('Your application was reviewed and could not be approved for this admission cycle. Please contact the admissions office for further guidance.') }}
                                </p>
                            </div>

                        @else
                            <div class="p-6 sm:p-10 text-center">
                                <div class="inline-flex items-center justify-center size-12 rounded-2xl bg-emerald-100 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 mb-4">
                                    <flux:icon.check-circle class="size-6" />
                                </div>
                                <h3 class="text-lg font-semibold text-zinc-900 dark:text-white">{{ __('Application Submitted') }}</h3>
                                <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400 max-w-md mx-auto">
                                    {{ __('Your application and academic credentials have been received. You will be notified once a decision has been made.') }}
                                </p>

                                @if($applicant->admission_status === 'admitted')
                                    <div class="mt-8 p-5 bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-800/70 rounded-xl text-left sm:text-center">
                                        <strong class="block text-emerald-800 dark:text-emerald-300 font-semibold mb-1">{{ __('Congratulations!') }}</strong>

                                        @if($applicant->enrolled_at)
                                            <span class="text-emerald-700 dark:text-emerald-400 text-sm block">
                                                {{ __('You have been offered admission. You can view your admission letter below.') }}
                                            </span>

                                            <div class="mt-4 pt-4 border-t border-emerald-200/60 dark:border-emerald-800/50">
                                                <flux:button size="sm" variant="primary" icon="document-text" href="{{ route('applicant.admission-letter', $applicant) }}" target="_blank">
                                                    {{ __('View Admission Letter') }}
                                                </flux:button>
                                            </div>

                                            <div class="mt-4 pt-4 border-t border-emerald-200/60 dark:border-emerald-800/50">
                                                <p class="text-emerald-800 dark:text-emerald-300 font-semibold mb-2 text-sm">{{ __('Student Portal Login Credentials') }}</p>
                                                <div class="space-y-1 text-emerald-700 dark:text-emerald-300 text-sm">
                                                    <p class="break-all"><strong>{{ __('Email:') }}</strong> {{ $applicant->email }}</p>
                                                    <p><strong>{{ __('Password:') }}</strong> <span class="font-mono">12345678</span></p>
                                                    <p class="mt-2 text-xs italic opacity-80">{{ __('Please change your password after your first login.') }}</p>
                                                </div>
                                                <div class="mt-3">
                                                    <flux:button size="sm" variant="subtle" href="{{ route('login') }}" target="_blank">
                                                        {{ __('Go to Login Page') }}
                                                    </flux:button>
                                                </div>
                                            </div>
                                        @else
                                            <span class="text-emerald-700 dark:text-emerald-400 text-sm block">
                                                {{ __('You have been offered admission. Please pay your admission fees (minimum 50%) to officially enroll, generate your admission letter, and receive your login credentials.') }}
                                            </span>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @endif
                    @else
                        <div class="p-6 sm:p-10 text-center">
                            <div class="inline-flex items-center justify-center size-12 rounded-2xl bg-accent/15 text-accent-content mb-4">
                                <flux:icon.clock class="size-6" />
                            </div>
                            <h3 class="text-lg font-semibold text-zinc-900 dark:text-white">{{ __('Payment Verification Pending') }}</h3>
                            <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400 max-w-md mx-auto">
                                {{ __('Once your payment of ₦') }}{{ number_format($applicant->applicationForm->amount, 2) }}{{ __(' is verified, you will be able to complete your credentials here.') }}
                            </p>
                        </div>
                    @endif
                </flux:card>
            </div>
        </div>
    </div>

    <!-- Partial Payment Modal -->
    <flux:modal name="pay-admission-fee" class="w-[calc(100vw-2rem)] max-w-md">
        <form wire:submit="payAdmissionFee" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Pay Admission Fees') }}</flux:heading>
                <p class="text-sm text-zinc-600 dark:text-zinc-400 mt-2 leading-relaxed">
                    {{ __('You can pay the full remaining balance or opt for a partial payment. To complete your enrollment, a minimum payment of 50% of the total invoice is required.') }}
                </p>
            </div>

            @if(isset($admissionInvoice) && $admissionInvoice)
                <div class="grid grid-cols-2 gap-3 p-3 rounded-xl bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200 dark:border-zinc-700 text-xs">
                    <div>
                        <span class="text-zinc-500 dark:text-zinc-400 block">{{ __('Minimum (50%)') }}</span>
                        <span class="font-bold text-zinc-900 dark:text-white">₦{{ number_format($admissionInvoice->total_amount * 0.5, 2) }}</span>
                    </div>
                    <div>
                        <span class="text-zinc-500 dark:text-zinc-400 block">{{ __('Remaining Balance') }}</span>
                        <span class="font-bold text-accent-content">₦{{ number_format($admissionInvoice->balance, 2) }}</span>
                    </div>
                </div>
            @endif

            <flux:field>
                <flux:label>{{ __('Amount to Pay (₦)') }}</flux:label>
                <flux:input wire:model="partial_payment_amount" type="number" step="0.01" min="1"
                    placeholder="{{ __('Leave blank to pay full balance') }}" />
                <flux:error name="partial_payment_amount" />
            </flux:field>

            <div class="flex flex-col-reverse sm:flex-row justify-end gap-2.5 pt-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button" class="w-full sm:w-auto">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" class="w-full sm:w-auto" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="payAdmissionFee">{{ __('Proceed to Payment') }}</span>
                    <span wire:loading wire:target="payAdmissionFee">{{ __('Initializing...') }}</span>
                </flux:button>
            </div>
        </form>
    </flux:modal>
</div>
