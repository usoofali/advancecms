@php
$user = $this->user;
$profile = $this->profile;
@endphp

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading class="sr-only">{{ __('Profile settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Profile')"
        :subheading="__('Your personal and academic/professional information.')">
        <div class="space-y-8 my-6">
            <!-- Profile Completion Progress -->
            @if($user->hasRole('Student'))
            <div class="space-y-2">
                <div class="flex justify-between items-end">
                    <flux:heading size="sm">{{ __('Profile Completion') }}</flux:heading>
                    <span class="text-sm font-bold text-blue-600">{{ $profile->completion_percentage }}%</span>
                </div>
                <div class="w-full bg-zinc-100 dark:bg-zinc-800 rounded-full h-2 overflow-hidden border border-zinc-200/50 dark:border-zinc-700/50">
                    <div class="bg-blue-600 h-full transition-all duration-1000" style="width: {{ $profile->completion_percentage }}%"></div>
                </div>
                @if($profile->completion_percentage < 100)
                <p class="text-[10px] text-zinc-400 italic">{{ __('Complete your profile to ensure all academic services are available.') }}</p>
                @endif
            </div>
            @endif

            <!-- Header Identity Section with Mobile Camera + Interactive Photo Cropper -->
            <div
                wire:ignore.self
                x-data="{
                    croppedDataUri: '',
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
                            this.cropError = '{{ __('Please select a valid image file (JPG, PNG, or WEBP).') }}';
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
                                this.cropError = '{{ __('Could not load this image. Please try another photo.') }}';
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
                        const maxBytes = 490000;
                        let dataUrl = '';
                        let byteSize = Infinity;

                        for (const dim of [400, 320, 260]) {
                            this.drawToCanvas(offscreen, dim);
                            for (const q of [0.9, 0.82, 0.72, 0.62, 0.52, 0.42]) {
                                dataUrl = offscreen.toDataURL('image/jpeg', q);
                                const base64Part = dataUrl.split(',')[1] || '';
                                byteSize = Math.floor((base64Part.length * 3) / 4);
                                if (byteSize <= maxBytes) break;
                            }
                            if (byteSize <= maxBytes) break;
                        }

                        if (byteSize > 512000) {
                            this.cropError = '{{ __('This photo is too large. Please choose a different image.') }}';
                            return;
                        }

                        this.croppedDataUri = dataUrl;
                        this.croppedSizeKb = (byteSize / 1024).toFixed(1);
                        this.isCropping = false;
                        this.cropError = '';
                        $wire.set('croppedPhotoDataUri', dataUrl);
                    },

                    cancelCrop() {
                        this.isCropping = false;
                        this.cropError = '';
                    },

                    clearCroppedPhoto() {
                        this.croppedDataUri = '';
                        this.croppedSizeKb = null;
                        this.cropError = '';
                        $wire.set('croppedPhotoDataUri', '');
                    }
                }"
                x-on:profile-updated.window="croppedDataUri = ''; croppedSizeKb = null; isCropping = false; cropError = '';"
                class="flex flex-col gap-4 p-6 bg-zinc-50 dark:bg-zinc-800/50 rounded-2xl border border-zinc-200/50 dark:border-zinc-700/50"
            >
                <div class="flex flex-col md:flex-row items-center gap-6">
                    <div class="relative shrink-0">
                        <div class="size-24 sm:size-28 rounded-2xl overflow-hidden border-4 border-white dark:border-zinc-700 shadow-md bg-zinc-200 dark:bg-zinc-800">
                            <template x-if="croppedDataUri">
                                <img :src="croppedDataUri" alt="{{ __('Cropped profile photo preview') }}" class="w-full h-full object-cover">
                            </template>
                            <template x-if="!croppedDataUri">
                                <div class="w-full h-full">
                                    @if ($photo)
                                        <img src="{{ $photo->temporaryUrl() }}" alt="{{ $user->name }}" class="w-full h-full object-cover">
                                    @elseif ($profile && $profile->photo_path)
                                        <img src="{{ asset('storage/' . $profile->photo_path) }}" alt="{{ $user->name }}" class="w-full h-full object-cover">
                                    @else
                                        <div class="w-full h-full flex items-center justify-center bg-blue-600 text-white text-3xl font-bold">
                                            {{ substr($user->name, 0, 1) }}
                                        </div>
                                    @endif
                                </div>
                            </template>

                            <div wire:loading wire:target="photo,croppedPhotoDataUri" class="absolute inset-0 bg-black/60 flex items-center justify-center rounded-2xl">
                                <flux:icon.arrow-path class="size-8 text-white animate-spin" />
                            </div>
                        </div>
                    </div>

                    <div class="text-center md:text-left flex-1 min-w-0 space-y-2">
                        <flux:heading size="xl" class="font-black truncate">{{ $user->name }}</flux:heading>

                        <div class="flex flex-wrap items-center justify-center md:justify-start gap-2">
                            <flux:subheading class="flex items-center gap-1.5 break-all">
                                <flux:icon.envelope class="size-3.5 shrink-0" />
                                <span>{{ $user->email }}</span>
                            </flux:subheading>

                            <flux:modal.trigger name="change-email-modal">
                                <flux:button
                                    type="button"
                                    size="xs"
                                    variant="ghost"
                                    icon="pencil-square"
                                    wire:click="resetEmailChangeForm"
                                >
                                    {{ __('Change Email') }}
                                </flux:button>
                            </flux:modal.trigger>
                        </div>

                        <x-action-message on="email-updated" class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">
                            {{ __('Your email address has been updated.') }}
                        </x-action-message>

                        @if($profile)
                            <div class="flex flex-wrap items-center justify-center md:justify-start gap-2 pt-1">
                                <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-blue-600 text-white hover:bg-blue-700 transition cursor-pointer shadow-xs">
                                    <flux:icon.camera class="size-3.5" />
                                    <span>{{ __('Take Photo') }}</span>
                                    <input type="file" accept="image/*" capture="user" class="sr-only" @change="handleFile($event)" />
                                </label>

                                <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-white dark:bg-zinc-900 border border-zinc-300 dark:border-zinc-600 text-zinc-700 dark:text-zinc-200 hover:border-blue-500 transition cursor-pointer">
                                    <flux:icon.arrow-up-tray class="size-3.5" />
                                    <span>{{ __('Upload & Crop Photo') }}</span>
                                    <input type="file" accept="image/*" class="sr-only" @change="handleFile($event)" />
                                </label>

                                <button
                                    type="button"
                                    x-show="croppedDataUri"
                                    x-cloak
                                    @click="clearCroppedPhoto()"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-medium text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/30 transition"
                                >
                                    {{ __('Discard') }}
                                </button>
                            </div>

                            <div x-show="croppedSizeKb" x-cloak class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-700 dark:text-emerald-400">
                                <flux:icon.check-circle class="size-4 shrink-0" />
                                <span>{{ __('Photo ready — click "Save Profile Changes" below to save.') }}</span>
                            </div>

                            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ __('Take a photo with your camera or upload an image to crop and adjust it.') }}
                            </p>
                        @endif
                    </div>

                    @if($profile)
                    <div class="flex flex-col items-center md:items-end gap-2 shrink-0">
                        <flux:badge :color="$profile->status === 'active' ? 'green' : 'zinc'" size="sm" class="px-3 py-1">
                            {{ $profile->status ? ucfirst($profile->status) : 'Active' }}
                        </flux:badge>
                        <flux:text size="xs" class="text-zinc-500 uppercase tracking-widest font-bold">{{ $user->hasRole('Student') ? __('Student Account') : __('Staff Account') }}</flux:text>
                    </div>
                    @endif
                </div>

                {{-- Interactive Photo Cropper Panel --}}
                @if($profile)
                    <div x-show="isCropping" x-cloak class="pt-4 border-t border-zinc-200 dark:border-zinc-700 space-y-4">
                        <div class="flex flex-col items-center gap-3">
                            <p class="text-xs font-medium text-zinc-600 dark:text-zinc-300 text-center">
                                {{ __('Drag to position your face inside the frame, zoom, or rotate, then click "Crop & Apply Photo".') }}
                            </p>

                            <div class="relative rounded-2xl overflow-hidden border-2 border-blue-600 shadow-md bg-zinc-900 select-none touch-none" style="width: 260px; height: 260px;">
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
                                    class="w-full accent-blue-600 cursor-pointer"
                                />
                            </div>

                            <div class="flex flex-wrap items-center justify-center gap-2">
                                <flux:button type="button" size="sm" variant="outline" icon="arrow-path" @click="rotate90()">
                                    {{ __('Rotate 90°') }}
                                </flux:button>
                                <flux:button type="button" size="sm" variant="primary" icon="check" @click="applyCrop()">
                                    {{ __('Crop & Apply Photo') }}
                                </flux:button>
                                <flux:button type="button" size="sm" variant="ghost" @click="cancelCrop()">
                                    {{ __('Cancel') }}
                                </flux:button>
                            </div>
                        </div>
                    </div>
                @endif

                <div x-show="cropError" x-cloak class="text-sm font-medium text-red-600 dark:text-red-400 text-center md:text-left" x-text="cropError"></div>
                <flux:error name="croppedPhotoDataUri" class="text-center md:text-left" />
                <flux:error name="photo" class="text-center md:text-left" />
            </div>

            <form wire:submit="updateProfile" class="space-y-8">
                <div class="grid grid-cols-1 gap-8 max-w-2xl">
                    <!-- Administrative / Personal Details -->
                    <div class="space-y-6">
                        <div class="space-y-4">
                            <flux:heading size="sm" weight="semibold" class="uppercase tracking-wider text-zinc-400">{{ __('Account & Identity') }}</flux:heading>
                            
                            @if($user->hasRole('Student'))
                            <flux:input :label="__('Matric/Student Number')" :value="$profile?->matric_number" readonly
                                variant="filled" icon="identification" />
                            <flux:input :label="__('Program')" :value="$profile?->program?->name" readonly variant="filled"
                                icon="academic-cap" />
                            <flux:input :label="__('Admission Year')" :value="$profile?->admission_year" readonly
                                variant="filled" icon="calendar" />
                            @elseif($user->isStaff())
                            <flux:input :label="__('Staff Number')" :value="$profile?->staff_number" readonly
                                variant="filled" icon="identification" />
                            <flux:input :label="__('Designation')" :value="$profile?->designation" readonly variant="filled"
                                icon="briefcase" />
                            @endif

                            <flux:input :label="__('Institution')" :value="$user->institution?->name" readonly
                                variant="filled" icon="building-library" />
                        </div>

                        @if($user->hasRole('Student'))
                        <div class="space-y-4">
                            <flux:heading size="sm" weight="semibold" class="uppercase tracking-wider text-zinc-400">{{ __('Personal Details') }}</flux:heading>
                            
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <flux:select wire:model="gender" :label="__('Gender')" icon="user">
                                    <flux:select.option value="">{{ __('Select...') }}</flux:select.option>
                                    <flux:select.option value="male">{{ __('Male') }}</flux:select.option>
                                    <flux:select.option value="female">{{ __('Female') }}</flux:select.option>
                                </flux:select>
                                
                                <flux:input wire:model="date_of_birth" type="date" :label="__('Date of Birth')" icon="calendar" />
                            </div>
                            <flux:select wire:model="blood_group" :label="__('Blood Group')" icon="heart">
                                <flux:select.option value="">{{ __('Select...') }}</flux:select.option>
                                @foreach(['A+', 'A-', 'B+', 'B-', 'O+', 'O-', 'AB+', 'AB-'] as $group)
                                    <flux:select.option :value="$group">{{ $group }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <flux:select wire:model="state" :label="__('State of Origin')" icon="map" searchable>
                                    <flux:select.option value="">{{ __('Select state...') }}</flux:select.option>
                                    @foreach([
                                        'Abia', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue', 'Borno', 'Cross River',
                                        'Delta', 'Ebonyi', 'Edo', 'Ekiti', 'Enugu', 'FCT', 'Gombe', 'Imo', 'Jigawa', 'Kaduna', 'Kano',
                                        'Katsina', 'Kebbi', 'Kogi', 'Kwara', 'Lagos', 'Nasarawa', 'Niger', 'Ogun', 'Ondo', 'Osun',
                                        'Oyo', 'Plateau', 'Rivers', 'Sokoto', 'Taraba', 'Yobe', 'Zamfara'
                                    ] as $stateName)
                                        <flux:select.option :value="$stateName">{{ $stateName }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                                <flux:input wire:model="lga" :label="__('LGA of Origin')" icon="map-pin" />
                            </div>
                        </div>
                        @endif
                    </div>

                    <!-- Contact & Credentials -->
                    <div class="space-y-6">
                        <div class="space-y-4">
                            <flux:heading size="sm" weight="semibold" class="uppercase tracking-wider text-zinc-400">{{ __('Security & Contact') }}</flux:heading>
                            <flux:input wire:model="phone" :label="__('Phone Number')" type="tel" icon="phone" placeholder="e.g. +234..." />

                            <div class="pt-4 space-y-4 border-t border-zinc-100 dark:border-zinc-800">
                                <flux:heading size="sm" weight="semibold" class="uppercase tracking-wider text-zinc-400">{{ __('Emergency Contact (Next of Kin)') }}</flux:heading>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <flux:input wire:model="next_of_kin_name" :label="__('Name')" icon="user" />
                                    <flux:input wire:model="next_of_kin_relationship" :label="__('Relationship')" icon="users" />
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <flux:input wire:model="next_of_kin_phone" :label="__('Phone Number')" icon="phone" />
                                    <flux:input wire:model="next_of_kin_address" :label="__('Address')" icon="map-pin" />
                                </div>
                            </div>

                            @if($user->isStaff())
                            <div class="pt-4 space-y-4 border-t border-zinc-100 dark:border-zinc-800">
                                <flux:heading size="sm" weight="semibold" class="uppercase tracking-wider text-zinc-400">{{ __('Personal Details') }}</flux:heading>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <flux:select wire:model="gender" :label="__('Gender')" icon="user">
                                        <flux:select.option value="">{{ __('Select...') }}</flux:select.option>
                                        <flux:select.option value="male">{{ __('Male') }}</flux:select.option>
                                        <flux:select.option value="female">{{ __('Female') }}</flux:select.option>
                                    </flux:select>
                                    
                                    <flux:input wire:model="date_of_birth" type="date" :label="__('Date of Birth')" icon="calendar" />
                                </div>
                            </div>

                            <div class="pt-8 space-y-4 border-t border-zinc-100 dark:border-zinc-800">
                                <flux:heading size="sm" weight="semibold" class="uppercase tracking-wider text-zinc-400">{{ __('Bank Details (For Payments)') }}</flux:heading>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <flux:input wire:model="bank_name" :label="__('Bank Name')" placeholder="{{ __('e.g. Zenith Bank') }}" icon="building-library" />
                                    <flux:input wire:model="account_number" :label="__('Account Number')" placeholder="{{ __('10 Digits') }}" icon="credit-card" />
                                    <div class="md:col-span-2">
                                        <flux:input wire:model="account_name" :label="__('Account Name')" placeholder="{{ __('Official name on bank account') }}" icon="user-circle" />
                                    </div>
                                </div>
                                <flux:subheading size="xs" class="text-zinc-600 italic">{{ __('Ensure these details are correct to avoid payment delays.') }}</flux:subheading>
                            </div>
                            @endif
                        </div>

                        @if($user->hasRole('Student'))
                        <div class="space-y-4">
                            <flux:heading size="sm" weight="semibold" class="uppercase tracking-wider text-zinc-400">{{ __('Academic Credentials') }}</flux:heading>
                            
                            @php 
                                $examTypes = ['NECO', 'WAEC', 'NABTEB', 'NBAIS'];
                                $validGrades = ['A', 'A1', 'B2', 'B3', 'C4', 'C5', 'C6', 'D7', 'E8', 'F9'];
                            @endphp

                            <flux:field>
                                <flux:label>{{ __('First Sitting') }}</flux:label>
                                <div class="grid grid-cols-1 sm:grid-cols-5 gap-3">
                                    <div class="sm:col-span-1">
                                        <flux:select wire:model="sitting_1_exam_type" placeholder="{{ __('Type') }}">
                                            @foreach($examTypes as $type)
                                                <flux:select.option :value="$type">{{ $type }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                    </div>
                                    <div class="sm:col-span-3">
                                        <flux:input wire:model="sitting_1_exam_number" placeholder="{{ __('Exam Number (e.g. 2510406620BE)') }}" />
                                    </div>
                                    <div class="sm:col-span-1">
                                        <flux:input wire:model="sitting_1_exam_year" placeholder="{{ __('Year') }}" />
                                    </div>
                                </div>
                                <flux:error name="sitting_1_exam_number" />
                            </flux:field>

                            <flux:field>
                                <flux:label>{{ __('Second Sitting (Optional)') }}</flux:label>
                                <div class="grid grid-cols-1 sm:grid-cols-5 gap-3">
                                    <div class="sm:col-span-1">
                                        <flux:select wire:model="sitting_2_exam_type" placeholder="{{ __('Type') }}">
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
                            </flux:field>

                            <div class="space-y-4">
                                <flux:heading size="xs" weight="semibold" class="text-zinc-400 uppercase tracking-widest">{{ __('Core Subject Grades') }}</flux:heading>
                                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                                    <flux:select wire:model="subject_english" :label="__('English')">
                                        <flux:select.option value="">{{ __('Grade') }}</flux:select.option>
                                        @foreach($validGrades as $grade)
                                            <flux:select.option :value="$grade">{{ $grade }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                    <flux:select wire:model="subject_mathematics" :label="__('Mathematics')">
                                        <flux:select.option value="">{{ __('Grade') }}</flux:select.option>
                                        @foreach($validGrades as $grade)
                                            <flux:select.option :value="$grade">{{ $grade }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                    <flux:select wire:model="subject_biology" :label="__('Biology')">
                                        <flux:select.option value="">{{ __('Grade') }}</flux:select.option>
                                        @foreach($validGrades as $grade)
                                            <flux:select.option :value="$grade">{{ $grade }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                    <flux:select wire:model="subject_chemistry" :label="__('Chemistry')">
                                        <flux:select.option value="">{{ __('Grade') }}</flux:select.option>
                                        @foreach($validGrades as $grade)
                                            <flux:select.option :value="$grade">{{ $grade }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                    <flux:select wire:model="subject_physics" :label="__('Physics')">
                                        <flux:select.option value="">{{ __('Grade') }}</flux:select.option>
                                        @foreach($validGrades as $grade)
                                            <flux:select.option :value="$grade">{{ $grade }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                </div>
                            </div>
                        </div>
                        @endif
                    </div>
                </div>

                    <!-- Signature Pad -->
                    <div class="space-y-4 pt-8 border-t border-zinc-100 dark:border-zinc-800">
                        <flux:heading size="sm" weight="semibold" class="uppercase tracking-wider text-zinc-400">{{ __('Digital Signature') }}</flux:heading>
                        
                        <div wire:ignore x-data="signaturePad()" class="space-y-4 max-w-lg">
                            <div class="relative rounded-xl overflow-hidden border-2 border-dashed border-zinc-300 dark:border-zinc-700 bg-white">
                                <!-- Existing signature display -->
                                <template x-if="!isDrawing && existingSignature">
                                    <div class="absolute inset-0 flex flex-col items-center justify-center p-4 bg-white">
                                        <img :src="existingSignature" class="max-h-full object-contain opacity-90" />
                                        <button @click.prevent="startNewSignature" class="absolute bottom-2 right-2 text-xs bg-zinc-100 hover:bg-zinc-200 px-2 py-1 rounded shadow-sm text-zinc-700 transition-colors">Change Signature</button>
                                    </div>
                                </template>
                                
                                <canvas x-ref="canvas" 
                                    class="w-full h-40 cursor-crosshair touch-none" 
                                    :class="(isDrawing || !existingSignature) ? 'opacity-100' : 'opacity-0 pointer-events-none'"></canvas>
                                
                                <!-- Canvas overlay to instruct the user -->
                                <template x-if="(isDrawing || !existingSignature) && isEmpty">
                                    <div class="absolute inset-0 pointer-events-none flex items-center justify-center text-zinc-400 select-none">
                                        {{ __('Draw your signature here') }}
                                    </div>
                                </template>
                            </div>
                            
                            <div class="flex items-center gap-2" x-show="isDrawing || !existingSignature">
                                <flux:button size="sm" variant="subtle" @click.prevent="clearCanvas">{{ __('Clear') }}</flux:button>
                                <flux:text size="xs" class="text-zinc-500">{{ __('Your signature will be saved when you update your profile.') }}</flux:text>
                            </div>
                        </div>
                        
                        <script>
                            const setupSignaturePadData = () => {
                                // Check if Alpine is ready and data is not already registered
                                if (window.Alpine) {
                                    Alpine.data('signaturePad', () => ({
                                        signaturePad: null,
                                        isDrawing: false,
                                        isEmpty: true,
                                        existingSignature: '{{ $profile?->signature_path ? asset('storage/' . $profile->signature_path) : '' }}',
                                        
                                        init() {
                                            if (typeof SignaturePad !== 'undefined') {
                                                this.setupPad();
                                            } else {
                                                let script = document.createElement('script');
                                                script.src = "https://cdn.jsdelivr.net/npm/signature_pad@4.1.7/dist/signature_pad.umd.min.js";
                                                script.onload = () => this.setupPad();
                                                document.head.appendChild(script);
                                            }
                                        },
                                        
                                        setupPad() {
                                            const canvas = this.$refs.canvas;
                                            this.signaturePad = new SignaturePad(canvas, {
                                                backgroundColor: 'rgba(255, 255, 255, 0)',
                                                penColor: '#0033aa'
                                            });
                                            
                                            this.resizeCanvas();
                                            
                                            this.signaturePad.addEventListener("endStroke", () => {
                                                this.isEmpty = this.signaturePad.isEmpty();
                                                this.saveData();
                                            });
                                            
                                            this.signaturePad.addEventListener("beginStroke", () => {
                                                this.isEmpty = false;
                                            });
                                            
                                            window.addEventListener('resize', () => this.resizeCanvas());
                                        },
                                        
                                        resizeCanvas() {
                                            const canvas = this.$refs.canvas;
                                            const ratio =  Math.max(window.devicePixelRatio || 1, 1);
                                            
                                            if (canvas.width !== canvas.offsetWidth * ratio) {
                                                canvas.width = canvas.offsetWidth * ratio;
                                                canvas.height = canvas.offsetHeight * ratio;
                                                canvas.getContext("2d").scale(ratio, ratio);
                                                this.signaturePad.clear();
                                                this.isEmpty = true;
                                                this.saveData();
                                            }
                                        },
                                        
                                        clearCanvas() {
                                            this.signaturePad.clear();
                                            this.isEmpty = true;
                                            this.saveData();
                                        },
                                        
                                        startNewSignature() {
                                            this.isDrawing = true;
                                            this.$nextTick(() => {
                                                this.resizeCanvas();
                                            });
                                        },
                                        
                                        saveData() {
                                            if (this.signaturePad.isEmpty()) {
                                                @this.set('signature_data', '');
                                            } else {
                                                @this.set('signature_data', this.signaturePad.toDataURL('image/png'));
                                            }
                                        }
                                    }));
                                }
                            };

                            if (window.Alpine) {
                                setupSignaturePadData();
                            } else {
                                document.addEventListener('alpine:init', setupSignaturePadData);
                            }
                        </script>
                    </div>

                <div class="flex justify-end border-t border-zinc-100 dark:border-zinc-800 pt-6">
                    <flux:button variant="primary" type="submit" class="w-full md:w-auto" icon="check">
                        {{ __('Save Profile Changes') }}
                    </flux:button>
                </div>

                <x-action-message class="mt-2" on="profile-updated">
                    {{ __('Profile updated successfully.') }}
                </x-action-message>
            </form>

            <!-- Change Email Address Modal -->
            <flux:modal name="change-email-modal" class="max-w-lg w-full">
                <form wire:submit="updateEmail" class="space-y-5">
                    <div>
                        <flux:heading size="lg">{{ __('Change Email Address') }}</flux:heading>
                        <flux:subheading class="mt-1">
                            {{ __('Update to an active email address so you can receive notifications and important updates.') }}
                        </flux:subheading>
                    </div>

                    <flux:input
                        :label="__('Current Email Address')"
                        :value="$user->email"
                        readonly
                        variant="filled"
                        icon="envelope"
                    />

                    <div class="space-y-2">
                        <flux:field>
                            <flux:label>{{ __('New Email Address') }}</flux:label>
                            <div class="flex flex-col sm:flex-row gap-2">
                                <div class="flex-1">
                                    <flux:input
                                        wire:model.live="new_email"
                                        type="email"
                                        icon="envelope"
                                        placeholder="{{ __('e.g. your.real.email@example.com') }}"
                                        autocomplete="email"
                                        required
                                    />
                                </div>
                                <flux:button
                                    type="button"
                                    variant="outline"
                                    wire:click="checkEmailAvailability"
                                    wire:loading.attr="disabled"
                                    wire:target="checkEmailAvailability"
                                    class="shrink-0"
                                >
                                    <span wire:loading.remove wire:target="checkEmailAvailability">{{ __('Check Availability') }}</span>
                                    <span wire:loading wire:target="checkEmailAvailability">{{ __('Checking...') }}</span>
                                </flux:button>
                            </div>
                            <flux:error name="new_email" />
                        </flux:field>

                        @if($email_check_passed && $email_check_message)
                            <div class="flex items-start gap-2 rounded-lg border border-emerald-200 dark:border-emerald-800/60 bg-emerald-50 dark:bg-emerald-950/30 p-3 text-xs font-medium text-emerald-700 dark:text-emerald-300">
                                <flux:icon.check-circle class="size-4 shrink-0 mt-0.5" />
                                <span>{{ $email_check_message }}</span>
                            </div>
                        @endif
                    </div>

                    <flux:input
                        wire:model="new_email_confirmation"
                        type="email"
                        :label="__('Confirm New Email Address')"
                        icon="envelope"
                        placeholder="{{ __('Re-enter your new email address') }}"
                        autocomplete="email"
                        required
                    />

                    <flux:input
                        wire:model="email_change_password"
                        type="password"
                        viewable
                        :label="__('Current Password')"
                        icon="lock-closed"
                        placeholder="{{ __('Enter your current password to authorize') }}"
                        autocomplete="current-password"
                        required
                    />

                    <div class="rounded-xl border border-amber-200 dark:border-amber-800/50 bg-amber-50/70 dark:bg-amber-950/20 p-3 text-xs text-amber-800 dark:text-amber-200 leading-relaxed">
                        <strong>{{ __('Note:') }}</strong>
                        {{ __('You will use your new email address the next time you sign in and to receive notifications.') }}
                    </div>

                    <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 pt-2">
                        <flux:modal.close>
                            <flux:button type="button" variant="ghost" class="w-full sm:w-auto">
                                {{ __('Cancel') }}
                            </flux:button>
                        </flux:modal.close>

                        <flux:button
                            type="submit"
                            variant="primary"
                            icon="check"
                            class="w-full sm:w-auto"
                            :disabled="! $email_check_passed"
                            wire:loading.attr="disabled"
                            wire:target="updateEmail"
                        >
                            <span wire:loading.remove wire:target="updateEmail">{{ __('Update Email Address') }}</span>
                            <span wire:loading wire:target="updateEmail">{{ __('Updating...') }}</span>
                        </flux:button>
                    </div>
                </form>
            </flux:modal>

            <!-- Additional Context Section -->
            @if($user->hasRole('Student'))
            <div class="p-6 border-2 border-dashed border-zinc-100 dark:border-zinc-800 rounded-2xl">
                <div class="flex items-start gap-4">
                    <div class="p-2 bg-blue-50 dark:bg-blue-900/20 rounded-lg">
                        <flux:icon.information-circle class="size-6 text-blue-600" />
                    </div>
                    <div>
                        <flux:heading size="sm">Need to update official data?</flux:heading>
                        <flux:text size="sm" class="text-zinc-500 mt-1">If your name, matric number, or program
                            information is incorrect, please visit the Academic Registry for verification and official
                            updates.</flux:text>
                    </div>
                </div>
            </div>
            @endif
        </div>
    </x-pages::settings.layout>
</section>