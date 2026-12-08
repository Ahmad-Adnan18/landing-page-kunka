<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { adminFetchJson } from '@/lib/adminFetch';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Check, CheckCircle2, Copy, Eye, EyeOff, ExternalLink, LoaderCircle, Plug, Sparkles, Trash2, XCircle } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface AiPreset {
    label: string;
    base_url: string;
    default_model: string;
    suggested_models: string[];
    help: string;
}

interface McpTokenItem {
    id: string;
    client_name: string;
    user_name: string;
    user_email: string;
    created_at: string;
    expires_at: string;
}

const props = defineProps<{
    settings: {
        site_name: string;
        site_tagline: string;
        site_logo: string;
        wa_psb_number: string;
        wa_psb_message: string;
        address: string;
        maps_embed_url: string;
        maps_link_url: string;
        instagram_url: string;
        youtube_url: string;
        facebook_url: string;
        umami_website_id: string;
        umami_script_url: string;
        ga4_measurement_id: string;
    };
    aiSetting: {
        is_enabled: boolean;
        provider_preset: string;
        base_url: string;
        model: string;
        max_tokens: number;
        has_api_key: boolean;
        api_key_masked: string | null;
    };
    aiPresets: Record<string, AiPreset>;
    mcpSetting: {
        enabled: boolean;
        endpoint: string;
        tokens: McpTokenItem[];
    };
}>();

const form = useForm({
    site_name: props.settings.site_name,
    site_tagline: props.settings.site_tagline,
    site_logo: null as File | null,
    wa_psb_number: props.settings.wa_psb_number,
    wa_psb_message: props.settings.wa_psb_message,
    address: props.settings.address,
    maps_embed_url: props.settings.maps_embed_url,
    maps_link_url: props.settings.maps_link_url,
    instagram_url: props.settings.instagram_url,
    youtube_url: props.settings.youtube_url,
    facebook_url: props.settings.facebook_url,
    umami_website_id: props.settings.umami_website_id,
    umami_script_url: props.settings.umami_script_url,
    ga4_measurement_id: props.settings.ga4_measurement_id,
});

const submit = () => {
    form.post(route('admin.settings.update'), {
        forceFormData: true,
        preserveScroll: true,
    });
};

const aiForm = useForm({
    is_enabled: props.aiSetting.is_enabled,
    provider_preset: props.aiSetting.provider_preset || 'gemini',
    base_url: props.aiSetting.base_url || '',
    model: props.aiSetting.model || '',
    max_tokens: props.aiSetting.max_tokens || 1200,
    api_key: '',
    clear_api_key: false,
});

const showApiKey = ref(false);
const testingAi = ref(false);
const aiTestResult = ref<{ ok: boolean; message: string } | null>(null);

const selectedPreset = computed<AiPreset>(() => props.aiPresets[aiForm.provider_preset] ?? props.aiPresets.custom);

const onPresetChange = () => {
    aiTestResult.value = null;
    const preset = props.aiPresets[aiForm.provider_preset];
    if (!preset) return;
    if (preset.base_url) {
        aiForm.base_url = preset.base_url;
    }
    if (preset.default_model) {
        aiForm.model = preset.default_model;
    }
};

const saveAiSettings = () => {
    aiTestResult.value = null;
    aiForm.post(route('admin.settings.ai.update'), {
        preserveScroll: true,
        onSuccess: () => {
            aiForm.api_key = '';
            aiForm.clear_api_key = false;
        },
    });
};

const testAiConnection = async () => {
    testingAi.value = true;
    aiTestResult.value = null;

    try {
        const response = await adminFetchJson<{ ok?: boolean; message?: string }>(
            route('admin.settings.ai.test', undefined, false),
            {
                json: {
                    base_url: aiForm.base_url,
                    model: aiForm.model,
                    api_key: aiForm.api_key || null,
                },
            },
        );

        aiTestResult.value = {
            ok: Boolean(response.ok && response.data?.ok),
            message: response.data?.message ?? 'Gagal menguji koneksi AI.',
        };
    } catch (err) {
        aiTestResult.value = {
            ok: false,
            message: err instanceof Error ? err.message : 'Tidak dapat menghubungi server aplikasi. Silakan coba lagi.',
        };
    } finally {
        testingAi.value = false;
    }
};

const mcpForm = useForm({
    mcp_enabled: props.mcpSetting.enabled,
});
const copiedMcpEndpoint = ref(false);

const saveMcpSettings = () => {
    mcpForm.post(route('admin.settings.mcp.update', undefined, false), {
        preserveScroll: true,
    });
};

const copyMcpEndpoint = async () => {
    await navigator.clipboard.writeText(props.mcpSetting.endpoint);
    copiedMcpEndpoint.value = true;
    setTimeout(() => {
        copiedMcpEndpoint.value = false;
    }, 2000);
};

const revokeMcpToken = (token: McpTokenItem) => {
    if (confirm(`Cabut akses MCP untuk "${token.client_name}" (${token.user_email})?`)) {
        router.post(route('admin.mcp.tokens.revoke', token.id, false), {}, { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Pengaturan Situs" />

    <AppLayout :breadcrumbs="[{ title: 'Dasbor', href: '/admin' }, { title: 'Pengaturan Situs', href: '/admin/pengaturan' }]">
        <div class="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Pengaturan Situs & WhatsApp</h1>
                <p class="text-sm text-muted-foreground">Hanya Superadmin yang dapat mengubah identitas pondok, nomor WhatsApp resmi, dan analitik.</p>
            </div>

            <form @submit.prevent="submit" class="space-y-6">
                <div class="space-y-4 rounded-xl border bg-card p-5 shadow-sm">
                    <h2 class="text-base font-semibold">Identitas Pondok</h2>

                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="site_name">Nama Pondok Pesantren</Label>
                            <Input id="site_name" v-model="form.site_name" required />
                            <InputError :message="form.errors.site_name" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="site_tagline">Slogan / Tagline</Label>
                            <Input id="site_tagline" v-model="form.site_tagline" />
                            <InputError :message="form.errors.site_tagline" />
                        </div>
                    </div>

                    <div class="space-y-2">
                        <Label for="site_logo">Logo Pondok (JPG/PNG/WebP maks 2 MB)</Label>
                        <div class="flex flex-wrap items-center gap-4">
                            <img :src="settings.site_logo" alt="Logo saat ini" class="h-14 w-auto rounded border bg-white p-1" />
                            <input
                                id="site_logo"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                class="text-sm"
                                @change="form.site_logo = ($event.target as HTMLInputElement).files?.[0] ?? null"
                            />
                        </div>
                        <InputError :message="form.errors.site_logo" />
                    </div>
                </div>

                <div class="space-y-4 rounded-xl border bg-card p-5 shadow-sm">
                    <h2 class="text-base font-semibold">WhatsApp Resmi PSB</h2>
                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="wa_psb_number">Nomor WhatsApp PSB (diawali 62, 10–15 digit)</Label>
                            <Input id="wa_psb_number" v-model="form.wa_psb_number" placeholder="6281234567890" required />
                            <InputError :message="form.errors.wa_psb_number" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="wa_psb_message">Pesan Otomatis Tombol WhatsApp</Label>
                            <Input id="wa_psb_message" v-model="form.wa_psb_message" />
                            <InputError :message="form.errors.wa_psb_message" />
                        </div>
                    </div>
                </div>

                <div class="space-y-4 rounded-xl border bg-card p-5 shadow-sm">
                    <h2 class="text-base font-semibold">Alamat, Peta & Media Sosial</h2>
                    <div class="space-y-1.5">
                        <Label for="address">Alamat Lengkap</Label>
                        <textarea
                            id="address"
                            v-model="form.address"
                            rows="2"
                            class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                        />
                        <InputError :message="form.errors.address" />
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="maps_link_url">Tautan Google Maps (https://...)</Label>
                            <Input id="maps_link_url" v-model="form.maps_link_url" placeholder="https://maps.google.com/..." />
                            <InputError :message="form.errors.maps_link_url" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="maps_embed_url">Tautan Embed Iframe Google Maps (https://...)</Label>
                            <Input id="maps_embed_url" v-model="form.maps_embed_url" placeholder="https://www.google.com/maps/embed?..." />
                            <InputError :message="form.errors.maps_embed_url" />
                        </div>
                    </div>

                    <div class="grid gap-4 md:grid-cols-3">
                        <div class="space-y-1.5">
                            <Label for="instagram_url">Instagram (https://...)</Label>
                            <Input id="instagram_url" v-model="form.instagram_url" placeholder="https://instagram.com/..." />
                            <InputError :message="form.errors.instagram_url" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="youtube_url">YouTube (https://...)</Label>
                            <Input id="youtube_url" v-model="form.youtube_url" placeholder="https://youtube.com/@..." />
                            <InputError :message="form.errors.youtube_url" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="facebook_url">Facebook (https://...)</Label>
                            <Input id="facebook_url" v-model="form.facebook_url" placeholder="https://facebook.com/..." />
                            <InputError :message="form.errors.facebook_url" />
                        </div>
                    </div>
                </div>

                <div class="space-y-4 rounded-xl border bg-card p-5 shadow-sm">
                    <h2 class="text-base font-semibold">Analitik Tambahan (Opsional)</h2>
                    <p class="text-xs text-muted-foreground">Analitik event internal (klik WA, donasi, unduh brosur, video, share berita) selalu aktif otomatis.</p>
                    <div class="grid gap-4 md:grid-cols-3">
                        <div class="space-y-1.5">
                            <Label for="umami_website_id">Umami Website ID</Label>
                            <Input id="umami_website_id" v-model="form.umami_website_id" />
                            <InputError :message="form.errors.umami_website_id" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="umami_script_url">Umami Script URL (https://...)</Label>
                            <Input id="umami_script_url" v-model="form.umami_script_url" />
                            <InputError :message="form.errors.umami_script_url" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="ga4_measurement_id">GA4 Measurement ID</Label>
                            <Input id="ga4_measurement_id" v-model="form.ga4_measurement_id" placeholder="G-XXXXXXXXXX" />
                            <InputError :message="form.errors.ga4_measurement_id" />
                        </div>
                    </div>
                </div>

                <div class="flex justify-end">
                    <Button type="submit" :disabled="form.processing">
                        {{ form.processing ? 'Menyimpan...' : 'Simpan Pengaturan' }}
                    </Button>
                </div>
            </form>

            <form id="asisten-ai" @submit.prevent="saveAiSettings" class="space-y-5 rounded-xl border bg-card p-5 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <Sparkles class="h-5 w-5 text-primary" />
                            <h2 class="text-lg font-semibold">Asisten Konten AI (API Sendiri / OpenAI-Compatible)</h2>
                        </div>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Pasang API Key milik pondok/pribadi (Google Gemini, OpenAI, Groq, OpenRouter, atau endpoint OpenAI-compatible). API Key
                            disimpan terenkripsi dan tidak pernah dikirim ulang ke browser.
                        </p>
                    </div>
                    <Link
                        v-if="aiSetting.is_enabled && aiSetting.has_api_key"
                        href="/admin/asisten"
                        class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold hover:bg-accent"
                    >
                        <Sparkles class="h-3.5 w-3.5" /> Buka Asisten Konten
                    </Link>
                </div>

                <label class="flex cursor-pointer items-center gap-3 rounded-lg border bg-background p-3">
                    <input v-model="aiForm.is_enabled" type="checkbox" class="h-4 w-4 accent-primary" />
                    <div>
                        <p class="text-sm font-medium">Aktifkan Asisten Konten AI untuk Pengurus</p>
                        <p class="text-xs text-muted-foreground">Jika nonaktif, menu Asisten Konten AI disembunyikan dari Editor.</p>
                    </div>
                </label>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for="ai_preset">Pilih Provider AI</Label>
                        <select
                            id="ai_preset"
                            v-model="aiForm.provider_preset"
                            @change="onPresetChange"
                            class="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            <option v-for="(preset, key) in aiPresets" :key="key" :value="key">
                                {{ preset.label }}
                            </option>
                        </select>
                        <p v-if="selectedPreset?.help" class="text-xs text-muted-foreground">{{ selectedPreset.help }}</p>
                        <InputError :message="aiForm.errors.provider_preset" />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="ai_model">Nama Model AI</Label>
                        <Input id="ai_model" v-model="aiForm.model" placeholder="Contoh: gemini-2.5-flash atau gpt-4o-mini" required />
                        <div v-if="(selectedPreset?.suggested_models ?? []).length > 0" class="flex flex-wrap gap-1.5 pt-1">
                            <button
                                v-for="m in selectedPreset.suggested_models"
                                :key="m"
                                type="button"
                                @click="aiForm.model = m"
                                class="rounded-full border px-2.5 py-0.5 text-[11px] transition-colors"
                                :class="aiForm.model === m ? 'border-primary bg-primary/10 font-semibold text-primary' : 'hover:bg-muted'"
                            >
                                {{ m }}
                            </button>
                        </div>
                        <InputError :message="aiForm.errors.model" />
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-1.5">
                        <Label for="ai_base_url">Base URL API (wajib HTTPS)</Label>
                        <Input
                            id="ai_base_url"
                            v-model="aiForm.base_url"
                            placeholder="https://generativelanguage.googleapis.com/v1beta/openai"
                            required
                        />
                        <InputError :message="aiForm.errors.base_url" />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="ai_max_tokens">Batas Panjang Jawaban (Max Tokens)</Label>
                        <Input id="ai_max_tokens" v-model.number="aiForm.max_tokens" type="number" min="256" max="4096" required />
                        <InputError :message="aiForm.errors.max_tokens" />
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <Label for="ai_api_key">API Key Provider</Label>
                        <span
                            v-if="aiSetting.has_api_key && !aiForm.clear_api_key"
                            class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[11px] font-medium text-emerald-700 dark:text-emerald-300"
                        >
                            Key tersimpan aman ({{ aiSetting.api_key_masked }})
                        </span>
                    </div>
                    <div class="relative flex items-center gap-2">
                        <Input
                            id="ai_api_key"
                            v-model="aiForm.api_key"
                            :type="showApiKey ? 'text' : 'password'"
                            autocomplete="new-password"
                            :placeholder="aiSetting.has_api_key ? 'Biarkan kosong jika tidak ingin mengganti key' : 'Tempel API Key dari provider AI Anda...'"
                        />
                        <Button type="button" variant="outline" size="icon" @click="showApiKey = !showApiKey" aria-label="Tampilkan atau sembunyikan key">
                            <EyeOff v-if="showApiKey" class="h-4 w-4" />
                            <Eye v-else class="h-4 w-4" />
                        </Button>
                    </div>
                    <label v-if="aiSetting.has_api_key" class="flex items-center gap-2 text-xs text-muted-foreground">
                        <input v-model="aiForm.clear_api_key" type="checkbox" /> Hapus API Key yang tersimpan saat ini
                    </label>
                    <InputError :message="aiForm.errors.api_key" />
                </div>

                <div
                    v-if="aiTestResult"
                    class="flex items-start gap-2 rounded-lg border p-3 text-xs"
                    :class="
                        aiTestResult.ok
                            ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-800 dark:text-emerald-200'
                            : 'border-destructive/40 bg-destructive/10 text-destructive'
                    "
                >
                    <CheckCircle2 v-if="aiTestResult.ok" class="mt-0.5 h-4 w-4 shrink-0" />
                    <XCircle v-else class="mt-0.5 h-4 w-4 shrink-0" />
                    <span>{{ aiTestResult.message }}</span>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <Button type="button" variant="outline" :disabled="testingAi || !aiForm.base_url || !aiForm.model" @click="testAiConnection">
                        <LoaderCircle v-if="testingAi" class="mr-1.5 h-4 w-4 animate-spin" />
                        {{ testingAi ? 'Menguji Koneksi...' : 'Tes Koneksi AI' }}
                    </Button>

                    <div class="flex items-center gap-3">
                        <span v-if="aiForm.recentlySuccessful" class="text-xs font-medium text-emerald-600 dark:text-emerald-400">
                            Pengaturan AI tersimpan.
                        </span>
                        <Button type="submit" :disabled="aiForm.processing">
                            {{ aiForm.processing ? 'Menyimpan...' : 'Simpan Pengaturan AI' }}
                        </Button>
                    </div>
                </div>
            </form>

            <!-- Bagian Remote MCP Server -->
            <form id="mcp" @submit.prevent="saveMcpSettings" class="space-y-5 rounded-xl border bg-card p-5 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <Plug class="h-4 w-4 text-primary" />
                            <h2 class="text-base font-semibold">Koneksi Remote MCP (Claude & ChatGPT Web / HP)</h2>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            Pengurus dapat menyambungkan aplikasi Claude atau ChatGPT mereka sendiri melalui OAuth 2.1 (alur propose lalu confirm).
                        </p>
                    </div>
                    <Link
                        href="/admin/panduan-mcp"
                        class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-medium hover:bg-accent"
                    >
                        <span>Buka Panduan &amp; Docs MCP</span>
                        <ExternalLink class="h-3.5 w-3.5" />
                    </Link>
                </div>

                <label class="flex cursor-pointer items-center gap-3 rounded-lg border bg-background p-3">
                    <input v-model="mcpForm.mcp_enabled" type="checkbox" class="h-4 w-4" />
                    <span class="text-sm font-medium">Aktifkan Remote MCP Server (`/mcp/kunka`)</span>
                </label>

                <div class="space-y-1.5">
                    <Label>URL Endpoint MCP Server</Label>
                    <div class="flex flex-wrap items-center gap-2">
                        <code class="flex-1 rounded-lg border bg-muted/40 px-3 py-2 font-mono text-xs break-all">
                            {{ mcpSetting.endpoint }}
                        </code>
                        <Button type="button" variant="outline" size="sm" @click="copyMcpEndpoint" class="gap-1.5">
                            <Check v-if="copiedMcpEndpoint" class="h-3.5 w-3.5 text-emerald-600" />
                            <Copy v-else class="h-3.5 w-3.5" />
                            <span>{{ copiedMcpEndpoint ? 'Tersalin' : 'Salin URL' }}</span>
                        </Button>
                    </div>
                </div>

                <div class="space-y-2">
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                        Koneksi OAuth MCP Aktif ({{ mcpSetting.tokens.length }})
                    </p>
                    <div v-if="mcpSetting.tokens.length === 0" class="rounded-lg border border-dashed p-3 text-xs text-muted-foreground">
                        Belum ada aplikasi Claude/ChatGPT yang terhubung.
                    </div>
                    <div v-else class="space-y-2">
                        <div
                            v-for="token in mcpSetting.tokens"
                            :key="token.id"
                            class="flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-background p-3 text-xs"
                        >
                            <div>
                                <p class="font-semibold">{{ token.client_name }}</p>
                                <p class="text-muted-foreground">
                                    Akun: {{ token.user_name }} ({{ token.user_email }}) | Aktif sejak {{ token.created_at }}
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="gap-1 text-destructive hover:bg-destructive/10"
                                @click="revokeMcpToken(token)"
                            >
                                <Trash2 class="h-3.5 w-3.5" />
                                <span>Cabut Akses</span>
                            </Button>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-1">
                    <span v-if="mcpForm.recentlySuccessful" class="text-xs font-medium text-emerald-600 dark:text-emerald-400">
                        Pengaturan MCP tersimpan.
                    </span>
                    <Button type="submit" :disabled="mcpForm.processing">
                        {{ mcpForm.processing ? 'Menyimpan...' : 'Simpan Pengaturan MCP' }}
                    </Button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
