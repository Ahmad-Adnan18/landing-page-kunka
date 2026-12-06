<script setup lang="ts">
import BrandStarMark from '@/components/public/BrandStarMark.vue';
import { useAnalytics } from '@/composables/useAnalytics';
import PublicLayout, { type PublicSiteInfo } from '@/layouts/PublicLayout.vue';
import { Head } from '@inertiajs/vue3';
import { ExternalLink, MapPin, MessageCircle } from 'lucide-vue-next';

defineProps<{
    publicSite: PublicSiteInfo;
    seo: {
        title: string;
        description: string;
    };
}>();

const { trackEvent } = useAnalytics();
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
                    <span>Kontak dan Lokasi</span>
                </div>
                <h1 class="text-[clamp(1.85rem,4vw,2.75rem)] font-extrabold leading-tight tracking-tight text-[#181615]">
                    Hubungi {{ publicSite.name }}
                </h1>
                <p class="max-w-[60ch] text-base text-[#5C554E]">Hubungi panitia resmi kami melalui WhatsApp atau kunjungi langsung lokasi pondok pesantren.</p>
            </div>

            <div class="grid gap-6 md:grid-cols-2">
                <div class="space-y-6 rounded-2xl border border-[#E7E2D9] bg-white p-6">
                    <div v-if="publicSite.address" class="flex items-start gap-3">
                        <MapPin class="mt-1 h-5 w-5 shrink-0 text-[#9B1F23]" aria-hidden="true" />
                        <div>
                            <h2 class="font-bold text-[#181615]">Alamat Resmi</h2>
                            <p class="mt-1 whitespace-pre-line text-sm leading-relaxed text-[#5C554E]">{{ publicSite.address }}</p>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <a
                            v-if="publicSite.wa_psb_url"
                            :href="publicSite.wa_psb_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            @click="trackEvent('wa_click_psb', 'contact_page', null)"
                            class="inline-flex min-h-[48px] items-center gap-2 rounded-xl bg-[#166534] px-5 text-sm font-bold text-white transition-colors hover:bg-[#14532D]"
                        >
                            <MessageCircle class="h-4 w-4" aria-hidden="true" />
                            <span>Chat WhatsApp</span>
                        </a>

                        <a
                            v-if="publicSite.maps_link_url"
                            :href="publicSite.maps_link_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex min-h-[48px] items-center gap-2 rounded-xl border border-[#9B1F23] px-4 text-sm font-semibold text-[#9B1F23] transition-colors hover:bg-[#F8ECEC]"
                        >
                            <span>Buka di Google Maps</span>
                            <ExternalLink class="h-4 w-4" aria-hidden="true" />
                        </a>
                    </div>

                    <div v-if="publicSite.instagram_url || publicSite.youtube_url || publicSite.facebook_url" class="space-y-3 border-t border-[#E7E2D9] pt-5">
                        <h2 class="text-sm font-bold text-[#181615]">Media Sosial Resmi</h2>
                        <div class="flex flex-wrap gap-2">
                            <a
                                v-if="publicSite.instagram_url"
                                :href="publicSite.instagram_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex min-h-[44px] items-center rounded-xl border border-[#D8D1C5] px-4 text-sm font-medium text-[#181615] hover:bg-[#F3EFE6]"
                            >
                                Instagram
                            </a>
                            <a
                                v-if="publicSite.youtube_url"
                                :href="publicSite.youtube_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex min-h-[44px] items-center rounded-xl border border-[#D8D1C5] px-4 text-sm font-medium text-[#181615] hover:bg-[#F3EFE6]"
                            >
                                YouTube
                            </a>
                            <a
                                v-if="publicSite.facebook_url"
                                :href="publicSite.facebook_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex min-h-[44px] items-center rounded-xl border border-[#D8D1C5] px-4 text-sm font-medium text-[#181615] hover:bg-[#F3EFE6]"
                            >
                                Facebook
                            </a>
                        </div>
                    </div>
                </div>

                <div class="overflow-hidden rounded-2xl border border-[#E7E2D9] bg-white">
                    <iframe
                        v-if="publicSite.maps_embed_url"
                        :src="publicSite.maps_embed_url"
                        title="Peta Lokasi Pondok Pesantren Kun Karima"
                        loading="lazy"
                        width="800"
                        height="450"
                        referrerpolicy="no-referrer-when-downgrade"
                        class="h-80 w-full border-0 md:h-full md:min-h-[340px]"
                        allowfullscreen
                    />
                    <div v-else class="flex h-full min-h-[280px] flex-col items-center justify-center p-8 text-center">
                        <MapPin class="mb-2 h-8 w-8 text-[#9B1F23]" aria-hidden="true" />
                        <p class="text-sm font-semibold text-[#181615]">Peta belum ditautkan</p>
                        <p class="mt-1 max-w-[34ch] text-xs text-[#5C554E]">
                            Tautan embed Google Maps dapat ditambahkan melalui menu Pengaturan Situs di panel admin.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </PublicLayout>
</template>
