<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Lock, Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

interface DonationItem {
    id: number;
    title: string;
    description: string | null;
    image: string | null;
    target_type: 'web' | 'whatsapp';
    target_url: string | null;
    wa_number: string | null;
    wa_message: string | null;
    is_active: boolean;
    sort_order: number;
}

const props = defineProps<{
    donations: DonationItem[];
    canManageTargets: boolean;
}>();

const editingId = ref<number | null>(props.donations[0]?.id ?? null);

const form = useForm({
    title: props.donations[0]?.title ?? '',
    description: props.donations[0]?.description ?? '',
    image: null as File | null,
    remove_image: false,
    target_type: props.donations[0]?.target_type ?? ('whatsapp' as 'web' | 'whatsapp'),
    target_url: props.donations[0]?.target_url ?? '',
    wa_number: props.donations[0]?.wa_number ?? '',
    wa_message: props.donations[0]?.wa_message ?? '',
    is_active: props.donations[0]?.is_active ?? true,
    sort_order: props.donations[0]?.sort_order ?? 1,
});

const selectedDonation = () => props.donations.find((d) => d.id === editingId.value) ?? null;

const editItem = (d: DonationItem) => {
    editingId.value = d.id;
    form.title = d.title;
    form.description = d.description ?? '';
    form.image = null;
    form.remove_image = false;
    form.target_type = d.target_type;
    form.target_url = d.target_url ?? '';
    form.wa_number = d.wa_number ?? '';
    form.wa_message = d.wa_message ?? '';
    form.is_active = d.is_active;
    form.sort_order = d.sort_order;
    form.clearErrors();
};

const startCreate = () => {
    editingId.value = null;
    form.reset();
    form.target_type = 'whatsapp';
    form.is_active = true;
    form.sort_order = props.donations.length + 1;
    form.clearErrors();
};

const submit = () => {
    if (editingId.value) {
        form.post(route('admin.donations.update', editingId.value), {
            forceFormData: true,
            preserveScroll: true,
        });
    } else if (props.canManageTargets) {
        form.post(route('admin.donations.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => startCreate(),
        });
    }
};

const deleteItem = (d: DonationItem) => {
    if (confirm(`Hapus program donasi "${d.title}"?`)) {
        router.delete(route('admin.donations.destroy', d.id), { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Kelola Donasi & Wakaf" />

    <AppLayout :breadcrumbs="[{ title: 'Dasbor', href: '/admin' }, { title: 'Donasi', href: '/admin/donasi' }]">
        <div class="mx-auto grid w-full max-w-6xl gap-6 p-4 md:grid-cols-3 md:p-6">
            <div class="min-w-0 space-y-4 md:col-span-2">
                <div class="flex items-center justify-between">
                    <div>
                        <h1 class="text-2xl font-bold tracking-tight">Program Donasi & Wakaf</h1>
                        <p class="text-sm text-muted-foreground">
                            {{ canManageTargets ? 'Superadmin mengelola teks serta tautan web/WA donasi.' : 'Editor dapat mengelola teks & foto program; tautan dan nomor WA hanya dapat dilihat.' }}
                        </p>
                    </div>
                    <Button v-if="canManageTargets" variant="outline" size="sm" @click="startCreate">
                        <Plus class="mr-1 h-4 w-4" /> Program Baru
                    </Button>
                </div>

                <div v-for="d in donations" :key="d.id" class="flex items-start justify-between gap-4 rounded-xl border bg-card p-4 shadow-sm">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded bg-accent px-2 py-0.5 text-xs font-medium text-accent-foreground">
                                Tujuan: {{ d.target_type === 'web' ? 'Web Donasi' : 'WhatsApp' }}
                            </span>
                            <span class="text-xs text-muted-foreground">Urutan #{{ d.sort_order }}</span>
                            <span v-if="!d.is_active" class="rounded bg-red-100 px-2 py-0.5 text-xs text-red-700 dark:bg-red-950 dark:text-red-200">Nonaktif</span>
                        </div>
                        <h3 class="font-semibold">{{ d.title }}</h3>
                        <p class="text-sm text-muted-foreground">{{ d.description }}</p>
                        <p class="text-xs text-muted-foreground">
                            {{ d.target_type === 'web' ? d.target_url : `wa.me/${d.wa_number}` }}
                        </p>
                    </div>
                    <div class="flex shrink-0 gap-1">
                        <Button variant="ghost" size="sm" @click="editItem(d)"><Pencil class="h-4 w-4" /></Button>
                        <Button v-if="canManageTargets" variant="ghost" size="sm" class="text-destructive" @click="deleteItem(d)">
                            <Trash2 class="h-4 w-4" />
                        </Button>
                    </div>
                </div>
            </div>

            <div class="rounded-xl border bg-card p-5 shadow-sm">
                <h2 class="mb-4 text-base font-semibold">{{ editingId ? 'Edit Program Donasi' : 'Tambah Program Donasi' }}</h2>

                <form v-if="editingId || canManageTargets" @submit.prevent="submit" class="space-y-3">
                    <div class="space-y-1">
                        <Label>Judul Program Donasi</Label>
                        <Input v-model="form.title" required />
                        <InputError :message="form.errors.title" />
                    </div>

                    <div class="space-y-1">
                        <Label>Deskripsi</Label>
                        <textarea v-model="form.description" rows="3" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm" />
                        <InputError :message="form.errors.description" />
                    </div>

                    <div class="space-y-1.5">
                        <Label>Gambar (JPG/PNG/WebP maks 2 MB)</Label>
                        <img
                            v-if="selectedDonation()?.image && !form.remove_image"
                            :src="selectedDonation()?.image!"
                            alt="Gambar donasi"
                            class="h-24 w-auto rounded border object-cover"
                        />
                        <input
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="block text-xs"
                            @change="form.image = ($event.target as HTMLInputElement).files?.[0] ?? null"
                        />
                        <label v-if="selectedDonation()?.image" class="flex items-center gap-2 text-xs text-muted-foreground">
                            <input v-model="form.remove_image" type="checkbox" /> Hapus gambar
                        </label>
                        <InputError :message="form.errors.image" />
                    </div>

                    <div class="rounded-lg border bg-muted/30 p-3 space-y-2.5">
                        <div class="flex items-center justify-between text-xs font-semibold">
                            <span>Tujuan Donasi</span>
                            <span v-if="!canManageTargets" class="inline-flex items-center gap-1 text-muted-foreground">
                                <Lock class="h-3 w-3" /> Khusus Superadmin
                            </span>
                        </div>

                        <div class="space-y-1">
                            <Label class="text-xs">Jenis Tujuan</Label>
                            <select
                                v-model="form.target_type"
                                :disabled="!canManageTargets"
                                class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm disabled:opacity-60"
                            >
                                <option value="whatsapp">WhatsApp</option>
                                <option value="web">Web Donasi (tab baru)</option>
                            </select>
                            <InputError :message="form.errors.target_type" />
                        </div>

                        <div v-if="form.target_type === 'web'" class="space-y-1">
                            <Label class="text-xs">Tautan Web Donasi (https://...)</Label>
                            <Input v-model="form.target_url" :disabled="!canManageTargets" placeholder="https://donasi.kunkarima.id" />
                            <InputError :message="form.errors.target_url" />
                        </div>

                        <template v-else>
                            <div class="space-y-1">
                                <Label class="text-xs">Nomor WhatsApp (62...)</Label>
                                <Input v-model="form.wa_number" :disabled="!canManageTargets" placeholder="6281234567890" />
                                <InputError :message="form.errors.wa_number" />
                            </div>
                            <div class="space-y-1">
                                <Label class="text-xs">Pesan Otomatis</Label>
                                <textarea
                                    v-model="form.wa_message"
                                    :disabled="!canManageTargets"
                                    rows="2"
                                    class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm disabled:opacity-60"
                                />
                            </div>
                        </template>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label>Urutan</Label>
                            <Input v-model.number="form.sort_order" type="number" min="0" required />
                        </div>
                        <label class="flex items-center gap-2 pt-6 text-sm">
                            <input v-model="form.is_active" type="checkbox" /> Aktif
                        </label>
                    </div>

                    <Button type="submit" class="w-full" :disabled="form.processing">
                        {{ form.processing ? 'Menyimpan...' : editingId ? 'Simpan Perubahan' : 'Tambah Program' }}
                    </Button>
                </form>
                <p v-else class="text-sm text-muted-foreground">Pilih program donasi di sebelah kiri untuk mengubah teks dan fotonya.</p>
            </div>
        </div>
    </AppLayout>
</template>
