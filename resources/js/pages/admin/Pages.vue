<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Plus, RotateCcw, Trash2 } from 'lucide-vue-next';

import { computed, ref, watch } from 'vue';

interface HeroSlide {
    title: string;
    subtitle: string;
    layout: 'cutout' | 'cover';
    image: string | null;
}

type PortalTheme = 'maroon' | 'cream' | 'emerald' | 'gold';

interface PortalSlide {
    kicker: string;
    title: string;
    description: string;
    cta: string;
    href: string;
    theme: PortalTheme;
}

interface Caretaker {
    name: string;
    role: string;
    bio: string;
    photo: string | null;
}

const props = defineProps<{
    hero: {
        title: string;
        image: string | null;
        content: {
            arabic_title?: string;
            subtitle?: string;
            cta_label?: string;
            highlights?: string[];
            slides?: HeroSlide[];
        } | null;
    };
    portal: {
        title: string;
        content: {
            slides?: PortalSlide[];
        } | null;
    };
    defaultPortalSlides: PortalSlide[];
    profil: {
        title: string;
        image: string | null;
        content: {
            history?: string;
            vision?: string;
            missions?: string[];
            caretakers?: Caretaker[];
            legality?: string;
        } | null;
    };
}>();

const heroForm = useForm({
    arabic_title: props.hero.content?.arabic_title ?? '',
    title: props.hero.title,
    subtitle: props.hero.content?.subtitle ?? '',
    cta_label: props.hero.content?.cta_label ?? 'Daftar Santri Baru',
    highlights: [...(props.hero.content?.highlights ?? [''])],
    slides: (props.hero.content?.slides ?? []).map((item) => ({
        title: item.title || '',
        subtitle: item.subtitle || '',
        layout: (item.layout === 'cover' ? 'cover' : 'cutout') as 'cutout' | 'cover',
        image: item.image || null,
    })),
    slide_images: {} as Record<number, File>,
    image: null as File | null,
    remove_image: false,
});

const slidePreviews = ref<Record<number, string>>({});
const slideLayoutLocked = ref<Set<number>>(new Set());
const slideFileInputKey = ref(0);

const syncHeroFromProps = () => {
    heroForm.slides = (props.hero.content?.slides ?? []).map((item) => ({
        title: item.title || '',
        subtitle: item.subtitle || '',
        layout: (item.layout === 'cover' ? 'cover' : 'cutout') as 'cutout' | 'cover',
        image: item.image || null,
    }));
    heroForm.slide_images = {};
    heroForm.image = null;
    heroForm.remove_image = false;
    slidePreviews.value = {};
    slideLayoutLocked.value = new Set();
    slideFileInputKey.value += 1;
};

watch(
    () => props.hero,
    () => {
        syncHeroFromProps();
    },
    { deep: true },
);

const page = usePage();
const flashError = computed(() => (page.props.flash as { error?: string } | undefined)?.error ?? null);

const heroErrorMessages = computed(() => Object.values(heroForm.errors).filter(Boolean));

const setSlideImage = (idx: number, event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0];
    if (!file) return;
    heroForm.slide_images[idx] = file;
    slidePreviews.value[idx] = URL.createObjectURL(file);
    if (!slideLayoutLocked.value.has(idx)) {
        if (file.type === 'image/png' || file.name.toLowerCase().endsWith('.png')) {
            heroForm.slides[idx].layout = 'cutout';
        } else {
            heroForm.slides[idx].layout = 'cover';
        }
    }
};

const onSlideLayoutChange = (idx: number) => {
    slideLayoutLocked.value.add(idx);
};

const moveHeroSlide = (idx: number, direction: -1 | 1) => {
    const target = idx + direction;
    if (target < 0 || target >= heroForm.slides.length) return;

    const copy = [...heroForm.slides];
    const [moved] = copy.splice(idx, 1);
    copy.splice(target, 0, moved);
    heroForm.slides = copy;

    const remapRecord = <T>(record: Record<number, T>): Record<number, T> => {
        const next: Record<number, T> = {};
        Object.entries(record).forEach(([kStr, val]) => {
            const k = Number(kStr);
            if (k === idx) next[target] = val;
            else if (k === target) next[idx] = val;
            else next[k] = val;
        });
        return next;
    };

    heroForm.slide_images = remapRecord(heroForm.slide_images);
    slidePreviews.value = remapRecord(slidePreviews.value);
};

const removeHeroSlide = (idx: number) => {
    heroForm.slides.splice(idx, 1);

    const nextFiles: Record<number, File> = {};
    const nextPreviews: Record<number, string> = {};
    Object.entries(heroForm.slide_images).forEach(([key, file]) => {
        const k = Number(key);
        if (k < idx) nextFiles[k] = file;
        else if (k > idx) nextFiles[k - 1] = file;
    });
    Object.entries(slidePreviews.value).forEach(([key, url]) => {
        const k = Number(key);
        if (k < idx) nextPreviews[k] = url;
        else if (k > idx) nextPreviews[k - 1] = url;
    });
    heroForm.slide_images = nextFiles;
    slidePreviews.value = nextPreviews;
};

const portalDestinationOptions = [
    { label: 'Halaman Pendaftaran (PSB)', value: '/psb' },
    { label: 'Halaman Program & Jadwal', value: '/program' },
    { label: 'Halaman Donasi / Wakaf', value: '/donasi' },
    { label: 'Halaman Berita & Artikel', value: '/berita' },
    { label: 'Halaman Profil Pondok', value: '/profil' },
    { label: 'Halaman Kontak & Peta', value: '/kontak' },
];

const portalThemeOptions: {
    value: PortalTheme;
    label: string;
    swatchClass: string;
    cardClass: string;
    kickerClass: string;
    btnClass: string;
}[] = [
    {
        value: 'maroon',
        label: 'Merah Maroon',
        swatchClass: 'bg-[#9B1F23]',
        cardClass: 'bg-[#F8ECEC] border-[#9B1F23]/25',
        kickerClass: 'text-[#9B1F23]',
        btnClass: 'bg-[#9B1F23] text-white',
    },
    {
        value: 'cream',
        label: 'Krem Hangat',
        swatchClass: 'bg-[#181615]',
        cardClass: 'bg-[#FBF9F5] border-[#E7E2D9]',
        kickerClass: 'text-[#9B1F23]',
        btnClass: 'bg-[#181615] text-white',
    },
    {
        value: 'emerald',
        label: 'Hijau Pondok',
        swatchClass: 'bg-[#166534]',
        cardClass: 'bg-[#ECFDF5] border-[#166534]/25',
        kickerClass: 'text-[#166534]',
        btnClass: 'bg-[#166534] text-white',
    },
    {
        value: 'gold',
        label: 'Kuning Emas',
        swatchClass: 'bg-[#FBCF0D]',
        cardClass: 'bg-[#FFFBEB] border-[#EEB712]/40',
        kickerClass: 'text-[#92400E]',
        btnClass: 'bg-[#FBCF0D] text-[#181615]',
    },
];

const getPortalThemeMeta = (theme: PortalTheme) =>
    portalThemeOptions.find((item) => item.value === theme) ?? portalThemeOptions[0];

const resolveInitialPortalSlides = (): PortalSlide[] => {
    const saved = props.portal?.content?.slides ?? [];
    const source = saved.length > 0 ? saved : props.defaultPortalSlides;
    return source.map((item) => ({
        kicker: item.kicker || '',
        title: item.title || '',
        description: item.description || '',
        cta: item.cta || '',
        href: item.href || '/psb',
        theme: (['maroon', 'cream', 'emerald', 'gold'].includes(item.theme) ? item.theme : 'maroon') as PortalTheme,
    }));
};

const portalForm = useForm({
    slides: resolveInitialPortalSlides(),
});

const syncPortalFromProps = () => {
    portalForm.slides = resolveInitialPortalSlides();
};

watch(
    () => [props.portal, props.defaultPortalSlides],
    () => {
        syncPortalFromProps();
    },
    { deep: true },
);

const portalErrorMessages = computed(() => Object.values(portalForm.errors).filter(Boolean));

const isPresetPortalHref = (href: string) => portalDestinationOptions.some((opt) => opt.value === href);

const getPortalPresetValue = (href: string) => (isPresetPortalHref(href) ? href : '__custom__');

const onPortalDestinationChange = (idx: number, event: Event) => {
    const selected = (event.target as HTMLSelectElement).value;
    if (selected === '__custom__') {
        if (isPresetPortalHref(portalForm.slides[idx].href)) {
            portalForm.slides[idx].href = '';
        }
    } else {
        portalForm.slides[idx].href = selected;
    }
};

const addPortalSlide = () => {
    if (portalForm.slides.length >= 8) return;
    portalForm.slides.push({
        kicker: 'Informasi Pondok',
        title: 'Judul Kartu Baru',
        description: 'Keterangan singkat mengenai informasi atau layanan pondok.',
        cta: 'Lihat Selengkapnya',
        href: '/psb',
        theme: 'maroon',
    });
};

const movePortalSlide = (idx: number, direction: -1 | 1) => {
    const target = idx + direction;
    if (target < 0 || target >= portalForm.slides.length) return;
    const copy = [...portalForm.slides];
    const [moved] = copy.splice(idx, 1);
    copy.splice(target, 0, moved);
    portalForm.slides = copy;
};

const removePortalSlide = (idx: number) => {
    if (portalForm.slides.length <= 1) return;
    portalForm.slides.splice(idx, 1);
};

const resetPortalDefaults = () => {
    portalForm.slides = props.defaultPortalSlides.map((item) => ({ ...item }));
};

const savePortal = () => {
    portalForm.post(route('admin.pages.portal.update'), {
        preserveScroll: true,
        onSuccess: () => {
            syncPortalFromProps();
        },
    });
};

const profilForm = useForm({
    title: props.profil.title,
    history: props.profil.content?.history ?? '',
    vision: props.profil.content?.vision ?? '',
    missions: [...(props.profil.content?.missions ?? [''])],
    caretakers: (props.profil.content?.caretakers ?? []).map((item) => ({
        name: item.name || '',
        role: item.role || '',
        bio: item.bio || '',
        photo: item.photo || null,
    })),
    caretaker_photos: {} as Record<number, File>,
    legality: props.profil.content?.legality ?? '',
    image: null as File | null,
    remove_image: false,
});

const profilImagePreview = ref<string | null>(null);
const profilStoredImageBroken = ref(false);
const profilSizeWarning = ref<string | null>(null);
const caretakerPreviews = ref<Record<number, string>>({});
const profilFileInputKey = ref(0);

const syncProfilFromProps = () => {
    profilForm.title = props.profil.title;
    profilForm.history = props.profil.content?.history ?? '';
    profilForm.vision = props.profil.content?.vision ?? '';
    profilForm.missions = [...(props.profil.content?.missions ?? [''])];
    profilForm.caretakers = (props.profil.content?.caretakers ?? []).map((item) => ({
        name: item.name || '',
        role: item.role || '',
        bio: item.bio || '',
        photo: item.photo || null,
    }));
    profilForm.caretaker_photos = {};
    profilForm.legality = props.profil.content?.legality ?? '';
    profilForm.image = null;
    profilForm.remove_image = false;
    profilImagePreview.value = null;
    profilStoredImageBroken.value = false;
    profilSizeWarning.value = null;
    caretakerPreviews.value = {};
    profilFileInputKey.value += 1;
};

watch(
    () => props.profil,
    () => {
        syncProfilFromProps();
    },
    { deep: true },
);

const profilErrorMessages = computed(() => Object.values(profilForm.errors).filter(Boolean));

const saveHero = () => {
    heroForm.post(route('admin.pages.hero.update'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            syncHeroFromProps();
        },
    });
};

const saveProfil = () => {
    profilForm.post(route('admin.pages.profil.update'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            syncProfilFromProps();
        },
    });
};

const setProfilImage = (event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    profilSizeWarning.value = null;
    if (!file) {
        profilForm.image = null;
        profilImagePreview.value = null;
        return;
    }
    if (file.size > 8 * 1024 * 1024) {
        profilSizeWarning.value = 'Ukuran foto profil melebihi 8 MB. Silakan pilih file yang lebih kecil.';
        input.value = '';
        profilForm.image = null;
        profilImagePreview.value = null;
        return;
    }
    profilForm.image = file;
    profilForm.remove_image = false;
    profilImagePreview.value = URL.createObjectURL(file);
};

const setCaretakerPhoto = (idx: number, event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0];
    if (!file) return;
    if (file.size > 8 * 1024 * 1024) {
        profilSizeWarning.value = `Ukuran foto pengasuh #${idx + 1} melebihi 8 MB.`;
        return;
    }
    profilForm.caretaker_photos[idx] = file;
    caretakerPreviews.value[idx] = URL.createObjectURL(file);
};
</script>

<template>
    <Head title="Kelola Halaman" />

    <AppLayout :breadcrumbs="[{ title: 'Dasbor', href: '/admin' }, { title: 'Halaman', href: '/admin/halaman' }]">
        <div class="mx-auto w-full max-w-5xl space-y-8 p-4 md:p-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Halaman Hero & Profil Pondok</h1>
                <p class="text-sm text-muted-foreground">Bagian profil yang dibiarkan kosong tidak akan ditampilkan di halaman publik.</p>
            </div>

            <form @submit.prevent="saveHero" class="space-y-4 rounded-xl border bg-card p-5 shadow-sm">
                <h2 class="text-lg font-semibold">Bagian Hero (Beranda)</h2>

                <div class="space-y-1.5">
                    <Label for="hero_arabic">Judul Arab (opsional)</Label>
                    <Input id="hero_arabic" v-model="heroForm.arabic_title" dir="rtl" placeholder="معهد كن كريما الإسلامي" />
                    <InputError :message="heroForm.errors.arabic_title" />
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for="hero_title">Judul Utama</Label>
                        <Input id="hero_title" v-model="heroForm.title" required />
                        <InputError :message="heroForm.errors.title" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="hero_cta">Teks Tombol Daftar</Label>
                        <Input id="hero_cta" v-model="heroForm.cta_label" required />
                        <InputError :message="heroForm.errors.cta_label" />
                    </div>
                </div>

                <div class="space-y-1.5">
                    <Label for="hero_subtitle">Subjudul / Deskripsi Singkat</Label>
                    <textarea id="hero_subtitle" v-model="heroForm.subtitle" rows="2" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm" />
                    <InputError :message="heroForm.errors.subtitle" />
                </div>

                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <Label>Poin Keunggulan</Label>
                        <Button type="button" variant="outline" size="sm" @click="heroForm.highlights.push('')">
                            <Plus class="mr-1 h-3.5 w-3.5" /> Tambah Poin
                        </Button>
                    </div>
                    <div v-for="(_, index) in heroForm.highlights" :key="index" class="flex items-center gap-2">
                        <Input v-model="heroForm.highlights[index]" placeholder="Keunggulan pondok..." />
                        <Button type="button" variant="ghost" size="sm" @click="heroForm.highlights.splice(index, 1)">
                            <Trash2 class="h-4 w-4 text-destructive" />
                        </Button>
                    </div>
                </div>

                <div class="space-y-2">
                    <Label for="hero_image">Foto Latar Hero Utama (JPG/PNG/WebP maks 8 MB, opsional)</Label>
                    <img v-if="hero.image && !heroForm.remove_image" :src="hero.image" alt="Foto Hero" class="h-32 w-auto rounded-lg border object-cover" />
                    <div class="flex flex-wrap items-center gap-4">
                        <input
                            :key="`hero-bg-${slideFileInputKey}`"
                            id="hero_image"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="text-sm"
                            @change="heroForm.image = ($event.target as HTMLInputElement).files?.[0] ?? null"
                        />
                        <label v-if="hero.image" class="flex items-center gap-2 text-xs text-muted-foreground">
                            <input v-model="heroForm.remove_image" type="checkbox" /> Hapus foto saat ini
                        </label>
                    </div>
                    <InputError :message="heroForm.errors.image" />
                </div>

                <div class="space-y-3 border-t pt-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <Label>Carousel Foto Hero (Pimpinan PNG, Gedung, Acara - maks 8 MB/foto)</Label>
                            <p class="text-xs text-muted-foreground">
                                Mendukung gambar PNG transparan (mode Cutout) maupun foto gedung/acara penuh (mode Full-Bleed).
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="heroForm.slides.push({ title: '', subtitle: '', layout: 'cutout', image: null })"
                        >
                            <Plus class="mr-1 h-3.5 w-3.5" /> Tambah Slide
                        </Button>
                    </div>

                    <div
                        v-if="heroErrorMessages.length > 0"
                        class="rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-xs text-destructive"
                    >
                        <p class="font-semibold">Gagal menyimpan Hero:</p>
                        <ul class="mt-1 list-disc pl-4">
                            <li v-for="(msg, mIdx) in heroErrorMessages" :key="mIdx">{{ msg }}</li>
                        </ul>
                    </div>

                    <div v-if="heroForm.slides.length === 0" class="rounded-lg border border-dashed p-4 text-center text-xs text-muted-foreground">
                        Belum ada slide carousel Hero. Klik "Tambah Slide" untuk mengunggah foto pimpinan (PNG transparan), gedung, atau acara pondok.
                    </div>

                    <div v-for="(slide, sIdx) in heroForm.slides" :key="sIdx" class="space-y-3 rounded-lg border bg-background p-4">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase text-muted-foreground">Slide Hero #{{ sIdx + 1 }}</span>
                            <div class="flex items-center gap-1">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    :disabled="sIdx === 0"
                                    @click="moveHeroSlide(sIdx, -1)"
                                    title="Geser ke atas"
                                >
                                    <ArrowUp class="h-4 w-4" />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    :disabled="sIdx === heroForm.slides.length - 1"
                                    @click="moveHeroSlide(sIdx, 1)"
                                    title="Geser ke bawah"
                                >
                                    <ArrowDown class="h-4 w-4" />
                                </Button>
                                <Button type="button" variant="ghost" size="sm" @click="removeHeroSlide(sIdx)">
                                    <Trash2 class="h-4 w-4 text-destructive" />
                                </Button>
                            </div>
                        </div>

                        <div class="grid gap-3 md:grid-cols-2">
                            <div class="space-y-1">
                                <Label>Label / Teks Alt Gambar (opsional, untuk aksesibilitas/SEO)</Label>
                                <Input v-model="slide.title" placeholder="Contoh: Banner Penerimaan Santri Baru / Pimpinan Pondok" />
                            </div>
                            <div class="space-y-1">
                                <Label>Mode Tampilan Gambar</Label>
                                <select
                                    v-model="slide.layout"
                                    @change="onSlideLayoutChange(sIdx)"
                                    class="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    <option value="cutout">Cutout PNG Transparan (Pimpinan / Tokoh)</option>
                                    <option value="cover">Full-Bleed Banner (Gedung / Acara)</option>
                                </select>
                            </div>
                        </div>

                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center gap-4">
                                <div
                                    v-if="slidePreviews[sIdx] || slide.image"
                                    class="flex h-24 w-36 items-center justify-center overflow-hidden rounded-lg border bg-[#9B1F23]"
                                >
                                    <img
                                        :src="slidePreviews[sIdx] || slide.image || ''"
                                        :alt="slide.title || `Slide ${sIdx + 1}`"
                                        class="h-full w-full"
                                        :class="slide.layout === 'cutout' ? 'object-contain p-1' : 'object-cover'"
                                    />
                                </div>
                                <input
                                    :key="`slide-file-${sIdx}-${slideFileInputKey}`"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    class="text-xs"
                                    @change="setSlideImage(sIdx, $event)"
                                />
                            </div>
                            <InputError :message="heroForm.errors[`slide_images.${sIdx}`]" />
                            <InputError :message="heroForm.errors[`slides.${sIdx}.image`]" />
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3">
                    <span v-if="heroForm.recentlySuccessful" class="text-xs font-medium text-emerald-600 dark:text-emerald-400">
                        Perubahan Hero tersimpan.
                    </span>
                    <Button type="submit" :disabled="heroForm.processing">{{ heroForm.processing ? 'Menyimpan...' : 'Simpan Hero' }}</Button>
                </div>
            </form>

            <form @submit.prevent="savePortal" class="space-y-5 rounded-xl border bg-card p-5 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-semibold">Slider Layanan Utama (Beranda)</h2>
                        <p class="text-xs text-muted-foreground">
                            Kartu geser otomatis di bawah banner utama. Isi teks singkat, pilih warna kartu, lalu tentukan tujuan tombol tanpa perlu paham kode.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Button type="button" variant="ghost" size="sm" @click="resetPortalDefaults">
                            <RotateCcw class="mr-1.5 h-3.5 w-3.5" /> Reset ke 3 Kartu Awal
                        </Button>
                        <Button type="button" variant="outline" size="sm" :disabled="portalForm.slides.length >= 8" @click="addPortalSlide">
                            <Plus class="mr-1.5 h-3.5 w-3.5" /> Tambah Kartu
                        </Button>
                    </div>
                </div>

                <div
                    v-if="portalErrorMessages.length > 0"
                    class="rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-xs text-destructive"
                >
                    <p class="font-semibold">Periksa isian Slider Layanan:</p>
                    <ul class="mt-1 list-disc pl-4">
                        <li v-for="(msg, mIdx) in portalErrorMessages" :key="mIdx">{{ msg }}</li>
                    </ul>
                </div>

                <div class="space-y-4">
                    <div
                        v-for="(slide, pIdx) in portalForm.slides"
                        :key="pIdx"
                        class="space-y-4 rounded-xl border bg-background p-4"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider text-muted-foreground">Kartu Slider #{{ pIdx + 1 }}</span>
                            <div class="flex items-center gap-1">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    :disabled="pIdx === 0"
                                    @click="movePortalSlide(pIdx, -1)"
                                    title="Geser ke atas"
                                >
                                    <ArrowUp class="h-4 w-4" />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    :disabled="pIdx === portalForm.slides.length - 1"
                                    @click="movePortalSlide(pIdx, 1)"
                                    title="Geser ke bawah"
                                >
                                    <ArrowDown class="h-4 w-4" />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    :disabled="portalForm.slides.length <= 1"
                                    @click="removePortalSlide(pIdx)"
                                    title="Hapus kartu ini"
                                >
                                    <Trash2 class="h-4 w-4 text-destructive" />
                                </Button>
                            </div>
                        </div>

                        <div
                            class="rounded-xl border px-5 py-5 text-center transition-colors"
                            :class="getPortalThemeMeta(slide.theme).cardClass"
                        >
                            <p class="text-[11px] font-bold uppercase tracking-widest" :class="getPortalThemeMeta(slide.theme).kickerClass">
                                {{ slide.kicker || 'Label Kecil Kartu' }}
                            </p>
                            <p class="mt-1 text-lg font-extrabold text-[#181615]">{{ slide.title || 'Judul Kartu' }}</p>
                            <p v-if="slide.description" class="mx-auto mt-1 max-w-[56ch] text-xs text-[#5C554E]">
                                {{ slide.description }}
                            </p>
                            <span
                                class="mt-3 inline-flex items-center rounded-sm px-4 py-1.5 text-[11px] font-extrabold uppercase tracking-wider"
                                :class="getPortalThemeMeta(slide.theme).btnClass"
                            >
                                {{ slide.cta || 'Tombol Aksi' }}
                            </span>
                        </div>

                        <div class="grid gap-3 md:grid-cols-2">
                            <div class="space-y-1.5">
                                <Label>Label Kecil (di atas judul, opsional)</Label>
                                <Input v-model="slide.kicker" placeholder="Contoh: Informasi Pendaftaran Resmi" />
                            </div>
                            <div class="space-y-1.5">
                                <Label>Judul Kartu (wajib)</Label>
                                <Input v-model="slide.title" required placeholder="Contoh: Pendaftaran Santri Baru" />
                                <InputError :message="portalForm.errors[`slides.${pIdx}.title`]" />
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <Label>Keterangan Singkat (opsional)</Label>
                            <textarea
                                v-model="slide.description"
                                rows="2"
                                placeholder="Tuliskan penjelasan singkat 1-2 kalimat agar mudah dibaca wali santri..."
                                class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                            />
                            <InputError :message="portalForm.errors[`slides.${pIdx}.description`]" />
                        </div>

                        <div class="grid gap-3 md:grid-cols-2">
                            <div class="space-y-1.5">
                                <Label>Tulisan di Tombol (wajib)</Label>
                                <Input v-model="slide.cta" required placeholder="Contoh: Daftar Sekarang" />
                                <InputError :message="portalForm.errors[`slides.${pIdx}.cta`]" />
                            </div>
                            <div class="space-y-1.5">
                                <Label>Halaman Tujuan Saat Tombol Diklik</Label>
                                <select
                                    :value="getPortalPresetValue(slide.href)"
                                    @change="onPortalDestinationChange(pIdx, $event)"
                                    class="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    <option v-for="opt in portalDestinationOptions" :key="opt.value" :value="opt.value">
                                        {{ opt.label }}
                                    </option>
                                    <option value="__custom__">Tautan Khusus / WhatsApp (ketik manual)</option>
                                </select>
                                <Input
                                    v-if="!isPresetPortalHref(slide.href)"
                                    v-model="slide.href"
                                    required
                                    placeholder="Contoh: https://wa.me/6281234567890 atau /berita"
                                    class="mt-2"
                                />
                                <InputError :message="portalForm.errors[`slides.${pIdx}.href`]" />
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <Label>Pilih Warna Tema Kartu</Label>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="theme in portalThemeOptions"
                                    :key="theme.value"
                                    type="button"
                                    @click="slide.theme = theme.value"
                                    class="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-xs font-medium transition-all"
                                    :class="
                                        slide.theme === theme.value
                                            ? 'border-primary bg-primary/10 font-semibold text-foreground ring-2 ring-primary/30'
                                            : 'border-input bg-background text-muted-foreground hover:bg-muted'
                                    "
                                >
                                    <span class="h-3.5 w-3.5 rounded-full border border-black/15" :class="theme.swatchClass" />
                                    <span>{{ theme.label }}</span>
                                </button>
                            </div>
                            <InputError :message="portalForm.errors[`slides.${pIdx}.theme`]" />
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3">
                    <span v-if="portalForm.recentlySuccessful" class="text-xs font-medium text-emerald-600 dark:text-emerald-400">
                        Slider layanan berhasil tersimpan.
                    </span>
                    <Button type="submit" :disabled="portalForm.processing">{{ portalForm.processing ? 'Menyimpan...' : 'Simpan Slider Layanan' }}</Button>
                </div>
            </form>

            <form @submit.prevent="saveProfil" class="space-y-5 rounded-xl border bg-card p-5 shadow-sm">
                <h2 class="text-lg font-semibold">Bagian Profil Pondok</h2>

                <div class="space-y-1.5">
                    <Label for="profil_title">Judul Halaman Profil</Label>
                    <Input id="profil_title" v-model="profilForm.title" required />
                    <InputError :message="profilForm.errors.title" />
                </div>

                <div class="space-y-1.5">
                    <Label for="profil_history">Sejarah Pondok</Label>
                    <textarea id="profil_history" v-model="profilForm.history" rows="4" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm" />
                    <InputError :message="profilForm.errors.history" />
                </div>

                <div class="space-y-1.5">
                    <Label for="profil_vision">Visi</Label>
                    <textarea id="profil_vision" v-model="profilForm.vision" rows="2" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm" />
                    <InputError :message="profilForm.errors.vision" />
                </div>

                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <Label>Daftar Misi</Label>
                        <Button type="button" variant="outline" size="sm" @click="profilForm.missions.push('')">
                            <Plus class="mr-1 h-3.5 w-3.5" /> Tambah Misi
                        </Button>
                    </div>
                    <div v-for="(_, index) in profilForm.missions" :key="index" class="flex items-center gap-2">
                        <Input v-model="profilForm.missions[index]" placeholder="Poin misi..." />
                        <Button type="button" variant="ghost" size="sm" @click="profilForm.missions.splice(index, 1)">
                            <Trash2 class="h-4 w-4 text-destructive" />
                        </Button>
                    </div>
                </div>

                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <Label>Daftar Pengasuh / Pimpinan</Label>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="profilForm.caretakers.push({ name: '', role: '', bio: '', photo: null })"
                        >
                            <Plus class="mr-1 h-3.5 w-3.5" /> Tambah Pengasuh
                        </Button>
                    </div>

                    <div v-for="(caretaker, idx) in profilForm.caretakers" :key="idx" class="space-y-3 rounded-lg border bg-background p-4">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase text-muted-foreground">Pengasuh #{{ idx + 1 }}</span>
                            <Button type="button" variant="ghost" size="sm" @click="profilForm.caretakers.splice(idx, 1)">
                                <Trash2 class="h-4 w-4 text-destructive" />
                            </Button>
                        </div>
                        <div class="grid gap-3 md:grid-cols-2">
                            <div class="space-y-1">
                                <Label>Nama Pengasuh</Label>
                                <Input v-model="caretaker.name" required />
                            </div>
                            <div class="space-y-1">
                                <Label>Jabatan</Label>
                                <Input v-model="caretaker.role" placeholder="Pengasuh / Mudir Pondok" />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <Label>Profil Singkat</Label>
                            <textarea v-model="caretaker.bio" rows="2" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm" />
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <img
                                v-if="caretakerPreviews[idx] || caretaker.photo"
                                :src="caretakerPreviews[idx] || caretaker.photo || ''"
                                alt="Foto Pengasuh"
                                class="h-12 w-12 rounded-full border object-cover"
                            />
                            <input
                                :key="`caretaker-file-${idx}-${profilFileInputKey}`"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                class="text-xs"
                                @change="setCaretakerPhoto(idx, $event)"
                            />
                            <InputError :message="profilForm.errors[`caretaker_photos.${idx}`]" />
                        </div>
                    </div>
                </div>

                <div class="space-y-1.5">
                    <Label for="profil_legality">Legalitas & Izin Operasional</Label>
                    <textarea id="profil_legality" v-model="profilForm.legality" rows="2" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm" />
                    <InputError :message="profilForm.errors.legality" />
                </div>

                <div class="space-y-2">
                    <Label for="profil_image">Foto Halaman Profil (JPG/PNG/WebP maks 8 MB)</Label>
                    <img
                        v-if="profilImagePreview || (profil.image && !profilForm.remove_image && !profilStoredImageBroken)"
                        :src="profilImagePreview || profil.image || ''"
                        alt="Foto Profil"
                        class="h-32 w-auto rounded-lg border object-cover"
                        @error="profilStoredImageBroken = true"
                    />
                    <p
                        v-else-if="profil.image && !profilForm.remove_image && profilStoredImageBroken"
                        class="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:border-amber-700/50 dark:bg-amber-950/30 dark:text-amber-300"
                    >
                        File foto profil sebelumnya tidak ditemukan di server. Silakan pilih foto baru lalu klik "Simpan Profil".
                    </p>
                    <div class="flex flex-wrap items-center gap-4">
                        <input
                            :key="`profil-image-${profilFileInputKey}`"
                            id="profil_image"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="text-sm"
                            @change="setProfilImage"
                        />
                        <label v-if="profil.image && !profilImagePreview" class="flex items-center gap-2 text-xs text-muted-foreground">
                            <input v-model="profilForm.remove_image" type="checkbox" /> Hapus foto saat ini
                        </label>
                    </div>
                    <InputError :message="profilSizeWarning || profilForm.errors.image" />
                </div>

                <div
                    v-if="profilErrorMessages.length > 0 || flashError"
                    class="rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-xs text-destructive"
                >
                    <p class="font-semibold">Gagal menyimpan Profil:</p>
                    <ul class="mt-1 list-disc pl-4">
                        <li v-if="flashError">{{ flashError }}</li>
                        <li v-for="(msg, mIdx) in profilErrorMessages" :key="mIdx">{{ msg }}</li>
                    </ul>
                </div>

                <div class="flex items-center justify-end gap-3">
                    <span v-if="profilForm.recentlySuccessful" class="text-xs font-medium text-emerald-600 dark:text-emerald-400">
                        Perubahan Profil tersimpan.
                    </span>
                    <Button type="submit" :disabled="profilForm.processing">{{ profilForm.processing ? 'Menyimpan...' : 'Simpan Profil' }}</Button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
