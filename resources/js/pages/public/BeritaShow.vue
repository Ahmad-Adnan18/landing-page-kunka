<script setup lang="ts">
import PostCard, { type PostCardData } from '@/components/public/PostCard.vue';
import { useAnalytics } from '@/composables/useAnalytics';
import PublicLayout, { type PublicSiteInfo } from '@/layouts/PublicLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Share2 } from 'lucide-vue-next';

const props = defineProps<{
    publicSite: PublicSiteInfo;
    post: {
        id: number;
        title: string;
        slug: string;
        excerpt: string | null;
        body: string;
        cover: string | null;
        category: string;
        category_label: string;
        published_at: string | null;
        author_name: string | null;
        share_wa_url: string;
    };
    relatedPosts: PostCardData[];
    seo: {
        title: string;
        description: string;
    };
}>();

const { trackEvent } = useAnalytics();

const onShareWa = () => {
    trackEvent('post_share_wa', 'post', props.post.id);
};
</script>

<template>
    <Head :title="seo.title">
        <meta name="description" :content="seo.description" />
    </Head>

    <PublicLayout :site="publicSite">
        <article class="mx-auto max-w-3xl space-y-6 px-4 py-10 sm:px-6 lg:py-14">
            <Link href="/berita" class="inline-flex min-h-[44px] items-center gap-2 text-sm font-semibold text-[#9B1F23] hover:underline">
                <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                <span>Kembali ke daftar berita</span>
            </Link>

            <header class="space-y-4">
                <div class="flex flex-wrap items-center gap-3 text-xs text-[#5C554E]">
                    <span class="rounded-md bg-[#F8ECEC] px-2.5 py-1 font-bold text-[#9B1F23]">{{ post.category_label }}</span>
                    <span v-if="post.published_at">{{ post.published_at }}</span>
                    <span v-if="post.author_name">Oleh {{ post.author_name }}</span>
                </div>

                <h1 class="break-words [overflow-wrap:anywhere] text-[clamp(1.75rem,3.8vw,2.65rem)] font-extrabold leading-tight tracking-tight text-[#181615]">
                    {{ post.title }}
                </h1>

                <img
                    v-if="post.cover"
                    :src="post.cover"
                    :alt="post.title"
                    fetchpriority="high"
                    width="1200"
                    height="700"
                    class="w-full rounded-2xl border border-[#E7E2D9] object-cover"
                />
            </header>

            <div
                class="prose prose-stone w-full max-w-none overflow-hidden break-words [overflow-wrap:anywhere] [&_*]:[overflow-wrap:anywhere] prose-img:mx-auto prose-img:h-auto prose-img:max-w-full prose-img:rounded-xl prose-pre:overflow-x-auto rounded-2xl border border-[#E7E2D9] bg-white p-6 leading-relaxed sm:p-8"
                v-html="post.body"
            />

            <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-[#E7E2D9] bg-white p-5">
                <p class="text-sm font-semibold text-[#181615]">Bagikan pengumuman ini kepada wali santri atau alumni:</p>
                <a
                    :href="post.share_wa_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    @click="onShareWa"
                    class="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-[#166534] px-5 text-sm font-bold text-white transition-colors hover:bg-[#14532D]"
                >
                    <Share2 class="h-4 w-4" aria-hidden="true" />
                    <span>Bagikan ke WhatsApp</span>
                </a>
            </div>
        </article>

        <section v-if="relatedPosts.length > 0" class="border-t border-[#E7E2D9] bg-white py-12">
            <div class="mx-auto max-w-6xl space-y-6 px-4 sm:px-6">
                <h2 class="text-2xl font-bold tracking-tight text-[#181615]">Berita Terkait</h2>
                <div class="grid gap-6 md:grid-cols-3">
                    <PostCard v-for="item in relatedPosts" :key="item.id" :post="item" />
                </div>
            </div>
        </section>
    </PublicLayout>
</template>
