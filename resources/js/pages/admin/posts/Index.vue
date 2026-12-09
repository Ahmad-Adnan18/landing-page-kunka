<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { FileUp, Pencil, Plus, Star, Trash2, X } from 'lucide-vue-next';
import { ref } from 'vue';

interface PostRow {
    id: number;
    title: string;
    slug: string;
    category: string;
    is_featured: boolean;
    status: 'draft' | 'published';
    published_at: string | null;
    author?: { id: number; name: string } | null;
}

const props = defineProps<{
    posts: {
        data: PostRow[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    categories: Record<string, string>;
    featuredCount: number;
    canDeletePublished: boolean;
    filters: {
        status: string;
        category: string;
        search: string;
    };
}>();

const status = ref(props.filters.status);
const category = ref(props.filters.category);
const search = ref(props.filters.search);

const applyFilters = () => {
    router.get(
        route('admin.posts.index'),
        { status: status.value, category: category.value, search: search.value },
        { preserveState: true, replace: true },
    );
};

const deletePost = (post: PostRow) => {
    if (confirm(`Hapus berita "${post.title}"?`)) {
        router.delete(route('admin.posts.destroy', post.id), { preserveScroll: true });
    }
};

const importModalOpen = ref(false);
const importForm = useForm({
    files: [] as File[],
    category: 'umum',
    skip_duplicates: true,
});

const onDocxSelected = (event: Event) => {
    const input = event.target as HTMLInputElement;
    importForm.files = Array.from(input.files ?? []);
};

const submitImportDocx = () => {
    if (importForm.files.length === 0) {
        return;
    }

    importForm.post(route('admin.posts.import-docx'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            importModalOpen.value = false;
            importForm.reset('files');
        },
    });
};
</script>

<template>
    <Head title="Kelola Berita" />

    <AppLayout :breadcrumbs="[{ title: 'Dasbor', href: '/admin' }, { title: 'Berita', href: '/admin/berita' }]">
        <div class="mx-auto w-full max-w-6xl space-y-5 p-4 md:p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight">Berita & Pengumuman</h1>
                    <p class="text-sm text-muted-foreground">Berita unggulan aktif: {{ featuredCount }} / 3.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Button type="button" variant="outline" @click="importModalOpen = true" class="gap-1.5">
                        <FileUp class="h-4 w-4" /> Impor .docx
                    </Button>
                    <Link
                        :href="route('admin.posts.create')"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground shadow-sm hover:bg-primary/90"
                    >
                        <Plus class="h-4 w-4" /> Tulis Berita
                    </Link>
                </div>
            </div>

            <!-- Modal Impor Massal .docx -->
            <div v-if="importModalOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                <div class="w-full max-w-lg space-y-4 rounded-2xl border border-border bg-card p-5 shadow-xl">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h2 class="text-base font-bold text-foreground">Impor Massal Artikel (.docx)</h2>
                            <p class="text-xs text-muted-foreground">
                                Pilih 1 sampai 20 file Word (.docx). Teks dan foto di dalam file otomatis diekstrak menjadi draf berita.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="importModalOpen = false"
                            class="rounded-lg p-1 text-muted-foreground hover:bg-accent hover:text-foreground"
                            aria-label="Tutup"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <form @submit.prevent="submitImportDocx" class="space-y-4">
                        <div class="space-y-1.5">
                            <Label for="docx_files">Pilih File .docx (Maks. 20 file, 10 MB/file)</Label>
                            <input
                                id="docx_files"
                                type="file"
                                accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                                multiple
                                required
                                @change="onDocxSelected"
                                class="block w-full rounded-lg border border-input bg-background px-3 py-2 text-xs file:mr-3 file:rounded-md file:border-0 file:bg-primary file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-primary-foreground"
                            />
                            <p v-if="importForm.files.length > 0" class="text-xs text-muted-foreground">
                                {{ importForm.files.length }} file dipilih siap diimpor ke Draf.
                            </p>
                            <InputError :message="importForm.errors.files" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="docx_category">Kategori Bawaan</Label>
                            <select
                                id="docx_category"
                                v-model="importForm.category"
                                class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                            >
                                <option v-for="(label, key) in categories" :key="key" :value="key">{{ label }}</option>
                            </select>
                            <InputError :message="importForm.errors.category" />
                        </div>

                        <label class="flex items-center gap-2 text-xs text-foreground">
                            <input v-model="importForm.skip_duplicates" type="checkbox" class="rounded border-input" />
                            <span>Lewati otomatis jika judul/slug artikel sudah ada (anti-duplikat)</span>
                        </label>

                        <div class="flex justify-end gap-2 pt-2">
                            <Button type="button" variant="outline" @click="importModalOpen = false">Batal</Button>
                            <Button type="submit" :disabled="importForm.processing || importForm.files.length === 0">
                                {{ importForm.processing ? 'Mengimpor...' : 'Impor ke Draf' }}
                            </Button>
                        </div>
                    </form>
                </div>
            </div>

            <form @submit.prevent="applyFilters" class="flex flex-wrap items-center gap-2">
                <select v-model="status" @change="applyFilters" class="rounded-md border border-input bg-background px-3 py-2 text-sm">
                    <option value="">Semua Status</option>
                    <option value="published">Terbit</option>
                    <option value="draft">Draf</option>
                </select>
                <select v-model="category" @change="applyFilters" class="rounded-md border border-input bg-background px-3 py-2 text-sm">
                    <option value="">Semua Kategori</option>
                    <option v-for="(label, key) in categories" :key="key" :value="key">{{ label }}</option>
                </select>
                <Input v-model="search" placeholder="Cari judul berita..." class="w-full sm:w-56" />
                <Button type="submit" variant="outline" size="sm">Cari</Button>
            </form>

            <!-- Mobile Card List -->
            <div class="space-y-3 md:hidden">
                <div v-for="post in posts.data" :key="`mobile-${post.id}`" class="rounded-2xl border border-border bg-card p-4 shadow-xs">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="flex items-start gap-1.5">
                                <Star v-if="post.is_featured" class="mt-0.5 h-3.5 w-3.5 shrink-0 fill-amber-400 text-amber-500" />
                                <p class="text-sm font-semibold leading-snug text-foreground">{{ post.title }}</p>
                            </div>
                            <p class="truncate text-xs text-muted-foreground">/berita/{{ post.slug }}</p>
                        </div>
                        <span
                            class="inline-flex shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-medium"
                            :class="
                                post.status === 'published'
                                    ? 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200'
                                    : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200'
                            "
                        >
                            {{ post.status === 'published' ? 'Terbit' : 'Draf' }}
                        </span>
                    </div>

                    <div class="mt-3 flex items-center justify-between gap-2 border-t border-border/60 pt-2.5 text-xs text-muted-foreground">
                        <span class="truncate">{{ categories[post.category] || post.category }} | {{ post.author?.name || '-' }}</span>
                        <div class="inline-flex shrink-0 items-center gap-1">
                            <Link :href="route('admin.posts.edit', post.id)" class="inline-flex min-h-[36px] items-center gap-1 rounded-lg border px-2.5 text-xs font-medium text-foreground hover:bg-accent">
                                <Pencil class="h-3.5 w-3.5" /> Edit
                            </Link>
                            <Button
                                v-if="canDeletePublished || post.status === 'draft'"
                                variant="ghost"
                                size="sm"
                                class="text-destructive"
                                @click="deletePost(post)"
                                title="Hapus"
                            >
                                <Trash2 class="h-4 w-4" />
                            </Button>
                        </div>
                    </div>
                </div>

                <div v-if="posts.data.length === 0" class="rounded-2xl border border-dashed bg-card px-4 py-8 text-center text-sm text-muted-foreground">
                    Belum ada berita.
                </div>
            </div>

            <!-- Desktop Table -->
            <div class="hidden overflow-x-auto rounded-xl border bg-card shadow-sm md:block">
                <table class="w-full text-left text-sm">
                    <thead class="border-b bg-muted/40 text-xs uppercase text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3">Judul</th>
                            <th class="px-4 py-3">Kategori</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Penulis</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="post in posts.data" :key="post.id">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-1.5">
                                    <Star v-if="post.is_featured" class="h-3.5 w-3.5 shrink-0 fill-amber-400 text-amber-500" />
                                    <span class="font-medium">{{ post.title }}</span>
                                </div>
                                <p class="text-xs text-muted-foreground">/berita/{{ post.slug }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs">{{ categories[post.category] || post.category }}</td>
                            <td class="px-4 py-3">
                                <span
                                    class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium"
                                    :class="
                                        post.status === 'published'
                                            ? 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200'
                                            : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200'
                                    "
                                >
                                    {{ post.status === 'published' ? 'Terbit' : 'Draf' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-xs">{{ post.author?.name || '-' }}</td>
                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex items-center gap-1">
                                    <Link :href="route('admin.posts.edit', post.id)" class="rounded p-1.5 hover:bg-accent" title="Edit">
                                        <Pencil class="h-4 w-4" />
                                    </Link>
                                    <Button
                                        v-if="canDeletePublished || post.status === 'draft'"
                                        variant="ghost"
                                        size="sm"
                                        class="text-destructive"
                                        @click="deletePost(post)"
                                        title="Hapus"
                                    >
                                        <Trash2 class="h-4 w-4" />
                                    </Button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="posts.data.length === 0">
                            <td colspan="5" class="px-4 py-8 text-center text-muted-foreground">Belum ada berita.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-wrap gap-1">
                <template v-for="(link, idx) in posts.links" :key="idx">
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
