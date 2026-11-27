<template>
    <div>
        <!-- Page Header -->
        <section class="relative theme-textured-bg bg-white border-b border-zinc-200/80 py-12 sm:py-16">
            <div class="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-accent/10 text-accent-content uppercase tracking-wider">
                    Support &amp; Enquiries
                </span>
                <h1 class="mt-3 text-3xl sm:text-4xl lg:text-5xl font-extrabold text-zinc-900 tracking-tight">
                    Get in Touch
                </h1>
                <p class="mt-3 max-w-2xl mx-auto text-base sm:text-lg text-zinc-600">
                    Reach out to our admissions and support teams for inquiries regarding programs, applications, or student portals.
                </p>
            </div>
        </section>

        <!-- Contact Cards -->
        <section class="bg-zinc-50 py-10 sm:py-16">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                <div v-if="loading && !settings" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5 sm:gap-6">
                    <div v-for="n in 3" :key="n" class="bg-white rounded-2xl border border-zinc-200 p-6 shadow-xs animate-pulse space-y-4">
                        <div class="w-11 h-11 rounded-xl bg-zinc-200"></div>
                        <div class="space-y-2">
                            <div class="h-5 w-24 bg-zinc-200 rounded"></div>
                            <div class="h-4 w-48 bg-zinc-100 rounded"></div>
                        </div>
                        <div class="h-10 w-full bg-zinc-100 rounded-xl"></div>
                    </div>
                </div>
                <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5 sm:gap-6">
                    <!-- Email Card -->
                    <div class="bg-white rounded-2xl border border-zinc-200 p-6 shadow-xs flex flex-col justify-between gap-4">
                        <div class="space-y-3">
                            <div class="w-11 h-11 rounded-xl bg-accent/10 text-accent-content flex items-center justify-center">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <div>
                                <h2 class="text-lg font-bold text-zinc-900">Email</h2>
                                <p class="mt-1 text-sm text-zinc-600 break-all">
                                    {{ settings?.contact_email || 'Not configured' }}
                                </p>
                            </div>
                        </div>
                        <a
                            v-if="settings?.contact_email"
                            :href="`mailto:${settings.contact_email}`"
                            class="inline-flex items-center justify-center px-4 py-2.5 rounded-xl bg-accent/10 text-accent-content hover:bg-accent hover:text-accent-foreground text-sm font-semibold transition-colors"
                        >
                            Send Email &rarr;
                        </a>
                    </div>

                    <!-- Phone Card -->
                    <div class="bg-white rounded-2xl border border-zinc-200 p-6 shadow-xs flex flex-col justify-between gap-4">
                        <div class="space-y-3">
                            <div class="w-11 h-11 rounded-xl bg-accent/10 text-accent-content flex items-center justify-center">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                                </svg>
                            </div>
                            <div>
                                <h2 class="text-lg font-bold text-zinc-900">Phone</h2>
                                <p class="mt-1 text-sm text-zinc-600 break-words">
                                    {{ settings?.contact_phone || 'Not configured' }}
                                </p>
                            </div>
                        </div>
                        <a
                            v-if="settings?.contact_phone"
                            :href="`tel:${settings.contact_phone}`"
                            class="inline-flex items-center justify-center px-4 py-2.5 rounded-xl bg-accent/10 text-accent-content hover:bg-accent hover:text-accent-foreground text-sm font-semibold transition-colors"
                        >
                            Call Support &rarr;
                        </a>
                    </div>

                    <!-- Physical Address Card -->
                    <div class="bg-white rounded-2xl border border-zinc-200 p-6 shadow-xs sm:col-span-2 lg:col-span-1 space-y-3">
                        <div class="w-11 h-11 rounded-xl bg-accent/10 text-accent-content flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                        </div>
                        <div>
                            <h2 class="text-lg font-bold text-zinc-900">Campus Address</h2>
                            <p class="mt-1 text-sm text-zinc-600 whitespace-pre-wrap break-words leading-relaxed">
                                {{ settings?.address || 'Not configured' }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Social Media & Quick Portals -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div
                        v-if="settings?.social_facebook || settings?.social_twitter || settings?.social_linkedin"
                        class="bg-white rounded-2xl border border-zinc-200 p-6 sm:p-8 shadow-xs space-y-4"
                    >
                        <div>
                            <h2 class="text-xl font-bold text-zinc-900">Social Media</h2>
                            <p class="text-sm text-zinc-600 mt-1">Follow official updates and campus announcements.</p>
                        </div>
                        <div class="flex flex-wrap gap-3">
                            <a
                                v-if="settings?.social_facebook"
                                :href="settings.social_facebook"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-zinc-200 bg-zinc-50 hover:border-accent/40 hover:text-accent-content text-sm font-semibold text-zinc-700 transition-colors"
                            >
                                Facebook
                            </a>
                            <a
                                v-if="settings?.social_twitter"
                                :href="settings.social_twitter"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-zinc-200 bg-zinc-50 hover:border-accent/40 hover:text-accent-content text-sm font-semibold text-zinc-700 transition-colors"
                            >
                                Twitter (X)
                            </a>
                            <a
                                v-if="settings?.social_linkedin"
                                :href="settings.social_linkedin"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-zinc-200 bg-zinc-50 hover:border-accent/40 hover:text-accent-content text-sm font-semibold text-zinc-700 transition-colors"
                            >
                                LinkedIn
                            </a>
                        </div>
                    </div>

                    <div
                        class="bg-white rounded-2xl border border-zinc-200 p-6 sm:p-8 shadow-xs flex flex-col justify-between gap-5"
                        :class="{ 'lg:col-span-2': !settings?.social_facebook && !settings?.social_twitter && !settings?.social_linkedin }"
                    >
                        <div>
                            <h2 class="text-xl font-bold text-zinc-900">Quick Portals</h2>
                            <p class="text-sm text-zinc-600 mt-1">Direct access for prospective applicants, students, and staff.</p>
                        </div>
                        <div class="flex flex-col sm:flex-row gap-3">
                            <a href="/apply" class="inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-accent text-accent-foreground text-sm font-semibold shadow-xs hover:opacity-90 transition-opacity">
                                Apply for Admission
                            </a>
                            <a href="/login" class="inline-flex items-center justify-center px-5 py-2.5 rounded-xl border border-zinc-300 bg-white text-zinc-800 hover:bg-zinc-50 text-sm font-semibold transition-colors">
                                Portal Login
                            </a>
                        </div>
                    </div>
                </div>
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
