<script setup lang="ts">
import BrandStarMark from '@/components/public/BrandStarMark.vue';
import { useAnalytics } from '@/composables/useAnalytics';
import PublicLayout, { type PublicSiteInfo } from '@/layouts/PublicLayout.vue';
import { Head } from '@inertiajs/vue3';
import { ExternalLink, MessageCircle } from 'lucide-vue-next';

interface DonationCard {
    id: number;
    title: string;
    description: string | null;
    image: string | null;
    target_type: 'web' | 'whatsapp';
    action_url: string | null;
}

defineProps<{
    publicSite: PublicSiteInfo;
    donations: DonationCard[];
    seo: {
        title: string;
        description: string;
    };
}>();

const { trackEvent } = useAnalytics();

const onDonationClick = (item: DonationCard) => {
    trackEvent(item.target_type === 'web' ? 'donation_web_click' : 'wa_click_donasi', 'donation', item.id);
};
</script>

<template>
    <Head :title="seo.title">
        <meta name="description" :content="seo.description" />
    </Head>

    <PublicLayout :site="publicSite">
        <div class="mx-auto max-w-5xl space-y-10 px-4 py-10 sm:px-6 lg:py-14">
            <div class="space-y-3">
                <div class="flex items-center gap-2 text-sm font-semibold text-[#9B1F23]">
                    <BrandStarMark :size="14" color="#9B1F23" />
                    <span>Donasi dan Wakaf Resmi</span>
                </div>
                <h1 class="text-[clamp(1.85rem,4vw,2.75rem)] font-extrabold leading-tight tracking-tight text-[#181615]">
                    Salurkan Infak, Sedekah, dan Wakaf
                </h1>
                <p class="max-w-[62ch] text-base leading-relaxed text-[#5C554E]">
                    Setiap program donasi mengarah langsung ke kanal web donasi resmi atau nomor WhatsApp resmi {{ publicSite.name }}.
                </p>
            </div>

            <div class="flex items-start gap-3 rounded-2xl border border-[#E7E2D9] bg-white p-4 text-sm text-[#181615]">
                <BrandStarMark :size="14" color="#9B1F23" class="mt-1" />
                <p>Pastikan Anda hanya menyalurkan donasi melalui tautan web atau nomor WhatsApp resmi yang tercantum di halaman ini.</p>
            </div>

            <div v-if="donations.length === 0" class="rounded-2xl border border-[#E7E2D9] bg-white p-8 text-center text-[#5C554E]">
                Belum ada program donasi yang ditampilkan saat ini.
            </div>

            <div v-else class="grid gap-6 md:grid-cols-2">
                <article
                    v-for="item in donations"
                    :key="item.id"
                    class="flex flex-col overflow-hidden rounded-2xl border border-[#E7E2D9] bg-white"
                >
                    <img
                        v-if="item.image"
                        :src="item.image"
                        :alt="item.title"
                        loading="lazy"
                        decoding="async"
                        width="640"
                        height="360"
                        class="aspect-[16/9] w-full object-cover"
                    />
                    <div class="flex flex-1 flex-col p-6">
                        <span class="text-xs font-semibold text-[#9B1F23]">
                            {{ item.target_type === 'web' ? 'Web Donasi Resmi' : 'Konfirmasi WhatsApp Resmi' }}
                        </span>
                        <h2 class="mt-2 text-xl font-bold leading-snug text-[#181615]">{{ item.title }}</h2>
                        <p v-if="item.description" class="mt-2 flex-1 whitespace-pre-line text-sm leading-relaxed text-[#5C554E]">
                            {{ item.description }}
                        </p>

                        <a
                            v-if="item.action_url"
                            :href="item.action_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            @click="onDonationClick(item)"
                            class="mt-5 inline-flex min-h-[48px] items-center justify-center gap-2 rounded-xl px-5 text-sm font-bold text-white transition-colors"
                            :class="item.target_type === 'web' ? 'bg-[#9B1F23] hover:bg-[#781519]' : 'bg-[#166534] hover:bg-[#14532D]'"
                        >
                            <span>{{ item.target_type === 'web' ? 'Donasi lewat Web Resmi' : 'Konfirmasi via WhatsApp' }}</span>
                            <ExternalLink v-if="item.target_type === 'web'" class="h-4 w-4" aria-hidden="true" />
                            <MessageCircle v-else class="h-4 w-4" aria-hidden="true" />
                        </a>
                    </div>
                </article>
            </div>
        </div>
    </PublicLayout>
</template>
