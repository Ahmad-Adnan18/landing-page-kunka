<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

interface LogItem {
    id: number;
    log_name: string | null;
    event: string | null;
    description: string;
    subject_type: string | null;
    subject_id: number | null;
    causer: { name: string; email: string } | null;
    properties: Record<string, unknown>;
    created_at: string | null;
}

const props = defineProps<{
    logs: {
        data: LogItem[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    logNames: string[];
    filters: {
        log_name: string;
        search: string;
    };
}>();

const logName = ref(props.filters.log_name);
const search = ref(props.filters.search);

const applyFilters = () => {
    router.get(
        route('admin.logs.index'),
        { log_name: logName.value, search: search.value },
        { preserveState: true, replace: true },
    );
};
</script>

<template>
    <Head title="Log Aktivitas" />

    <AppLayout :breadcrumbs="[{ title: 'Dasbor', href: '/admin' }, { title: 'Log Aktivitas', href: '/admin/log' }]">
        <div class="mx-auto w-full max-w-6xl space-y-5 p-4 md:p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight">Log Aktivitas</h1>
                    <p class="text-sm text-muted-foreground">Catatan perubahan pengaturan, tautan donasi, akun, dan penghapusan konten.</p>
                </div>

                <form @submit.prevent="applyFilters" class="flex flex-wrap items-center gap-2">
                    <select v-model="logName" @change="applyFilters" class="rounded-md border border-input bg-background px-3 py-2 text-sm">
                        <option value="">Semua Modul</option>
                        <option v-for="name in logNames" :key="name" :value="name">{{ name }}</option>
                    </select>
                    <Input v-model="search" placeholder="Cari aktivitas..." class="w-48" />
                    <Button type="submit" size="sm">Filter</Button>
                </form>
            </div>

            <div class="overflow-x-auto rounded-xl border bg-card shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="border-b bg-muted/40 text-xs uppercase text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3">Waktu</th>
                            <th class="px-4 py-3">Modul / Aksi</th>
                            <th class="px-4 py-3">Subjek</th>
                            <th class="px-4 py-3">Pelaku</th>
                            <th class="px-4 py-3">Detail</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="log in logs.data" :key="log.id">
                            <td class="whitespace-nowrap px-4 py-3 text-xs text-muted-foreground">{{ log.created_at }}</td>
                            <td class="px-4 py-3">
                                <span class="rounded bg-accent px-2 py-0.5 text-xs font-medium text-accent-foreground">{{ log.log_name || '-' }}</span>
                                <span class="ml-1.5 text-xs capitalize">{{ log.event || log.description }}</span>
                            </td>
                            <td class="px-4 py-3 text-xs">{{ log.subject_type }} #{{ log.subject_id }}</td>
                            <td class="px-4 py-3 text-xs">{{ log.causer ? log.causer.name : 'Sistem' }}</td>
                            <td class="max-w-xs truncate px-4 py-3 text-xs text-muted-foreground">
                                {{ JSON.stringify(log.properties) }}
                            </td>
                        </tr>
                        <tr v-if="logs.data.length === 0">
                            <td colspan="5" class="px-4 py-8 text-center text-muted-foreground">Belum ada catatan aktivitas.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap gap-1">
                <template v-for="(link, idx) in logs.links" :key="idx">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        class="rounded border px-3 py-1 text-xs"
                        :class="link.active ? 'bg-primary text-primary-foreground' : 'bg-card hover:bg-accent'"
                    >
                        <span v-html="link.label" />
                    </Link>
                </template>
            </div>
        </div>
    </AppLayout>
</template>
