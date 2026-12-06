<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

export interface PostCardData {
    id: number;
    title: string;
    slug: string;
    excerpt: string;
    cover: string | null;
    category: string;
    category_label: string;
    is_featured: boolean;
    published_at: string | null;
}

const props = defineProps<{
    post: PostCardData;
}>();

const dateStamp = computed(() => {
    if (!props.post.published_at) return null;
    const parts = props.post.published_at.trim().split(/\s+/);
    if (parts.length >= 2 && /^\d{1,2}$/.test(parts[0])) {
        return { day: parts[0], month: parts[1].slice(0, 3) };
    }
    return null;
});
</script>

<template>
    <article class="group flex flex-col overflow-hidden rounded-lg border border-[#E7E2D9] bg-white shadow-sm transition-shadow hover:shadow-md">
        <Link :href="`/berita/${post.slug}`" class="relative block h-56 overflow-hidden bg-[#F3EFE6]">
            <img
                v-if="post.cover"
                :src="post.cover"
                :alt="post.title"
                loading="lazy"
                decoding="async"
                width="640"
                height="400"
                class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
            />
            <div v-else class="flex h-full w-full items-center justify-center bg-[#F8ECEC] px-4 text-center font-serif text-lg font-bold text-[#9B1F23]">
                Kun Karima News
            </div>

            <div
                v-if="dateStamp"
                aria-hidden="true"
                class="pointer-events-none absolute left-5 top-5 min-w-[60px] bg-[#9B1F23] text-center text-white shadow-md transition-transform duration-300 group-hover:-translate-y-0.5"
            >
                <span class="block py-1 text-[22px] font-bold leading-7">{{ dateStamp.day }}</span>
                <span class="block bg-[#781519] py-0.5 text-sm font-semibold uppercase tracking-wide text-[#FBCF0D]">
                    {{ dateStamp.month }}
                </span>
            </div>
        </Link>

        <div class="flex flex-1 flex-col p-6">
            <h3 class="text-base font-bold uppercase leading-snug tracking-tight text-[#181615]">
                <Link :href="`/berita/${post.slug}`" class="transition-colors hover:text-[#9B1F23]">
                    {{ post.title }}
                </Link>
            </h3>

            <div class="mt-2.5 flex flex-wrap items-center gap-2 text-xs">
                <span class="font-bold text-[#166534]">{{ post.category_label }}</span>
                <span v-if="post.published_at" class="text-[#5C554E]">| {{ post.published_at }}</span>
            </div>

            <p class="mt-3 line-clamp-3 flex-1 text-sm leading-relaxed text-[#5C554E]">
                {{ post.excerpt }}
            </p>

            <div class="mt-5">
                <Link
                    :href="`/berita/${post.slug}`"
                    class="inline-flex min-h-[40px] items-center bg-[#9B1F23] px-5 py-2 text-xs font-extrabold uppercase tracking-widest text-white transition-colors hover:bg-[#781519]"
                >
                    Baca Selengkapnya
                </Link>
            </div>
        </div>
    </article>
</template>
