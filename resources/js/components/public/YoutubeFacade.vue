<script setup lang="ts">
import { useAnalytics } from '@/composables/useAnalytics';
import { Play } from 'lucide-vue-next';
import { ref } from 'vue';

const props = defineProps<{
    videoId: string;
    title: string;
    thumbnailUrl: string;
    recordId?: number;
}>();

const { trackEvent } = useAnalytics();
const isPlaying = ref(false);

const startVideo = () => {
    isPlaying.value = true;
    trackEvent('video_play', 'video', props.recordId ?? null);
};
</script>

<template>
    <div class="space-y-3">
        <div class="relative aspect-video overflow-hidden rounded-2xl border border-[#E7E2D9] bg-[#181615]">
            <iframe
                v-if="isPlaying"
                :src="`https://www.youtube-nocookie.com/embed/${videoId}?autoplay=1&rel=0`"
                :title="title"
                width="1280"
                height="720"
                class="h-full w-full"
                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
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
        <h3 class="line-clamp-2 text-base font-bold leading-snug text-[#181615]">{{ title }}</h3>
    </div>
</template>
