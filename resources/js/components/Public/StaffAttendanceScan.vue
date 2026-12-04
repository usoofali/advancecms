<template>
    <div class="theme-textured-bg min-h-[calc(100vh-4rem)] py-6 sm:py-10 px-4 sm:px-6 lg:px-8">
        <div class="relative z-10 max-w-2xl mx-auto space-y-6">
            <!-- Station Header Card -->
            <div class="bg-white/95 dark:bg-zinc-900/90 backdrop-blur-md border border-zinc-200/80 dark:border-zinc-800 border-t-4 border-t-accent rounded-2xl shadow-lg p-5 sm:p-6">
                <div v-if="stationLoading" class="flex items-center gap-4 animate-pulse">
                    <div class="size-12 rounded-xl bg-zinc-200 dark:bg-zinc-800 shrink-0"></div>
                    <div class="space-y-2 flex-1">
                        <div class="h-4 w-40 bg-zinc-200 dark:bg-zinc-800 rounded"></div>
                        <div class="h-3 w-56 bg-zinc-200 dark:bg-zinc-800 rounded"></div>
                    </div>
                </div>

                <div v-else-if="stationError" class="text-center py-4 space-y-3">
                    <div class="mx-auto size-12 rounded-2xl bg-red-100 text-red-600 flex items-center justify-center">
                        <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                        </svg>
                    </div>
                    <h1 class="text-lg font-bold text-zinc-900 dark:text-white">QR Check-In Unavailable</h1>
                    <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ stationError }}</p>
                </div>

                <div v-else class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="flex items-center gap-3.5 min-w-0">
                        <div v-if="station?.institution?.logo_url" class="size-12 rounded-xl bg-white border border-zinc-200 p-1 flex items-center justify-center shrink-0">
                            <img :src="station.institution.logo_url" :alt="station.institution.name" class="max-w-full max-h-full object-contain rounded" />
                        </div>
                        <div v-else class="size-12 rounded-xl bg-accent/15 border border-accent/25 text-accent-content flex items-center justify-center font-bold text-lg shrink-0">
                            QR
                        </div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-accent-content">Lecture Check-In</span>
                                <span class="text-zinc-300">•</span>
                                <span class="text-xs font-medium text-zinc-500">{{ station?.radius_meters }}m radius</span>
                            </div>
                            <h1 class="text-lg sm:text-xl font-bold text-zinc-900 dark:text-white truncate">
                                {{ station?.name }}
                            </h1>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400 truncate">
                                {{ station?.institution?.name }}
                            </p>
                        </div>
                    </div>

                    <div class="shrink-0">
                        <span
                            v-if="geoState.withinRange"
                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800 border border-emerald-200"
                        >
                            <span class="size-2 rounded-full bg-emerald-500 animate-pulse"></span>
                            On Premise ({{ geoState.distanceMeters }}m)
                        </span>
                        <span
                            v-else-if="geoState.checking"
                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-accent/15 text-accent-content border border-accent/25"
                        >
                            Verifying GPS...
                        </span>
                        <span
                            v-else
                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-800 border border-red-200"
                        >
                            GPS Required
                        </span>
                    </div>
                </div>
            </div>

            <!-- Stage 1: Geolocation Lockout / Checking -->
            <div v-if="!stationLoading && !stationError && !geoState.withinRange" class="bg-white/95 dark:bg-zinc-900/90 backdrop-blur-md border border-zinc-200/80 dark:border-zinc-800 rounded-2xl shadow-lg p-6 sm:p-8 text-center space-y-5">
                <div class="mx-auto size-14 rounded-2xl flex items-center justify-center" :class="geoState.checking ? 'bg-accent/15 text-accent-content' : 'bg-amber-100 text-amber-700'">
                    <svg v-if="geoState.checking" class="size-7 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 12a8 8 0 018-8v4m0-4a8 8 0 018 8h-4m-4 8a8 8 0 01-8-8h4" />
                    </svg>
                    <svg v-else class="size-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
                    </svg>
                </div>

                <div class="space-y-2 max-w-md mx-auto">
                    <h2 class="text-xl font-bold text-zinc-900 dark:text-white">
                        {{ geoState.checking ? 'Checking Your Location...' : 'On-Premise Location Required' }}
                    </h2>
                    <p class="text-sm text-zinc-600 dark:text-zinc-400">
                        {{ geoState.message || `Please allow high-accuracy GPS access to confirm you are within ${station?.radius_meters ?? 100}m of ${station?.name}.` }}
                    </p>
                </div>

                <div class="pt-1">
                    <button
                        type="button"
                        @click="verifyLocation"
                        :disabled="geoState.checking"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-6 py-2.5 rounded-xl text-sm font-semibold bg-accent text-accent-foreground hover:opacity-90 disabled:opacity-60 transition-opacity cursor-pointer"
                    >
                        <span>{{ geoState.checking ? 'Detecting GPS...' : 'Retry GPS Verification' }}</span>
                    </button>
                </div>
            </div>

            <!-- Receipt / Check-In Complete -->
            <div v-else-if="receipt" class="bg-white/95 dark:bg-zinc-900/90 backdrop-blur-md border border-emerald-200 dark:border-emerald-800/60 rounded-2xl shadow-lg p-6 sm:p-8 text-center space-y-6">
                <div class="mx-auto size-16 rounded-2xl bg-emerald-100 text-emerald-600 flex items-center justify-center">
                    <svg class="size-9" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>

                <div class="space-y-1">
                    <span class="inline-flex items-center px-3 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
                        Lecture Contact Recorded
                    </span>
                    <h2 class="text-2xl font-bold text-zinc-900 dark:text-white">Check-In Successful</h2>
                    <p class="text-sm text-zinc-600 dark:text-zinc-400">
                        {{ receipt.staff_name }} ({{ receipt.staff_number }})
                    </p>
                </div>

                <dl class="text-left grid grid-cols-1 sm:grid-cols-2 gap-3 bg-zinc-50 dark:bg-zinc-800/50 border border-zinc-200/80 dark:border-zinc-700 rounded-xl p-4 text-sm">
                    <div class="sm:col-span-2">
                        <dt class="text-[11px] font-bold uppercase tracking-wider text-zinc-400">Course Recorded</dt>
                        <dd class="font-semibold text-zinc-900 dark:text-white mt-0.5">
                            {{ receipt.course_code }} — {{ receipt.course_title }}
                        </dd>
                        <dd v-if="receipt.combined_codes?.length" class="text-xs text-accent-content mt-1">
                            Combined with: {{ receipt.combined_codes.join(', ') }} (counted as 1 contact)
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-bold uppercase tracking-wider text-zinc-400">Duration</dt>
                        <dd class="font-semibold text-zinc-900 dark:text-white mt-0.5">{{ receipt.duration_hours }} {{ receipt.duration_hours === 1 ? 'Hour' : 'Hours' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-bold uppercase tracking-wider text-zinc-400">Location Distance</dt>
                        <dd class="font-semibold text-zinc-900 dark:text-white mt-0.5">{{ receipt.station_name }} ({{ receipt.distance_meters }}m)</dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-bold uppercase tracking-wider text-zinc-400">Timestamp</dt>
                        <dd class="font-medium text-zinc-800 dark:text-zinc-200 mt-0.5">{{ receipt.checked_in_at }}</dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-bold uppercase tracking-wider text-zinc-400">Monthly Total</dt>
                        <dd class="font-bold text-accent-content mt-0.5">{{ receipt.monthly_contacts }} {{ receipt.monthly_contacts === 1 ? 'Contact' : 'Contacts' }}</dd>
                    </div>
                </dl>

                <button
                    type="button"
                    @click="resetAll"
                    class="w-full sm:w-auto px-6 py-2.5 rounded-xl text-sm font-semibold bg-accent text-accent-foreground hover:opacity-90 transition-opacity cursor-pointer"
                >
                    Record Another Lecture Check-In
                </button>
            </div>

            <!-- Inside Geofence: Step 1 (Identify) & Step 2 (Course, Duration, Password, Live Selfie) -->
            <div v-else-if="!stationLoading && !stationError && geoState.withinRange" class="bg-white/95 dark:bg-zinc-900/90 backdrop-blur-md border border-zinc-200/80 dark:border-zinc-800 rounded-2xl shadow-lg p-5 sm:p-8 space-y-6">
                <!-- Step 1: Identify Staff -->
                <form @submit.prevent="lookupStaff" class="space-y-4">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <span class="text-[11px] font-bold uppercase tracking-wider text-accent-content">Step 1 · Staff Identification</span>
                            <h2 class="text-lg font-bold text-zinc-900 dark:text-white">Enter Phone, Email, or Staff ID</h2>
                        </div>
                        <button
                            v-if="staffProfile"
                            type="button"
                            @click="clearStaff"
                            class="text-xs font-semibold text-zinc-500 hover:text-accent-content underline cursor-pointer"
                        >
                            Change Staff
                        </button>
                    </div>

                    <div class="flex flex-col sm:flex-row gap-2.5">
                        <input
                            v-model="identifier"
                            type="text"
                            required
                            :disabled="Boolean(staffProfile)"
                            placeholder="e.g. 08012345678, name@school.edu, or STF/2026/..."
                            class="flex-1 rounded-xl border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3.5 py-2.5 text-sm text-zinc-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-accent disabled:opacity-60"
                        />
                        <button
                            v-if="!staffProfile"
                            type="submit"
                            :disabled="lookupLoading"
                            class="px-5 py-2.5 rounded-xl text-sm font-semibold bg-accent text-accent-foreground hover:opacity-90 disabled:opacity-60 transition-opacity shrink-0 cursor-pointer"
                        >
                            {{ lookupLoading ? 'Searching...' : 'Find My Courses' }}
                        </button>
                    </div>

                    <p v-if="lookupError" class="text-xs sm:text-sm text-red-600 dark:text-red-400 font-medium">
                        {{ lookupError }}
                    </p>
                </form>

                <!-- Step 2: Course Selection, Duration, Password & Live Camera Selfie -->
                <form v-if="staffProfile" @submit.prevent="submitCheckIn" class="space-y-6 pt-5 border-t border-zinc-200 dark:border-zinc-800">
                    <!-- Identified Staff Summary -->
                    <div class="p-3.5 rounded-xl bg-accent/10 border border-accent/25 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="text-sm font-bold text-zinc-900 dark:text-white">{{ staffProfile.full_name }}</div>
                            <div class="text-xs text-zinc-600 dark:text-zinc-300">
                                <span class="font-mono font-semibold">{{ staffProfile.staff_number }}</span>
                                <span v-if="staffProfile.designation"> · {{ staffProfile.designation }}</span>
                            </div>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-white/80 dark:bg-zinc-900 text-accent-content border border-accent/25">
                            {{ allocations.length }} {{ allocations.length === 1 ? 'Course' : 'Courses' }}
                        </span>
                    </div>

                    <!-- Primary Course Selection -->
                    <div class="space-y-2.5">
                        <label class="block text-sm font-semibold text-zinc-900 dark:text-white">
                            Select Allocated Course <span class="text-red-500">*</span>
                        </label>

                        <div v-if="allocations.length === 0" class="p-4 rounded-xl bg-zinc-50 dark:bg-zinc-800/50 border border-dashed border-zinc-300 dark:border-zinc-700 text-sm text-zinc-500 text-center">
                            No allocated courses were found for your profile at this institution.
                        </div>

                        <div v-else class="grid grid-cols-1 gap-2.5">
                            <label
                                v-for="alloc in allocations"
                                :key="alloc.id"
                                class="flex items-start gap-3 p-3.5 rounded-xl border transition-all"
                                :class="[
                                    alloc.checked_in_today
                                        ? 'bg-zinc-50 dark:bg-zinc-800/40 border-zinc-200 dark:border-zinc-800 opacity-60 cursor-not-allowed'
                                        : primaryAllocationId === alloc.id
                                            ? 'bg-accent/10 border-accent shadow-xs cursor-pointer'
                                            : 'bg-white dark:bg-zinc-800/60 border-zinc-200 dark:border-zinc-700 hover:border-accent/60 cursor-pointer'
                                ]"
                            >
                                <input
                                    type="radio"
                                    name="primary_course"
                                    :value="alloc.id"
                                    v-model="primaryAllocationId"
                                    :disabled="alloc.checked_in_today"
                                    class="mt-1 accent-[var(--color-accent)]"
                                />
                                <div class="flex-1 min-w-0">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="font-mono text-xs font-bold text-accent-content">{{ alloc.course_code }}</span>
                                        <span v-if="alloc.checked_in_today" class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700">
                                            Recorded today
                                        </span>
                                        <span v-else class="text-[11px] text-zinc-500">
                                            {{ alloc.credit_unit }} CU
                                        </span>
                                    </div>
                                    <div class="text-sm font-medium text-zinc-900 dark:text-white break-words">
                                        {{ alloc.course_title }}
                                    </div>
                                    <div class="text-[11px] text-zinc-500 mt-0.5">
                                        {{ alloc.session_name }} <span v-if="alloc.semester_name">· {{ alloc.semester_name }}</span>
                                    </div>
                                </div>
                            </label>
                        </div>
                    </div>

                    <!-- Optional Combined Classes -->
                    <div v-if="combinedCandidates.length > 0" class="space-y-2.5 pt-1">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wider text-zinc-500">
                                Optional Combined Classes (Counted as 1 Contact)
                            </span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <label
                                v-for="alloc in combinedCandidates"
                                :key="`comb-${alloc.id}`"
                                class="flex items-center gap-2.5 p-2.5 rounded-xl border text-xs transition-colors cursor-pointer"
                                :class="combinedAllocationIds.includes(alloc.id) ? 'bg-accent/10 border-accent text-zinc-900 dark:text-white' : 'border-zinc-200 dark:border-zinc-700 text-zinc-600 dark:text-zinc-300'"
                            >
                                <input
                                    type="checkbox"
                                    :value="alloc.id"
                                    v-model="combinedAllocationIds"
                                    class="accent-[var(--color-accent)] rounded"
                                />
                                <span class="truncate font-medium">{{ alloc.course_code }} — {{ alloc.course_title }}</span>
                            </label>
                        </div>
                    </div>

                    <!-- Lecture Duration (1 or 2 hours only, default 1) -->
                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-zinc-900 dark:text-white">
                            Lecture Duration <span class="text-red-500">*</span>
                        </label>
                        <div class="grid grid-cols-2 gap-3">
                            <button
                                type="button"
                                @click="durationHours = 1"
                                class="py-2.5 px-4 rounded-xl border text-sm font-semibold transition-all cursor-pointer"
                                :class="durationHours === 1 ? 'bg-accent text-accent-foreground border-accent shadow-xs' : 'bg-white dark:bg-zinc-800 border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-300'"
                            >
                                1 Hour (Default)
                            </button>
                            <button
                                type="button"
                                @click="durationHours = 2"
                                class="py-2.5 px-4 rounded-xl border text-sm font-semibold transition-all cursor-pointer"
                                :class="durationHours === 2 ? 'bg-accent text-accent-foreground border-accent shadow-xs' : 'bg-white dark:bg-zinc-800 border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-300'"
                            >
                                2 Hours
                            </button>
                        </div>
                    </div>

                    <!-- Account Password Confirmation -->
                    <div class="space-y-1.5">
                        <label for="staff-password" class="block text-sm font-semibold text-zinc-900 dark:text-white">
                            Confirm With Your Password <span class="text-red-500">*</span>
                        </label>
                        <input
                            id="staff-password"
                            v-model="password"
                            type="password"
                            required
                            autocomplete="current-password"
                            placeholder="Enter your portal login password"
                            class="w-full rounded-xl border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3.5 py-2.5 text-sm text-zinc-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-accent"
                        />
                    </div>

                    <!-- Live Face Selfie Snapshot (Strict webcam capture, compressed <= 280px Base64) -->
                    <div class="space-y-3 p-4 rounded-2xl bg-zinc-50 dark:bg-zinc-800/50 border border-zinc-200/80 dark:border-zinc-700">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <span class="block text-sm font-semibold text-zinc-900 dark:text-white">
                                    Live Face Verification <span class="text-red-500">*</span>
                                </span>
                                <span class="text-xs text-zinc-500 dark:text-zinc-400">
                                    Snap a quick front-camera photo to verify you are the lecturer checking in.
                                </span>
                            </div>
                            <span v-if="photoBase64" class="text-[11px] font-semibold text-emerald-700 bg-emerald-100 px-2.5 py-0.5 rounded-full shrink-0">
                                Captured ({{ photoSizeKb }} KB)
                            </span>
                        </div>

                        <div v-if="cameraError" class="p-3 rounded-xl bg-red-50 border border-red-200 text-xs text-red-700">
                            {{ cameraError }}
                        </div>

                        <!-- Captured Preview -->
                        <div v-if="photoBase64" class="flex flex-col sm:flex-row items-center gap-4">
                            <img :src="photoBase64" alt="Captured selfie preview" class="w-40 h-32 object-cover rounded-xl border-2 border-accent shadow-xs" />
                            <button
                                type="button"
                                @click="retakePhoto"
                                class="px-4 py-2 rounded-xl text-xs font-semibold border border-zinc-300 dark:border-zinc-600 bg-white dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200 hover:border-accent cursor-pointer"
                            >
                                Retake Face Photo
                            </button>
                        </div>

                        <!-- Live Video Stream -->
                        <div v-else class="space-y-3">
                            <div v-show="cameraActive" class="relative overflow-hidden rounded-xl border border-zinc-300 dark:border-zinc-700 bg-black aspect-[4/3] max-w-xs mx-auto">
                                <video ref="videoEl" autoplay playsinline muted class="w-full h-full object-cover scale-x-[-1]"></video>
                            </div>

                            <div class="flex flex-wrap items-center justify-center gap-2.5">
                                <button
                                    v-if="!cameraActive"
                                    type="button"
                                    @click="startCamera"
                                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs sm:text-sm font-semibold bg-white dark:bg-zinc-800 border border-zinc-300 dark:border-zinc-600 text-zinc-800 dark:text-zinc-100 hover:border-accent cursor-pointer"
                                >
                                    <svg class="size-4 text-accent-content" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0z" />
                                    </svg>
                                    Open Front Camera
                                </button>
                                <button
                                    v-else
                                    type="button"
                                    @click="capturePhoto"
                                    class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-xs sm:text-sm font-semibold bg-accent text-accent-foreground hover:opacity-90 cursor-pointer"
                                >
                                    Snap Face Photo
                                </button>
                            </div>
                        </div>
                    </div>

                    <p v-if="submitError" class="p-3 rounded-xl bg-red-50 border border-red-200 text-xs sm:text-sm text-red-700 font-medium">
                        {{ submitError }}
                    </p>

                    <button
                        type="submit"
                        :disabled="submitting || !primaryAllocationId || !photoBase64 || !password"
                        class="w-full py-3 px-6 rounded-xl text-sm sm:text-base font-bold bg-accent text-accent-foreground hover:opacity-90 disabled:opacity-50 disabled:cursor-not-allowed transition-opacity shadow-sm cursor-pointer"
                    >
                        {{ submitting ? 'Submitting Check-In...' : 'Confirm & Record Lecture Check-In' }}
                    </button>
                </form>
            </div>
        </div>
    </div>
</template>

<script setup>
import axios from 'axios';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';

const route = useRoute();
const token = computed(() => String(route.params.token || ''));

const stationLoading = ref(true);
const station = ref(null);
const stationError = ref('');

const geoState = ref({
    checking: false,
    withinRange: false,
    latitude: null,
    longitude: null,
    distanceMeters: null,
    message: '',
});

const identifier = ref('');
const lookupLoading = ref(false);
const lookupError = ref('');
const staffProfile = ref(null);
const allocations = ref([]);

const primaryAllocationId = ref(null);
const combinedAllocationIds = ref([]);
const durationHours = ref(1);
const password = ref('');

const videoEl = ref(null);
const cameraActive = ref(false);
const cameraError = ref('');
const photoBase64 = ref('');
let mediaStream = null;

const submitting = ref(false);
const submitError = ref('');
const receipt = ref(null);

const combinedCandidates = computed(() =>
    allocations.value.filter((a) => !a.checked_in_today && a.id !== primaryAllocationId.value)
);

const photoSizeKb = computed(() => {
    if (!photoBase64.value) return 0;
    return Math.max(1, Math.round((photoBase64.value.length * 3) / 4 / 1024));
});

watch(primaryAllocationId, (nextPrimary) => {
    combinedAllocationIds.value = combinedAllocationIds.value.filter((id) => id !== nextPrimary);
});

const fetchStation = async () => {
    stationLoading.value = true;
    stationError.value = '';
    try {
        const { data } = await axios.get(`/api/public/staff-attendance/${encodeURIComponent(token.value)}`);
        station.value = data;
        if (!data.is_active) {
            stationError.value = 'This QR attendance station has been deactivated by the administration.';
        } else {
            await verifyLocation();
        }
    } catch (err) {
        stationError.value = err?.response?.data?.message || 'Unable to load this QR attendance station.';
    } finally {
        stationLoading.value = false;
    }
};

const verifyLocation = () => {
    if (!navigator.geolocation) {
        geoState.value.checking = false;
        geoState.value.withinRange = false;
        geoState.value.message = 'Your browser does not support GPS geolocation required for on-premise check-in.';
        return Promise.resolve();
    }

    geoState.value.checking = true;
    geoState.value.message = '';

    return new Promise((resolve) => {
        navigator.geolocation.getCurrentPosition(
            async (position) => {
                const latitude = position.coords.latitude;
                const longitude = position.coords.longitude;
                try {
                    const { data } = await axios.post(
                        `/api/public/staff-attendance/${encodeURIComponent(token.value)}/verify-location`,
                        { latitude, longitude }
                    );
                    geoState.value = {
                        checking: false,
                        withinRange: Boolean(data.within_range),
                        latitude,
                        longitude,
                        distanceMeters: data.distance_meters,
                        message: data.message,
                    };
                } catch (err) {
                    geoState.value.checking = false;
                    geoState.value.withinRange = false;
                    geoState.value.message = err?.response?.data?.message || 'Unable to verify proximity to this station.';
                }
                resolve();
            },
            (geoErr) => {
                geoState.value.checking = false;
                geoState.value.withinRange = false;
                geoState.value.message =
                    geoErr.code === 1
                        ? 'Location permission was denied. Please enable GPS permission in your browser settings and retry.'
                        : 'Unable to determine your current GPS location. Please move near a window/open area and retry.';
                resolve();
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
        );
    });
};

const lookupStaff = async () => {
    lookupLoading.value = true;
    lookupError.value = '';
    try {
        const { data } = await axios.post(
            `/api/public/staff-attendance/${encodeURIComponent(token.value)}/lookup`,
            {
                identifier: identifier.value,
                latitude: geoState.value.latitude,
                longitude: geoState.value.longitude,
            }
        );
        staffProfile.value = data.staff;
        allocations.value = data.allocations || [];
        const firstAvailable = allocations.value.find((a) => !a.checked_in_today);
        primaryAllocationId.value = firstAvailable ? firstAvailable.id : null;
        combinedAllocationIds.value = [];
        await startCamera();
    } catch (err) {
        if (err?.response?.status === 403 && err.response.data?.within_range === false) {
            geoState.value.withinRange = false;
            geoState.value.message = err.response.data.message;
        }
        lookupError.value = err?.response?.data?.message || 'Could not find a matching staff member.';
    } finally {
        lookupLoading.value = false;
    }
};

const startCamera = async () => {
    cameraError.value = '';
    stopCamera();

    if (!navigator.mediaDevices?.getUserMedia) {
        cameraError.value = 'Camera access is not supported or requires HTTPS in this browser.';
        return;
    }

    try {
        mediaStream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } },
            audio: false,
        });
        cameraActive.value = true;
        if (videoEl.value) {
            videoEl.value.srcObject = mediaStream;
        }
    } catch {
        cameraActive.value = false;
        cameraError.value = 'Front camera access was denied or unavailable. Allow camera permission to capture your selfie.';
    }
};

const stopCamera = () => {
    if (mediaStream) {
        mediaStream.getTracks().forEach((track) => track.stop());
        mediaStream = null;
    }
    cameraActive.value = false;
};

const capturePhoto = () => {
    if (!videoEl.value || !videoEl.value.videoWidth) {
        cameraError.value = 'Camera video feed is still warming up. Please try again.';
        return;
    }

    const maxWidth = 280;
    const vw = videoEl.value.videoWidth;
    const vh = videoEl.value.videoHeight;
    const scale = Math.min(1, maxWidth / vw);
    const targetWidth = Math.round(vw * scale);
    const targetHeight = Math.round(vh * scale);

    const canvas = document.createElement('canvas');
    canvas.width = targetWidth;
    canvas.height = targetHeight;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(videoEl.value, 0, 0, targetWidth, targetHeight);

    photoBase64.value = canvas.toDataURL('image/jpeg', 0.55);
    stopCamera();
};

const retakePhoto = async () => {
    photoBase64.value = '';
    await startCamera();
};

const clearStaff = () => {
    stopCamera();
    staffProfile.value = null;
    allocations.value = [];
    primaryAllocationId.value = null;
    combinedAllocationIds.value = [];
    password.value = '';
    photoBase64.value = '';
    submitError.value = '';
    lookupError.value = '';
};

const resetAll = () => {
    receipt.value = null;
    identifier.value = '';
    durationHours.value = 1;
    clearStaff();
    verifyLocation();
};

const submitCheckIn = async () => {
    submitting.value = true;
    submitError.value = '';
    try {
        const { data } = await axios.post(
            `/api/public/staff-attendance/${encodeURIComponent(token.value)}/check-in`,
            {
                staff_id: staffProfile.value.id,
                course_allocation_id: primaryAllocationId.value,
                combined_allocation_ids: combinedAllocationIds.value,
                duration_hours: durationHours.value,
                password: password.value,
                photo_base64: photoBase64.value,
                latitude: geoState.value.latitude,
                longitude: geoState.value.longitude,
            }
        );
        stopCamera();
        receipt.value = data.attendance;
    } catch (err) {
        if (err?.response?.status === 403 && err.response.data?.within_range === false) {
            geoState.value.withinRange = false;
            geoState.value.message = err.response.data.message;
        }
        const firstFieldErr = err?.response?.data?.errors
            ? Object.values(err.response.data.errors).flat()[0]
            : null;
        submitError.value = firstFieldErr || err?.response?.data?.message || 'Unable to record check-in. Please verify your inputs.';
    } finally {
        submitting.value = false;
    }
};

onMounted(() => {
    fetchStation();
});

onBeforeUnmount(() => {
    stopCamera();
});
</script>
