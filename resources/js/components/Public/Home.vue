<template>
    <div>
        <!-- Hero Section -->
        <section class="relative theme-textured-bg bg-white border-b border-zinc-200/80 overflow-hidden">
            <div class="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16 lg:py-24">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12 items-center">
                    <!-- Copy & CTAs -->
                    <div class="lg:col-span-7 text-center lg:text-left space-y-5 sm:space-y-6">
                        <div class="inline-flex items-center gap-2.5 px-3.5 py-1.5 rounded-full text-xs font-semibold bg-accent/10 text-accent-content border border-accent/20">
                            <span class="relative flex h-2.5 w-2.5">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-accent opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-accent"></span>
                            </span>
                            <span>Academic Portal &amp; Admissions</span>
                        </div>

                        <h1 class="text-3xl sm:text-5xl lg:text-6xl font-extrabold tracking-tight text-zinc-900 leading-[1.12]">
                            <span class="block">{{ settings?.hero_title }}</span>
                            <span
                                v-if="settings?.website_name && !settings?.hero_title?.includes(settings?.website_name)"
                                class="block text-accent-content mt-1.5 text-2xl sm:text-4xl lg:text-5xl"
                            >
                                {{ settings.website_name }}
                            </span>
                        </h1>

                        <p class="text-base sm:text-lg lg:text-xl text-zinc-600 max-w-2xl mx-auto lg:mx-0 leading-relaxed">
                            {{ settings?.hero_subtitle }}
                        </p>

                        <div class="pt-1 flex flex-col sm:flex-row items-stretch sm:items-center justify-center lg:justify-start gap-3">
                            <a
                                href="/apply"
                                class="group inline-flex items-center justify-center gap-2 px-6 py-3.5 rounded-xl shadow-sm text-base font-semibold text-accent-foreground bg-accent hover:opacity-95 transition-all"
                            >
                                <span>Apply for Admission</span>
                                <svg class="w-4 h-4 transition-transform duration-200 group-hover:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                </svg>
                            </a>
                            <router-link
                                :to="{ name: 'programs' }"
                                class="inline-flex items-center justify-center px-6 py-3.5 rounded-xl border border-zinc-300 bg-white text-base font-semibold text-zinc-800 hover:bg-zinc-50 hover:border-zinc-400 transition-colors shadow-2xs"
                            >
                                View Programs
                            </router-link>
                        </div>

                        <div class="pt-1 flex flex-wrap items-center justify-center lg:justify-start gap-x-5 gap-y-2 text-xs sm:text-sm text-zinc-500">
                            <a href="/login" class="inline-flex items-center gap-1.5 hover:text-accent-content transition-colors font-medium">
                                <svg class="w-4 h-4 text-accent-content" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1" />
                                </svg>
                                Student &amp; Staff Login
                            </a>
                            <span class="hidden sm:inline text-zinc-300">&bull;</span>
                            <router-link :to="{ name: 'contact' }" class="hover:text-accent-content transition-colors font-medium">
                                Admissions Helpdesk
                            </router-link>
                        </div>
                    </div>

                    <!-- Hero Visual / Campus Preview -->
                    <div class="lg:col-span-5 relative">
                        <div class="absolute -inset-4 bg-accent/15 rounded-3xl blur-2xl pointer-events-none"></div>
                        <div class="relative rounded-2xl overflow-hidden shadow-xl border border-zinc-200/80 bg-white">
                            <div v-if="settings?.hero_image" class="relative aspect-4/3 w-full bg-zinc-100">
                                <img :src="settings.hero_image" class="w-full h-full object-cover" alt="Campus Preview">
                                <div class="absolute inset-0 bg-gradient-to-t from-zinc-950/80 via-zinc-950/20 to-transparent flex flex-col justify-end p-4 sm:p-5">
                                    <div class="flex items-end justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="text-[11px] font-semibold uppercase tracking-wider text-accent">Now Enrolling</p>
                                            <p class="text-sm sm:text-base font-bold text-white truncate">{{ settings?.website_name || 'Admissions Portal' }}</p>
                                        </div>
                                        <a href="/apply" class="shrink-0 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-accent text-accent-foreground text-xs font-semibold shadow-sm hover:opacity-90 transition-opacity">
                                            <span>Apply</span>
                                            <span>&rarr;</span>
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <div v-else class="p-6 sm:p-7 bg-gradient-to-br from-white via-zinc-50 to-accent/10 space-y-5">
                                <div class="flex items-center justify-between border-b border-zinc-200/80 pb-4">
                                    <div class="flex items-center gap-3 min-w-0">
                                        <div class="w-10 h-10 rounded-xl bg-accent text-accent-foreground flex items-center justify-center font-bold text-lg shrink-0">
                                            {{ settings?.website_name ? settings.website_name.charAt(0) : 'A' }}
                                        </div>
                                        <div class="min-w-0">
                                            <p class="text-sm font-bold text-zinc-900 truncate">{{ settings?.website_name || 'Campus Portal' }}</p>
                                            <p class="text-xs text-zinc-500">Unified Academic System</p>
                                        </div>
                                    </div>
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-accent/15 text-accent-content shrink-0">
                                        <span class="w-1.5 h-1.5 rounded-full bg-accent"></span>
                                        Online
                                    </span>
                                </div>

                                <div class="grid grid-cols-2 gap-3">
                                    <div class="rounded-xl bg-white p-3.5 border border-zinc-200/80 shadow-2xs">
                                        <div class="text-xs text-zinc-500">Active Students</div>
                                        <div class="mt-1 text-xl font-extrabold text-zinc-900">{{ stats ? stats.students : '—' }}</div>
                                    </div>
                                    <div class="rounded-xl bg-white p-3.5 border border-zinc-200/80 shadow-2xs">
                                        <div class="text-xs text-zinc-500">Accredited Programs</div>
                                        <div class="mt-1 text-xl font-extrabold text-accent-content">{{ stats ? stats.programs : '—' }}</div>
                                    </div>
                                </div>

                                <div class="space-y-2.5 text-xs sm:text-sm">
                                    <a href="/apply" class="group flex items-center justify-between rounded-xl bg-white px-3.5 py-2.5 border border-zinc-200/80 hover:border-accent/50 hover:shadow-2xs transition-all">
                                        <span class="font-medium text-zinc-700 group-hover:text-zinc-900">Online Admission Portal</span>
                                        <span class="font-semibold text-accent-content group-hover:translate-x-0.5 transition-transform">Apply Now &rarr;</span>
                                    </a>
                                    <a href="/login" class="group flex items-center justify-between rounded-xl bg-white px-3.5 py-2.5 border border-zinc-200/80 hover:border-accent/50 hover:shadow-2xs transition-all">
                                        <span class="font-medium text-zinc-700 group-hover:text-zinc-900">Courses, Results &amp; Transcripts</span>
                                        <span class="font-semibold text-accent-content group-hover:translate-x-0.5 transition-transform">Login &rarr;</span>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Stats Section -->
        <section class="bg-zinc-900 border-b border-zinc-800">
            <div class="max-w-7xl mx-auto py-12 px-4 sm:py-16 sm:px-6 lg:px-8">
                <div class="max-w-3xl mx-auto text-center">
                    <h2 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold text-white tracking-tight">
                        Trusted across our academic community
                    </h2>
                    <p class="mt-3 text-base sm:text-lg text-zinc-300">
                        Managing admissions, coursework, placements, and graduation records in one place.
                    </p>
                </div>

                <dl class="mt-8 sm:mt-10 grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
                    <div class="rounded-2xl bg-zinc-800/60 border border-zinc-700/70 p-5 sm:p-6 text-center flex flex-col items-center">
                        <dt class="order-2 mt-2 text-xs sm:text-sm font-medium uppercase tracking-wider text-zinc-400">Students</dt>
                        <dd class="order-1 text-3xl sm:text-4xl font-extrabold text-accent min-h-[2.5rem] flex items-center justify-center">
                            <span v-if="stats">{{ stats.students }}</span>
                            <span v-else class="h-8 w-20 bg-zinc-700 rounded-lg animate-pulse inline-block"></span>
                        </dd>
                    </div>
                    <div class="rounded-2xl bg-zinc-800/60 border border-zinc-700/70 p-5 sm:p-6 text-center flex flex-col items-center">
                        <dt class="order-2 mt-2 text-xs sm:text-sm font-medium uppercase tracking-wider text-zinc-400">Programs</dt>
                        <dd class="order-1 text-3xl sm:text-4xl font-extrabold text-accent min-h-[2.5rem] flex items-center justify-center">
                            <span v-if="stats">{{ stats.programs }}</span>
                            <span v-else class="h-8 w-20 bg-zinc-700 rounded-lg animate-pulse inline-block"></span>
                        </dd>
                    </div>
                    <div class="rounded-2xl bg-zinc-800/60 border border-zinc-700/70 p-5 sm:p-6 text-center flex flex-col items-center">
                        <dt class="order-2 mt-2 text-xs sm:text-sm font-medium uppercase tracking-wider text-zinc-400">Staff</dt>
                        <dd class="order-1 text-3xl sm:text-4xl font-extrabold text-accent min-h-[2.5rem] flex items-center justify-center">
                            <span v-if="stats">{{ stats.staff }}</span>
                            <span v-else class="h-8 w-20 bg-zinc-700 rounded-lg animate-pulse inline-block"></span>
                        </dd>
                    </div>
                    <div class="rounded-2xl bg-zinc-800/60 border border-zinc-700/70 p-5 sm:p-6 text-center flex flex-col items-center">
                        <dt class="order-2 mt-2 text-xs sm:text-sm font-medium uppercase tracking-wider text-zinc-400">Placements</dt>
                        <dd class="order-1 text-3xl sm:text-4xl font-extrabold text-accent min-h-[2.5rem] flex items-center justify-center">
                            <span v-if="stats">{{ stats.placements }}</span>
                            <span v-else class="h-8 w-20 bg-zinc-700 rounded-lg animate-pulse inline-block"></span>
                        </dd>
                    </div>
                </dl>
            </div>
        </section>

        <!-- Features Grid -->
        <section class="py-14 sm:py-20 lg:py-24 bg-white">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="max-w-3xl mx-auto text-center">
                    <p class="text-xs sm:text-sm font-semibold uppercase tracking-wider text-accent-content">Platform Capabilities</p>
                    <h2 class="mt-2 text-2xl sm:text-3xl lg:text-4xl font-extrabold tracking-tight text-zinc-900">
                        A better way to learn and manage
                    </h2>
                    <p class="mt-3 sm:mt-4 text-base sm:text-lg text-zinc-600">
                        Everything students, lecturers, and administrators need from admission through graduation.
                    </p>
                </div>

                <div class="mt-10 sm:mt-14 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 sm:gap-6">
                    <div class="rounded-2xl border border-zinc-200 bg-zinc-50/50 p-6 hover:-translate-y-0.5 hover:border-accent/50 hover:shadow-md transition-all flex flex-col gap-4">
                        <div class="w-11 h-11 rounded-xl bg-accent text-accent-foreground flex items-center justify-center shrink-0">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-zinc-900">Online Admissions</h3>
                            <p class="mt-1.5 text-sm text-zinc-600 leading-relaxed">
                                Submit applications, track admission review status, and print official notification &amp; admission letters online.
                            </p>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-zinc-200 bg-zinc-50/50 p-6 hover:-translate-y-0.5 hover:border-accent/50 hover:shadow-md transition-all flex flex-col gap-4">
                        <div class="w-11 h-11 rounded-xl bg-accent text-accent-foreground flex items-center justify-center shrink-0">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-zinc-900">Unified Student Portal</h3>
                            <p class="mt-1.5 text-sm text-zinc-600 leading-relaxed">
                                Register courses, view lecture timetables, download exam cards, and settle fee invoices from any device.
                            </p>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-zinc-200 bg-zinc-50/50 p-6 hover:-translate-y-0.5 hover:border-accent/50 hover:shadow-md transition-all flex flex-col gap-4">
                        <div class="w-11 h-11 rounded-xl bg-accent text-accent-foreground flex items-center justify-center shrink-0">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-zinc-900">Industrial Placements (SIWES)</h3>
                            <p class="mt-1.5 text-sm text-zinc-600 leading-relaxed">
                                Coordinate student placements, verify placement letters, and track supervisor assessments seamlessly.
                            </p>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-zinc-200 bg-zinc-50/50 p-6 hover:-translate-y-0.5 hover:border-accent/50 hover:shadow-md transition-all flex flex-col gap-4">
                        <div class="w-11 h-11 rounded-xl bg-accent text-accent-foreground flex items-center justify-center shrink-0">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-zinc-900">Results, CBT &amp; Transcripts</h3>
                            <p class="mt-1.5 text-sm text-zinc-600 leading-relaxed">
                                Real-time semester results, departmental grading scales, CBT assessments, and automated transcripts.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Bottom CTA -->
        <section class="relative theme-textured-bg bg-zinc-50 border-t border-zinc-200 py-12 sm:py-16 overflow-hidden">
            <div class="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="rounded-2xl bg-white/95 backdrop-blur-xs border border-zinc-200/80 p-6 sm:p-10 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-6">
                    <div class="space-y-2 max-w-2xl">
                        <h2 class="text-2xl sm:text-3xl font-extrabold text-zinc-900 tracking-tight">
                            Ready to start your academic journey?
                        </h2>
                        <p class="text-sm sm:text-base text-zinc-600">
                            Browse our accredited programs or begin your online application today.
                        </p>
                    </div>
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 shrink-0">
                        <a href="/apply" class="inline-flex items-center justify-center px-6 py-3 rounded-xl bg-accent text-accent-foreground font-semibold text-sm sm:text-base shadow-xs hover:opacity-90 transition-opacity">
                            Apply Online
                        </a>
                        <router-link :to="{ name: 'contact' }" class="inline-flex items-center justify-center px-6 py-3 rounded-xl border border-zinc-300 bg-white text-zinc-800 hover:bg-zinc-50 font-semibold text-sm sm:text-base transition-colors">
                            Contact Us
                        </router-link>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import { useSettings } from '../../composables/useSettings';

const { settings, fetchSettings } = useSettings();
const stats = ref(null);

onMounted(async () => {
    fetchSettings();

    try {
        const response = await fetch('/api/public/stats');
        stats.value = await response.json();
    } catch (e) {
        console.error('Failed to load stats', e);
    }
});
</script>
