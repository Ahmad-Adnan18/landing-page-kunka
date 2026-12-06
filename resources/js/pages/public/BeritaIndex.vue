<script setup lang="ts">
import BrandStarMark from '@/components/public/BrandStarMark.vue';
import PostCard, { type PostCardData } from '@/components/public/PostCard.vue';
import PublicLayout, { type PublicSiteInfo } from '@/layouts/PublicLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps<{
    publicSite: PublicSiteInfo;
    posts: {
        data: PostCardData[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    categories: Record<string, string>;
    activeCategory: string;
    seo: {
        title: string;
        description: string;
    };
}>();
</script>

<template>
    <Head :title="seo.title">
        <meta name="description" :content="seo.description" />
    </Head>

    <PublicLayout :site="publicSite">
        <div class="mx-auto max-w-6xl space-y-8 px-4 py-10 sm:px-6 lg:py-14">
            <div class="space-y-3">
                <div class="flex items-center gap-2 text-sm font-semibold text-[#9B1F23]">
                    <BrandStarMark :size="14" color="#9B1F23" />
                    <span>Berita dan Pengumuman</span>
                </div>
                <h1 class="text-[clamp(1.85rem,4vw,2.75rem)] font-extrabold leading-tight tracking-tight text-[#181615]">
                    Kabar {{ publicSite.name }}
                </h1>
                <p class="max-w-[60ch] text-base text-[#5C554E]">Informasi kegiatan pondok, pengumuman wali santri, dan kabar alumni.</p>
            </div>

            <div class="flex flex-wrap gap-2" role="navigation" aria-label="Filter kategori berita">
                <Link
                    href="/berita"
                    class="inline-flex min-h-[44px] items-center rounded-xl border px-4 text-sm font-semibold transition-colors"
                    :class="
                        activeCategory === ''
                            ? 'border-[#9B1F23] bg-[#9B1F23] text-white'
                            : 'border-[#D8D1C5] bg-white text-[#181615] hover:bg-[#F3EFE6]'
                    "
                >
                    Semua
                </Link>
                <Link
                    v-for="(label, key) in categories"
                    :key="key"
                    :href="`/berita?kategori=${key}`"
                    class="inline-flex min-h-[44px] items-center rounded-xl border px-4 text-sm font-semibold transition-colors"
                    :class="
                        activeCategory === key
                            ? 'border-[#9B1F23] bg-[#9B1F23] text-white'
                            : 'border-[#D8D1C5] bg-white text-[#181615] hover:bg-[#F3EFE6]'
                    "
                >
                    {{ label }}
                </Link>
            </div>

            <div v-if="posts.data.length === 0" class="rounded-2xl border border-[#E7E2D9] bg-white p-8 text-center">
                <p class="text-base font-semibold text-[#181615]">Belum ada berita pada kategori ini.</p>
                <p class="mt-1 text-sm text-[#5C554E]">Pilih kategori lain atau lihat seluruh pengumuman terbaru.</p>
                <Link
                    v-if="activeCategory !== ''"
                    href="/berita"
                    class="mt-4 inline-flex min-h-[44px] items-center rounded-xl bg-[#9B1F23] px-5 text-sm font-semibold text-white"
                >
                    Tampilkan semua berita
                </Link>
            </div>

            <div v-else class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                <PostCard v-for="post in posts.data" :key="post.id" :post="post" />
            </div>

            <nav v-if="posts.links.length > 3" class="flex flex-wrap justify-center gap-2 pt-2" aria-label="Navigasi halaman berita">
                <template v-for="(link, idx) in posts.links" :key="idx">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border px-3.5 text-sm font-semibold transition-colors"
                        :class="
                            link.active
                                ? 'border-[#9B1F23] bg-[#9B1F23] text-white'
                                : 'border-[#D8D1C5] bg-white text-[#181615] hover:bg-[#F3EFE6]'
                        "
                    >
                        <span v-html="link.label" />
                    </Link>
                </template>
            </nav>
        </div>
    </PublicLayout>
</template>
