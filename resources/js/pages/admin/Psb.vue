<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { FileDown, Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

interface ScheduleRow {
    wave: string;
    period: string;
    note: string;
}

interface FeeRow {
    item: string;
    amount: string;
}

interface PeriodItem {
    id: number;
    year: string;
    is_active: boolean;
    is_open: boolean;
    show_banner: boolean;
    banner_image: string | null;
    schedule: ScheduleRow[] | null;
    requirements: string | null;
    fees: FeeRow[] | null;
    flow: string | null;
    brochure_path: string | null;
}

interface FaqItem {
    id: number;
    question: string;
    answer: string;
    sort_order: number;
}

const props = defineProps<{
    periods: PeriodItem[];
    faqs: FaqItem[];
}>();

const editingPeriodId = ref<number | null>(props.periods[0]?.id ?? null);
const currentPeriod = () => props.periods.find((p) => p.id === editingPeriodId.value) ?? null;

const periodForm = useForm({
    year: props.periods[0]?.year ?? '2027/2028',
    is_active: props.periods[0]?.is_active ?? true,
    is_open: props.periods[0]?.is_open ?? true,
    show_banner: props.periods[0]?.show_banner ?? true,
    banner_image: null as File | null,
    remove_banner: false,
    brochure: null as File | null,
    remove_brochure: false,
    schedule: (props.periods[0]?.schedule ?? [{ wave: '', period: '', note: '' }]).map((s) => ({
        wave: s.wave || '',
        period: s.period || '',
        note: s.note || '',
    })),
    requirements: props.periods[0]?.requirements ?? '',
    fees: (props.periods[0]?.fees ?? [{ item: '', amount: '' }]).map((f) => ({
        item: f.item || '',
        amount: f.amount || '',
    })),
    flow: props.periods[0]?.flow ?? '',
});

const selectPeriod = (p: PeriodItem) => {
    editingPeriodId.value = p.id;
    periodForm.year = p.year;
    periodForm.is_active = p.is_active;
    periodForm.is_open = p.is_open;
    periodForm.show_banner = p.show_banner;
    periodForm.banner_image = null;
    periodForm.remove_banner = false;
    periodForm.brochure = null;
    periodForm.remove_brochure = false;
    periodForm.schedule = (p.schedule ?? []).map((s) => ({ wave: s.wave || '', period: s.period || '', note: s.note || '' }));
    periodForm.requirements = p.requirements ?? '';
    periodForm.fees = (p.fees ?? []).map((f) => ({ item: f.item || '', amount: f.amount || '' }));
    periodForm.flow = p.flow ?? '';
    periodForm.clearErrors();
};

const startNewPeriod = () => {
    editingPeriodId.value = null;
    periodForm.reset();
    periodForm.year = '';
    periodForm.is_active = false;
    periodForm.is_open = true;
    periodForm.show_banner = true;
    periodForm.schedule = [{ wave: 'Gelombang 1', period: '', note: '' }];
    periodForm.fees = [{ item: 'Biaya Pendaftaran', amount: '' }];
    periodForm.clearErrors();
};

const submitPeriod = () => {
    if (editingPeriodId.value) {
        periodForm.post(route('admin.psb.periods.update', editingPeriodId.value), {
            forceFormData: true,
            preserveScroll: true,
        });
    } else {
        periodForm.post(route('admin.psb.periods.store'), {
            forceFormData: true,
            preserveScroll: true,
        });
    }
};

const deletePeriod = (p: PeriodItem) => {
    if (confirm(`Hapus periode PSB ${p.year}?`)) {
        router.delete(route('admin.psb.periods.destroy', p.id), { preserveScroll: true });
    }
};

const editingFaqId = ref<number | null>(null);
const faqForm = useForm({
    question: '',
    answer: '',
    sort_order: 1,
});

const resetFaq = () => {
    editingFaqId.value = null;
    faqForm.reset();
    faqForm.sort_order = 1;
    faqForm.clearErrors();
};

const editFaq = (f: FaqItem) => {
    editingFaqId.value = f.id;
    faqForm.question = f.question;
    faqForm.answer = f.answer;
    faqForm.sort_order = f.sort_order;
    faqForm.clearErrors();
};

const submitFaq = () => {
    if (editingFaqId.value) {
        faqForm.put(route('admin.psb.faqs.update', editingFaqId.value), {
            preserveScroll: true,
            onSuccess: () => resetFaq(),
        });
    } else {
        faqForm.post(route('admin.psb.faqs.store'), {
            preserveScroll: true,
            onSuccess: () => resetFaq(),
        });
    }
};

const deleteFaq = (f: FaqItem) => {
    if (confirm(`Hapus FAQ "${f.question}"?`)) {
        router.delete(route('admin.psb.faqs.destroy', f.id), { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Kelola PSB & FAQ" />

    <AppLayout :breadcrumbs="[{ title: 'Dasbor', href: '/admin' }, { title: 'PSB & FAQ', href: '/admin/psb' }]">
        <div class="mx-auto w-full max-w-6xl space-y-8 p-4 md:p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight">Info PSB & FAQ Pendaftaran</h1>
                    <p class="text-sm text-muted-foreground">Atur status buka/tutup PSB, banner beranda, jadwal, biaya, brosur PDF, dan FAQ.</p>
                </div>
                <Button type="button" variant="outline" @click="startNewPeriod">
                    <Plus class="mr-1.5 h-4 w-4" /> Periode Baru
                </Button>
            </div>

            <div class="flex flex-wrap gap-2">
                <div
                    v-for="p in periods"
                    :key="p.id"
                    class="flex items-center gap-2 rounded-lg border px-3 py-2 text-sm"
                    :class="editingPeriodId === p.id ? 'border-primary bg-accent' : 'bg-card'"
                >
                    <button type="button" @click="selectPeriod(p)" class="font-medium">
                        Tahun {{ p.year }}
                        <span v-if="p.is_active" class="ml-1 rounded bg-primary px-1.5 py-0.5 text-[10px] text-primary-foreground">Aktif</span>
                        <span class="ml-1 text-xs text-muted-foreground">({{ p.is_open ? 'Dibuka' : 'Ditutup' }})</span>
                    </button>
                    <button v-if="periods.length > 1" type="button" @click="deletePeriod(p)" class="text-destructive">
                        <Trash2 class="h-3.5 w-3.5" />
                    </button>
                </div>
            </div>

            <form @submit.prevent="submitPeriod" class="space-y-5 rounded-xl border bg-card p-5 shadow-sm">
                <h2 class="text-lg font-semibold">{{ editingPeriodId ? `Edit Periode ${periodForm.year}` : 'Tambah Periode PSB Baru' }}</h2>

                <div class="grid gap-4 md:grid-cols-4">
                    <div class="space-y-1.5">
                        <Label for="psb_year">Tahun Ajaran</Label>
                        <Input id="psb_year" v-model="periodForm.year" placeholder="2027/2028" required />
                        <InputError :message="periodForm.errors.year" />
                    </div>
                    <label class="flex items-center gap-2 pt-6 text-sm">
                        <input v-model="periodForm.is_active" type="checkbox" /> Jadikan periode aktif
                    </label>
                    <label class="flex items-center gap-2 pt-6 text-sm">
                        <input v-model="periodForm.is_open" type="checkbox" /> Pendaftaran dibuka
                    </label>
                    <label class="flex items-center gap-2 pt-6 text-sm">
                        <input v-model="periodForm.show_banner" type="checkbox" /> Tampilkan banner beranda
                    </label>
                </div>

                <div class="grid gap-5 md:grid-cols-2">
                    <div class="space-y-2">
                        <Label>Banner PSB (JPG/PNG/WebP maks 2 MB)</Label>
                        <img
                            v-if="currentPeriod()?.banner_image && !periodForm.remove_banner"
                            :src="currentPeriod()?.banner_image!"
                            alt="Banner PSB"
                            class="h-28 w-auto rounded border object-cover"
                        />
                        <input
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="block text-sm"
                            @change="periodForm.banner_image = ($event.target as HTMLInputElement).files?.[0] ?? null"
                        />
                        <label v-if="currentPeriod()?.banner_image" class="flex items-center gap-2 text-xs text-muted-foreground">
                            <input v-model="periodForm.remove_banner" type="checkbox" /> Hapus banner
                        </label>
                        <InputError :message="periodForm.errors.banner_image" />
                    </div>

                    <div class="space-y-2">
                        <Label>Brosur PSB (PDF maks 5 MB)</Label>
                        <div v-if="currentPeriod()?.brochure_path && !periodForm.remove_brochure" class="flex items-center gap-2 text-sm">
                            <a :href="currentPeriod()?.brochure_path!" target="_blank" class="inline-flex items-center gap-1 text-primary underline dark:text-[#F59A9D]">
                                <FileDown class="h-4 w-4" /> Lihat Brosur Saat Ini
                            </a>
                        </div>
                        <input
                            type="file"
                            accept="application/pdf"
                            class="block text-sm"
                            @change="periodForm.brochure = ($event.target as HTMLInputElement).files?.[0] ?? null"
                        />
                        <label v-if="currentPeriod()?.brochure_path" class="flex items-center gap-2 text-xs text-muted-foreground">
                            <input v-model="periodForm.remove_brochure" type="checkbox" /> Hapus brosur
                        </label>
                        <InputError :message="periodForm.errors.brochure" />
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <Label>Jadwal Gelombang Pendaftaran</Label>
                        <Button type="button" variant="outline" size="sm" @click="periodForm.schedule.push({ wave: '', period: '', note: '' })">
                            <Plus class="mr-1 h-3.5 w-3.5" /> Tambah Gelombang
                        </Button>
                    </div>
                    <div v-for="(row, i) in periodForm.schedule" :key="i" class="grid gap-2 md:grid-cols-4">
                        <Input v-model="row.wave" placeholder="Gelombang 1" required />
                        <Input v-model="row.period" placeholder="Januari - Maret 2027" required />
                        <Input v-model="row.note" placeholder="Catatan (opsional)" />
                        <Button type="button" variant="ghost" size="sm" @click="periodForm.schedule.splice(i, 1)">
                            <Trash2 class="h-4 w-4 text-destructive" />
                        </Button>
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <Label>Rincian Biaya</Label>
                        <Button type="button" variant="outline" size="sm" @click="periodForm.fees.push({ item: '', amount: '' })">
                            <Plus class="mr-1 h-3.5 w-3.5" /> Tambah Komponen Biaya
                        </Button>
                    </div>
                    <div v-for="(row, i) in periodForm.fees" :key="i" class="grid gap-2 md:grid-cols-3">
                        <Input v-model="row.item" placeholder="Nama Komponen" required />
                        <Input v-model="row.amount" placeholder="Rp 250.000" required />
                        <Button type="button" variant="ghost" size="sm" @click="periodForm.fees.splice(i, 1)">
                            <Trash2 class="h-4 w-4 text-destructive" />
                        </Button>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label>Persyaratan Pendaftaran</Label>
                        <textarea v-model="periodForm.requirements" rows="4" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm" />
                        <InputError :message="periodForm.errors.requirements" />
                    </div>
                    <div class="space-y-1.5">
                        <Label>Alur Pendaftaran</Label>
                        <textarea v-model="periodForm.flow" rows="4" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm" />
                        <InputError :message="periodForm.errors.flow" />
                    </div>
                </div>

                <div class="flex justify-end">
                    <Button type="submit" :disabled="periodForm.processing">{{ periodForm.processing ? 'Menyimpan...' : 'Simpan Info PSB' }}</Button>
                </div>
            </form>

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="space-y-3 lg:col-span-2">
                    <h2 class="text-lg font-semibold">FAQ Pendaftaran (PSB)</h2>
                    <div v-for="faq in faqs" :key="faq.id" class="flex items-start justify-between gap-4 rounded-xl border bg-card p-4 shadow-sm">
                        <div>
                            <span class="text-xs text-muted-foreground">Urutan #{{ faq.sort_order }}</span>
                            <h3 class="font-semibold">{{ faq.question }}</h3>
                            <p class="mt-1 text-sm text-muted-foreground">{{ faq.answer }}</p>
                        </div>
                        <div class="flex shrink-0 gap-1">
                            <Button variant="ghost" size="sm" @click="editFaq(faq)"><Pencil class="h-4 w-4" /></Button>
                            <Button variant="ghost" size="sm" class="text-destructive" @click="deleteFaq(faq)"><Trash2 class="h-4 w-4" /></Button>
                        </div>
                    </div>
                </div>

                <form @submit.prevent="submitFaq" class="space-y-3 rounded-xl border bg-card p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <h3 class="font-semibold">{{ editingFaqId ? 'Edit FAQ' : 'Tambah FAQ' }}</h3>
                        <Button v-if="editingFaqId" type="button" variant="ghost" size="sm" @click="resetFaq">
                            <Plus class="mr-1 h-3.5 w-3.5" /> Baru
                        </Button>
                    </div>
                    <div class="space-y-1">
                        <Label>Pertanyaan</Label>
                        <Input v-model="faqForm.question" required />
                        <InputError :message="faqForm.errors.question" />
                    </div>
                    <div class="space-y-1">
                        <Label>Jawaban</Label>
                        <textarea v-model="faqForm.answer" rows="3" required class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm" />
                        <InputError :message="faqForm.errors.answer" />
                    </div>
                    <div class="space-y-1">
                        <Label>Urutan</Label>
                        <Input v-model.number="faqForm.sort_order" type="number" min="0" required />
                    </div>
                    <Button type="submit" class="w-full" :disabled="faqForm.processing">
                        {{ faqForm.processing ? 'Menyimpan...' : editingFaqId ? 'Perbarui FAQ' : 'Tambah FAQ' }}
                    </Button>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
