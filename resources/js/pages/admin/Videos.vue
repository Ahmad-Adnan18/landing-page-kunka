<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ExternalLink, Eye, EyeOff, Pencil, Play, Plus, Trash2, X } from 'lucide-vue-next';
import { ref } from 'vue';

interface VideoItem {
    id: number;
    title: string;
    youtube_url: string;
    youtube_id: string | null;
    thumbnail_url: string | null;
    sort_order: number;
    is_visible: boolean;
}

defineProps<{
    videos: VideoItem[];
    isSuperadmin: boolean;
}>();

const editingId = ref<number | null>(null);
const previewingId = ref<number | null>(null);
const form = useForm({
    title: '',
    youtube_url: '',
    sort_order: 1,
    is_visible: true,
});

const reset = () => {
    editingId.value = null;
    form.reset();
    form.sort_order = 1;
    form.is_visible = true;
    form.clearErrors();
};

const editVideo = (v: VideoItem) => {
    editingId.value = v.id;
    form.title = v.title;
    form.youtube_url = v.youtube_url;
    form.sort_order = v.sort_order;
    form.is_visible = v.is_visible;
    form.clearErrors();
};

const submit = () => {
    if (editingId.value) {
        form.put(route('admin.videos.update', editingId.value), {
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    } else {
        form.post(route('admin.videos.store'), {
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    }
};

const deleteVideo = (v: VideoItem) => {
    if (confirm(`Hapus video "${v.title}"?`)) {
        router.delete(route('admin.videos.destroy', v.id), { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Kelola Video Kegiatan" />

    <AppLayout :breadcrumbs="[{ title: 'Dasbor', href: '/admin' }, { title: 'Video', href: '/admin/video' }]">
        <div class="mx-auto grid w-full max-w-6xl gap-6 p-4 md:grid-cols-3 md:p-6">
            <div class="min-w-0 space-y-4 md:col-span-2">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight">Video Kegiatan (YouTube)</h1>
                    <p class="text-sm text-muted-foreground">
                        Hanya menerima tautan youtube.com atau youtu.be. Pastikan video YouTube mengizinkan embed (tidak diblokir pemilik lagu/video).
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div v-for="v in videos" :key="v.id" class="overflow-hidden rounded-xl border bg-card shadow-sm">
                        <div class="relative aspect-video bg-muted">
                            <iframe
                                v-if="previewingId === v.id && v.youtube_id"
                                :src="`https://www.youtube.com/embed/${v.youtube_id}?autoplay=1&rel=0&playsinline=1`"
                                :title="v.title"
                                class="h-full w-full"
                                referrerpolicy="strict-origin-when-cross-origin"
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                allowfullscreen
                            />
                            <template v-else>
                                <img v-if="v.thumbnail_url" :src="v.thumbnail_url" :alt="v.title" class="h-full w-full object-cover" />
                                <button
                                    v-if="v.youtube_id"
                                    type="button"
                                    @click="previewingId = v.id"
                                    class="absolute inset-0 flex items-center justify-center bg-black/20 text-white transition hover:bg-black/35"
                                    :aria-label="`Pratinjau video ${v.title}`"
                                >
                                    <span class="flex h-11 w-11 items-center justify-center rounded-full bg-black/75 ring-2 ring-white/80">
                                        <Play class="ml-0.5 h-5 w-5 fill-current" />
                                    </span>
                                </button>
                            </template>
                            <button
                                v-if="previewingId === v.id"
                                type="button"
                                @click="previewingId = null"
                                class="absolute left-2 top-2 inline-flex items-center gap-1 rounded-full bg-black/75 px-2 py-0.5 text-[11px] font-medium text-white hover:bg-black"
                            >
                                <X class="h-3 w-3" /> Tutup
                            </button>
                            <span
                                class="absolute right-2 top-2 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium"
                                :class="
                                    v.is_visible
                                        ? 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200'
                                        : 'bg-zinc-200 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200'
                                "
                            >
                                <Eye v-if="v.is_visible" class="h-3 w-3" />
                                <EyeOff v-else class="h-3 w-3" />
                                {{ v.is_visible ? 'Tampil' : 'Disembunyikan' }}
                            </span>
                        </div>
                        <div class="flex items-start justify-between gap-2 p-3">
                            <div class="min-w-0">
                                <p class="text-xs text-muted-foreground">Urutan #{{ v.sort_order }}</p>
                                <h3 class="truncate font-medium leading-snug">{{ v.title }}</h3>
                                <a
                                    :href="v.youtube_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="mt-1 inline-flex items-center gap-1 text-[11px] font-medium text-primary hover:underline"
                                >
                                    <span>Buka di YouTube</span>
                                    <ExternalLink class="h-3 w-3" />
                                </a>
                            </div>
                            <div class="flex shrink-0 gap-1">
                                <Button variant="ghost" size="sm" @click="editVideo(v)"><Pencil class="h-4 w-4" /></Button>
                                <Button
                                    v-if="isSuperadmin || !v.is_visible"
                                    variant="ghost"
                                    size="sm"
                                    class="text-destructive"
                                    @click="deleteVideo(v)"
                                >
                                    <Trash2 class="h-4 w-4" />
                                </Button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="rounded-xl border bg-card p-5 shadow-sm">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-base font-semibold">{{ editingId ? 'Edit Video' : 'Tambah Video' }}</h2>
                    <Button v-if="editingId" type="button" variant="ghost" size="sm" @click="reset">
                        <Plus class="mr-1 h-3.5 w-3.5" /> Baru
                    </Button>
                </div>

                <form @submit.prevent="submit" class="space-y-3">
                    <div class="space-y-1">
                        <Label>Judul Video</Label>
                        <Input v-model="form.title" required />
                        <InputError :message="form.errors.title" />
                    </div>
                    <div class="space-y-1">
                        <Label>Tautan YouTube</Label>
                        <Input v-model="form.youtube_url" placeholder="https://www.youtube.com/watch?v=..." required />
                        <InputError :message="form.errors.youtube_url" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <Label>Urutan</Label>
                            <Input v-model.number="form.sort_order" type="number" min="0" required />
                        </div>
                        <label class="flex items-center gap-2 pt-6 text-sm">
                            <input v-model="form.is_visible" type="checkbox" /> Tampilkan
                        </label>
                    </div>
                    <Button type="submit" class="w-full" :disabled="form.processing">
                        {{ form.processing ? 'Menyimpan...' : editingId ? 'Perbarui Video' : 'Tambah Video' }}
                    </Button>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
