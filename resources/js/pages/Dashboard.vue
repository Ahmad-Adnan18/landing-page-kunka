<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { computed } from 'vue';

interface AnalyticsEventRow {
    key: string;
    label: string;
    count: number;
    previous_count: number;
    unique_sessions: number;
}

interface DailyPoint {
    date: string;
    total: number;
}

const props = defineProps<{
    stats: {
        programs_count: number;
        published_posts_count: number;
        draft_posts_count: number;
        donation_programs_count: number;
        videos_count: number;
        psb_is_open: boolean;
    };
    analytics: {
        month_label: string;
        total_events: number;
        previous_total_events: number;
        events: AnalyticsEventRow[];
        daily_series: DailyPoint[];
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dasbor Admin',
        href: '/admin',
    },
];

const maxEventCount = computed(() => Math.max(1, ...props.analytics.events.map((e) => e.count)));

const page = usePage();
const authUser = computed(() => page.props.auth?.user as { roles?: string[]; permissions?: string[] } | null);
const can = (permission: string) =>
    (authUser.value?.roles ?? []).includes('superadmin') || (authUser.value?.permissions ?? []).includes(permission);
</script>

<template>
    <Head title="Dasbor Admin" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6 p-4 md:p-6">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-border pb-5">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight">Panel Pengurus Kun Karima</h1>
                    <p class="mt-1 text-sm text-muted-foreground">Kelola informasi publik pondok dan pantau interaksi pengunjung.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        class="inline-flex min-h-[36px] items-center rounded-md px-3 text-xs font-semibold"
                        :class="stats.psb_is_open ? 'bg-[#FBCF0D] text-[#181615]' : 'bg-muted text-foreground'"
                    >
                        PSB: {{ stats.psb_is_open ? 'Dibuka' : 'Ditutup' }}
                    </span>
                    <Link
                        v-if="can('manage_posts')"
                        :href="route('admin.posts.create')"
                        class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-primary/90"
                    >
                        <Plus class="h-4 w-4" aria-hidden="true" />
                        <span>Tulis Berita Baru</span>
                    </Link>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Link
                    v-if="can('manage_psb')"
                    :href="route('admin.psb.index')"
                    class="inline-flex min-h-[44px] items-center rounded-xl border bg-card px-4 text-sm font-medium hover:bg-accent"
                >
                    Atur Status & Info PSB
                </Link>
                <Link
                    v-if="can('manage_pages')"
                    :href="route('admin.pages.index')"
                    class="inline-flex min-h-[44px] items-center rounded-xl border bg-card px-4 text-sm font-medium hover:bg-accent"
                >
                    Edit Hero & Profil
                </Link>
                <Link
                    v-if="can('manage_programs')"
                    :href="route('admin.programs.index')"
                    class="inline-flex min-h-[44px] items-center rounded-xl border bg-card px-4 text-sm font-medium hover:bg-accent"
                >
                    Program & Jadwal
                </Link>
                <Link
                    v-if="can('manage_donations')"
                    :href="route('admin.donations.index')"
                    class="inline-flex min-h-[44px] items-center rounded-xl border bg-card px-4 text-sm font-medium hover:bg-accent"
                >
                    Program Donasi
                </Link>
            </div>

            <div class="grid divide-y rounded-xl border bg-card sm:grid-cols-4 sm:divide-x sm:divide-y-0">
                <div class="p-4">
                    <p class="text-xs font-medium text-muted-foreground">Program Aktif</p>
                    <p class="mt-1 text-2xl font-bold">{{ stats.programs_count }}</p>
                </div>
                <div class="p-4">
                    <p class="text-xs font-medium text-muted-foreground">Berita Terbit / Draf</p>
                    <p class="mt-1 text-2xl font-bold">
                        {{ stats.published_posts_count }}
                        <span class="text-sm font-normal text-muted-foreground">/ {{ stats.draft_posts_count }} draf</span>
                    </p>
                </div>
                <div class="p-4">
                    <p class="text-xs font-medium text-muted-foreground">Donasi Aktif</p>
                    <p class="mt-1 text-2xl font-bold">{{ stats.donation_programs_count }}</p>
                </div>
                <div class="p-4">
                    <p class="text-xs font-medium text-muted-foreground">Video Tampil</p>
                    <p class="mt-1 text-2xl font-bold">{{ stats.videos_count }}</p>
                </div>
            </div>

            <div class="overflow-hidden rounded-xl border bg-card">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-4">
                    <div>
                        <h2 class="text-base font-bold">Kanal Mana yang Paling Banyak Diklik ({{ analytics.month_label }})?</h2>
                        <p class="text-xs text-muted-foreground">
                            Total interaksi tercatat bulan ini: <strong class="text-foreground">{{ analytics.total_events }}</strong>
                            (bulan sebelumnya: {{ analytics.previous_total_events }})
                        </p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b bg-muted/40 text-xs text-muted-foreground">
                            <tr>
                                <th class="px-5 py-3 font-semibold">Interaksi</th>
                                <th class="px-5 py-3 font-semibold">Bulan Ini</th>
                                <th class="px-5 py-3 font-semibold">Sesi Unik</th>
                                <th class="px-5 py-3 font-semibold">Bulan Lalu</th>
                                <th class="hidden w-48 px-5 py-3 font-semibold sm:table-cell">Perbandingan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="item in analytics.events" :key="item.key">
                                <td class="px-5 py-3 font-medium">{{ item.label }}</td>
                                <td class="px-5 py-3 font-bold text-primary dark:text-[#F59A9D]">{{ item.count }}</td>
                                <td class="px-5 py-3 text-muted-foreground">{{ item.unique_sessions }}</td>
                                <td class="px-5 py-3 text-muted-foreground">{{ item.previous_count }}</td>
                                <td class="hidden px-5 py-3 sm:table-cell">
                                    <div class="h-2 w-full overflow-hidden rounded-full bg-muted">
                                        <div
                                            class="h-full rounded-full bg-primary"
                                            :style="{ width: `${Math.round((item.count / maxEventCount) * 100)}%` }"
                                        />
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
