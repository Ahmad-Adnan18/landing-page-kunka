<script setup lang="ts">
import BrandStarMark from '@/components/public/BrandStarMark.vue';
import PostCard, { type PostCardData } from '@/components/public/PostCard.vue';
import YoutubeFacade from '@/components/public/YoutubeFacade.vue';
import { useAnalytics } from '@/composables/useAnalytics';
import PublicLayout, { type PublicSiteInfo } from '@/layouts/PublicLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    BookOpen,
    Building2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Clock,
    Compass,
    ExternalLink,
    GraduationCap,
    HeartHandshake,
    MapPin,
    Menu,
    MessageCircle,
    Newspaper,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

interface HeroSlideItem {
    title?: string;
    subtitle?: string;
    layout?: 'cutout' | 'cover';
    image: string;
}

interface PortalSlideInput {
    kicker?: string;
    title: string;
    description?: string;
    cta: string;
    href: string;
    theme?: 'maroon' | 'cream' | 'emerald' | 'gold';
}

interface ScheduleItem {
    id: number;
    time_range: string;
    activity: string;
    description: string | null;
}

interface ProgramItem {
    id: number;
    name: string;
    level: string;
    description: string | null;
    daily_activities: string | null;
    daily_schedules?: ScheduleItem[];
}

interface DonationCard {
    id: number;
    title: string;
    description: string | null;
    image: string | null;
    target_type: 'web' | 'whatsapp';
    action_url: string | null;
}

interface FaqItem {
    id: number;
    question: string;
    answer: string;
}

const props = defineProps<{
    publicSite: PublicSiteInfo;
    hero: {
        title: string;
        image: string | null;
        content: {
            arabic_title?: string;
            subtitle?: string;
            cta_label?: string;
            highlights?: string[];
            slides?: HeroSlideItem[];
        } | null;
    } | null;
    portalSlides?: PortalSlideInput[];
    profilSummary: {
        title: string;
        history: string;
        vision: string;
        image: string | null;
    };
    psb: {
        id: number;
        year: string;
        is_open: boolean;
        show_banner: boolean;
        banner_image: string | null;
        brochure_path?: string | null;
    } | null;
    programs: ProgramItem[];
    generalSchedules: ScheduleItem[];
    faqs: FaqItem[];
    donations: DonationCard[];
    featuredPosts: PostCardData[];
    latestPosts: PostCardData[];
    videos: Array<{
        id: number;
        title: string;
        youtube_id: string;
        thumbnail_url: string;
    }>;
    seo: {
        title: string;
        description: string;
    };
}>();

const { trackEvent } = useAnalytics();

// --- Hero Visual Carousel (seamless infinite loop, geser langsung pakai mouse/touch tanpa tombol atau indikator) ---
const heroTrackIndex = ref(1);
const heroTrackAnimate = ref(true);
const heroCarouselPaused = ref(false);
const isDraggingHero = ref(false);
const dragOffsetPx = ref(0);
let dragStartX = 0;
let heroCarouselTimer: ReturnType<typeof setInterval> | null = null;

const heroCarouselSlides = computed<HeroSlideItem[]>(() => {
    const customSlides = (props.hero?.content?.slides ?? []).filter((s) => Boolean(s?.image));
    if (customSlides.length > 0) {
        return customSlides;
    }
    if (props.hero?.image) {
        return [
            {
                title: '',
                subtitle: '',
                layout: 'cover',
                image: props.hero.image,
            },
        ];
    }
    return [];
});

const loopedHeroSlides = computed<HeroSlideItem[]>(() => {
    const slides = heroCarouselSlides.value;
    if (slides.length <= 1) return slides;
    return [slides[slides.length - 1], ...slides, slides[0]];
});

const currentHeroSlideIndex = computed(() => (heroCarouselSlides.value.length <= 1 ? 0 : heroTrackIndex.value));

const prefersReducedMotion = () =>
    typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const normalizeHeroLoopBoundary = () => {
    const total = heroCarouselSlides.value.length;
    if (total <= 1) return;
    if (heroTrackIndex.value >= total + 1) {
        heroTrackAnimate.value = false;
        heroTrackIndex.value = 1;
    } else if (heroTrackIndex.value <= 0) {
        heroTrackAnimate.value = false;
        heroTrackIndex.value = total;
    }
};

const onHeroTransitionEnd = (event: TransitionEvent) => {
    if (event.target !== event.currentTarget) return;
    normalizeHeroLoopBoundary();
};

const prevHeroSlide = () => {
    const total = heroCarouselSlides.value.length;
    if (total <= 1) return;
    if (prefersReducedMotion()) {
        heroTrackAnimate.value = false;
        heroTrackIndex.value = heroTrackIndex.value <= 1 ? total : heroTrackIndex.value - 1;
        return;
    }
    if (heroTrackIndex.value >= total + 1 || heroTrackIndex.value <= 0) {
        normalizeHeroLoopBoundary();
        requestAnimationFrame(() => {
            heroTrackAnimate.value = true;
            heroTrackIndex.value -= 1;
        });
        return;
    }
    heroTrackAnimate.value = true;
    heroTrackIndex.value -= 1;
};

const nextHeroSlide = () => {
    const total = heroCarouselSlides.value.length;
    if (total <= 1) return;
    if (prefersReducedMotion()) {
        heroTrackAnimate.value = false;
        heroTrackIndex.value = heroTrackIndex.value >= total ? 1 : heroTrackIndex.value + 1;
        return;
    }
    if (heroTrackIndex.value >= total + 1 || heroTrackIndex.value <= 0) {
        normalizeHeroLoopBoundary();
        requestAnimationFrame(() => {
            heroTrackAnimate.value = true;
            heroTrackIndex.value += 1;
        });
        return;
    }
    heroTrackAnimate.value = true;
    heroTrackIndex.value += 1;
};

const onHeroPointerMove = (event: PointerEvent) => {
    if (!isDraggingHero.value) return;
    dragOffsetPx.value = event.clientX - dragStartX;
};

const stopHeroDrag = () => {
    if (!isDraggingHero.value) return;
    const moved = dragOffsetPx.value;
    isDraggingHero.value = false;
    dragOffsetPx.value = 0;
    heroCarouselPaused.value = false;

    window.removeEventListener('pointermove', onHeroPointerMove);
    window.removeEventListener('pointerup', stopHeroDrag);
    window.removeEventListener('pointercancel', stopHeroDrag);

    if (moved <= -50) {
        nextHeroSlide();
    } else if (moved >= 50) {
        prevHeroSlide();
    } else {
        heroTrackAnimate.value = true;
    }
};

const onHeroPointerDown = (event: PointerEvent) => {
    if (heroCarouselSlides.value.length <= 1) return;
    if (event.pointerType === 'mouse' && event.button !== 0) return;

    normalizeHeroLoopBoundary();
    isDraggingHero.value = true;
    heroCarouselPaused.value = true;
    dragStartX = event.clientX;
    dragOffsetPx.value = 0;

    window.addEventListener('pointermove', onHeroPointerMove);
    window.addEventListener('pointerup', stopHeroDrag);
    window.addEventListener('pointercancel', stopHeroDrag);
};

// --- Portal Slider (#item pattern, seamless infinite loop) ---
const portalTrackIndex = ref(1);
const portalTrackAnimate = ref(true);
const portalCarouselPaused = ref(false);
const isDraggingPortal = ref(false);
const portalDragOffsetPx = ref(0);
let portalSwipeStartX = 0;
let portalCarouselTimer: ReturnType<typeof setInterval> | null = null;

const PORTAL_THEME_STYLES: Record<'maroon' | 'cream' | 'emerald' | 'gold', { bgClass: string; kickerClass: string; btnClass: string }> = {
    maroon: {
        bgClass: 'bg-[#F8ECEC] border-[#9B1F23]/20',
        kickerClass: 'text-[#9B1F23]',
        btnClass: 'bg-[#9B1F23] text-white hover:bg-[#781519]',
    },
    cream: {
        bgClass: 'bg-[#FBF9F5] border-[#E7E2D9]',
        kickerClass: 'text-[#9B1F23]',
        btnClass: 'bg-[#181615] text-white hover:bg-[#2A2421]',
    },
    emerald: {
        bgClass: 'bg-[#ECFDF5] border-[#166534]/20',
        kickerClass: 'text-[#166534]',
        btnClass: 'bg-[#166534] text-white hover:bg-[#14532D]',
    },
    gold: {
        bgClass: 'bg-[#FFFBEB] border-[#EEB712]/40',
        kickerClass: 'text-[#92400E]',
        btnClass: 'bg-[#FBCF0D] text-[#181615] hover:bg-[#EEB712]',
    },
};

const portalSlides = computed(() => {
    const rawSlides: PortalSlideInput[] =
        props.portalSlides && props.portalSlides.length > 0
            ? props.portalSlides
            : [
                  {
                      kicker: props.psb?.is_open ? `Gelombang Aktif ${props.psb.year}` : 'Informasi Pendaftaran Resmi',
                      title: 'Pendaftaran Santri Baru',
                      description: 'Jadwal gelombang penerimaan, syarat berkas, rincian biaya, serta unduh brosur resmi Kun Karima.',
                      cta: 'Daftar Sekarang',
                      href: '/psb',
                      theme: 'maroon',
                  },
                  {
                      kicker: 'Kurikulum & Pembinaan Adab',
                      title: 'Program & Jadwal Harian',
                      description:
                          props.programs.length > 0
                              ? `Mencakup jenjang ${props.programs.map((p) => p.level).join(', ')} beserta rutinitas asrama 24 jam.`
                              : 'Pendidikan terpadu antara kurikulum formal, kajian kitab, tahfiz, dan pembinaan akhlak.',
                      cta: 'Lihat Program',
                      href: '/program',
                      theme: 'cream',
                  },
                  {
                      kicker: 'Wakaf, Infak & Pengembangan Pondok',
                      title: 'Kanal Donasi Resmi',
                      description: 'Salurkan amanah wakaf pembangunan dan dukungan pendidikan santri secara transparan.',
                      cta: 'Buka Kanal Donasi',
                      href: '/donasi',
                      theme: 'emerald',
                  },
              ];

    return rawSlides.map((slide) => {
        const themeKey = slide.theme && slide.theme in PORTAL_THEME_STYLES ? slide.theme : 'maroon';
        const palette = PORTAL_THEME_STYLES[themeKey];
        const href = slide.href || '/psb';
        return {
            kicker: slide.kicker ?? '',
            title: slide.title,
            description: slide.description ?? '',
            cta: slide.cta,
            href,
            isExternal: href.startsWith('http://') || href.startsWith('https://'),
            ...palette,
        };
    });
});

const loopedPortalSlides = computed(() => {
    const slides = portalSlides.value;
    if (slides.length <= 1) return slides;
    return [slides[slides.length - 1], ...slides, slides[0]];
});

const activePortalSlideIndex = computed(() => {
    const total = portalSlides.value.length;
    if (total === 0) return 0;
    if (portalTrackIndex.value <= 0) return total - 1;
    if (portalTrackIndex.value >= total + 1) return 0;
    return portalTrackIndex.value - 1;
});

const normalizePortalLoopBoundary = () => {
    const total = portalSlides.value.length;
    if (total <= 1) return;
    if (portalTrackIndex.value >= total + 1) {
        portalTrackAnimate.value = false;
        portalTrackIndex.value = 1;
    } else if (portalTrackIndex.value <= 0) {
        portalTrackAnimate.value = false;
        portalTrackIndex.value = total;
    }
};

const onPortalTransitionEnd = (event: TransitionEvent) => {
    if (event.target !== event.currentTarget) return;
    normalizePortalLoopBoundary();
};

const prevPortalSlide = () => {
    const total = portalSlides.value.length;
    if (total <= 1) return;
    if (prefersReducedMotion()) {
        portalTrackAnimate.value = false;
        portalTrackIndex.value = ((activePortalSlideIndex.value - 1 + total) % total) + 1;
        return;
    }
    if (portalTrackIndex.value >= total + 1 || portalTrackIndex.value <= 0) {
        normalizePortalLoopBoundary();
        requestAnimationFrame(() => {
            portalTrackAnimate.value = true;
            portalTrackIndex.value -= 1;
        });
        return;
    }
    portalTrackAnimate.value = true;
    portalTrackIndex.value -= 1;
};

const nextPortalSlide = () => {
    const total = portalSlides.value.length;
    if (total <= 1) return;
    if (prefersReducedMotion()) {
        portalTrackAnimate.value = false;
        portalTrackIndex.value = ((activePortalSlideIndex.value + 1) % total) + 1;
        return;
    }
    if (portalTrackIndex.value >= total + 1 || portalTrackIndex.value <= 0) {
        normalizePortalLoopBoundary();
        requestAnimationFrame(() => {
            portalTrackAnimate.value = true;
            portalTrackIndex.value += 1;
        });
        return;
    }
    portalTrackAnimate.value = true;
    portalTrackIndex.value += 1;
};

const goToPortalSlide = (index: number) => {
    const total = portalSlides.value.length;
    if (total <= 1) return;
    normalizePortalLoopBoundary();
    portalTrackAnimate.value = !prefersReducedMotion();
    portalTrackIndex.value = index + 1;
};

const onPortalPointerMove = (event: PointerEvent) => {
    if (!isDraggingPortal.value) return;
    portalDragOffsetPx.value = event.clientX - portalSwipeStartX;
};

const stopPortalDrag = () => {
    if (!isDraggingPortal.value) return;
    const moved = portalDragOffsetPx.value;
    isDraggingPortal.value = false;
    portalDragOffsetPx.value = 0;
    portalCarouselPaused.value = false;

    window.removeEventListener('pointermove', onPortalPointerMove);
    window.removeEventListener('pointerup', stopPortalDrag);
    window.removeEventListener('pointercancel', stopPortalDrag);

    if (moved <= -45) {
        nextPortalSlide();
    } else if (moved >= 45) {
        prevPortalSlide();
    } else {
        portalTrackAnimate.value = true;
    }
};

const onPortalPointerDown = (event: PointerEvent) => {
    if (portalSlides.value.length <= 1) return;
    if ((event.target as HTMLElement | null)?.closest('a, button')) return;
    if (event.pointerType === 'mouse' && event.button !== 0) return;

    normalizePortalLoopBoundary();
    isDraggingPortal.value = true;
    portalCarouselPaused.value = true;
    portalSwipeStartX = event.clientX;
    portalDragOffsetPx.value = 0;

    window.addEventListener('pointermove', onPortalPointerMove);
    window.addEventListener('pointerup', stopPortalDrag);
    window.addEventListener('pointercancel', stopPortalDrag);
};

onMounted(() => {
    if (typeof window === 'undefined' || prefersReducedMotion()) return;

    if (heroCarouselSlides.value.length > 1) {
        heroCarouselTimer = setInterval(() => {
            if (!heroCarouselPaused.value && !isDraggingHero.value) {
                nextHeroSlide();
            }
        }, 5500);
    }

    if (portalSlides.value.length > 1) {
        portalCarouselTimer = setInterval(() => {
            if (!portalCarouselPaused.value && !isDraggingPortal.value) {
                nextPortalSlide();
            }
        }, 6500);
    }
});

onBeforeUnmount(() => {
    if (heroCarouselTimer) {
        clearInterval(heroCarouselTimer);
    }
    if (portalCarouselTimer) {
        clearInterval(portalCarouselTimer);
    }
    if (typeof window !== 'undefined') {
        window.removeEventListener('pointermove', onHeroPointerMove);
        window.removeEventListener('pointerup', stopHeroDrag);
        window.removeEventListener('pointercancel', stopHeroDrag);
        window.removeEventListener('pointermove', onPortalPointerMove);
        window.removeEventListener('pointerup', stopPortalDrag);
        window.removeEventListener('pointercancel', stopPortalDrag);
    }
});

// --- Circular Portal Hub (#menu-container pattern) ---
const portalRingOpen = ref(true);
const radialItems = [
    { label: 'PSB Resmi', href: '/psb', angle: -90, icon: GraduationCap },
    { label: 'Profil Pondok', href: '/profil', angle: -30, icon: Building2 },
    { label: 'Program', href: '/program', angle: 30, icon: BookOpen },
    { label: 'Kabar Pondok', href: '/berita', angle: 90, icon: Newspaper },
    { label: 'Donasi', href: '/donasi', angle: 150, icon: HeartHandshake },
    { label: 'Lokasi', href: '/kontak', angle: 210, icon: MapPin },
];

const getRadialStyle = (angleDeg: number) => {
    if (!portalRingOpen.value) {
        return {
            transform: 'translate(-50%, -50%) scale(0.4)',
            opacity: '0',
            pointerEvents: 'none',
        };
    }
    const rad = (angleDeg * Math.PI) / 180;
    const radius = 108;
    const x = Math.round(Math.cos(rad) * radius);
    const y = Math.round(Math.sin(rad) * radius);
    return {
        transform: `translate(calc(-50% + ${x}px), calc(-50% + ${y}px)) scale(1)`,
        opacity: '1',
    };
};

// --- Tiga Hal Penting (.parent_promosi pattern) ---
const activePillar = ref<'profil' | 'kurikulum' | 'psb' | null>(null);

// --- Program & Schedule Ledger ---
const activeShowcaseTab = ref<'schedule' | number>(props.programs[0]?.id ?? 'schedule');
const selectedProgram = computed(() => props.programs.find((p) => p.id === activeShowcaseTab.value) ?? null);

// --- Berita 3-Column Grid ---
const allPosts = computed(() => {
    const merged = props.featuredPosts.length > 0 ? [...props.featuredPosts, ...props.latestPosts] : [...props.latestPosts];
    const seen = new Set<number>();
    return merged.filter((p) => {
        if (seen.has(p.id)) return false;
        seen.add(p.id);
        return true;
    }).slice(0, 3);
});

// --- 3D Coverflow Gallery (#galleri pattern from real DB photo media, excluding YouTube videos to avoid duplication) ---
interface GallerySlide {
    id: string;
    title: string;
    role: string;
    image: string;
    href: string;
}

const gallerySlides = computed<GallerySlide[]>(() => {
    const items: GallerySlide[] = [];
    if (props.profilSummary.image) {
        items.push({
            id: 'profil-img',
            title: props.profilSummary.title,
            role: 'Profil Pondok',
            image: props.profilSummary.image,
            href: '/profil',
        });
    }
    for (const p of allPosts.value) {
        if (p.cover) {
            items.push({
                id: `post-${p.id}`,
                title: p.title,
                role: p.category_label,
                image: p.cover,
                href: `/berita/${p.slug}`,
            });
        }
    }
    for (const d of props.donations) {
        if (d.image) {
            items.push({
                id: `don-${d.id}`,
                title: d.title,
                role: 'Program Wakaf & Donasi',
                image: d.image,
                href: '/donasi',
            });
        }
    }
    return items;
});

const activeGalleryIndex = ref(0);
const currentGalleryItem = computed(() => gallerySlides.value[activeGalleryIndex.value] ?? gallerySlides.value[0]);

const getCardPositionClass = (idx: number) => {
    const total = gallerySlides.value.length;
    if (total === 1) return 'coverflow-center';
    const diff = (idx - activeGalleryIndex.value + total) % total;
    if (diff === 0) return 'coverflow-center';
    if (diff === 1) return 'coverflow-right-1';
    if (diff === 2 && total >= 5) return 'coverflow-right-2';
    if (diff === total - 1) return 'coverflow-left-1';
    if (diff === total - 2 && total >= 5) return 'coverflow-left-2';
    return 'coverflow-hidden';
};

const prevGallery = () => {
    const total = gallerySlides.value.length;
    activeGalleryIndex.value = (activeGalleryIndex.value - 1 + total) % total;
};
const nextGallery = () => {
    const total = gallerySlides.value.length;
    activeGalleryIndex.value = (activeGalleryIndex.value + 1) % total;
};

// --- FAQ Accordion (item 1 expanded by default) ---
const openFaqId = ref<number | null>(props.faqs[0]?.id ?? null);

const onDonationClick = (item: DonationCard) => {
    trackEvent(item.target_type === 'web' ? 'donation_web_click' : 'wa_click_donasi', 'donation', item.id);
};
</script>

<template>
    <Head :title="seo.title">
        <meta name="description" :content="seo.description" />
    </Head>

    <PublicLayout :site="publicSite">
        <!-- 1. HERO CAROUSEL BANNER (frame rounded di mobile, full-bleed di desktop, looping mulus tanpa indikator/judul overlay) -->
        <div class="px-3 pt-4 md:px-0 md:pt-0">
            <section
                id="bg"
                class="relative w-full select-none overflow-hidden rounded-2xl shadow-sm md:rounded-none md:shadow-none"
                :class="heroCarouselSlides.length > 1 ? 'cursor-grab touch-pan-y active:cursor-grabbing' : ''"
                @pointerdown="onHeroPointerDown"
                @mouseenter="heroCarouselPaused = true"
                @mouseleave="heroCarouselPaused = false"
                @focusin="heroCarouselPaused = true"
                @focusout="heroCarouselPaused = false"
            >
            <!-- Slides Carousel -->
            <template v-if="loopedHeroSlides.length > 0">
                <div
                    class="relative z-10 flex w-full items-center"
                    :class="isDraggingHero || !heroTrackAnimate ? 'transition-none' : 'transition-transform duration-500 ease-out'"
                    :style="{ transform: `translateX(calc(-${currentHeroSlideIndex * 100}% + ${dragOffsetPx}px))` }"
                    @transitionend="onHeroTransitionEnd"
                >
                    <div
                        v-for="(slide, idx) in loopedHeroSlides"
                        :key="`hero-slide-${idx}`"
                        class="relative w-full shrink-0"
                    >
                        <template v-if="slide.layout === 'cover'">
                            <img
                                :src="slide.image"
                                :alt="slide.title || hero?.title || publicSite.name"
                                :fetchpriority="idx === currentHeroSlideIndex ? 'high' : undefined"
                                draggable="false"
                                class="block h-auto w-full object-cover"
                            />
                        </template>

                        <template v-else>
                            <div
                                class="relative aspect-[12/5] w-full overflow-hidden"
                                style="background: linear-gradient(165deg, #5C1114 0%, #9B1F23 55%, #781519 100%)"
                            >
                                <img
                                    v-if="hero?.image"
                                    :src="hero.image"
                                    alt=""
                                    aria-hidden="true"
                                    draggable="false"
                                    class="absolute inset-0 h-full w-full object-cover opacity-30"
                                />
                                <div aria-hidden="true" class="pointer-events-none absolute -right-20 -top-24 opacity-[0.1]">
                                    <BrandStarMark :size="420" color="#FBCF0D" />
                                </div>
                                <img
                                    :src="slide.image"
                                    :alt="slide.title || hero?.title || publicSite.name"
                                    :fetchpriority="idx === currentHeroSlideIndex ? 'high' : undefined"
                                    draggable="false"
                                    class="absolute inset-0 z-10 m-auto max-h-[82%] max-w-[82%] object-contain drop-shadow-[0_18px_28px_rgba(0,0,0,0.42)]"
                                />
                            </div>
                        </template>
                    </div>
                </div>
            </template>

            <!-- Fallback jika admin belum mengunggah foto carousel / banner -->
            <div
                v-else
                class="relative z-10 flex min-h-[210px] w-full items-center justify-center overflow-hidden px-6 py-8 sm:min-h-[280px] sm:px-10 lg:aspect-[12/5]"
                style="background: linear-gradient(155deg, #5C1114 0%, #9B1F23 55%, #781519 100%)"
            >
                <div aria-hidden="true" class="pointer-events-none absolute -right-20 -top-24 opacity-[0.09]">
                    <BrandStarMark :size="420" color="#FBCF0D" />
                </div>
                <div aria-hidden="true" class="pointer-events-none absolute -bottom-24 -left-16 opacity-[0.06]">
                    <BrandStarMark :size="300" color="#FBCF0D" />
                </div>
                <div aria-hidden="true" class="pointer-events-none absolute inset-3 rounded-xl border border-[#FBCF0D]/20 sm:inset-5 md:rounded-2xl" />

                <div class="relative z-10 mx-auto flex max-w-4xl flex-col items-center gap-3.5 text-center sm:flex-row sm:gap-8 sm:text-left">
                    <img
                        src="/images/logo-kun-karima-white.png"
                        :alt="publicSite.name"
                        fetchpriority="high"
                        draggable="false"
                        width="172"
                        height="112"
                        class="h-14 w-auto shrink-0 object-contain drop-shadow-[0_10px_20px_rgba(0,0,0,0.3)] sm:h-24 lg:h-28"
                    />

                    <div aria-hidden="true" class="hidden h-20 w-px shrink-0 bg-[#FBCF0D]/30 sm:block" />

                    <div class="min-w-0 space-y-1.5">
                        <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-[#FBCF0D] sm:text-xs">
                            {{ psb?.is_open ? `Ahlan wa Sahlan, Pendaftaran ${psb.year} Dibuka` : 'Ahlan wa Sahlan' }}
                        </p>
                        <p class="font-serif text-lg font-medium leading-snug text-white sm:text-2xl lg:text-[28px]">
                            {{ publicSite.tagline }}
                        </p>
                        <ul
                            v-if="(hero?.content?.highlights ?? []).length > 0"
                            class="hidden flex-wrap gap-2 pt-2 sm:flex"
                        >
                            <li
                                v-for="(item, hIdx) in (hero?.content?.highlights ?? []).slice(0, 3)"
                                :key="hIdx"
                                class="rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-medium text-[#FDE8E8]"
                            >
                                {{ item }}
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
            </section>
        </div>

        <!-- 2. CENTERED ARABIC + INSTITUTION TITLE + ADDRESS (bersih sesuai referensi tanpa keterangan berlebih) -->
        <section id="fitur" class="relative z-10 mx-auto mt-6 max-w-6xl px-4 pb-4 pt-2 text-center sm:mt-10 sm:px-6">
            <p
                v-if="hero?.content?.arabic_title"
                dir="rtl"
                lang="ar"
                class="font-arabic text-[34px] font-bold leading-[1.35] text-[#333333] sm:text-[62px] lg:text-[94px]"
            >
                {{ hero.content.arabic_title }}
            </p>

            <h1 class="mt-1 text-base font-medium uppercase tracking-wide text-[#181615] sm:text-3xl lg:text-[42px]">
                {{ hero?.title || publicSite.name }}
            </h1>

            <p v-if="publicSite.address" class="mx-auto mt-2 max-w-[68ch] text-[11px] font-medium text-[#5C554E] sm:text-sm">
                {{ publicSite.address }}
            </p>
        </section>

        <hr class="mx-auto my-6 max-w-6xl border-[#E7E2D9]" />

        <!-- 3. FULL-WIDTH PORTAL BANNER CAROUSEL (#item style, infinite loop) -->
        <section class="mx-auto max-w-6xl px-4 py-4 sm:px-6" aria-label="Layanan utama pondok">
            <div
                class="relative cursor-grab touch-pan-y select-none overflow-hidden rounded-xl border border-[#E7E2D9] shadow-sm active:cursor-grabbing"
                @mouseenter="portalCarouselPaused = true"
                @mouseleave="portalCarouselPaused = false"
                @pointerdown="onPortalPointerDown"
            >
                <div
                    class="flex"
                    :class="portalTrackAnimate && !isDraggingPortal ? 'transition-transform duration-500 ease-out' : 'transition-none'"
                    :style="
                        portalSlides.length > 1
                            ? { transform: `translateX(calc(-${portalTrackIndex * 100}% + ${portalDragOffsetPx}px))` }
                            : undefined
                    "
                    @transitionend="onPortalTransitionEnd"
                >
                    <div
                        v-for="(slide, sIdx) in loopedPortalSlides"
                        :key="`portal-${sIdx}-${slide.href}`"
                        class="flex min-h-[210px] w-full shrink-0 flex-col items-center justify-center px-6 py-8 text-center sm:px-16"
                        :class="slide.bgClass"
                    >
                        <img
                            :src="publicSite.logo"
                            alt=""
                            aria-hidden="true"
                            draggable="false"
                            class="mb-2.5 h-10 w-auto object-contain sm:hidden"
                        />
                        <p v-if="slide.kicker" class="text-xs font-bold uppercase tracking-widest" :class="slide.kickerClass">{{ slide.kicker }}</p>
                        <h2 class="mt-1.5 text-2xl font-extrabold tracking-tight text-[#181615] sm:text-4xl">{{ slide.title }}</h2>
                        <p v-if="slide.description" class="mt-2 max-w-[56ch] text-xs leading-relaxed text-[#5C554E] sm:text-sm">{{ slide.description }}</p>
                        <a
                            v-if="slide.isExternal"
                            :href="slide.href"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="mt-5 inline-flex min-h-[42px] items-center rounded-sm px-6 text-xs font-extrabold uppercase tracking-wider transition-colors"
                            :class="slide.btnClass"
                        >
                            {{ slide.cta }}
                        </a>
                        <Link
                            v-else
                            :href="slide.href"
                            class="mt-5 inline-flex min-h-[42px] items-center rounded-sm px-6 text-xs font-extrabold uppercase tracking-wider transition-colors"
                            :class="slide.btnClass"
                        >
                            {{ slide.cta }}
                        </Link>
                    </div>
                </div>

                <button
                    v-if="portalSlides.length > 1"
                    type="button"
                    @click="prevPortalSlide"
                    aria-label="Slide portal sebelumnya"
                    class="absolute left-2.5 top-1/2 hidden h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full border border-[#D8D1C5] bg-white/95 text-[#181615] shadow-sm transition-colors hover:bg-[#9B1F23] hover:text-white sm:flex"
                >
                    <ChevronLeft class="h-5 w-5" aria-hidden="true" />
                </button>
                <button
                    v-if="portalSlides.length > 1"
                    type="button"
                    @click="nextPortalSlide"
                    aria-label="Slide portal berikutnya"
                    class="absolute right-2.5 top-1/2 hidden h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full border border-[#D8D1C5] bg-white/95 text-[#181615] shadow-sm transition-colors hover:bg-[#9B1F23] hover:text-white sm:flex"
                >
                    <ChevronRight class="h-5 w-5" aria-hidden="true" />
                </button>
            </div>

            <div v-if="portalSlides.length > 1" class="mt-3 flex justify-center gap-2">
                <button
                    v-for="(slide, idx) in portalSlides"
                    :key="slide.title"
                    type="button"
                    @click="goToPortalSlide(idx)"
                    :aria-label="`Pilih slide ${slide.title}`"
                    class="h-2.5 rounded-full transition-all"
                    :class="activePortalSlideIndex === idx ? 'w-7 bg-[#9B1F23]' : 'w-2.5 bg-[#D8D1C5] hover:bg-[#9B1F23]/50'"
                />
            </div>
        </section>

        <hr class="mx-auto my-8 max-w-6xl border-[#E7E2D9]" />

        <!-- 4. FITUR PORTAL CIRCULAR HUB (melingkar di mobile & desktop seperti referensi) -->
        <section id="tentang" class="mx-auto max-w-6xl px-4 py-4 text-center sm:px-6">
            <h2 class="text-lg font-extrabold uppercase tracking-widest text-[#181615] sm:text-xl">Fitur Portal Pondok</h2>
            <p class="mt-1 text-xs text-[#5C554E]">Pilih menu lingkaran atau tekan tombol tengah</p>

            <div class="relative mx-auto mt-2 flex h-[290px] w-[290px] items-center justify-center sm:mt-4 sm:h-[320px] sm:w-[320px]">
                <Link
                    v-for="item in radialItems"
                    :key="item.href"
                    :href="item.href"
                    :style="getRadialStyle(item.angle)"
                    class="group absolute left-1/2 top-1/2 flex h-[64px] w-[64px] flex-col items-center justify-center rounded-full border border-[#E7E2D9] bg-white text-[#9B1F23] shadow-md transition-all duration-300 hover:scale-110 hover:border-[#9B1F23] hover:bg-[#9B1F23] hover:text-white sm:h-[70px] sm:w-[70px]"
                >
                    <component :is="item.icon" class="h-5 w-5" aria-hidden="true" />
                    <span class="mt-1 text-[10px] font-bold leading-none text-[#181615] group-hover:text-white">
                        {{ item.label.split(' ')[0] }}
                    </span>
                </Link>

                <button
                    type="button"
                    @click="portalRingOpen = !portalRingOpen"
                    :aria-expanded="portalRingOpen"
                    aria-label="Buka atau tutup lingkar portal"
                    class="relative z-10 flex h-16 w-16 items-center justify-center rounded-full bg-[#9B1F23] text-white shadow-lg ring-4 ring-[#FBCF0D]/60 transition-transform hover:scale-105 hover:bg-[#781519]"
                >
                    <X v-if="portalRingOpen" class="h-6 w-6" aria-hidden="true" />
                    <Menu v-else class="h-6 w-6" aria-hidden="true" />
                </button>
            </div>
        </section>

        <hr class="mx-auto my-8 max-w-6xl border-[#E7E2D9]" />

        <!-- 5. TIGA HAL PENTING + PROGRAM PENDIDIKAN (.parent_promosi + #sarana style) -->
        <section class="mx-auto max-w-5xl px-4 py-4 text-center sm:px-6">
            <h2 class="text-sm font-extrabold uppercase tracking-widest text-[#9B1F23]">Tiga Hal Penting Tentang Pondok</h2>
            <p class="mt-1 text-xl font-bold text-[#181615] sm:text-2xl">{{ publicSite.name }}</p>

            <div class="mt-6 flex flex-col items-center justify-center gap-3 sm:flex-row sm:gap-5">
                <button
                    type="button"
                    @click="activePillar = activePillar === 'profil' ? null : 'profil'"
                    class="min-h-[48px] w-full max-w-[260px] rounded-full border px-6 text-sm font-bold transition-all sm:w-auto"
                    :class="
                        activePillar === 'profil'
                            ? 'border-[#9B1F23] bg-[#9B1F23] text-white shadow-md'
                            : 'border-[#D8D1C5] bg-[#FBF9F5] text-[#181615] shadow-sm hover:border-[#9B1F23] hover:bg-[#9B1F23] hover:text-white'
                    "
                >
                    Sejarah &amp; Visi Pondok
                </button>
                <button
                    type="button"
                    @click="activePillar = activePillar === 'kurikulum' ? null : 'kurikulum'"
                    class="min-h-[48px] w-full max-w-[260px] rounded-full border px-6 text-sm font-bold transition-all sm:w-auto"
                    :class="
                        activePillar === 'kurikulum'
                            ? 'border-[#9B1F23] bg-[#9B1F23] text-white shadow-md'
                            : 'border-[#D8D1C5] bg-[#FBF9F5] text-[#181615] shadow-sm hover:border-[#9B1F23] hover:bg-[#9B1F23] hover:text-white'
                    "
                >
                    Pendidikan &amp; Adab
                </button>
                <button
                    type="button"
                    @click="activePillar = activePillar === 'psb' ? null : 'psb'"
                    class="min-h-[48px] w-full max-w-[260px] rounded-full border px-6 text-sm font-bold transition-all sm:w-auto"
                    :class="
                        activePillar === 'psb'
                            ? 'border-[#9B1F23] bg-[#9B1F23] text-white shadow-md'
                            : 'border-[#D8D1C5] bg-[#FBF9F5] text-[#181615] shadow-sm hover:border-[#9B1F23] hover:bg-[#9B1F23] hover:text-white'
                    "
                >
                    Status PSB &amp; Amanah Wakaf
                </button>
            </div>

            <!-- Interactive Detail Panel -->
            <div v-if="activePillar" class="mt-6 rounded-2xl border border-[#E7E2D9] bg-[#FBF9F5] p-6 text-left shadow-sm sm:p-8">
                <div class="mb-4 flex items-center justify-between gap-4 border-b border-[#E7E2D9] pb-3">
                    <h3 class="font-serif text-xl font-bold text-[#181615]">
                        {{
                            activePillar === 'profil'
                                ? profilSummary.title
                                : activePillar === 'kurikulum'
                                  ? 'Sistem Pendidikan & Jadwal Harian'
                                  : `Penerimaan Santri Baru ${psb?.year || ''}`
                        }}
                    </h3>
                    <button
                        type="button"
                        @click="activePillar = null"
                        class="inline-flex min-h-[38px] items-center gap-1.5 rounded-full bg-[#9B1F23] px-4 text-xs font-bold text-white hover:bg-[#781519]"
                    >
                        <X class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Tutup</span>
                    </button>
                </div>

                <div v-if="activePillar === 'profil'" class="space-y-4">
                    <blockquote v-if="profilSummary.vision" class="border-l-4 border-[#FBCF0D] pl-4 font-serif text-lg italic text-[#181615]">
                        "{{ profilSummary.vision }}"
                    </blockquote>
                    <p v-if="profilSummary.history" class="text-sm leading-relaxed text-[#5C554E]">{{ profilSummary.history }}</p>
                    <Link href="/profil" class="inline-flex items-center text-sm font-bold text-[#9B1F23] underline underline-offset-4">
                        Baca profil lengkap &amp; susunan pengasuh
                    </Link>
                </div>

                <div v-else-if="activePillar === 'kurikulum'" class="space-y-4">
                    <div v-if="programs.length" class="grid gap-4 sm:grid-cols-2">
                        <div v-for="p in programs" :key="p.id" class="rounded-xl border border-[#E7E2D9] bg-white p-4">
                            <span class="text-xs font-bold uppercase text-[#9B1F23]">{{ p.level }}</span>
                            <h4 class="mt-1 font-bold text-[#181615]">{{ p.name }}</h4>
                            <p v-if="p.description" class="mt-1.5 text-xs leading-relaxed text-[#5C554E]">{{ p.description }}</p>
                        </div>
                    </div>
                    <Link href="/program" class="inline-flex items-center text-sm font-bold text-[#9B1F23] underline underline-offset-4">
                        Lihat seluruh jenjang &amp; jadwal harian santri
                    </Link>
                </div>

                <div v-else class="space-y-4">
                    <p class="text-sm leading-relaxed text-[#5C554E]">
                        {{
                            psb?.is_open
                                ? `Pendaftaran Santri Baru Tahun Ajaran ${psb.year} sedang dibuka. Silakan periksa jadwal gelombang, berkas, dan unduh brosur resmi.`
                                : 'Informasi gelombang penerimaan santri baru serta kanal resmi wakaf & infak pembangunan pondok diperbarui berkala melalui portal ini.'
                        }}
                    </p>
                    <div class="flex flex-wrap gap-3">
                        <Link href="/psb" class="inline-flex min-h-[40px] items-center rounded-full bg-[#9B1F23] px-5 text-xs font-bold text-white">
                            Buka Halaman PSB
                        </Link>
                        <Link href="/donasi" class="inline-flex min-h-[40px] items-center rounded-full border border-[#9B1F23] px-5 text-xs font-bold text-[#9B1F23]">
                            Lihat Kanal Donasi
                        </Link>
                    </div>
                </div>
            </div>
        </section>

        <!-- 6. KEUNGGULAN & JADWAL HARIAN (#sarana .feature-box style) -->
        <section v-if="programs.length > 0 || generalSchedules.length > 0" id="sarana" class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
            <div class="text-center">
                <h2 class="text-2xl font-extrabold uppercase tracking-tight text-[#181615] sm:text-3xl">Program &amp; Keseharian Santri</h2>
                <p class="mt-1 text-sm text-[#5C554E]">Jenjang pendidikan dan ritme ibadah harian di asrama</p>
            </div>

            <div v-if="hero?.content?.highlights?.length" class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="(hl, hIdx) in hero.content.highlights.slice(0, 3)"
                    :key="`hl-${hIdx}`"
                    class="flex flex-col items-center rounded-xl border border-[#E7E2D9] bg-[#FBF9F5] p-6 text-center"
                >
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-[#166534] text-white">
                        <Compass class="h-5 w-5" aria-hidden="true" />
                    </div>
                    <span class="mt-3 text-xs font-bold uppercase tracking-wider text-[#166534]">Pilar Pembinaan</span>
                    <h3 class="mt-1 text-base font-bold text-[#181615]">{{ hl }}</h3>
                    <p class="mt-2 text-xs leading-relaxed text-[#5C554E]">Pembinaan berkesinambungan bersama asatidz di lingkungan pesantren.</p>
                </div>
            </div>

            <!-- Program & Daily Schedule Tabbed Ledger -->
            <div class="mt-8 rounded-2xl border border-[#E7E2D9] bg-white p-5 shadow-sm sm:p-7">
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-[#E7E2D9] pb-4">
                    <div class="flex flex-wrap gap-2" role="tablist" aria-label="Pilih jenjang atau jadwal harian">
                        <button
                            v-for="p in programs"
                            :key="p.id"
                            type="button"
                            role="tab"
                            :aria-selected="activeShowcaseTab === p.id"
                            @click="activeShowcaseTab = p.id"
                            class="min-h-[42px] rounded-lg px-4 text-xs font-bold uppercase tracking-wide transition-colors"
                            :class="
                                activeShowcaseTab === p.id
                                    ? 'bg-[#9B1F23] text-white'
                                    : 'border border-[#D8D1C5] bg-[#FBF9F5] text-[#181615] hover:bg-[#F3EFE6]'
                            "
                        >
                            {{ p.level }}
                        </button>
                        <button
                            v-if="generalSchedules.length > 0"
                            type="button"
                            role="tab"
                            :aria-selected="activeShowcaseTab === 'schedule'"
                            @click="activeShowcaseTab = 'schedule'"
                            class="min-h-[42px] rounded-lg px-4 text-xs font-bold uppercase tracking-wide transition-colors"
                            :class="
                                activeShowcaseTab === 'schedule'
                                    ? 'bg-[#9B1F23] text-white'
                                    : 'border border-[#D8D1C5] bg-[#FBF9F5] text-[#181615] hover:bg-[#F3EFE6]'
                            "
                        >
                            Jadwal Harian
                        </button>
                    </div>

                    <Link href="/program" class="text-xs font-bold uppercase tracking-wider text-[#9B1F23] underline underline-offset-4">
                        Detail Lengkap Program
                    </Link>
                </div>

                <div v-if="selectedProgram" class="mt-6 grid gap-6 lg:grid-cols-12">
                    <div class="space-y-3 lg:col-span-7">
                        <h3 class="text-xl font-bold text-[#181615]">{{ selectedProgram.name }}</h3>
                        <p v-if="selectedProgram.description" class="text-sm leading-relaxed text-[#5C554E]">
                            {{ selectedProgram.description }}
                        </p>
                        <p v-if="selectedProgram.daily_activities" class="rounded-xl border border-[#E7E2D9] bg-[#FBF9F5] p-4 text-sm text-[#181615]">
                            <strong class="text-[#9B1F23]">Fokus kegiatan:</strong> {{ selectedProgram.daily_activities }}
                        </p>
                    </div>
                    <div class="space-y-2.5 lg:col-span-5">
                        <h4 class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-[#181615]">
                            <Clock class="h-4 w-4 text-[#9B1F23]" aria-hidden="true" />
                            <span>{{ selectedProgram.daily_schedules?.length ? `Jadwal ${selectedProgram.level}` : 'Jadwal Umum Santri' }}</span>
                        </h4>
                        <div class="divide-y divide-[#E7E2D9] rounded-xl border border-[#E7E2D9] bg-[#FBF9F5] px-4">
                            <div
                                v-for="item in selectedProgram.daily_schedules?.length ? selectedProgram.daily_schedules : generalSchedules"
                                :key="item.id"
                                class="flex items-baseline justify-between gap-3 py-2.5 text-sm"
                            >
                                <span class="font-medium text-[#181615]">{{ item.activity }}</span>
                                <span class="shrink-0 font-mono text-xs font-semibold text-[#9B1F23]">{{ item.time_range }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-else class="mt-6 divide-y divide-[#E7E2D9] rounded-xl border border-[#E7E2D9] bg-[#FBF9F5] px-5">
                    <div v-for="item in generalSchedules" :key="item.id" class="flex flex-col gap-1 py-3 sm:flex-row sm:items-baseline sm:gap-6">
                        <span class="w-36 shrink-0 font-mono text-sm font-semibold text-[#9B1F23]">{{ item.time_range }}</span>
                        <div>
                            <p class="font-semibold text-[#181615]">{{ item.activity }}</p>
                            <p v-if="item.description" class="text-xs text-[#5C554E]">{{ item.description }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <hr class="mx-auto my-8 max-w-6xl border-[#E7E2D9]" />

        <!-- 7. BERITA 3-COLUMN GRID (#news .snip1208 style) -->
        <section v-if="allPosts.length > 0" id="news" class="mx-auto max-w-6xl px-4 py-6 sm:px-6">
            <div class="text-center">
                <h2 class="text-2xl font-extrabold uppercase tracking-tight text-[#181615] sm:text-3xl">Berita</h2>
                <p class="mt-1 text-sm text-[#5C554E]">Kabar Pondok Pesantren Kun Karima</p>
            </div>

            <div class="mt-8 grid gap-7 md:grid-cols-2 lg:grid-cols-3">
                <PostCard v-for="item in allPosts" :key="item.id" :post="item" />
            </div>

            <div class="mt-6 text-center">
                <Link
                    href="/berita"
                    class="inline-flex min-h-[42px] items-center rounded-full border border-[#9B1F23] px-6 text-xs font-bold uppercase tracking-wider text-[#9B1F23] transition-colors hover:bg-[#9B1F23] hover:text-white"
                >
                    Lihat Semua Berita
                </Link>
            </div>
        </section>

        <hr v-if="donations.length > 0" class="mx-auto my-8 max-w-6xl border-[#E7E2D9]" />

        <!-- DONASI & WAKAF RESMI -->
        <section v-if="donations.length > 0" class="mx-auto max-w-6xl px-4 py-4 sm:px-6">
            <div class="text-center">
                <h2 class="text-2xl font-extrabold uppercase tracking-tight text-[#181615] sm:text-3xl">Wakaf &amp; Donasi Resmi</h2>
                <p class="mt-1 text-sm text-[#5C554E]">Salurkan dukungan pendidikan santri melalui kanal resmi pondok</p>
            </div>

            <div class="mt-8 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="d in donations"
                    :key="d.id"
                    class="flex flex-col overflow-hidden rounded-xl border border-[#E7E2D9] bg-[#FBF9F5] shadow-sm"
                >
                    <img
                        v-if="d.image"
                        :src="d.image"
                        :alt="d.title"
                        loading="lazy"
                        decoding="async"
                        width="640"
                        height="360"
                        class="aspect-[16/9] w-full object-cover"
                    />
                    <div class="flex flex-1 flex-col p-6">
                        <span class="text-xs font-bold uppercase tracking-wider text-[#9B1F23]">
                            {{ d.target_type === 'web' ? 'Web Donasi Resmi' : 'Konfirmasi WhatsApp Resmi' }}
                        </span>
                        <h3 class="mt-1.5 text-lg font-bold text-[#181615]">{{ d.title }}</h3>
                        <p class="mt-2 line-clamp-3 flex-1 text-sm leading-relaxed text-[#5C554E]">{{ d.description }}</p>
                        <a
                            v-if="d.action_url"
                            :href="d.action_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            @click="onDonationClick(d)"
                            class="mt-5 inline-flex min-h-[44px] items-center justify-center gap-2 rounded-lg bg-[#9B1F23] px-4 text-xs font-extrabold uppercase tracking-wider text-white transition-colors hover:bg-[#781519]"
                        >
                            <span>{{ d.target_type === 'web' ? 'Donasi di Web Resmi' : 'Donasi via WhatsApp' }}</span>
                            <ExternalLink v-if="d.target_type === 'web'" class="h-4 w-4" aria-hidden="true" />
                            <MessageCircle v-else class="h-4 w-4" aria-hidden="true" />
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <hr v-if="gallerySlides.length >= 2 || videos.length > 0" class="mx-auto my-8 max-w-6xl border-[#E7E2D9]" />

        <!-- 8. GALERI FOTO & VIDEO KEGIATAN (#galleri .carousel-container style) -->
        <section v-if="gallerySlides.length >= 2 || videos.length > 0" id="galleri" class="bg-[#F8F7F4] py-12">
            <div class="relative mx-auto max-w-6xl overflow-hidden px-4 text-center sm:px-6">
                <p
                    aria-hidden="true"
                    class="pointer-events-none select-none text-5xl font-black uppercase tracking-tight text-[#9B1F23]/10 sm:text-7xl lg:text-8xl"
                >
                    KUN KARIMA
                </p>
                <div class="-mt-4 sm:-mt-7">
                    <h2 class="text-2xl font-extrabold uppercase tracking-tight text-[#181615] sm:text-3xl">
                        {{ gallerySlides.length >= 2 ? 'Galeri & Dokumentasi' : 'Video Kegiatan Santri' }}
                    </h2>
                    <p class="mt-1 text-xs font-bold uppercase tracking-widest text-[#9B1F23]">
                        {{ gallerySlides.length >= 2 ? 'Potret & Video Kegiatan' : 'Dokumentasi Resmi Pondok' }}
                    </p>
                </div>

                <!-- 3D Coverflow Stage (hanya tampil jika tersedia minimal 2 foto berbeda) -->
                <template v-if="gallerySlides.length >= 2">
                    <div class="relative mx-auto mt-8 flex h-[300px] max-w-4xl items-center justify-center sm:h-[360px]">
                        <button
                            type="button"
                            @click="prevGallery"
                            aria-label="Dokumentasi sebelumnya"
                            class="absolute left-2 z-20 flex h-10 w-10 items-center justify-center rounded-full bg-[#9B1F23]/90 text-white shadow-md transition-transform hover:scale-110 hover:bg-[#781519]"
                        >
                            <ChevronLeft class="h-5 w-5" aria-hidden="true" />
                        </button>

                        <div class="coverflow-track relative flex h-full w-full items-center justify-center">
                            <div
                                v-for="(slide, idx) in gallerySlides"
                                :key="slide.id"
                                @click="activeGalleryIndex = idx"
                                class="coverflow-card cursor-pointer overflow-hidden rounded-2xl border border-[#E7E2D9] bg-white shadow-lg"
                                :class="getCardPositionClass(idx)"
                            >
                                <img
                                    :src="slide.image"
                                    :alt="slide.title"
                                    loading="lazy"
                                    class="h-full w-full object-cover"
                                />
                            </div>
                        </div>

                        <button
                            type="button"
                            @click="nextGallery"
                            aria-label="Dokumentasi berikutnya"
                            class="absolute right-2 z-20 flex h-10 w-10 items-center justify-center rounded-full bg-[#9B1F23]/90 text-white shadow-md transition-transform hover:scale-110 hover:bg-[#781519]"
                        >
                            <ChevronRight class="h-5 w-5" aria-hidden="true" />
                        </button>
                    </div>

                    <div v-if="currentGalleryItem" class="mt-4 space-y-1">
                        <div class="flex items-center justify-center gap-4">
                            <span aria-hidden="true" class="hidden h-0.5 w-14 bg-[#9B1F23] sm:inline-block" />
                            <Link :href="currentGalleryItem.href" class="text-lg font-extrabold text-[#9B1F23] hover:underline sm:text-2xl">
                                {{ currentGalleryItem.title }}
                            </Link>
                            <span aria-hidden="true" class="hidden h-0.5 w-14 bg-[#9B1F23] sm:inline-block" />
                        </div>
                        <p class="text-xs font-bold uppercase tracking-widest text-[#5C554E]">{{ currentGalleryItem.role }}</p>
                    </div>
                </template>

                <div
                    v-if="videos.length > 0"
                    id="video-kegiatan"
                    class="mt-8 grid gap-6 text-left"
                    :class="videos.length === 1 ? 'mx-auto max-w-2xl' : 'md:grid-cols-2'"
                >
                    <YoutubeFacade
                        v-for="v in videos"
                        :key="v.id"
                        :video-id="v.youtube_id"
                        :title="v.title"
                        :thumbnail-url="v.thumbnail_url"
                        :record-id="v.id"
                    />
                </div>
            </div>
        </section>

        <hr class="mx-auto my-8 max-w-6xl border-[#E7E2D9]" />

        <!-- 9. F A Q (#faq style: first item expanded by default) -->
        <section v-if="faqs.length > 0" id="faq" class="mx-auto max-w-4xl px-4 py-6 sm:px-6">
            <div class="text-center">
                <h2 class="text-2xl font-extrabold uppercase tracking-[0.25em] text-[#181615] sm:text-3xl">F A Q</h2>
                <p class="mt-1 text-sm text-[#5C554E]">Seputar Pertanyaan</p>
            </div>

            <div class="mt-7 divide-y divide-[#E7E2D9] overflow-hidden rounded-xl border border-[#E7E2D9] bg-white shadow-sm">
                <div v-for="(faq, idx) in faqs" :key="faq.id" :class="openFaqId === faq.id ? 'border-l-4 border-l-[#9B1F23]' : ''">
                    <button
                        type="button"
                        @click="openFaqId = openFaqId === faq.id ? null : faq.id"
                        class="flex min-h-[54px] w-full items-center justify-between gap-4 px-5 py-3.5 text-left font-bold text-[#181615] transition-colors hover:bg-[#FBF9F5]"
                        :aria-expanded="openFaqId === faq.id"
                    >
                        <span class="flex items-baseline gap-3">
                            <span class="font-mono text-xs font-bold text-[#9B1F23]">{{ String(idx + 1).padStart(2, '0') }}</span>
                            <span>{{ faq.question }}</span>
                        </span>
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

            <div class="mt-4 text-center">
                <Link href="/psb" class="text-xs font-bold uppercase tracking-wider text-[#9B1F23] underline underline-offset-4">
                    Lebih banyak pertanyaan &amp; info pendaftaran
                </Link>
            </div>
        </section>

        <hr class="mx-auto my-8 max-w-6xl border-[#E7E2D9]" />

        <!-- 10. INFO PESANTREN 3-COLUMN MONOLITH (#card__section style) -->
        <section class="mx-auto max-w-5xl px-4 pb-14 pt-4 sm:px-6">
            <div class="mb-7 text-center">
                <h2 class="text-2xl font-extrabold uppercase tracking-tight text-[#181615] sm:text-3xl">Info Pesantren</h2>
            </div>

            <div class="grid overflow-hidden rounded-xl shadow-md lg:grid-cols-3">
                <div class="flex flex-col justify-between gap-8 bg-[#9B1F23] p-8 text-white">
                    <div class="space-y-4">
                        <div class="flex h-12 w-12 items-center justify-center rounded-full bg-white/15 text-[#FBCF0D]">
                            <Building2 class="h-6 w-6" aria-hidden="true" />
                        </div>
                        <h3 class="text-2xl font-extrabold uppercase tracking-tight text-white">Sejarah Pondok</h3>
                        <p class="text-sm leading-relaxed text-[#FDE8E8]">
                            {{ profilSummary.title }} berdiri membawa visi mencetak generasi berakhlak karimah, mandiri, dan menguasai ilmu agama.
                        </p>
                    </div>
                    <Link
                        href="/profil"
                        class="inline-flex min-h-[44px] w-fit items-center rounded-full bg-[#FBF9F5] px-7 text-xs font-bold uppercase tracking-wider text-[#9B1F23] transition-all hover:bg-transparent hover:text-white hover:ring-2 hover:ring-white"
                    >
                        Cek Seputar Pondok
                    </Link>
                </div>

                <div class="flex flex-col justify-between gap-8 bg-[#2A2421] p-8 text-white">
                    <div class="space-y-4">
                        <div class="flex h-12 w-12 items-center justify-center rounded-full bg-white/15 text-[#FBCF0D]">
                            <BookOpen class="h-6 w-6" aria-hidden="true" />
                        </div>
                        <h3 class="text-2xl font-extrabold uppercase tracking-tight text-white">Program &amp; Jadwal</h3>
                        <p class="text-sm leading-relaxed text-[#E7E2D9]">
                            Sistem pendidikan terpadu antara jenjang formal, pembiasaan bahasa dan adab, tahfiz, serta pengawasan asrama terstruktur.
                        </p>
                    </div>
                    <Link
                        href="/program"
                        class="inline-flex min-h-[44px] w-fit items-center rounded-full bg-[#FBF9F5] px-7 text-xs font-bold uppercase tracking-wider text-[#2A2421] transition-all hover:bg-transparent hover:text-white hover:ring-2 hover:ring-white"
                    >
                        Cek Kurikulum
                    </Link>
                </div>

                <div class="flex flex-col justify-between gap-8 bg-[#166534] p-8 text-white">
                    <div class="space-y-4">
                        <div class="flex h-12 w-12 items-center justify-center rounded-full bg-white/15 text-[#FBCF0D]">
                            <GraduationCap class="h-6 w-6" aria-hidden="true" />
                        </div>
                        <h3 class="text-2xl font-extrabold uppercase tracking-tight text-white">Info PSB &amp; Kontak</h3>
                        <p class="text-sm leading-relaxed text-[#ECFDF5]">
                            Dapatkan rincian gelombang pendaftaran santri baru, lokasi kampus, peta kunjungan, dan layanan komunikasi panitia.
                        </p>
                    </div>
                    <Link
                        href="/kontak"
                        class="inline-flex min-h-[44px] w-fit items-center rounded-full bg-[#FBF9F5] px-7 text-xs font-bold uppercase tracking-wider text-[#166534] transition-all hover:bg-transparent hover:text-white hover:ring-2 hover:ring-white"
                    >
                        Lokasi &amp; Kontak
                    </Link>
                </div>
            </div>
        </section>
    </PublicLayout>
</template>

<style scoped>
.coverflow-track {
    perspective: 1000px;
    transform-style: preserve-3d;
}

.coverflow-card {
    position: absolute;
    width: 220px;
    height: 260px;
    transition: transform 0.6s cubic-bezier(0.25, 0.46, 0.45, 0.94), opacity 0.6s ease;
}

@media (min-width: 640px) {
    .coverflow-card {
        width: 280px;
        height: 310px;
    }
}

.coverflow-center {
    z-index: 10;
    transform: translateX(0) scale(1.06);
    opacity: 1;
}

.coverflow-left-1 {
    z-index: 5;
    transform: translateX(-160px) scale(0.86);
    opacity: 0.78;
}

.coverflow-left-2 {
    z-index: 2;
    transform: translateX(-290px) scale(0.72);
    opacity: 0.45;
}

.coverflow-right-1 {
    z-index: 5;
    transform: translateX(160px) scale(0.86);
    opacity: 0.78;
}

.coverflow-right-2 {
    z-index: 2;
    transform: translateX(290px) scale(0.72);
    opacity: 0.45;
}

.coverflow-left-1 img,
.coverflow-left-2 img,
.coverflow-right-1 img,
.coverflow-right-2 img {
    filter: grayscale(65%);
}

.coverflow-hidden {
    opacity: 0;
    pointer-events: none;
    transform: scale(0.6);
}
</style>
