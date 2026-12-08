<script setup lang="ts">
import { useAnalytics } from '@/composables/useAnalytics';
import { ExternalLink, Play } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

const props = defineProps<{
    videoId: string;
    title: string;
    thumbnailUrl: string;
    recordId?: number;
}>();

const { trackEvent } = useAnalytics();
const isPlaying = ref(false);
const pageOrigin = ref('');

onMounted(() => {
    pageOrigin.value = window.location.origin;
});

const watchUrl = computed(() => `https://www.youtube.com/watch?v=${props.videoId}`);
const embedUrl = computed(() => {
    const params = new URLSearchParams({
        autoplay: '1',
        rel: '0',
        playsinline: '1',
    });
    if (pageOrigin.value) {
        params.set('origin', pageOrigin.value);
    }
    return `https://www.youtube.com/embed/${props.videoId}?${params.toString()}`;
});

const startVideo = () => {
    isPlaying.value = true;
    trackEvent('video_play', 'video', props.recordId ?? null);
};
</script>

<template>
    <div class="space-y-2.5">
        <div class="relative aspect-video overflow-hidden rounded-2xl border border-[#E7E2D9] bg-[#181615]">
            <iframe
                v-if="isPlaying"
                :src="embedUrl"
                :title="title"
                width="1280"
                height="720"
                class="h-full w-full"
                referrerpolicy="strict-origin-when-cross-origin"
                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                allowfullscreen
            />
            <button
                v-else
                type="button"
                @click="startVideo"
                class="group relative block h-full w-full text-left"
                :aria-label="`Putar video ${title}`"
            >
                <img
                    :src="thumbnailUrl"
                    :alt="title"
                    loading="lazy"
                    decoding="async"
                    width="480"
                    height="360"
                    class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-[1.02]"
                />
                <div class="absolute inset-0 flex items-center justify-center bg-black/25 transition-colors group-hover:bg-black/35">
                    <span
                        class="flex h-14 w-14 items-center justify-center rounded-full bg-[#181615]/90 text-white ring-2 ring-[#FBCF0D] transition-transform group-hover:scale-105"
                    >
                        <Play class="ml-0.5 h-6 w-6 fill-current" aria-hidden="true" />
                    </span>
                </div>
            </button>
        </div>
        <div class="flex items-start justify-between gap-3">
            <h3 class="line-clamp-2 text-base font-bold leading-snug text-[#181615]">{{ title }}</h3>
            <a
                :href="watchUrl"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex shrink-0 items-center gap-1 pt-0.5 text-xs font-medium text-[#7B1113] hover:underline"
            >
                <span>YouTube</span>
                <ExternalLink class="h-3 w-3" aria-hidden="true" />
            </a>
        </div>
    </div>
</template>
