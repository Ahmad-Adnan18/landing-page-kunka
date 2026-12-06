<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import RichTextEditor from '@/components/admin/RichTextEditor.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';

interface PostData {
    id: number;
    title: string;
    slug: string;
    excerpt: string | null;
    body: string;
    cover: string | null;
    category: string;
    is_featured: boolean;
    status: 'draft' | 'published';
    published_at: string | null;
}

interface FeaturedCandidate {
    id: number;
    title: string;
    published_at: string | null;
}

const props = defineProps<{
    post: PostData | null;
    categories: Record<string, string>;
    featuredPosts: FeaturedCandidate[];
}>();

const showFeaturedConflictModal = ref(false);

const form = useForm({
    title: props.post?.title ?? '',
    slug: props.post?.slug ?? '',
    excerpt: props.post?.excerpt ?? '',
    body: props.post?.body ?? '<p></p>',
    cover: null as File | null,
    remove_cover: false,
    category: props.post?.category ?? 'umum',
    is_featured: props.post?.is_featured ?? false,
    replace_featured_id: null as number | null,
    status: props.post?.status ?? ('draft' as 'draft' | 'published'),
    published_at: props.post?.published_at ? props.post.published_at.slice(0, 16) : '',
});

const submit = () => {
    const target = props.post ? route('admin.posts.update', props.post.id) : route('admin.posts.store');

    form.post(target, {
        forceFormData: true,
        onError: (errors) => {
            if (errors.is_featured && props.featuredPosts.length >= 3) {
                if (!form.replace_featured_id && props.featuredPosts[0]) {
                    form.replace_featured_id = props.featuredPosts[0].id;
                }
                showFeaturedConflictModal.value = true;
            }
        },
    });
};

const confirmFeaturedReplacement = () => {
    showFeaturedConflictModal.value = false;
    submit();
};

const onModalEscape = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && showFeaturedConflictModal.value) {
        showFeaturedConflictModal.value = false;
    }
};

onMounted(() => window.addEventListener('keydown', onModalEscape));
onBeforeUnmount(() => window.removeEventListener('keydown', onModalEscape));
</script>

<template>
    <Head :title="post ? 'Edit Berita' : 'Tulis Berita'" />

    <AppLayout :breadcrumbs="[{ title: 'Dasbor', href: '/admin' }, { title: 'Berita', href: '/admin/berita' }, { title: post ? 'Edit' : 'Buat', href: '#' }]">
        <div class="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold tracking-tight">{{ post ? 'Edit Berita' : 'Tulis Berita Baru' }}</h1>
                <Link :href="route('admin.posts.index')" class="text-sm text-muted-foreground hover:underline">Kembali ke daftar</Link>
            </div>

            <form @submit.prevent="submit" class="space-y-5 rounded-xl border bg-card p-5 shadow-sm">
                <div class="space-y-1.5">
                    <Label for="post_title">Judul Berita (maks 150 karakter)</Label>
                    <Input id="post_title" v-model="form.title" maxlength="150" required />
                    <InputError :message="form.errors.title" />
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for="post_slug">Slug URL (opsional, otomatis jika kosong)</Label>
                        <Input id="post_slug" v-model="form.slug" placeholder="otomatis-dari-judul" />
                        <InputError :message="form.errors.slug" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="post_category">Kategori</Label>
                        <select id="post_category" v-model="form.category" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm">
                            <option v-for="(label, key) in categories" :key="key" :value="key">{{ label }}</option>
                        </select>
                        <InputError :message="form.errors.category" />
                    </div>
                </div>

                <div class="space-y-1.5">
                    <Label for="post_excerpt">Ringkasan Singkat (opsional, tampil di pratinjau WhatsApp)</Label>
                    <textarea id="post_excerpt" v-model="form.excerpt" rows="2" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm" />
                    <InputError :message="form.errors.excerpt" />
                </div>

                <div class="space-y-2">
                    <Label>Gambar Sampul (JPG/PNG/WebP maks 2 MB)</Label>
                    <img v-if="post?.cover && !form.remove_cover" :src="post.cover" alt="Sampul" class="h-32 w-auto rounded-lg border object-cover" />
                    <div class="flex flex-wrap items-center gap-4">
                        <input
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="text-sm"
                            @change="form.cover = ($event.target as HTMLInputElement).files?.[0] ?? null"
                        />
                        <label v-if="post?.cover" class="flex items-center gap-2 text-xs text-muted-foreground">
                            <input v-model="form.remove_cover" type="checkbox" /> Hapus sampul
                        </label>
                    </div>
                    <InputError :message="form.errors.cover" />
                </div>

                <div class="space-y-1.5">
                    <Label>Isi Berita</Label>
                    <RichTextEditor v-model="form.body" />
                    <InputError :message="form.errors.body" />
                </div>

                <div class="grid gap-4 border-t pt-4 md:grid-cols-3">
                    <div class="space-y-1.5">
                        <Label for="post_status">Status Publikasi</Label>
                        <select id="post_status" v-model="form.status" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm">
                            <option value="draft">Draf (belum tampil publik)</option>
                            <option value="published">Terbit</option>
                        </select>
                        <InputError :message="form.errors.status" />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="post_published_at">Waktu Terbit (opsional)</Label>
                        <Input id="post_published_at" v-model="form.published_at" type="datetime-local" />
                        <InputError :message="form.errors.published_at" />
                    </div>

                    <div class="flex flex-col justify-end pb-2">
                        <label class="flex items-center gap-2 text-sm font-medium">
                            <input
                                v-model="form.is_featured"
                                type="checkbox"
                                @change="!form.is_featured && (form.replace_featured_id = null)"
                            />
                            Tandai sebagai Berita Unggulan
                        </label>
                        <InputError :message="form.errors.is_featured" />
                    </div>
                </div>

                <div class="flex justify-end gap-2">
                    <Link :href="route('admin.posts.index')" class="rounded-md border px-4 py-2 text-sm font-medium hover:bg-accent">Batal</Link>
                    <Button type="submit" :disabled="form.processing">{{ form.processing ? 'Menyimpan...' : 'Simpan Berita' }}</Button>
                </div>
            </form>
        </div>

        <div
            v-if="showFeaturedConflictModal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="featured-modal-title"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
            <div class="w-full max-w-md space-y-4 rounded-xl bg-card p-6 shadow-xl">
                <h3 id="featured-modal-title" class="text-lg font-bold">Batas 3 Berita Unggulan Tercapai</h3>
                <p class="text-sm text-muted-foreground">
                    Sudah ada 3 berita unggulan aktif. Pilih salah satu berita unggulan berikut untuk diganti posisinya oleh berita ini:
                </p>

                <div class="space-y-2">
                    <label
                        v-for="item in featuredPosts"
                        :key="item.id"
                        class="flex cursor-pointer items-start gap-2.5 rounded-lg border p-3 hover:bg-accent"
                    >
                        <input v-model="form.replace_featured_id" type="radio" :value="item.id" class="mt-0.5" />
                        <div>
                            <p class="text-sm font-medium">{{ item.title }}</p>
                            <p v-if="item.published_at" class="text-xs text-muted-foreground">Terbit: {{ item.published_at }}</p>
                        </div>
                    </label>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <Button type="button" variant="outline" @click="showFeaturedConflictModal = false">Batal</Button>
                    <Button type="button" :disabled="!form.replace_featured_id || form.processing" @click="confirmFeaturedReplacement">
                        Ganti & Simpan
                    </Button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
