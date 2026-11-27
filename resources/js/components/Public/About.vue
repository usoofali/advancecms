<template>
    <div>
        <!-- Page Header -->
        <section class="relative theme-textured-bg bg-white border-b border-zinc-200/80 py-12 sm:py-16">
            <div class="relative z-10 max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-accent/10 text-accent-content uppercase tracking-wider">
                    About Us
                </span>
                <h1 class="mt-3 text-3xl sm:text-4xl lg:text-5xl font-extrabold tracking-tight text-zinc-900">
                    {{ settings?.website_name || 'Our Institution' }}
                </h1>
                <p v-if="settings?.hero_subtitle" class="mt-3 text-base sm:text-lg text-zinc-600 max-w-2xl mx-auto">
                    {{ settings.hero_subtitle }}
                </p>
            </div>
        </section>

        <!-- Content Section -->
        <section class="bg-zinc-50 py-10 sm:py-16">
            <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6 sm:space-y-8">
                <template v-if="loading && !settings">
                    <div class="bg-white rounded-2xl border border-zinc-200 p-6 sm:p-8 shadow-xs animate-pulse space-y-4">
                        <div class="h-6 w-48 bg-zinc-200 rounded"></div>
                        <div class="space-y-2.5">
                            <div class="h-4 w-full bg-zinc-100 rounded"></div>
                            <div class="h-4 w-11/12 bg-zinc-100 rounded"></div>
                            <div class="h-4 w-4/5 bg-zinc-100 rounded"></div>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div v-for="n in 2" :key="n" class="bg-white rounded-2xl border border-zinc-200 p-6 sm:p-8 shadow-xs animate-pulse space-y-3">
                            <div class="w-11 h-11 rounded-xl bg-zinc-200"></div>
                            <div class="h-5 w-32 bg-zinc-200 rounded"></div>
                            <div class="h-4 w-full bg-zinc-100 rounded"></div>
                            <div class="h-4 w-5/6 bg-zinc-100 rounded"></div>
                        </div>
                    </div>
                </template>
                <template v-else>
                <!-- Overview Card -->
                <div class="bg-white rounded-2xl border border-zinc-200 p-6 sm:p-8 shadow-xs">
                    <h2 class="text-xl sm:text-2xl font-bold text-zinc-900 mb-3">Institutional Overview</h2>
                    <div class="text-base sm:text-lg text-zinc-600 leading-relaxed">
                        <p v-if="settings?.about_text" class="whitespace-pre-wrap">{{ settings.about_text }}</p>
                        <p v-else>
                            {{ settings?.website_name }} provides a unified platform to manage student data, admissions, placements, and academic records. We are dedicated to providing the best learning environment and administrative experience for both our students and staff.
                        </p>
                    </div>
                </div>

                <!-- Vision & Mission Cards -->
                <div v-if="settings?.vision || settings?.mission" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div v-if="settings?.vision" class="bg-white rounded-2xl border border-zinc-200 p-6 sm:p-8 shadow-xs space-y-3">
                        <div class="w-11 h-11 rounded-xl bg-accent/10 text-accent-content flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-zinc-900">Our Vision</h3>
                        <p class="text-sm sm:text-base text-zinc-600 leading-relaxed whitespace-pre-wrap">{{ settings.vision }}</p>
                    </div>

                    <div v-if="settings?.mission" class="bg-white rounded-2xl border border-zinc-200 p-6 sm:p-8 shadow-xs space-y-3">
                        <div class="w-11 h-11 rounded-xl bg-accent/10 text-accent-content flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-zinc-900">Our Mission</h3>
                        <p class="text-sm sm:text-base text-zinc-600 leading-relaxed whitespace-pre-wrap">{{ settings.mission }}</p>
                    </div>
                </div>

                <!-- Quick Links -->
                <div class="bg-white rounded-2xl border border-zinc-200 p-6 sm:p-8 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <h3 class="text-lg font-bold text-zinc-900">Interested in studying with us?</h3>
                        <p class="text-sm text-zinc-600 mt-0.5">Explore our available programs or submit an online application.</p>
                    </div>
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 shrink-0">
                        <router-link :to="{ name: 'programs' }" class="inline-flex items-center justify-center px-5 py-2.5 rounded-xl border border-zinc-300 bg-white text-zinc-800 hover:bg-zinc-50 text-sm font-semibold transition-colors">
                            Explore Programs
                        </router-link>
                        <a href="/apply" class="inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-accent text-accent-foreground text-sm font-semibold shadow-xs hover:opacity-90 transition-opacity">
                            Apply Now
                        </a>
                    </div>
                </div>
                </template>
            </div>
        </section>
    </div>
</template>

<script setup>
import { onMounted } from 'vue';
import { useSettings } from '../../composables/useSettings';

const { settings, loading, fetchSettings } = useSettings();

onMounted(() => {
    fetchSettings();
});
</script>
