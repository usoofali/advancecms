<template>
    <div>
        <!-- Page Header -->
        <section class="relative theme-textured-bg bg-white border-b border-zinc-200/80 py-12 sm:py-16">
            <div class="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-accent/10 text-accent-content uppercase tracking-wider">
                    Academics
                </span>
                <h1 class="mt-3 text-3xl sm:text-4xl lg:text-5xl font-extrabold text-zinc-900 tracking-tight">
                    Academic Programs
                </h1>
                <p class="mt-3 max-w-2xl mx-auto text-base sm:text-lg text-zinc-600">
                    Discover our range of accredited programs designed for your academic and career success.
                </p>
            </div>
        </section>

        <!-- Main Programs Catalog -->
        <section class="bg-zinc-50 py-10 sm:py-14">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <!-- Responsive Filter Bar -->
                <div class="bg-white rounded-2xl border border-zinc-200 p-4 shadow-2xs mb-8">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3">
                        <div class="lg:col-span-6 relative">
                            <svg class="w-4 h-4 text-zinc-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Search by program name, code, or department..."
                                class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-zinc-300 bg-white text-sm text-zinc-900 placeholder-zinc-400 focus:outline-none focus:ring-2 focus:ring-accent focus:border-accent"
                            >
                        </div>

                        <div class="lg:col-span-3">
                            <select
                                v-model="selectedDepartment"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-zinc-300 bg-white text-sm text-zinc-900 focus:outline-none focus:ring-2 focus:ring-accent focus:border-accent"
                            >
                                <option value="">All Departments</option>
                                <option v-for="dept in departments" :key="dept" :value="dept">{{ dept }}</option>
                            </select>
                        </div>

                        <div class="lg:col-span-3">
                            <select
                                v-model="selectedType"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-zinc-300 bg-white text-sm text-zinc-900 focus:outline-none focus:ring-2 focus:ring-accent focus:border-accent"
                            >
                                <option value="">All Program Types</option>
                                <option v-for="type in programTypes" :key="type" :value="type">{{ type }}</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Loading Skeletons -->
                <div v-if="loading" class="grid gap-5 sm:gap-6 grid-cols-1 md:grid-cols-2 lg:grid-cols-3">
                    <div v-for="n in 6" :key="n" class="bg-white overflow-hidden shadow-2xs rounded-2xl border border-zinc-200 p-6 animate-pulse space-y-4">
                        <div class="flex items-center justify-between">
                            <div class="h-5 bg-zinc-200 rounded-full w-20"></div>
                            <div class="h-4 bg-zinc-200 rounded w-14"></div>
                        </div>
                        <div class="h-6 bg-zinc-200 rounded w-3/4"></div>
                        <div class="h-4 bg-zinc-200 rounded w-1/2"></div>
                        <div class="h-4 bg-zinc-100 rounded w-full pt-4 border-t border-zinc-100"></div>
                    </div>
                </div>

                <!-- Error State -->
                <div v-else-if="error" class="bg-white rounded-2xl border border-red-200 p-8 text-center text-red-600">
                    Failed to load programs. Please try refreshing the page.
                </div>

                <!-- Programs Grid -->
                <div v-else>
                    <div v-if="filteredPrograms.length === 0" class="bg-white rounded-2xl border border-zinc-200 p-10 text-center space-y-3">
                        <p class="text-zinc-600 font-medium">
                            {{ programs.length === 0 ? 'No programs currently available.' : 'No programs match your search criteria.' }}
                        </p>
                        <button
                            v-if="searchQuery || selectedDepartment || selectedType"
                            type="button"
                            @click="clearFilters"
                            class="inline-flex items-center px-4 py-2 rounded-xl bg-accent text-accent-foreground text-sm font-semibold hover:opacity-90 transition-opacity"
                        >
                            Clear Filters
                        </button>
                    </div>

                    <div v-else class="grid gap-5 sm:gap-6 grid-cols-1 md:grid-cols-2 lg:grid-cols-3">
                        <div
                            v-for="program in filteredPrograms"
                            :key="program.id"
                            class="bg-white rounded-2xl border border-zinc-200 hover:-translate-y-0.5 hover:border-accent/50 hover:shadow-md transition-all overflow-hidden flex flex-col justify-between"
                        >
                            <div class="p-6 space-y-3">
                                <div class="flex items-center justify-between gap-2">
                                    <span v-if="program.type" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-accent/10 text-accent-content uppercase tracking-wide">
                                        {{ program.type }}
                                    </span>
                                    <span v-else class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-zinc-100 text-zinc-700 uppercase tracking-wide">
                                        Program
                                    </span>
                                    <span v-if="program.code" class="text-xs font-mono font-semibold text-zinc-500 uppercase">{{ program.code }}</span>
                                </div>
                                <h3 class="text-lg leading-snug font-bold text-zinc-900 break-words">{{ program.name }}</h3>
                                <p v-if="program.department" class="text-sm text-zinc-600 break-words">
                                    {{ program.department }}
                                </p>
                            </div>

                            <div class="bg-zinc-50/80 px-6 py-3.5 flex justify-between items-center gap-3 border-t border-zinc-100">
                                <span class="text-xs text-zinc-500 truncate">{{ program.institution }}</span>
                                <a href="/apply" class="text-sm font-semibold text-accent-content hover:underline shrink-0">
                                    Apply &rarr;
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';

const programs = ref([]);
const loading = ref(true);
const error = ref(null);
const searchQuery = ref('');
const selectedDepartment = ref('');
const selectedType = ref('');

const departments = computed(() => {
    return [...new Set(programs.value.map((p) => p.department).filter(Boolean))].sort();
});

const programTypes = computed(() => {
    return [...new Set(programs.value.map((p) => p.type).filter(Boolean))].sort();
});

const filteredPrograms = computed(() => {
    const term = searchQuery.value.trim().toLowerCase();
    return programs.value.filter((p) => {
        const matchesSearch =
            !term ||
            (p.name && p.name.toLowerCase().includes(term)) ||
            (p.code && p.code.toLowerCase().includes(term)) ||
            (p.department && p.department.toLowerCase().includes(term));

        const matchesDept = !selectedDepartment.value || p.department === selectedDepartment.value;
        const matchesType = !selectedType.value || p.type === selectedType.value;

        return matchesSearch && matchesDept && matchesType;
    });
});

function clearFilters() {
    searchQuery.value = '';
    selectedDepartment.value = '';
    selectedType.value = '';
}

onMounted(async () => {
    try {
        const response = await fetch('/api/public/programs');
        programs.value = await response.json();
    } catch (e) {
        error.value = e;
        console.error('Failed to load programs', e);
    } finally {
        loading.value = false;
    }
});
</script>
