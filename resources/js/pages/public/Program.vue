<script setup lang="ts">
import BrandStarMark from '@/components/public/BrandStarMark.vue';
import PublicLayout, { type PublicSiteInfo } from '@/layouts/PublicLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface ScheduleItem {
    id: number;
    time_range: string;
    activity: string;
    description: string | null;
}

interface ProgramItem {
    id: number;
    name: string;
    level: string;
    description: string | null;
    daily_activities: string | null;
    daily_schedules: ScheduleItem[];
}

const props = defineProps<{
    publicSite: PublicSiteInfo;
    programs: ProgramItem[];
    generalSchedules: ScheduleItem[];
    seo: {
        title: string;
        description: string;
    };
}>();

const selectedScheduleTab = ref<'general' | number>('general');

const activeScheduleItems = computed(() => {
    if (selectedScheduleTab.value === 'general') {
        return props.generalSchedules;
    }
    return props.programs.find((p) => p.id === selectedScheduleTab.value)?.daily_schedules ?? [];
});

const programsWithSchedules = computed(() => props.programs.filter((p) => p.daily_schedules && p.daily_schedules.length > 0));
</script>

<template>
    <Head :title="seo.title">
        <meta name="description" :content="seo.description" />
    </Head>

    <PublicLayout :site="publicSite">
        <div class="mx-auto max-w-5xl space-y-12 px-4 py-10 sm:px-6 lg:py-14">
            <div class="space-y-3">
                <div class="flex items-center gap-2 text-sm font-semibold text-[#9B1F23]">
                    <BrandStarMark :size="14" color="#9B1F23" />
                    <span>Kurikulum dan Kegiatan</span>
                </div>
                <h1 class="text-[clamp(1.85rem,4vw,2.75rem)] font-extrabold leading-tight tracking-tight text-[#181615]">
                    Program Pendidikan dan Kegiatan Harian
                </h1>
                <p class="max-w-[62ch] text-base leading-relaxed text-[#5C554E]">
                    Perpaduan pendidikan Al-Quran, ilmu syar'i, pembinaan adab, dan kurikulum formal berjenjang.
                </p>
            </div>

            <section v-if="programs.length > 0" class="divide-y divide-[#E7E2D9] rounded-2xl border border-[#E7E2D9] bg-white">
                <div v-for="p in programs" :key="p.id" class="grid gap-4 p-6 sm:p-8 md:grid-cols-12">
                    <div class="space-y-2 md:col-span-5">
                        <span class="inline-block rounded-md bg-[#F8ECEC] px-2.5 py-0.5 text-xs font-bold text-[#9B1F23]">{{ p.level }}</span>
                        <h2 class="text-xl font-bold text-[#181615]">{{ p.name }}</h2>
                    </div>
                    <div class="space-y-3 md:col-span-7">
                        <p v-if="p.description" class="whitespace-pre-line text-sm leading-relaxed text-[#181615]">{{ p.description }}</p>
                        <p v-if="p.daily_activities" class="rounded-xl bg-[#FBF9F5] p-3.5 text-xs leading-relaxed text-[#5C554E]">
                            <strong class="text-[#181615]">Kegiatan utama:</strong> {{ p.daily_activities }}
                        </p>
                    </div>
                </div>
            </section>

            <section
                v-if="generalSchedules.length > 0 || programsWithSchedules.length > 0"
                class="space-y-5 rounded-2xl border border-[#E7E2D9] bg-white p-6 sm:p-8"
            >
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <h2 class="text-2xl font-bold tracking-tight text-[#181615]">Jadwal Kegiatan Harian Santri</h2>
                    <div class="flex flex-wrap gap-2" role="tablist" aria-label="Pilih jadwal kegiatan harian">
                        <button
                            v-if="generalSchedules.length > 0"
                            type="button"
                            role="tab"
                            :aria-selected="selectedScheduleTab === 'general'"
                            @click="selectedScheduleTab = 'general'"
                            class="min-h-[44px] rounded-xl px-4 text-sm font-semibold transition-colors"
                            :class="
                                selectedScheduleTab === 'general'
                                    ? 'bg-[#9B1F23] text-white'
                                    : 'border border-[#D8D1C5] bg-[#FBF9F5] text-[#181615] hover:bg-[#F3EFE6]'
                            "
                        >
                            Umum Pondok
                        </button>
                        <button
                            v-for="p in programsWithSchedules"
                            :key="p.id"
                            type="button"
                            role="tab"
                            :aria-selected="selectedScheduleTab === p.id"
                            @click="selectedScheduleTab = p.id"
                            class="min-h-[44px] rounded-xl px-4 text-sm font-semibold transition-colors"
                            :class="
                                selectedScheduleTab === p.id
                                    ? 'bg-[#9B1F23] text-white'
                                    : 'border border-[#D8D1C5] bg-[#FBF9F5] text-[#181615] hover:bg-[#F3EFE6]'
                            "
                        >
                            Khusus {{ p.level }}
                        </button>
                    </div>
                </div>

                <div class="divide-y divide-[#E7E2D9]">
                    <div v-for="item in activeScheduleItems" :key="item.id" class="flex flex-col gap-1.5 py-3.5 sm:flex-row sm:items-baseline sm:gap-6">
                        <span class="w-36 shrink-0 font-mono text-sm font-semibold text-[#9B1F23]">{{ item.time_range }}</span>
                        <div>
                            <p class="font-semibold text-[#181615]">{{ item.activity }}</p>
                            <p v-if="item.description" class="text-sm text-[#5C554E]">{{ item.description }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-[#9B1F23] p-6 text-white sm:p-8">
                <div>
                    <h2 class="text-xl font-bold">Ingin melihat syarat dan biaya pendaftaran?</h2>
                    <p class="mt-1 text-sm text-white/90">Jadwal gelombang, persyaratan, rincian biaya, dan brosur resmi tersedia di halaman PSB.</p>
                </div>
                <Link
                    href="/psb"
                    class="inline-flex min-h-[44px] items-center rounded-xl bg-[#FBCF0D] px-5 text-sm font-bold text-[#181615] hover:bg-[#EEB712]"
                >
                    Buka Halaman PSB
                </Link>
            </div>
        </div>
    </PublicLayout>
</template>
