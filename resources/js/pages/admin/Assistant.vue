<script setup lang="ts">
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { adminFetchJson } from '@/lib/adminFetch';
import { Head, Link } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CheckCircle2,
    ExternalLink,
    ImagePlus,
    LoaderCircle,
    Send,
    ShieldCheck,
    Sparkles,
    X,
} from 'lucide-vue-next';
import { computed, nextTick, ref } from 'vue';

interface ProposalCard {
    id: string;
    module: string;
    action_label: string;
    summary: string;
    before: Record<string, string>;
    after: Record<string, string>;
    warnings: string[];
    status?: 'pending' | 'applied' | 'discarded';
    result_message?: string;
    redirect_url?: string;
    applying?: boolean;
}

interface ChatMessage {
    id: string;
    role: 'user' | 'assistant';
    content: string;
    attachedMediaUrl?: string | null;
    proposals?: ProposalCard[];
}

const props = defineProps<{
    aiReady: boolean;
    providerModel: string;
    isSuperadmin: boolean;
    allowedModules: string[];
    permissions: string[];
}>();

const hasPerm = (perm: string) => props.isSuperadmin || props.permissions.includes(perm);

const starterPrompts = computed(() => {
    const prompts: Array<{ label: string; text: string }> = [];
    if (hasPerm('manage_posts')) {
        prompts.push({
            label: 'Catatan WA -> Draf Berita',
            text: 'Rapikan catatan berikut menjadi draf berita pengumuman pondok:\n',
        });
    }
    if (hasPerm('manage_videos')) {
        prompts.push({
            label: 'Tambah Video YouTube',
            text: 'Tambahkan video YouTube kegiatan pondok baru dengan judul "..." dan tautan https://youtube.com/...',
        });
    }
    if (hasPerm('manage_programs')) {
        prompts.push({
            label: 'Tambah / Ubah Jadwal Harian',
            text: 'Tampilkan daftar jadwal harian saat ini, lalu bantu saya tambahkan atau perbarui jadwal kegiatan santri.',
        });
    }
    if (hasPerm('manage_psb')) {
        prompts.push({
            label: 'Tambah FAQ PSB',
            text: 'Tambahkan FAQ pendaftaran santri baru mengenai ...',
        });
    }
    if (hasPerm('manage_pages')) {
        prompts.push({
            label: 'Ubah Slider Layanan Beranda',
            text: 'Tampilkan kartu Slider Layanan Utama saat ini, saya ingin mengubah tulisannya.',
        });
    }
    return prompts;
});

const messages = ref<ChatMessage[]>([
    {
        id: 'welcome',
        role: 'assistant',
        content:
            'Assalamualaikum. Saya siap membantu menyiapkan draf berita, jadwal kegiatan, FAQ PSB, video YouTube, dan teks beranda. Setiap perubahan tidak langsung disimpan sebelum Anda meninjau kartu pratinjau dan menekan Terapkan Perubahan.',
    },
]);

const inputMessage = ref('');
const sending = ref(false);
const errorBanner = ref<string | null>(null);
const attachedMediaUrl = ref<string | null>(null);
const uploadingMedia = ref(false);
const chatScrollRef = ref<HTMLElement | null>(null);

const scrollToBottom = async () => {
    await nextTick();
    if (chatScrollRef.value) {
        chatScrollRef.value.scrollTop = chatScrollRef.value.scrollHeight;
    }
};

const useStarterPrompt = (text: string) => {
    inputMessage.value = text;
};

const uploadAttachment = async (event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;

    if (file.size > 8 * 1024 * 1024) {
        errorBanner.value = 'Ukuran gambar melebihi 8 MB. Silakan pilih file yang lebih kecil.';
        return;
    }

    uploadingMedia.value = true;
    errorBanner.value = null;

    try {
        const body = new FormData();
        body.append('image', file);

        const res = await adminFetchJson<{ url?: string; message?: string }>(route('admin.media.upload', undefined, false), {
            formData: body,
        });

        const payload = res.data;
        if (!res.ok || !payload?.url) {
            throw new Error(payload?.message ?? 'Gagal mengunggah gambar.');
        }

        attachedMediaUrl.value = payload.url;
    } catch (err) {
        errorBanner.value = err instanceof Error ? err.message : 'Gagal mengunggah gambar.';
    } finally {
        uploadingMedia.value = false;
    }
};

const sendMessage = async () => {
    const text = inputMessage.value.trim();
    if (!text || sending.value || !props.aiReady) return;

    errorBanner.value = null;
    const mediaForTurn = attachedMediaUrl.value;

    const history = messages.value
        .filter((m) => m.id !== 'welcome')
        .slice(-10)
        .map((m) => ({ role: m.role, content: m.content }));

    messages.value.push({
        id: `u-${Date.now()}`,
        role: 'user',
        content: text,
        attachedMediaUrl: mediaForTurn,
    });

    inputMessage.value = '';
    attachedMediaUrl.value = null;
    sending.value = true;
    await scrollToBottom();

    try {
        const res = await adminFetchJson<{
            ok?: boolean;
            reply?: string;
            message?: string;
            proposals?: ProposalCard[];
        }>(route('admin.assistant.chat', undefined, false), {
            json: {
                message: text,
                attached_media_url: mediaForTurn,
                history,
            },
        });

        const payload = res.data;
        if (!res.ok || !payload?.ok) {
            throw new Error(payload?.message ?? 'Asisten AI gagal memproses permintaan.');
        }

        messages.value.push({
            id: `a-${Date.now()}`,
            role: 'assistant',
            content: payload.reply ?? '',
            proposals: (payload.proposals ?? []).map((p) => ({
                ...p,
                status: 'pending',
                applying: false,
            })),
        });
    } catch (err) {
        errorBanner.value = err instanceof Error ? err.message : 'Terjadi kesalahan saat menghubungi Asisten AI.';
    } finally {
        sending.value = false;
        await scrollToBottom();
    }
};

const applyProposal = async (proposal: ProposalCard) => {
    if (proposal.applying || proposal.status !== 'pending') return;
    proposal.applying = true;
    errorBanner.value = null;

    try {
        const res = await adminFetchJson<{ ok?: boolean; message?: string; redirect_url?: string }>(
            route('admin.assistant.apply', undefined, false),
            {
                json: { proposal_id: proposal.id },
            },
        );

        const payload = res.data;
        if (!res.ok || !payload?.ok) {
            throw new Error(payload?.message ?? 'Gagal menerapkan perubahan.');
        }

        proposal.status = 'applied';
        proposal.result_message = payload.message ?? 'Perubahan berhasil diterapkan.';
        proposal.redirect_url = payload.redirect_url;
    } catch (err) {
        errorBanner.value = err instanceof Error ? err.message : 'Gagal menerapkan perubahan.';
    } finally {
        proposal.applying = false;
    }
};

const discardProposal = async (proposal: ProposalCard) => {
    if (proposal.applying || proposal.status !== 'pending') return;
    proposal.status = 'discarded';

    try {
        await adminFetchJson(route('admin.assistant.discard', undefined, false), {
            json: { proposal_id: proposal.id },
        });
    } catch {
        // Ignore silent cleanup failure
    }
};

const onComposerKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        sendMessage();
    }
};
</script>

<template>
    <Head title="Asisten Konten AI" />

    <AppLayout :breadcrumbs="[{ title: 'Dasbor', href: '/admin' }, { title: 'Asisten Konten AI', href: '/admin/asisten' }]">
        <div class="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4 md:p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2">
                        <Sparkles class="h-5 w-5 text-primary" />
                        <h1 class="text-2xl font-bold tracking-tight">Asisten Konten AI</h1>
                    </div>
                    <p class="text-sm text-muted-foreground">
                        Kelola draf berita, video YouTube, jadwal kegiatan, FAQ, dan teks beranda memakai bahasa sehari-hari.
                    </p>
                </div>

                <div v-if="providerModel" class="flex items-center gap-2 rounded-full border bg-card px-3 py-1 text-xs text-muted-foreground">
                    <ShieldCheck class="h-3.5 w-3.5 text-emerald-600" />
                    <span>Model: {{ providerModel }}</span>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                <span class="font-medium text-foreground">Akses Anda:</span>
                <span v-for="mod in allowedModules" :key="mod" class="rounded-md border bg-card px-2 py-0.5">
                    {{ mod }}
                </span>
            </div>

            <div
                v-if="!aiReady"
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-500/40 bg-amber-500/10 p-4 text-sm text-amber-900 dark:text-amber-200"
            >
                <div class="space-y-0.5">
                    <p class="font-semibold">Asisten Konten AI belum diaktifkan</p>
                    <p class="text-xs opacity-90">
                        {{
                            isSuperadmin
                                ? 'Masukkan API Key provider pilihan Anda (misal Google Gemini atau OpenAI) di menu Pengaturan Situs.'
                                : 'Minta Superadmin untuk mengaktifkan dan memasang API Key AI di menu Pengaturan Situs.'
                        }}
                    </p>
                </div>
                <Link
                    v-if="isSuperadmin"
                    href="/admin/pengaturan#asisten-ai"
                    class="inline-flex items-center rounded-lg bg-primary px-3.5 py-2 text-xs font-semibold text-primary-foreground"
                >
                    Atur API Key AI
                </Link>
            </div>

            <div v-if="starterPrompts.length > 0 && aiReady" class="flex flex-wrap gap-2">
                <button
                    v-for="item in starterPrompts"
                    :key="item.label"
                    type="button"
                    @click="useStarterPrompt(item.text)"
                    class="rounded-full border bg-card px-3 py-1.5 text-xs font-medium transition-colors hover:border-primary/50 hover:bg-accent"
                >
                    {{ item.label }}
                </button>
            </div>

            <div
                ref="chatScrollRef"
                class="flex min-h-[340px] max-h-[55vh] flex-1 flex-col gap-4 overflow-y-auto rounded-xl border bg-card p-4 shadow-sm"
            >
                <div v-for="msg in messages" :key="msg.id" class="flex flex-col gap-2" :class="msg.role === 'user' ? 'items-end' : 'items-start'">
                    <div
                        class="max-w-[88%] rounded-2xl px-4 py-2.5 text-sm leading-relaxed whitespace-pre-wrap"
                        :class="
                            msg.role === 'user'
                                ? 'bg-primary text-primary-foreground'
                                : 'border bg-background text-foreground'
                        "
                    >
                        <div v-if="msg.attachedMediaUrl" class="mb-2 overflow-hidden rounded-lg border bg-white p-1">
                            <img :src="msg.attachedMediaUrl" alt="Lampiran gambar" class="max-h-36 w-auto rounded object-cover" />
                        </div>
                        {{ msg.content }}
                    </div>

                    <div
                        v-for="proposal in msg.proposals ?? []"
                        :key="proposal.id"
                        class="w-full max-w-2xl space-y-3 rounded-xl border bg-background p-4 shadow-sm"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="rounded bg-primary/10 px-2 py-0.5 text-[11px] font-bold uppercase tracking-wider text-primary">
                                    {{ proposal.module }}
                                </span>
                                <h3 class="mt-1 text-sm font-bold">{{ proposal.action_label }}</h3>
                            </div>
                            <span
                                v-if="proposal.status === 'applied'"
                                class="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 dark:text-emerald-300"
                            >
                                <CheckCircle2 class="h-3.5 w-3.5" /> Diterapkan
                            </span>
                            <span
                                v-else-if="proposal.status === 'discarded'"
                                class="rounded-full bg-muted px-2.5 py-0.5 text-xs text-muted-foreground"
                            >
                                Dibatalkan
                            </span>
                        </div>

                        <p class="text-xs text-muted-foreground">{{ proposal.summary }}</p>

                        <div class="grid gap-3 md:grid-cols-2">
                            <div class="space-y-1 rounded-lg border bg-muted/30 p-3 text-xs">
                                <p class="font-semibold uppercase tracking-wider text-muted-foreground">Sebelum</p>
                                <div v-for="(val, key) in proposal.before" :key="key">
                                    <span class="font-medium">{{ key }}:</span> {{ val }}
                                </div>
                            </div>
                            <div class="space-y-1 rounded-lg border border-emerald-500/30 bg-emerald-500/5 p-3 text-xs">
                                <p class="font-semibold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">Sesudah</p>
                                <div v-for="(val, key) in proposal.after" :key="key">
                                    <span class="font-medium">{{ key }}:</span> {{ val }}
                                </div>
                            </div>
                        </div>

                        <div
                            v-for="(warn, wIdx) in proposal.warnings"
                            :key="wIdx"
                            class="flex items-start gap-2 rounded-lg border border-amber-500/30 bg-amber-500/10 p-2.5 text-xs text-amber-900 dark:text-amber-200"
                        >
                            <AlertTriangle class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                            <span>{{ warn }}</span>
                        </div>

                        <div v-if="proposal.status === 'pending'" class="flex flex-wrap items-center justify-end gap-2 pt-1">
                            <Button type="button" variant="outline" size="sm" :disabled="proposal.applying" @click="discardProposal(proposal)">
                                Batalkan
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                class="bg-emerald-700 text-white hover:bg-emerald-800"
                                :disabled="proposal.applying"
                                @click="applyProposal(proposal)"
                            >
                                <LoaderCircle v-if="proposal.applying" class="mr-1.5 h-3.5 w-3.5 animate-spin" />
                                {{ proposal.applying ? 'Menyimpan...' : 'Terapkan Perubahan' }}
                            </Button>
                        </div>

                        <div
                            v-else-if="proposal.status === 'applied'"
                            class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-3 text-xs"
                        >
                            <span class="font-medium text-emerald-800 dark:text-emerald-200">{{ proposal.result_message }}</span>
                            <Link
                                v-if="proposal.redirect_url"
                                :href="proposal.redirect_url"
                                class="inline-flex items-center gap-1 font-semibold text-primary hover:underline"
                            >
                                <span>Buka Halaman Terkait</span>
                                <ExternalLink class="h-3.5 w-3.5" />
                            </Link>
                        </div>
                    </div>
                </div>

                <div v-if="sending" class="flex items-center gap-2 text-xs text-muted-foreground">
                    <LoaderCircle class="h-4 w-4 animate-spin" />
                    <span>Asisten sedang memeriksa data dan menyusun pratinjau...</span>
                </div>
            </div>

            <div v-if="errorBanner" class="rounded-lg border border-destructive/40 bg-destructive/10 px-4 py-2.5 text-xs text-destructive">
                {{ errorBanner }}
            </div>

            <form @submit.prevent="sendMessage" class="space-y-2 rounded-xl border bg-card p-3 shadow-sm">
                <div v-if="attachedMediaUrl" class="flex items-center gap-3 rounded-lg border bg-background p-2">
                    <img :src="attachedMediaUrl" alt="Lampiran siap dikirim" class="h-12 w-12 rounded object-cover" />
                    <span class="flex-1 truncate text-xs text-muted-foreground">Gambar terunggah: {{ attachedMediaUrl }}</span>
                    <button type="button" @click="attachedMediaUrl = null" class="rounded p-1 hover:bg-muted" aria-label="Hapus lampiran">
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <textarea
                    v-model="inputMessage"
                    rows="2"
                    :disabled="!aiReady || sending"
                    @keydown="onComposerKeydown"
                    placeholder="Tulis instruksi Anda di sini (contoh: Rapikan teks pengumuman ini jadi draf berita...)"
                    class="w-full resize-none rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-60"
                />

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label
                        v-if="hasPerm('manage_posts') || hasPerm('manage_pages')"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-medium hover:bg-accent"
                    >
                        <LoaderCircle v-if="uploadingMedia" class="h-3.5 w-3.5 animate-spin" />
                        <ImagePlus v-else class="h-3.5 w-3.5" />
                        <span>{{ uploadingMedia ? 'Mengunggah...' : 'Lampirkan Foto' }}</span>
                        <input
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="hidden"
                            :disabled="uploadingMedia || !aiReady"
                            @change="uploadAttachment"
                        />
                    </label>
                    <span v-else />

                    <Button type="submit" :disabled="!aiReady || sending || !inputMessage.trim()">
                        <LoaderCircle v-if="sending" class="mr-1.5 h-4 w-4 animate-spin" />
                        <Send v-else class="mr-1.5 h-4 w-4" />
                        <span>{{ sending ? 'Memproses...' : 'Kirim Instruksi' }}</span>
                    </Button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
