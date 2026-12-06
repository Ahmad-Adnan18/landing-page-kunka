<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

interface ProgramItem {
    id: number;
    name: string;
    level: string;
    description: string | null;
    daily_activities: string | null;
    sort_order: number;
    is_active: boolean;
}

interface ScheduleItem {
    id: number;
    program_id: number | null;
    time_range: string;
    activity: string;
    description: string | null;
    sort_order: number;
    program?: { id: number; name: string; level: string } | null;
}

defineProps<{
    programs: ProgramItem[];
    schedules: ScheduleItem[];
}>();

const editingProgramId = ref<number | null>(null);
const programForm = useForm({
    name: '',
    level: '',
    description: '',
    daily_activities: '',
    sort_order: 1,
    is_active: true,
});

const resetProgram = () => {
    editingProgramId.value = null;
    programForm.reset();
    programForm.sort_order = 1;
    programForm.is_active = true;
    programForm.clearErrors();
};

const editProgram = (p: ProgramItem) => {
    editingProgramId.value = p.id;
    programForm.name = p.name;
    programForm.level = p.level;
    programForm.description = p.description ?? '';
    programForm.daily_activities = p.daily_activities ?? '';
    programForm.sort_order = p.sort_order;
    programForm.is_active = p.is_active;
    programForm.clearErrors();
};

const submitProgram = () => {
    if (editingProgramId.value) {
        programForm.put(route('admin.programs.update', editingProgramId.value), {
            preserveScroll: true,
            onSuccess: () => resetProgram(),
        });
    } else {
        programForm.post(route('admin.programs.store'), {
            preserveScroll: true,
            onSuccess: () => resetProgram(),
        });
    }
};

const deleteProgram = (p: ProgramItem) => {
    if (confirm(`Hapus program "${p.name}"?`)) {
        router.delete(route('admin.programs.destroy', p.id), { preserveScroll: true });
    }
};

const editingScheduleId = ref<number | null>(null);
const scheduleForm = useForm({
    program_id: null as number | null,
    time_range: '',
    activity: '',
    description: '',
    sort_order: 1,
});

const resetSchedule = () => {
    editingScheduleId.value = null;
    scheduleForm.reset();
    scheduleForm.program_id = null;
    scheduleForm.sort_order = 1;
    scheduleForm.clearErrors();
};

const editSchedule = (s: ScheduleItem) => {
    editingScheduleId.value = s.id;
    scheduleForm.program_id = s.program_id;
    scheduleForm.time_range = s.time_range;
    scheduleForm.activity = s.activity;
    scheduleForm.description = s.description ?? '';
    scheduleForm.sort_order = s.sort_order;
    scheduleForm.clearErrors();
};

const submitSchedule = () => {
    if (editingScheduleId.value) {
        scheduleForm.put(route('admin.programs.schedules.update', editingScheduleId.value), {
            preserveScroll: true,
            onSuccess: () => resetSchedule(),
        });
    } else {
        scheduleForm.post(route('admin.programs.schedules.store'), {
            preserveScroll: true,
            onSuccess: () => resetSchedule(),
        });
    }
};

const deleteSchedule = (s: ScheduleItem) => {
    if (confirm(`Hapus jadwal "${s.activity}"?`)) {
        router.delete(route('admin.programs.schedules.destroy', s.id), { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Kelola Program & Jadwal" />

    <AppLayout :breadcrumbs="[{ title: 'Dasbor', href: '/admin' }, { title: 'Program', href: '/admin/program' }]">
        <div class="mx-auto w-full max-w-6xl space-y-8 p-4 md:p-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Program Pendidikan & Kegiatan Harian</h1>
                <p class="text-sm text-muted-foreground">Kelola jenjang pendidikan serta jadwal harian umum maupun khusus per jenjang.</p>
            </div>

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="space-y-3 lg:col-span-2">
                    <h2 class="text-lg font-semibold">Daftar Program & Jenjang</h2>
                    <div v-for="p in programs" :key="p.id" class="flex items-start justify-between gap-4 rounded-xl border bg-card p-4 shadow-sm">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="rounded bg-accent px-2 py-0.5 text-xs font-medium text-accent-foreground">{{ p.level }}</span>
                                <span class="text-xs text-muted-foreground">Urutan #{{ p.sort_order }}</span>
                                <span v-if="!p.is_active" class="rounded bg-red-100 px-2 py-0.5 text-xs text-red-700 dark:bg-red-950 dark:text-red-200">Nonaktif</span>
                            </div>
                            <h3 class="mt-1 font-semibold">{{ p.name }}</h3>
                            <p class="mt-1 text-sm text-muted-foreground">{{ p.description }}</p>
                        </div>
                        <div class="flex shrink-0 gap-1">
                            <Button variant="ghost" size="sm" @click="editProgram(p)"><Pencil class="h-4 w-4" /></Button>
                            <Button variant="ghost" size="sm" class="text-destructive" @click="deleteProgram(p)"><Trash2 class="h-4 w-4" /></Button>
                        </div>
                    </div>
                </div>

                <form @submit.prevent="submitProgram" class="space-y-3 rounded-xl border bg-card p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <h3 class="font-semibold">{{ editingProgramId ? 'Edit Program' : 'Tambah Program' }}</h3>
                        <Button v-if="editingProgramId" type="button" variant="ghost" size="sm" @click="resetProgram">
                            <Plus class="mr-1 h-3.5 w-3.5" /> Baru
                        </Button>
                    </div>
                    <div class="space-y-1">
                        <Label>Nama Program</Label>
                        <Input v-model="programForm.name" required />
                        <InputError :message="programForm.errors.name" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label>Jenjang</Label>
                            <Input v-model="programForm.level" placeholder="SMP / SMA" required />
                            <InputError :message="programForm.errors.level" />
                        </div>
                        <div class="space-y-1">
                            <Label>Urutan</Label>
                            <Input v-model.number="programForm.sort_order" type="number" min="0" required />
                            <InputError :message="programForm.errors.sort_order" />
                        </div>
                    </div>
                    <div class="space-y-1">
                        <Label>Deskripsi & Kurikulum</Label>
                        <textarea v-model="programForm.description" rows="3" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm" />
                        <InputError :message="programForm.errors.description" />
                    </div>
                    <div class="space-y-1">
                        <Label>Ringkasan Kegiatan Harian</Label>
                        <textarea v-model="programForm.daily_activities" rows="2" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm" />
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="programForm.is_active" type="checkbox" /> Tampilkan di publik
                    </label>
                    <Button type="submit" class="w-full" :disabled="programForm.processing">
                        {{ programForm.processing ? 'Menyimpan...' : editingProgramId ? 'Perbarui Program' : 'Tambah Program' }}
                    </Button>
                </form>
            </div>

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="space-y-3 lg:col-span-2">
                    <h2 class="text-lg font-semibold">Jadwal Kegiatan Harian (Umum & Per Jenjang)</h2>
                    <div class="overflow-x-auto rounded-xl border bg-card shadow-sm">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b bg-muted/40 text-xs uppercase text-muted-foreground">
                                <tr>
                                    <th class="px-4 py-3">Kategori</th>
                                    <th class="px-4 py-3">Waktu</th>
                                    <th class="px-4 py-3">Kegiatan</th>
                                    <th class="px-4 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr v-for="s in schedules" :key="s.id">
                                    <td class="px-4 py-3 text-xs font-medium">{{ s.program ? s.program.level : 'Umum Pondok' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 font-mono text-xs">{{ s.time_range }}</td>
                                    <td class="px-4 py-3">
                                        <p class="font-medium">{{ s.activity }}</p>
                                        <p v-if="s.description" class="text-xs text-muted-foreground">{{ s.description }}</p>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <Button variant="ghost" size="sm" @click="editSchedule(s)"><Pencil class="h-4 w-4" /></Button>
                                        <Button variant="ghost" size="sm" class="text-destructive" @click="deleteSchedule(s)"><Trash2 class="h-4 w-4" /></Button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <form @submit.prevent="submitSchedule" class="space-y-3 rounded-xl border bg-card p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <h3 class="font-semibold">{{ editingScheduleId ? 'Edit Jadwal' : 'Tambah Jadwal' }}</h3>
                        <Button v-if="editingScheduleId" type="button" variant="ghost" size="sm" @click="resetSchedule">
                            <Plus class="mr-1 h-3.5 w-3.5" /> Baru
                        </Button>
                    </div>
                    <div class="space-y-1">
                        <Label>Berlaku Untuk</Label>
                        <select v-model="scheduleForm.program_id" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm">
                            <option :value="null">Umum Pondok (Semua Santri)</option>
                            <option v-for="p in programs" :key="p.id" :value="p.id">Khusus {{ p.level }} - {{ p.name }}</option>
                        </select>
                        <InputError :message="scheduleForm.errors.program_id" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label>Waktu</Label>
                            <Input v-model="scheduleForm.time_range" placeholder="03.30 - 05.30" required />
                            <InputError :message="scheduleForm.errors.time_range" />
                        </div>
                        <div class="space-y-1">
                            <Label>Urutan</Label>
                            <Input v-model.number="scheduleForm.sort_order" type="number" min="0" required />
                        </div>
                    </div>
                    <div class="space-y-1">
                        <Label>Nama Kegiatan</Label>
                        <Input v-model="scheduleForm.activity" required />
                        <InputError :message="scheduleForm.errors.activity" />
                    </div>
                    <div class="space-y-1">
                        <Label>Keterangan (opsional)</Label>
                        <Input v-model="scheduleForm.description" />
                    </div>
                    <Button type="submit" class="w-full" :disabled="scheduleForm.processing">
                        {{ scheduleForm.processing ? 'Menyimpan...' : editingScheduleId ? 'Perbarui Jadwal' : 'Tambah Jadwal' }}
                    </Button>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
