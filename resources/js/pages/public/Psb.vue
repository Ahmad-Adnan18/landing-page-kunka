<script setup lang="ts">
import BrandStarMark from '@/components/public/BrandStarMark.vue';
import { useAnalytics } from '@/composables/useAnalytics';
import PublicLayout, { type PublicSiteInfo } from '@/layouts/PublicLayout.vue';
import { Head } from '@inertiajs/vue3';
import { ChevronDown, FileDown, MessageCircle } from 'lucide-vue-next';
import { ref } from 'vue';

interface ScheduleWave {
    wave: string;
    period: string;
    note?: string;
}

interface FeeItem {
    item: string;
    amount: string;
}

defineProps<{
    publicSite: PublicSiteInfo;
    psb: {
        id: number;
        year: string;
        is_open: boolean;
        banner_image: string | null;
        schedule: ScheduleWave[] | null;
        requirements: string | null;
        fees: FeeItem[] | null;
        flow: string | null;
        brochure_path: string | null;
    } | null;
    faqs: Array<{
        id: number;
        question: string;
        answer: string;
    }>;
    seo: {
        title: string;
        description: string;
    };
}>();

const { trackEvent } = useAnalytics();
const openFaqId = ref<number | null>(null);
</script>

<template>
    <Head :title="seo.title">
        <meta name="description" :content="seo.description" />
    </Head>

    <PublicLayout :site="publicSite">
        <div class="mx-auto max-w-5xl space-y-10 px-4 py-10 sm:px-6 lg:py-14">
            <div class="rounded-2xl bg-[#9B1F23] p-6 text-white sm:p-8">
                <div class="flex flex-wrap items-center gap-3">
                    <span
                        class="rounded-md px-3 py-1 text-xs font-bold"
                        :class="psb?.is_open ? 'bg-[#FBCF0D] text-[#181615]' : 'bg-white/20 text-white'"
                    >
                        {{ psb?.is_open ? 'Pendaftaran Dibuka' : 'Pendaftaran Ditutup' }}
                    </span>
                    <span v-if="psb?.year" class="text-sm font-semibold text-[#FBCF0D]">Tahun Ajaran {{ psb.year }}</span>
                </div>

                <h1 class="mt-4 text-[clamp(1.85rem,4vw,2.75rem)] font-extrabold leading-tight tracking-tight">
                    Penerimaan Santri Baru (PSB)
                </h1>
                <p class="mt-2 max-w-[62ch] text-base leading-relaxed text-white/90">
                    {{
                        psb?.is_open
                            ? 'Pelajari jadwal gelombang, persyaratan, rincian biaya, dan alur pendaftaran, lalu hubungi panitia resmi kami melalui WhatsApp.'
                            : 'Pendaftaran santri baru untuk periode saat ini sedang ditutup. Anda tetap dapat membaca informasi umum atau menghubungi admin PSB untuk jadwal gelombang berikutnya.'
                    }}
                </p>

                <div class="mt-6 flex flex-wrap gap-3">
                    <a
                        v-if="publicSite.wa_psb_url"
                        :href="publicSite.wa_psb_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        @click="trackEvent('wa_click_psb', 'psb_page', psb?.id ?? null)"
                        class="inline-flex min-h-[48px] items-center gap-2 rounded-xl bg-[#166534] px-5 text-sm font-bold text-white transition-colors hover:bg-[#14532D]"
                    >
                        <MessageCircle class="h-4 w-4" aria-hidden="true" />
                        <span>{{ psb?.is_open ? 'Daftar via WhatsApp' : 'Tanya Jadwal Berikutnya' }}</span>
                    </a>

                    <a
                        v-if="psb?.brochure_path"
                        :href="psb.brochure_path"
                        target="_blank"
                        download
                        @click="trackEvent('brochure_download', 'psb_period', psb.id)"
                        class="inline-flex min-h-[48px] items-center gap-2 rounded-xl bg-[#FBCF0D] px-5 text-sm font-bold text-[#181615] transition-colors hover:bg-[#EEB712]"
                    >
                        <FileDown class="h-4 w-4" aria-hidden="true" />
                        <span>Unduh Brosur PDF</span>
                    </a>
                </div>
            </div>

            <div v-if="!psb" class="rounded-2xl border border-[#E7E2D9] bg-white p-8 text-center text-[#5C554E]">
                Informasi PSB belum diterbitkan saat ini. Silakan hubungi panitia melalui tombol WhatsApp.
            </div>

            <template v-else>
                <img
                    v-if="psb.banner_image"
                    :src="psb.banner_image"
                    :alt="`Banner PSB ${psb.year}`"
                    loading="lazy"
                    decoding="async"
                    width="1200"
                    height="500"
                    class="w-full rounded-2xl border border-[#E7E2D9] object-cover"
                />

                <div class="grid gap-6 md:grid-cols-2">
                    <section v-if="psb.schedule && psb.schedule.length > 0" class="space-y-4 rounded-2xl border border-[#E7E2D9] bg-white p-6">
                        <div class="flex items-center gap-2">
                            <BrandStarMark :size="14" color="#9B1F23" />
                            <h2 class="text-xl font-bold text-[#181615]">Jadwal Gelombang</h2>
                        </div>
                        <div class="divide-y divide-[#E7E2D9]">
                            <div v-for="(item, idx) in psb.schedule" :key="idx" class="py-3 first:pt-0 last:pb-0">
                                <p class="font-bold text-[#9B1F23]">{{ item.wave }}</p>
                                <p class="text-sm font-medium text-[#181615]">{{ item.period }}</p>
                                <p v-if="item.note" class="mt-0.5 text-xs text-[#5C554E]">{{ item.note }}</p>
                            </div>
                        </div>
                    </section>

                    <section v-if="psb.fees && psb.fees.length > 0" class="space-y-4 rounded-2xl border border-[#E7E2D9] bg-white p-6">
                        <div class="flex items-center gap-2">
                            <BrandStarMark :size="14" color="#9B1F23" />
                            <h2 class="text-xl font-bold text-[#181615]">Rincian Biaya</h2>
                        </div>
                        <div class="divide-y divide-[#E7E2D9]">
                            <div v-for="(fee, idx) in psb.fees" :key="idx" class="flex items-baseline justify-between gap-4 py-3 text-sm first:pt-0 last:pb-0">
                                <span class="font-medium text-[#181615]">{{ fee.item }}</span>
                                <span class="shrink-0 font-bold text-[#9B1F23]">{{ fee.amount }}</span>
                            </div>
                        </div>
                    </section>
                </div>

                <div class="grid gap-6 md:grid-cols-2">
                    <section v-if="psb.requirements" class="rounded-2xl border border-[#E7E2D9] bg-white p-6">
                        <h2 class="text-xl font-bold text-[#181615]">Persyaratan Pendaftaran</h2>
                        <p class="mt-3 whitespace-pre-line text-sm leading-relaxed text-[#5C554E]">{{ psb.requirements }}</p>
                    </section>

                    <section v-if="psb.flow" class="rounded-2xl border border-[#E7E2D9] bg-white p-6">
                        <h2 class="text-xl font-bold text-[#181615]">Alur Pendaftaran</h2>
                        <p class="mt-3 whitespace-pre-line text-sm leading-relaxed text-[#5C554E]">{{ psb.flow }}</p>
                    </section>
                </div>
            </template>

            <section v-if="faqs.length > 0" class="space-y-4">
                <h2 class="text-2xl font-bold tracking-tight text-[#181615]">Pertanyaan yang Sering Diajukan</h2>
                <div class="divide-y divide-[#E7E2D9] overflow-hidden rounded-2xl border border-[#E7E2D9] bg-white">
                    <div v-for="faq in faqs" :key="faq.id">
                        <button
                            type="button"
                            @click="openFaqId = openFaqId === faq.id ? null : faq.id"
                            class="flex min-h-[52px] w-full items-center justify-between gap-4 px-5 py-3.5 text-left font-semibold text-[#181615] transition-colors hover:bg-[#FBF9F5]"
                            :aria-expanded="openFaqId === faq.id"
                        >
                            <span>{{ faq.question }}</span>
                            <ChevronDown
                                class="h-4 w-4 shrink-0 text-[#5C554E] transition-transform"
                                :class="openFaqId === faq.id ? 'rotate-180' : ''"
                                aria-hidden="true"
                            />
                        </button>
                        <div v-if="openFaqId === faq.id" class="border-t border-[#E7E2D9] bg-[#FBF9F5] px-5 py-4 text-sm leading-relaxed text-[#5C554E]">
                            {{ faq.answer }}
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </PublicLayout>
</template>
