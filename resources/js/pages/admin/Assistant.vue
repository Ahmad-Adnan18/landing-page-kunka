<script setup lang="ts">
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { adminFetchJson } from '@/lib/adminFetch';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    ArrowUp,
    CheckCircle2,
    ExternalLink,
    FileText,
    ImagePlus,
    LoaderCircle,
    Menu,
    MessageSquare,
    Paperclip,
    Plug,
    Plus,
    ShieldCheck,
    Sparkles,
    Trash2,
    X,
} from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

interface ProposalCard {
    id: string;
    module: string;
    action_label: string;
    summary: string;
    before: Record<string, string>;
    after: Record<string, string>;
    warnings: string[];
    status?: 'pending' | 'applied' | 'discarded' | 'expired';
    result_message?: string;
    redirect_url?: string;
    applying?: boolean;
}

interface ChatMessage {
    id: string;
    role: 'user' | 'assistant';
    content: string;
    attachedMediaUrl?: string | null;
    attachedMediaUrls?: string[];
    proposals?: ProposalCard[];
}

interface ExtractedDocument {
    filename: string;
    title: string;
    cover_url: string | null;
    extracted_images_count: number;
    content: string;
}

interface ChatThreadSummary {
    id: number;
    title: string;
    updated_label: string;
}

interface InlineToken {
    type: 'text' | 'bold' | 'code';
    text: string;
}

const props = defineProps<{
    aiReady: boolean;
    providerModel: string;
    isSuperadmin: boolean;
    allowedModules: string[];
    permissions: string[];
    threads?: ChatThreadSummary[];
    activeThreadId?: number | null;
    initialMessages?: ChatMessage[];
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
    if (prompts.length === 0) {
        prompts.push(
            {
                label: 'Susun Draf Pengumuman',
                text: 'Bantu saya menyusun draf pengumuman resmi pondok pesantren mengenai:\n',
            },
            {
                label: 'Ide Konten & Redaksi',
                text: 'Buatkan kerangka tulisan kegiatan pondok pesantren dengan gaya bahasa yang sopan dan informatif.',
            },
        );
    }
    return prompts;
});

const welcomeMessage: ChatMessage = {
    id: 'welcome',
    role: 'assistant',
    content:
        props.allowedModules.length > 0
            ? 'Assalamualaikum. Saya siap membantu menyiapkan draf berita, program pendidikan, jadwal kegiatan, FAQ PSB, video YouTube, dan teks beranda/profil. Setiap perubahan selalu menampilkan kartu pratinjau sebelum disimpan.'
            : 'Assalamualaikum. Anda sedang berada di mode Konsultasi & Draf Teks Asisten AI. Silakan sampaikan kebutuhan penulisan pengumuman, ide konten, atau pertanyaan pondok untuk saya bantu susunkan drafnya.',
};

const toRelativePath = (url?: string): string | undefined => {
    if (!url) return undefined;
    try {
        const parsed = new URL(url, window.location.origin);
        return `${parsed.pathname}${parsed.search}${parsed.hash}`;
    } catch {
        return url.startsWith('/') ? url : `/${url}`;
    }
};

const hydrateMessages = (saved?: ChatMessage[]): ChatMessage[] => {
    if (!saved || saved.length === 0) {
        return [welcomeMessage];
    }

    return saved.map((msg) => ({
        ...msg,
        proposals: (msg.proposals ?? []).map((p) => ({
            ...p,
            redirect_url: toRelativePath(p.redirect_url),
            applying: false,
        })),
    }));
};

/**
 * Tokenize simple inline markdown (**bold**, `code`) without v-html for safe rendering.
 */
const parseInlineTokens = (content: string): InlineToken[] => {
    const tokens: InlineToken[] = [];
    const regex = /(\*\*[^*\n]+\*\*|`[^`\n]+`)/g;
    let lastIndex = 0;
    let match: RegExpExecArray | null;

    while ((match = regex.exec(content)) !== null) {
        if (match.index > lastIndex) {
            tokens.push({ type: 'text', text: content.slice(lastIndex, match.index) });
        }

        const matched = match[0];
        if (matched.startsWith('**') && matched.endsWith('**')) {
            tokens.push({ type: 'bold', text: matched.slice(2, -2) });
        } else if (matched.startsWith('`') && matched.endsWith('`')) {
            tokens.push({ type: 'code', text: matched.slice(1, -1) });
        }

        lastIndex = regex.lastIndex;
    }

    if (lastIndex < content.length) {
        tokens.push({ type: 'text', text: content.slice(lastIndex) });
    }

    return tokens;
};

const threadList = ref<ChatThreadSummary[]>([...(props.threads ?? [])]);
const currentThreadId = ref<number | null>(props.activeThreadId ?? null);
const messages = ref<ChatMessage[]>(hydrateMessages(props.initialMessages));

const activeThreadTitle = computed(() => threadList.value.find((t) => t.id === currentThreadId.value)?.title ?? 'Obrolan Baru');

const historyOpen = ref(true);
const mobileDrawerOpen = ref(false);
const inputMessage = ref('');
const textareaRef = ref<HTMLTextAreaElement | null>(null);
const sending = ref(false);
const errorBanner = ref<string | null>(null);
const attachedMediaUrls = ref<string[]>([]);
const uploadingMedia = ref(false);
const attachedDocuments = ref<ExtractedDocument[]>([]);
const uploadingDocument = ref(false);
const attachMenuOpen = ref(false);
const attachMenuContainerRef = ref<HTMLElement | null>(null);
const mediaInputRef = ref<HTMLInputElement | null>(null);
const documentInputRef = ref<HTMLInputElement | null>(null);
const chatScrollRef = ref<HTMLElement | null>(null);
const composerRef = ref<HTMLElement | null>(null);
const composerHeight = ref(0);
let composerResizeObserver: ResizeObserver | null = null;

const canUploadImages = computed(() => hasPerm('manage_posts') || hasPerm('manage_pages'));
const isUploadingAttachment = computed(() => uploadingMedia.value || uploadingDocument.value);

const toggleAttachMenu = () => {
    if (!props.aiReady || isUploadingAttachment.value) return;
    attachMenuOpen.value = !attachMenuOpen.value;
};

const triggerMediaPicker = () => {
    attachMenuOpen.value = false;
    mediaInputRef.value?.click();
};

const triggerDocumentPicker = () => {
    attachMenuOpen.value = false;
    documentInputRef.value?.click();
};

const removeMediaAttachment = (index: number) => {
    attachedMediaUrls.value.splice(index, 1);
};

const removeDocumentAttachment = (index: number) => {
    attachedDocuments.value.splice(index, 1);
};

const handleDocumentPointerDown = (event: MouseEvent) => {
    if (!attachMenuOpen.value) return;
    const container = attachMenuContainerRef.value;
    if (container && !container.contains(event.target as Node)) {
        attachMenuOpen.value = false;
    }
};

const handleDocumentKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && attachMenuOpen.value) {
        attachMenuOpen.value = false;
    }
};

watch(
    () => [props.threads, props.activeThreadId, props.initialMessages] as const,
    ([nextThreads, nextThreadId, nextMessages]) => {
        threadList.value = [...(nextThreads ?? [])];
        currentThreadId.value = nextThreadId ?? null;
        messages.value = hydrateMessages(nextMessages);
        scrollToBottom();
    },
);

const scrollToBottom = async () => {
    await nextTick();
    if (chatScrollRef.value) {
        chatScrollRef.value.scrollTop = chatScrollRef.value.scrollHeight;
    }
};

/**
 * Composer melayang di atas daftar pesan, jadi tinggi aslinya dipakai sebagai
 * padding bawah area scroll agar pesan terakhir tidak tertutup kolom input.
 */
const syncComposerHeight = () => {
    composerHeight.value = composerRef.value?.offsetHeight ?? 0;
};

const autoResizeTextarea = () => {
    const el = textareaRef.value;
    if (!el) return;
    el.style.height = 'auto';
    el.style.height = `${Math.min(el.scrollHeight, 160)}px`;
};

const useStarterPrompt = async (text: string) => {
    inputMessage.value = text;
    await nextTick();
    autoResizeTextarea();
    textareaRef.value?.focus();
};

const toggleHistoryPanel = () => {
    if (window.innerWidth < 768) {
        mobileDrawerOpen.value = !mobileDrawerOpen.value;
    } else {
        historyOpen.value = !historyOpen.value;
    }
};

/**
 * Navigasi kembali khusus mobile, karena bottom nav disembunyikan di halaman ini.
 * Fallback ke dasbor admin bila halaman dibuka langsung (tanpa riwayat).
 */
const goBack = () => {
    if (window.history.length > 1) {
        window.history.back();
        return;
    }

    router.visit(route('admin.dashboard', undefined, false));
};

const startNewChat = () => {
    if (sending.value) return;
    mobileDrawerOpen.value = false;
    currentThreadId.value = null;
    messages.value = [welcomeMessage];
    attachedMediaUrls.value = [];
    attachedDocuments.value = [];
    errorBanner.value = null;
    router.get(route('admin.assistant.index', { new: 1 }, false), {}, { preserveState: false, replace: true });
};

const selectThread = (threadId: number) => {
    if (sending.value || threadId === currentThreadId.value) {
        mobileDrawerOpen.value = false;
        return;
    }
    mobileDrawerOpen.value = false;
    router.get(route('admin.assistant.index', { thread: threadId }, false), {}, { preserveScroll: true });
};

const deleteThread = async (threadId: number) => {
    if (sending.value) return;
    errorBanner.value = null;

    try {
        await adminFetchJson(route('admin.assistant.reset', undefined, false), {
            json: { thread_id: threadId },
        });
        threadList.value = threadList.value.filter((t) => t.id !== threadId);

        if (currentThreadId.value === threadId) {
            currentThreadId.value = null;
            messages.value = [welcomeMessage];
            const nextThread = threadList.value[0];
            if (nextThread) {
                selectThread(nextThread.id);
            }
        }
    } catch (err) {
        errorBanner.value = err instanceof Error ? err.message : 'Gagal menghapus riwayat obrolan.';
    }
};

const uploadAttachment = async (event: Event) => {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);
    input.value = '';
    if (files.length === 0) return;

    const remainingSlots = Math.max(0, 10 - attachedMediaUrls.value.length);
    if (remainingSlots === 0) {
        errorBanner.value = 'Maksimal 10 gambar dapat dilampirkan dalam satu pesan.';
        return;
    }

    const selectedFiles = files.slice(0, remainingSlots);
    if (files.length > remainingSlots) {
        errorBanner.value = 'Sebagian gambar dilewati karena batas maksimal adalah 10 gambar per pesan.';
    } else {
        errorBanner.value = null;
    }

    uploadingMedia.value = true;

    try {
        for (const file of selectedFiles) {
            if (file.size > 8 * 1024 * 1024) {
                errorBanner.value = `Ukuran gambar "${file.name}" melebihi 8 MB.`;
                continue;
            }

            const body = new FormData();
            body.append('image', file);

            const res = await adminFetchJson<{ url?: string; message?: string }>(route('admin.media.upload', undefined, false), {
                formData: body,
            });

            const payload = res.data;
            if (!res.ok || !payload?.url) {
                throw new Error(payload?.message ?? `Gagal mengunggah gambar "${file.name}".`);
            }

            if (!attachedMediaUrls.value.includes(payload.url)) {
                attachedMediaUrls.value.push(payload.url);
            }
        }
    } catch (err) {
        errorBanner.value = err instanceof Error ? err.message : 'Gagal mengunggah gambar.';
    } finally {
        uploadingMedia.value = false;
    }
};

const uploadDocumentAttachment = async (event: Event) => {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);
    input.value = '';
    if (files.length === 0) return;

    const remainingSlots = Math.max(0, 5 - attachedDocuments.value.length);
    if (remainingSlots === 0) {
        errorBanner.value = 'Maksimal 5 dokumen dapat dilampirkan dalam satu pesan.';
        return;
    }

    const selectedFiles = files.slice(0, remainingSlots);
    if (files.length > remainingSlots) {
        errorBanner.value = 'Sebagian dokumen dilewati karena batas maksimal adalah 5 dokumen per pesan.';
    } else {
        errorBanner.value = null;
    }

    uploadingDocument.value = true;

    try {
        for (const file of selectedFiles) {
            if (file.size > 10 * 1024 * 1024) {
                errorBanner.value = `Ukuran dokumen "${file.name}" melebihi 10 MB.`;
                continue;
            }

            const body = new FormData();
            body.append('document', file);

            const res = await adminFetchJson<{
                ok?: boolean;
                message?: string;
                filename?: string;
                title?: string;
                cover_url?: string | null;
                extracted_images_count?: number;
                content?: string;
            }>(route('admin.assistant.document.extract', undefined, false), {
                formData: body,
            });

            const payload = res.data;
            if (!res.ok || !payload?.ok || !payload.content) {
                throw new Error(payload?.message ?? `Gagal membaca dokumen "${file.name}".`);
            }

            attachedDocuments.value.push({
                filename: payload.filename ?? file.name,
                title: payload.title ?? '',
                cover_url: payload.cover_url ?? null,
                extracted_images_count: payload.extracted_images_count ?? 0,
                content: payload.content,
            });
        }
    } catch (err) {
        errorBanner.value = err instanceof Error ? err.message : 'Gagal membaca dokumen.';
    } finally {
        uploadingDocument.value = false;
    }
};

const sendMessage = async () => {
    const rawText = inputMessage.value.trim();
    const docsForTurn = [...attachedDocuments.value];
    const mediaForTurnList = [...attachedMediaUrls.value];
    const text =
        rawText ||
        (docsForTurn.length > 0
            ? 'Tolong baca, rapikan, dan proses dokumen terlampir ini.'
            : mediaForTurnList.length > 0
              ? 'Tolong gunakan atau proses gambar terlampir ini.'
              : '');
    if (!text || sending.value || !props.aiReady) return;

    errorBanner.value = null;
    const primaryMediaForTurn = mediaForTurnList[0] ?? docsForTurn[0]?.cover_url ?? null;
    const bubbleMediaUrls = mediaForTurnList.length > 0 ? mediaForTurnList : primaryMediaForTurn ? [primaryMediaForTurn] : [];

    const history = messages.value
        .filter((m) => m.id !== 'welcome')
        .slice(-10)
        .map((m) => {
            const proposalSummary = (m.proposals ?? [])
                .map((p) => `[Pratinjau ${p.action_label}: ${p.summary} (${p.status ?? 'pending'})]`)
                .join(' ');
            const combined = proposalSummary ? `${m.content}\n${proposalSummary}` : m.content;

            return {
                role: m.role,
                content: combined.slice(0, 2000),
            };
        });

    const docLabel = docsForTurn.map((d) => d.filename).join(', ');
    messages.value.push({
        id: `u-${Date.now()}`,
        role: 'user',
        content: docsForTurn.length > 0 ? `[Lampiran dokumen: ${docLabel}]\n${text}` : text,
        attachedMediaUrl: primaryMediaForTurn,
        attachedMediaUrls: bubbleMediaUrls,
    });

    inputMessage.value = '';
    attachedMediaUrls.value = [];
    attachedDocuments.value = [];
    await nextTick();
    autoResizeTextarea();
    sending.value = true;
    await scrollToBottom();

    try {
        const res = await adminFetchJson<{
            ok?: boolean;
            thread?: ChatThreadSummary;
            reply?: string;
            message?: string;
            proposals?: ProposalCard[];
        }>(route('admin.assistant.chat', undefined, false), {
            json: {
                thread_id: currentThreadId.value,
                message: text,
                attached_media_url: primaryMediaForTurn,
                attached_media_urls: mediaForTurnList,
                attached_documents: docsForTurn.map((doc) => ({
                    filename: doc.filename,
                    title: doc.title,
                    cover_url: doc.cover_url,
                    content: doc.content,
                })),
                history,
            },
        });

        const payload = res.data;
        if (!res.ok || !payload?.ok) {
            throw new Error(payload?.message ?? 'Asisten AI gagal memproses permintaan.');
        }

        if (payload.thread) {
            currentThreadId.value = payload.thread.id;
            const remaining = threadList.value.filter((t) => t.id !== payload.thread!.id);
            threadList.value = [payload.thread, ...remaining];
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
        proposal.redirect_url = toRelativePath(payload.redirect_url);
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

onMounted(() => {
    if (messages.value.length > 1) {
        scrollToBottom();
    }
    document.addEventListener('pointerdown', handleDocumentPointerDown);
    document.addEventListener('keydown', handleDocumentKeydown);

    syncComposerHeight();
    if (composerRef.value && typeof ResizeObserver !== 'undefined') {
        composerResizeObserver = new ResizeObserver(() => syncComposerHeight());
        composerResizeObserver.observe(composerRef.value);
    }
    window.addEventListener('resize', syncComposerHeight);
});

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', handleDocumentPointerDown);
    document.removeEventListener('keydown', handleDocumentKeydown);

    composerResizeObserver?.disconnect();
    composerResizeObserver = null;
    window.removeEventListener('resize', syncComposerHeight);
});
</script>

<template>
    <Head title="Asisten Konten AI" />

    <AppLayout
        :hide-mobile-nav="true"
        :breadcrumbs="[
            { title: 'Dasbor', href: '/admin' },
            { title: 'Asisten Konten AI', href: '/admin/asisten' },
        ]"
    >
        <div
            class="relative flex h-[calc(100dvh-4.1rem-env(safe-area-inset-bottom))] w-full overflow-hidden bg-background text-foreground md:h-[calc(100dvh-4.1rem)]"
        >
            <!-- Mobile History Drawer Backdrop -->
            <div v-if="mobileDrawerOpen" class="fixed inset-0 z-40 bg-black/50 md:hidden" @click="mobileDrawerOpen = false" />

            <!-- Slim Collapsible Conversation History Panel (solid surface, neutral high-contrast in light & dark mode) -->
            <aside
                class="z-50 flex h-full shrink-0 flex-col border-r border-border bg-card transition-all duration-200 ease-in-out dark:bg-zinc-900"
                :class="[
                    mobileDrawerOpen ? 'fixed inset-y-0 left-0 w-72 max-w-[82vw] shadow-2xl md:static md:shadow-none' : 'hidden md:flex',
                    historyOpen ? 'md:w-64' : 'md:w-0 md:overflow-hidden md:border-r-0',
                ]"
            >
                <div class="flex items-center justify-between gap-2 border-b border-border p-3">
                    <Button type="button" variant="outline" size="sm" @click="startNewChat" class="flex-1 justify-start gap-2 text-xs font-semibold">
                        <Plus class="h-3.5 w-3.5 text-emerald-600 dark:text-emerald-400" />
                        <span>Obrolan Baru</span>
                    </Button>
                    <button
                        type="button"
                        @click="mobileDrawerOpen = false"
                        class="rounded-md p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground md:hidden"
                        aria-label="Tutup riwayat obrolan"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto px-2 py-3">
                    <p class="px-2 pb-2 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground dark:text-zinc-400">
                        Riwayat Percakapan
                    </p>

                    <div v-if="threadList.length === 0" class="px-2 py-4 text-xs text-muted-foreground dark:text-zinc-400">
                        Belum ada percakapan tersimpan.
                    </div>

                    <div v-else class="space-y-1">
                        <div
                            v-for="item in threadList"
                            :key="item.id"
                            class="group flex items-center gap-1 rounded-lg px-2.5 py-2 text-xs transition"
                            :class="
                                item.id === currentThreadId
                                    ? 'bg-secondary font-semibold text-foreground ring-1 ring-border dark:bg-zinc-800 dark:text-zinc-100 dark:ring-zinc-700'
                                    : 'text-muted-foreground hover:bg-muted/70 hover:text-foreground dark:text-zinc-400 dark:hover:bg-zinc-800/60 dark:hover:text-zinc-100'
                            "
                        >
                            <button
                                type="button"
                                @click="selectThread(item.id)"
                                class="flex min-w-0 flex-1 cursor-pointer select-none items-center gap-2 text-left [&_*]:cursor-pointer"
                            >
                                <MessageSquare class="h-3.5 w-3.5 shrink-0 opacity-75" />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate">{{ item.title }}</p>
                                    <p class="text-[10px] opacity-70">{{ item.updated_label }}</p>
                                </div>
                            </button>
                            <button
                                type="button"
                                @click.stop="deleteThread(item.id)"
                                class="rounded p-1 opacity-70 transition hover:bg-destructive/10 hover:text-destructive md:opacity-0 md:group-hover:opacity-100"
                                title="Hapus percakapan"
                                aria-label="Hapus percakapan"
                            >
                                <Trash2 class="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </div>
                </div>
            </aside>

            <!-- Main Chat Area -->
            <div class="relative flex min-w-0 flex-1 flex-col">
                <!-- Minimalist Sub-Header (no redundant page title/profile) -->
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border/80 bg-card/60 px-3 py-2.5 md:px-5">
                    <div class="flex min-w-0 items-center gap-2">
                        <button
                            type="button"
                            @click="goBack"
                            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-muted-foreground transition hover:bg-muted hover:text-foreground md:hidden"
                            title="Kembali ke halaman sebelumnya"
                            aria-label="Kembali ke halaman sebelumnya"
                        >
                            <ArrowLeft class="h-4 w-4" />
                        </button>
                        <button
                            type="button"
                            @click="toggleHistoryPanel"
                            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-muted-foreground transition hover:bg-muted hover:text-foreground"
                            title="Buka / tutup riwayat obrolan"
                            aria-label="Buka atau tutup riwayat obrolan"
                            aria-haspopup="dialog"
                        >
                            <Menu class="h-4 w-4" />
                        </button>
                        <span class="truncate text-xs font-medium text-muted-foreground">
                            {{ activeThreadTitle }}
                        </span>
                    </div>

                    <div class="flex items-center gap-2">
                        <Link
                            href="/admin/panduan-mcp"
                            class="inline-flex items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1 text-xs font-medium text-muted-foreground transition hover:border-foreground/30 hover:text-foreground"
                            title="Panduan menghubungkan ke Claude / ChatGPT via MCP"
                        >
                            <Plug class="h-3.5 w-3.5" />
                            <span class="hidden sm:inline">MCP Docs</span>
                        </Link>
                        <Link
                            v-if="providerModel && isSuperadmin"
                            href="/admin/pengaturan#asisten-ai"
                            class="inline-flex items-center gap-1.5 rounded-full border border-border bg-background px-2.5 py-1 text-xs text-muted-foreground transition hover:border-foreground/30 hover:text-foreground"
                            title="Ubah model / API Key di Pengaturan Situs"
                        >
                            <ShieldCheck class="h-3.5 w-3.5 shrink-0 text-emerald-600 dark:text-emerald-400" />
                            <span class="max-w-[125px] truncate sm:max-w-xs">{{ providerModel }}</span>
                        </Link>
                        <div
                            v-else-if="providerModel"
                            class="inline-flex items-center gap-1.5 rounded-full border border-border bg-background px-2.5 py-1 text-xs text-muted-foreground"
                        >
                            <ShieldCheck class="h-3.5 w-3.5 shrink-0 text-emerald-600 dark:text-emerald-400" />
                            <span class="max-w-[125px] truncate sm:max-w-xs">{{ providerModel }}</span>
                        </div>
                    </div>
                </div>

                <!-- AI Disabled Warning -->
                <div
                    v-if="!aiReady"
                    class="mx-4 mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-500/40 bg-amber-500/10 p-3.5 text-xs text-amber-900 dark:text-amber-200 md:mx-6"
                >
                    <div class="space-y-0.5">
                        <p class="font-semibold">Asisten Konten AI belum diaktifkan</p>
                        <p class="opacity-90">
                            {{
                                isSuperadmin
                                    ? 'Masukkan Base URL, Model, dan API Key di menu Pengaturan Situs untuk mulai memakai asisten.'
                                    : 'Minta Superadmin untuk mengaktifkan dan memasang API Key AI di menu Pengaturan Situs.'
                            }}
                        </p>
                    </div>
                    <Link
                        v-if="isSuperadmin"
                        href="/admin/pengaturan#asisten-ai"
                        class="inline-flex items-center rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-primary-foreground"
                    >
                        Atur API Key AI
                    </Link>
                </div>

                <!-- Scrollable Messages List (pesan mengalir di belakang komposer melayang) -->
                <div ref="chatScrollRef" class="flex-1 overflow-y-auto px-3 pt-5 md:px-6" :style="{ paddingBottom: `${composerHeight + 24}px` }">
                    <div class="mx-auto flex w-full max-w-3xl flex-col gap-5">
                        <!-- Access Modules & Quick Prompts -->
                        <div v-if="messages.length <= 1 && aiReady" class="shadow-xs space-y-3 rounded-2xl border border-border bg-card p-4">
                            <div class="flex flex-wrap items-center gap-1.5 text-[11px] text-muted-foreground">
                                <span class="font-semibold text-foreground">Hak Akses Anda:</span>
                                <span v-for="mod in allowedModules" :key="mod" class="rounded-md border border-border bg-background px-2 py-0.5">
                                    {{ mod }}
                                </span>
                                <span v-if="allowedModules.length === 0" class="rounded-md border border-border bg-background px-2 py-0.5">
                                    Mode Konsultasi &amp; Draf Teks (Asisten AI saja)
                                </span>
                            </div>
                            <div v-if="starterPrompts.length > 0" class="flex flex-wrap gap-2">
                                <button
                                    v-for="item in starterPrompts"
                                    :key="item.label"
                                    type="button"
                                    @click="useStarterPrompt(item.text)"
                                    class="rounded-full border border-border bg-background px-3 py-1.5 text-xs font-medium text-foreground transition hover:border-primary/50 hover:bg-muted"
                                >
                                    {{ item.label }}
                                </button>
                            </div>
                        </div>

                        <!-- Messages -->
                        <div
                            v-for="msg in messages"
                            :key="msg.id"
                            class="flex flex-col gap-2.5"
                            :class="msg.role === 'user' ? 'items-end' : 'items-start'"
                        >
                            <div
                                class="flex max-w-[92%] items-start gap-3 sm:max-w-[85%]"
                                :class="msg.role === 'user' ? 'flex-row-reverse' : 'flex-row'"
                            >
                                <!-- AI Avatar on left -->
                                <div
                                    v-if="msg.role === 'assistant'"
                                    class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-emerald-600/25 bg-emerald-600/10 text-emerald-700 dark:border-emerald-400/30 dark:bg-emerald-400/10 dark:text-emerald-300"
                                >
                                    <Sparkles class="h-4 w-4" />
                                </div>

                                <!-- Message Bubble -->
                                <div
                                    class="whitespace-pre-wrap rounded-2xl px-4 py-3 text-sm leading-relaxed"
                                    :class="
                                        msg.role === 'user'
                                            ? 'shadow-xs rounded-tr-sm bg-primary text-primary-foreground'
                                            : 'shadow-xs rounded-tl-sm border border-border bg-card text-card-foreground'
                                    "
                                >
                                    <div
                                        v-if="(msg.attachedMediaUrls && msg.attachedMediaUrls.length > 0) || msg.attachedMediaUrl"
                                        class="mb-2 flex items-center gap-2 overflow-x-auto pb-1"
                                    >
                                        <div
                                            v-for="(mediaUrl, mIdx) in msg.attachedMediaUrls && msg.attachedMediaUrls.length > 0
                                                ? msg.attachedMediaUrls
                                                : [msg.attachedMediaUrl!]"
                                            :key="`${msg.id}-m-${mIdx}`"
                                            class="h-24 w-24 shrink-0 overflow-hidden rounded-lg border border-border/50 bg-background p-0.5"
                                        >
                                            <img :src="mediaUrl" alt="Lampiran gambar" class="h-full w-full rounded object-cover" />
                                        </div>
                                    </div>
                                    <template v-for="(token, idx) in parseInlineTokens(msg.content)" :key="idx">
                                        <strong v-if="token.type === 'bold'" class="font-semibold">{{ token.text }}</strong>
                                        <code v-else-if="token.type === 'code'" class="rounded bg-muted px-1 py-0.5 font-mono text-[12px]">
                                            {{ token.text }}
                                        </code>
                                        <template v-else>{{ token.text }}</template>
                                    </template>
                                </div>
                            </div>

                            <!-- Preview Proposal Cards -->
                            <div
                                v-for="proposal in msg.proposals ?? []"
                                :key="proposal.id"
                                class="ml-0 w-full max-w-2xl space-y-3 rounded-2xl border border-border bg-card p-4 shadow-sm sm:ml-11"
                            >
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <span
                                            class="rounded bg-secondary px-2 py-0.5 text-[11px] font-bold uppercase tracking-wider text-secondary-foreground dark:bg-zinc-800 dark:text-zinc-200"
                                        >
                                            {{ proposal.module }}
                                        </span>
                                        <h3 class="mt-1 text-sm font-bold text-foreground">{{ proposal.action_label }}</h3>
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
                                    <span
                                        v-else-if="proposal.status === 'expired'"
                                        class="rounded-full bg-amber-500/15 px-2.5 py-0.5 text-xs text-amber-800 dark:text-amber-300"
                                    >
                                        Kedaluwarsa (>15 menit)
                                    </span>
                                </div>

                                <p class="text-xs text-muted-foreground">{{ proposal.summary }}</p>

                                <div class="grid gap-3 md:grid-cols-2">
                                    <div class="space-y-1 rounded-xl border border-border bg-muted/40 p-3 text-xs">
                                        <p class="font-semibold uppercase tracking-wider text-muted-foreground">Sebelum</p>
                                        <div v-for="(val, key) in proposal.before" :key="key">
                                            <span class="font-medium">{{ key }}:</span> {{ val }}
                                        </div>
                                    </div>
                                    <div class="space-y-1 rounded-xl border border-emerald-500/30 bg-emerald-500/5 p-3 text-xs">
                                        <p class="font-semibold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">Sesudah</p>
                                        <div v-for="(val, key) in proposal.after" :key="key">
                                            <span class="font-medium">{{ key }}:</span> {{ val }}
                                        </div>
                                    </div>
                                </div>

                                <div
                                    v-for="(warn, wIdx) in proposal.warnings"
                                    :key="wIdx"
                                    class="flex items-start gap-2 rounded-xl border border-amber-500/30 bg-amber-500/10 p-2.5 text-xs text-amber-900 dark:text-amber-200"
                                >
                                    <AlertTriangle class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                    <span>{{ warn }}</span>
                                </div>

                                <div v-if="proposal.status === 'pending'" class="flex flex-wrap items-center justify-end gap-2 pt-1">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        :disabled="proposal.applying"
                                        @click="discardProposal(proposal)"
                                    >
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
                                    class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3 text-xs"
                                >
                                    <span class="font-medium text-emerald-800 dark:text-emerald-200">{{ proposal.result_message }}</span>
                                    <Link
                                        v-if="proposal.redirect_url"
                                        :href="proposal.redirect_url"
                                        class="inline-flex items-center gap-1 font-semibold text-emerald-700 hover:underline dark:text-emerald-300"
                                    >
                                        <span>Buka Halaman Terkait</span>
                                        <ExternalLink class="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </div>
                        </div>

                        <!-- 3-Dot Typing Indicator while AI processes -->
                        <div v-if="sending" class="flex items-start gap-3">
                            <div
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-emerald-600/25 bg-emerald-600/10 text-emerald-700 dark:border-emerald-400/30 dark:bg-emerald-400/10 dark:text-emerald-300"
                            >
                                <Sparkles class="h-4 w-4" />
                            </div>
                            <div class="shadow-xs flex items-center gap-1.5 rounded-2xl rounded-tl-sm border border-border bg-card px-4 py-3.5">
                                <span class="h-2 w-2 animate-bounce rounded-full bg-muted-foreground/70 [animation-delay:-0.3s]" />
                                <span class="h-2 w-2 animate-bounce rounded-full bg-muted-foreground/70 [animation-delay:-0.15s]" />
                                <span class="h-2 w-2 animate-bounce rounded-full bg-muted-foreground/70" />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Floating Input Composer (melayang di atas daftar pesan) -->
                <div
                    ref="composerRef"
                    class="pointer-events-none absolute inset-x-0 bottom-0 z-20 bg-gradient-to-t from-background via-background/90 to-transparent px-3 pb-3 pt-10 md:px-6 md:pb-5"
                >
                    <div class="pointer-events-auto mx-auto w-full max-w-3xl space-y-2">
                        <div
                            v-if="errorBanner"
                            class="rounded-xl border border-destructive/40 bg-destructive/10 px-3.5 py-2 text-xs text-destructive"
                        >
                            {{ errorBanner }}
                        </div>

                        <form
                            @submit.prevent="sendMessage"
                            class="rounded-[26px] border border-border/80 bg-card/95 p-2 shadow-lg shadow-black/5 backdrop-blur transition focus-within:border-primary/40 focus-within:ring-2 focus-within:ring-ring/25 supports-[backdrop-filter]:bg-card/80 dark:shadow-black/40"
                        >
                            <div
                                v-if="attachedMediaUrls.length > 0 || attachedDocuments.length > 0"
                                class="mb-2 flex items-center gap-2 overflow-x-auto pb-1.5"
                            >
                                <div
                                    v-for="(url, index) in attachedMediaUrls"
                                    :key="`media-${index}-${url}`"
                                    class="relative h-20 w-20 shrink-0 overflow-hidden rounded-xl border border-border bg-muted/40"
                                >
                                    <img :src="url" alt="Lampiran foto siap dikirim" class="h-full w-full object-cover" />
                                    <button
                                        type="button"
                                        @click="removeMediaAttachment(index)"
                                        class="absolute right-1 top-1 flex h-5 w-5 items-center justify-center rounded-full bg-black/75 text-white transition hover:bg-black"
                                        aria-label="Hapus lampiran foto"
                                    >
                                        <X class="h-3 w-3" />
                                    </button>
                                </div>

                                <div
                                    v-for="(doc, index) in attachedDocuments"
                                    :key="`doc-${index}-${doc.filename}`"
                                    :title="doc.filename"
                                    class="relative flex h-20 w-20 shrink-0 flex-col items-center justify-center gap-1 rounded-xl border border-border bg-muted/40 p-1.5 text-center"
                                >
                                    <button
                                        type="button"
                                        @click="removeDocumentAttachment(index)"
                                        class="absolute right-1 top-1 flex h-5 w-5 items-center justify-center rounded-full border border-border bg-background/95 text-muted-foreground transition hover:bg-muted hover:text-foreground"
                                        aria-label="Hapus lampiran dokumen"
                                    >
                                        <X class="h-3 w-3" />
                                    </button>
                                    <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-primary/10 text-primary dark:text-[#F59A9D]">
                                        <FileText class="h-4 w-4" />
                                    </span>
                                    <span class="line-clamp-2 w-full break-all text-[10px] font-medium leading-tight text-foreground">
                                        {{ doc.filename }}
                                    </span>
                                </div>
                            </div>

                            <div class="flex items-end gap-2">
                                <div ref="attachMenuContainerRef" class="relative shrink-0">
                                    <Transition
                                        enter-active-class="transition duration-150 ease-out"
                                        enter-from-class="translate-y-2 scale-95 opacity-0"
                                        enter-to-class="translate-y-0 scale-100 opacity-100"
                                        leave-active-class="transition duration-100 ease-in"
                                        leave-from-class="translate-y-0 scale-100 opacity-100"
                                        leave-to-class="translate-y-2 scale-95 opacity-0"
                                    >
                                        <div
                                            v-if="attachMenuOpen"
                                            role="menu"
                                            aria-label="Pilih jenis lampiran"
                                            class="absolute bottom-full left-0 z-30 mb-3 w-60 rounded-2xl border border-border bg-card p-1.5 shadow-xl dark:bg-zinc-900"
                                        >
                                            <button
                                                type="button"
                                                role="menuitem"
                                                @click="triggerDocumentPicker"
                                                class="flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-left transition hover:bg-muted"
                                            >
                                                <span
                                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-indigo-500/15 text-indigo-600 dark:bg-indigo-400/15 dark:text-indigo-400"
                                                >
                                                    <FileText class="h-4 w-4" />
                                                </span>
                                                <span class="min-w-0">
                                                    <span class="block text-xs font-semibold text-foreground">Dokumen</span>
                                                    <span class="block truncate text-[11px] text-muted-foreground"
                                                        >.docx, .txt, .md (maks. 10 MB)</span
                                                    >
                                                </span>
                                            </button>

                                            <button
                                                v-if="canUploadImages"
                                                type="button"
                                                role="menuitem"
                                                @click="triggerMediaPicker"
                                                class="mt-0.5 flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-left transition hover:bg-muted"
                                            >
                                                <span
                                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-emerald-500/15 text-emerald-600 dark:bg-emerald-400/15 dark:text-emerald-400"
                                                >
                                                    <ImagePlus class="h-4 w-4" />
                                                </span>
                                                <span class="min-w-0">
                                                    <span class="block text-xs font-semibold text-foreground">Foto / Gambar</span>
                                                    <span class="block truncate text-[11px] text-muted-foreground">JPG, PNG, WebP (maks. 8 MB)</span>
                                                </span>
                                            </button>
                                        </div>
                                    </Transition>

                                    <button
                                        type="button"
                                        @click="toggleAttachMenu"
                                        :disabled="!aiReady || isUploadingAttachment"
                                        :aria-expanded="attachMenuOpen"
                                        aria-haspopup="menu"
                                        aria-label="Lampirkan dokumen atau foto"
                                        title="Lampirkan dokumen atau foto"
                                        class="inline-flex h-10 w-10 items-center justify-center rounded-full border border-border bg-card text-muted-foreground transition hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-50"
                                        :class="attachMenuOpen ? 'border-primary/40 bg-muted text-foreground' : ''"
                                    >
                                        <LoaderCircle v-if="isUploadingAttachment" class="h-4 w-4 animate-spin text-primary" />
                                        <Paperclip
                                            v-else
                                            class="h-4 w-4 transition-transform duration-150"
                                            :class="attachMenuOpen ? 'rotate-45 text-primary dark:text-[#F59A9D]' : ''"
                                        />
                                    </button>

                                    <input
                                        ref="mediaInputRef"
                                        type="file"
                                        multiple
                                        accept="image/jpeg,image/png,image/webp"
                                        class="hidden"
                                        :disabled="uploadingMedia || !aiReady"
                                        @change="uploadAttachment"
                                    />
                                    <input
                                        ref="documentInputRef"
                                        type="file"
                                        multiple
                                        accept=".docx,.txt,.md,application/vnd.openxmlformats-officedocument.wordprocessingml.document,text/plain,text/markdown"
                                        class="hidden"
                                        :disabled="uploadingDocument || !aiReady"
                                        @change="uploadDocumentAttachment"
                                    />
                                </div>

                                <textarea
                                    ref="textareaRef"
                                    v-model="inputMessage"
                                    rows="1"
                                    :disabled="!aiReady || sending"
                                    @input="autoResizeTextarea"
                                    @keydown="onComposerKeydown"
                                    placeholder="Tulis instruksi untuk Asisten Konten AI..."
                                    class="max-h-40 min-w-0 flex-1 resize-none bg-transparent px-2 py-2.5 text-sm text-foreground placeholder:text-muted-foreground focus:outline-none disabled:opacity-50"
                                />

                                <button
                                    type="submit"
                                    :disabled="
                                        !aiReady ||
                                        sending ||
                                        (!inputMessage.trim() && attachedDocuments.length === 0 && attachedMediaUrls.length === 0)
                                    "
                                    class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground transition hover:opacity-90 disabled:cursor-not-allowed disabled:bg-muted disabled:text-muted-foreground"
                                    title="Kirim instruksi"
                                    aria-label="Kirim instruksi"
                                >
                                    <ArrowUp class="h-4 w-4" />
                                </button>
                            </div>
                        </form>

                        <p class="text-center text-[10px] leading-4 text-muted-foreground/80">
                            Asisten AI dapat membuat kesalahan. Periksa kartu pratinjau sebelum menerapkan perubahan.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
