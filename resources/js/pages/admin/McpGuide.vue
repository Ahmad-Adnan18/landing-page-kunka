<script setup lang="ts">
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Check, Copy, ExternalLink, Plug, ShieldCheck, Sparkles, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface ToolParameter {
    name: string;
    type: string;
    required: boolean;
    description: string;
    enum?: string[];
    item_fields?: ToolParameter[];
}

interface ToolItem {
    name: string;
    description: string;
    parameters: ToolParameter[];
}

interface McpTokenItem {
    id: string;
    client_name: string;
    user_name: string;
    user_email: string;
    created_at: string;
    expires_at: string;
}

interface OAuthInfo {
    protocol: string;
    auth: string;
    scope: string;
    protected_resource_url: string;
    authorization_server_url: string;
    registration_url: string;
    authorization_url: string;
    token_url: string;
    import_docx_url: string;
    upload_media_url: string;
    rate_limit_mcp: string;
    rate_limit_register: string;
    proposal_ttl_minutes: number;
}

const props = defineProps<{
    mcpEnabled: boolean;
    mcpEndpoint: string;
    isSuperadmin: boolean;
    userRole: string;
    allowedModules: string[];
    readTools: ToolItem[];
    writeTools: ToolItem[];
    tokens: McpTokenItem[];
    allowedRedirectDomains: string[];
    allowedCustomSchemes: string[];
    oauthInfo: OAuthInfo;
}>();

const copiedUrl = ref(false);
const copiedPromptIdx = ref<number | null>(null);
const copiedAllDocs = ref(false);

const examplePrompts = [
    'Cek daftar berita dan draf terbaru di website Kun Karima.',
    'Buatkan usulan draf berita pengumuman tentang jadwal kepulangan santri akhir semester (jangan langsung terbitkan).',
    'Tambahkan usulan FAQ PSB: Pertanyaan "Apakah tersedia beasiswa tahfidz?" dengan jawaban singkat yang jelas.',
    'Tampilkan daftar video YouTube kegiatan pondok saat ini.',
];

const copyText = async (text: string) => {
    if (navigator.clipboard?.writeText) {
        await navigator.clipboard.writeText(text);
        return;
    }

    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.setAttribute('readonly', '');
    textarea.style.position = 'fixed';
    textarea.style.opacity = '0';
    document.body.appendChild(textarea);
    textarea.select();
    document.execCommand('copy');
    document.body.removeChild(textarea);
};

const formatParamLine = (param: ToolParameter, indent = '  '): string => {
    const reqLabel = param.required ? 'wajib' : 'opsional';
    const enumPart = param.enum && param.enum.length > 0 ? `, pilihan: ${param.enum.join(' | ')}` : '';
    const descPart = param.description ? ` - ${param.description}` : '';
    const lines = [`${indent}- \`${param.name}\` (${param.type}, ${reqLabel}${enumPart})${descPart}`];

    if (param.item_fields && param.item_fields.length > 0) {
        lines.push(`${indent}  Struktur item di dalam \`${param.name}\`:`);
        for (const child of param.item_fields) {
            lines.push(formatParamLine(child, `${indent}    `));
        }
    }

    return lines.join('\n');
};

const formatToolDoc = (tool: ToolItem): string => {
    const lines = [`#### \`${tool.name}\``, tool.description];

    if (tool.parameters.length === 0) {
        lines.push('- Parameter: Tidak memerlukan parameter (`{}`)');
    } else {
        lines.push('- Parameter:');
        for (const param of tool.parameters) {
            lines.push(formatParamLine(param));
        }
    }

    return lines.join('\n');
};

const fullDocsMarkdown = computed(() => {
    const readSection =
        props.readTools.length > 0
            ? props.readTools.map(formatToolDoc).join('\n\n')
            : '(Belum ada tool baca yang aktif untuk akun ini)';

    const writeSection =
        props.writeTools.length > 0
            ? props.writeTools.map(formatToolDoc).join('\n\n')
            : '(Belum ada tool usulan/konfirmasi yang aktif untuk akun ini)';

    const promptsSection = examplePrompts.map((prompt, index) => `${index + 1}. "${prompt}"`).join('\n');
    const redirectDomains = props.allowedRedirectDomains.length > 0 ? props.allowedRedirectDomains.join(', ') : '-';
    const customSchemes = props.allowedCustomSchemes.length > 0 ? props.allowedCustomSchemes.join(', ') : '-';
    const moduleList = props.allowedModules.length > 0 ? props.allowedModules.join(', ') : 'Tidak ada modul konten aktif';

    return [
        '# Panduan & Spesifikasi Remote MCP Kun Karima CMS',
        '',
        'Dokumen ini berisi seluruh konfigurasi koneksi, aturan keamanan, SOP kerja AI agent, dan spesifikasi parameter tools untuk mengelola CMS Pondok Pesantren Kun Karima melalui protokol MCP.',
        '',
        '## Ringkasan Akun & Status',
        `- Status Server MCP: ${props.mcpEnabled ? 'Aktif' : 'Dinonaktifkan Superadmin'}`,
        `- Peran Akun Ini: ${props.userRole}`,
        `- Hak Akses Modul Konten: ${moduleList}`,
        '',
        '## 1. Koneksi Teknis & OAuth 2.1 Discovery',
        `- URL Endpoint MCP: ${props.mcpEndpoint}`,
        `- Protokol Transport: ${props.oauthInfo.protocol}`,
        `- Metode Autentikasi: ${props.oauthInfo.auth} (Scope: \`${props.oauthInfo.scope}\`)`,
        `- OAuth Protected Resource Metadata: ${props.oauthInfo.protected_resource_url}`,
        `- OAuth Authorization Server Metadata: ${props.oauthInfo.authorization_server_url}`,
        `- Dynamic Client Registration (DCR): POST ${props.oauthInfo.registration_url}`,
        `- Authorization Endpoint: GET/POST ${props.oauthInfo.authorization_url}`,
        `- Token Endpoint: POST ${props.oauthInfo.token_url}`,
        `- Upload Batch .docx (Multipart Bearer OAuth): POST ${props.oauthInfo.import_docx_url} (field files[], category, skip_duplicates -> mengembalikan proposal_id untuk confirm_proposal)`,
        `- Upload Gambar Tunggal (Multipart Bearer OAuth): POST ${props.oauthInfo.upload_media_url} (field image -> mengembalikan url /storage/...)`,
        `- Domain Callback Redirect yang Diizinkan: ${redirectDomains}`,
        `- Custom URI Schemes yang Diizinkan: ${customSchemes}`,
        `- Rate Limit: ${props.oauthInfo.rate_limit_mcp} (MCP), ${props.oauthInfo.rate_limit_register} (registrasi client OAuth)`,
        '',
        '## 2. Cara Pemasangan di Client / Agent',
        '### A. Claude (Web & HP)',
        '1. Gunakan akun Claude yang mendukung Custom Connectors (Pro / Max / Team / Enterprise).',
        '2. Buka Settings > Connectors > Add custom connector.',
        '3. Isi nama bebas (misalnya: Kun Karima CMS) dan tempel URL endpoint MCP di atas.',
        '4. Klik Connect / Authorize, lalu masuk menggunakan akun pengurus Kun Karima dan klik Izinkan Akses.',
        '',
        '### B. ChatGPT (Web & HP)',
        '1. Gunakan paket berbayar ChatGPT (Plus / Pro / Team / Enterprise) dan aktifkan Developer Mode di menu Settings > Connectors.',
        '2. Klik Create / Add MCP Connector lalu pilih autentikasi OAuth.',
        '3. Tempel URL endpoint MCP di atas, lanjutkan otorisasi, login dengan akun pengurus Kun Karima, lalu klik Izinkan Akses.',
        '',
        '### C. Agent / Client MCP Lain (Coding Agent / Custom Client)',
        '1. Gunakan URL Remote MCP Streamable HTTP di atas dengan OAuth 2.1 + PKCE (code_challenge_method: S256).',
        '2. Pastikan `redirect_uri` client memakai salah satu domain atau skema callback yang diizinkan di atas (misal http://localhost atau http://127.0.0.1 untuk client lokal).',
        '',
        '## 3. SOP Wajib & Aturan Keamanan untuk AI Agent',
        'Ikuti alur berikut setiap kali memproses permintaan admin:',
        '1. BACA DATA DULU (`list_*` / `get_*`): Sebelum mengusulkan pembaruan atau membuat konten, selalu panggil tool baca terkait untuk mengambil ID data (`post_id`, `video_id`, `program_id`, `schedule_id`, `faq_id`) serta isi/gambar yang valid. Jangan pernah mengarang ID atau URL gambar.',
        '2. GAMBAR SAMPUL BERITA (`cover_url`): Hanya boleh memakai path `/storage/...` yang persis dikembalikan oleh `list_media` atau lampiran pengguna.',
        '3. FORMAT KONTEN HTML (`body_html`): Gunakan HTML bersih seperti `<p>`, `<ul>`, `<li>`, `<strong>`. Script/tag berbahaya akan disanitasi otomatis.',
        `4. TAHAP PROPOSE (\`propose_*\`): Semua tool \`propose_*\` TIDAK langsung mengubah database. Output-nya hanya membuat kartu usulan berumur ${props.oauthInfo.proposal_ttl_minutes} menit dengan \`proposal_id\` (UUID).`,
        '5. KONFIRMASI MANUSIA DULU: Tampilkan ringkasan perubahan (Sebelum vs Sesudah) kepada pengguna secara jelas. Jangan langsung memanggil `confirm_proposal` sebelum pengguna menyetujui secara eksplisit.',
        '6. TAHAP APPLY (`confirm_proposal`): Setelah pengguna menyetujui, panggil `confirm_proposal` dengan `proposal_id` (hanya bisa dipakai sekali). Sampaikan pesan hasil dan `admin_path` yang dikembalikan.',
        '7. UNGGAH BATCH & FILE .DOCX: Untuk mengunggah 2-20 artikel teks sekaligus, panggil `propose_batch_post_drafts`. Untuk file `.docx` lokal yang berisi foto tertanam (lewat Antigravity/client lokal), kirim multipart `files[]` ke endpoint `import_docx_url` lalu konfirmasi `proposal_id`-nya dengan `confirm_proposal` (jangan pernah suruh LLM mengetik base64 foto ke argumen JSON).',
        '8. BATASAN KEAMANAN: Berita baru dari MCP selalu berstatus `draft` (penerbitan dilakukan manual oleh admin di `/admin/berita`). Penghapusan data, perubahan target/nomor WA donasi, biaya/syarat PSB, foto carousel/pengasuh, serta manajemen akun pengguna/role sengaja diblokir dari MCP.',
        '',
        `## 4. Spesifikasi Lengkap Tools Akun Ini (${props.readTools.length} Baca, ${props.writeTools.length} Usulan & Konfirmasi)`,
        '### Tool Baca Data',
        readSection,
        '',
        '### Tool Usulan & Konfirmasi',
        writeSection,
        '',
        '## 5. Contoh Kalimat Perintah Siap Pakai',
        promptsSection,
    ].join('\n');
});

const copyAllDocs = async () => {
    await copyText(fullDocsMarkdown.value);
    copiedAllDocs.value = true;
    setTimeout(() => {
        copiedAllDocs.value = false;
    }, 2500);
};

const copyEndpoint = async () => {
    await copyText(props.mcpEndpoint);
    copiedUrl.value = true;
    setTimeout(() => {
        copiedUrl.value = false;
    }, 2000);
};

const copyPrompt = async (text: string, index: number) => {
    await copyText(text);
    copiedPromptIdx.value = index;
    setTimeout(() => {
        copiedPromptIdx.value = null;
    }, 2000);
};

const revokeToken = (token: McpTokenItem) => {
    if (confirm(`Cabut akses koneksi MCP untuk "${token.client_name}"?`)) {
        router.post(route('admin.mcp.tokens.revoke', token.id, false), {}, { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Panduan & Dokumentasi MCP" />

    <AppLayout :breadcrumbs="[{ title: 'Dasbor', href: '/admin' }, { title: 'Panduan MCP', href: '/admin/panduan-mcp' }]">
        <div class="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2">
                        <Plug class="h-5 w-5 text-primary" />
                        <h1 class="text-2xl font-bold tracking-tight">Panduan Remote MCP (Claude & ChatGPT)</h1>
                    </div>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Hubungkan akun pengurus Anda ke aplikasi Claude atau ChatGPT di Web maupun HP tanpa perlu membuat API Key sendiri.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold"
                        :class="
                            mcpEnabled
                                ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                : 'bg-amber-500/15 text-amber-800 dark:text-amber-300'
                        "
                    >
                        <ShieldCheck class="h-3.5 w-3.5" />
                        {{ mcpEnabled ? 'MCP Server Aktif' : 'MCP Dinonaktifkan Superadmin' }}
                    </span>

                    <Button type="button" variant="default" size="sm" @click="copyAllDocs" class="h-8 gap-1.5 text-xs">
                        <Check v-if="copiedAllDocs" class="h-3.5 w-3.5" />
                        <Copy v-else class="h-3.5 w-3.5" />
                        <span>{{ copiedAllDocs ? 'Semua Docs Tersalin!' : 'Salin Semua Docs' }}</span>
                    </Button>

                    <Link
                        v-if="isSuperadmin"
                        href="/admin/pengaturan#mcp"
                        class="inline-flex items-center gap-1.5 rounded-lg border bg-card px-3 py-1.5 text-xs font-medium hover:bg-accent"
                    >
                        <span>Kelola di Pengaturan</span>
                        <ExternalLink class="h-3.5 w-3.5" />
                    </Link>
                </div>
            </div>

            <!-- Endpoint Card -->
            <div class="space-y-3 rounded-2xl border bg-card p-5 shadow-xs">
                <div>
                    <h2 class="text-base font-semibold">1. Alamat Endpoint Remote MCP</h2>
                    <p class="text-xs text-muted-foreground">
                        Salin URL berikut dan tempel saat menambahkan Custom MCP Connector di Claude atau ChatGPT (pastikan diakses lewat HTTPS di domain produksi).
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <code class="flex-1 rounded-xl border bg-muted/50 px-3.5 py-2.5 font-mono text-xs md:text-sm break-all">
                        {{ mcpEndpoint }}
                    </code>
                    <Button type="button" variant="outline" size="sm" @click="copyEndpoint" class="h-10 gap-1.5">
                        <Check v-if="copiedUrl" class="h-4 w-4 text-emerald-600" />
                        <Copy v-else class="h-4 w-4" />
                        <span>{{ copiedUrl ? 'Tersalin' : 'Salin URL' }}</span>
                    </Button>
                </div>

                <details class="rounded-xl border border-border/70 bg-muted/30 px-3.5 py-2.5 text-xs">
                    <summary class="cursor-pointer font-medium text-foreground select-none">
                        Detail Teknis Protokol &amp; Endpoint OAuth 2.1 (untuk Developer / Agent Kustom)
                    </summary>
                    <div class="mt-2.5 space-y-1.5 font-mono text-[11px] text-muted-foreground">
                        <p><strong class="text-foreground">Protokol:</strong> {{ oauthInfo.protocol }}</p>
                        <p><strong class="text-foreground">Autentikasi:</strong> {{ oauthInfo.auth }} (Scope: {{ oauthInfo.scope }})</p>
                        <p class="break-all"><strong class="text-foreground">Protected Resource:</strong> {{ oauthInfo.protected_resource_url }}</p>
                        <p class="break-all"><strong class="text-foreground">Authorization Server:</strong> {{ oauthInfo.authorization_server_url }}</p>
                        <p class="break-all"><strong class="text-foreground">DCR Register:</strong> {{ oauthInfo.registration_url }}</p>
                        <p><strong class="text-foreground">Rate Limit:</strong> {{ oauthInfo.rate_limit_mcp }} | Usulan kedaluwarsa {{ oauthInfo.proposal_ttl_minutes }} menit</p>
                    </div>
                </details>
            </div>

            <!-- Setup Guides -->
            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-3 rounded-2xl border bg-card p-5 shadow-xs">
                    <h2 class="text-base font-semibold">2A. Cara Pasang di Claude (Web & HP)</h2>
                    <ol class="list-decimal space-y-2 pl-4 text-xs leading-relaxed text-muted-foreground">
                        <li>Gunakan akun Claude yang mendukung Custom Connectors (Pro / Max / Team / Enterprise).</li>
                        <li>Buka <strong>Settings &gt; Connectors &gt; Add custom connector</strong>.</li>
                        <li>Isi nama bebas (misalnya <strong>Kun Karima CMS</strong>) dan tempel URL endpoint MCP di atas.</li>
                        <li>Klik <strong>Connect / Authorize</strong>. Browser akan membuka layar login Kun Karima.</li>
                        <li>Masuk menggunakan email &amp; password akun pengurus Anda lalu klik <strong>Izinkan Akses</strong>.</li>
                    </ol>
                </div>

                <div class="space-y-3 rounded-2xl border bg-card p-5 shadow-xs">
                    <h2 class="text-base font-semibold">2B. Cara Pasang di ChatGPT (Web & HP)</h2>
                    <ol class="list-decimal space-y-2 pl-4 text-xs leading-relaxed text-muted-foreground">
                        <li>Gunakan paket berbayar ChatGPT (Plus / Pro / Team / Enterprise) dan aktifkan <strong>Developer Mode</strong> di menu <strong>Settings &gt; Connectors</strong>.</li>
                        <li>Klik <strong>Create / Add MCP Connector</strong>, pilih autentikasi <strong>OAuth</strong>.</li>
                        <li>Tempel URL endpoint MCP di atas lalu lanjutkan proses otorisasi.</li>
                        <li>Masuk dengan akun pengurus Kun Karima Anda dan tekan <strong>Izinkan Akses</strong>.</li>
                        <li>Setelah terhubung, konektor dapat dipakai di chat Web maupun aplikasi HP yang sama.</li>
                    </ol>
                </div>
            </div>

            <!-- Security Rules -->
            <div class="space-y-2 rounded-2xl border border-emerald-500/30 bg-emerald-500/5 p-5">
                <div class="flex items-center gap-2 text-sm font-semibold text-emerald-800 dark:text-emerald-300">
                    <ShieldCheck class="h-4 w-4" />
                    <span>Keamanan &amp; Alur Konfirmasi 2-Tahap (Propose lalu Confirm)</span>
                </div>
                <ul class="list-disc space-y-1.5 pl-5 text-xs leading-relaxed text-muted-foreground">
                    <li><strong>OAuth 2.1 + PKCE:</strong> Setiap akses memakai izin login akun masing-masing dan hak akses modul RBAC akun tersebut otomatis berlaku.</li>
                    <li><strong>Tidak Langsung Mengubah Database:</strong> Tool <code>propose_*</code> hanya membuat pratinjau berumur 15 menit. AI akan menampilkan ringkasan Sebelum vs Sesudah lalu meminta persetujuan Anda sebelum memanggil <code>confirm_proposal</code>.</li>
                    <li><strong>Berita Tetap Draf:</strong> Berita baru dari MCP selalu disimpan berstatus <em>Draf</em>.</li>
                    <li><strong>Aksi Sensitif Diblokir:</strong> Penghapusan data, target/nomor WA donasi, biaya/syarat PSB, dan manajemen akun pengguna tidak diekspos ke MCP.</li>
                </ul>
            </div>

            <!-- Tool Catalog for Current User -->
            <div class="space-y-4 rounded-2xl border bg-card p-5 shadow-xs">
                <div>
                    <h2 class="text-base font-semibold">3. Daftar Fungsi (Tools) yang Tersedia untuk Akun Anda</h2>
                    <p class="text-xs text-muted-foreground">
                        Daftar ini menyesuaikan hak akses RBAC akun Anda saat ini.
                    </p>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-2">
                        <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Tool Baca Data ({{ readTools.length }})</p>
                        <div class="space-y-2">
                            <div v-for="t in readTools" :key="t.name" class="rounded-xl border bg-muted/30 p-3 text-xs">
                                <code class="font-mono font-semibold text-foreground">{{ t.name }}</code>
                                <p class="mt-1 text-muted-foreground">{{ t.description }}</p>
                                <div v-if="t.parameters.length > 0" class="mt-2 flex flex-wrap gap-1">
                                    <span
                                        v-for="p in t.parameters"
                                        :key="p.name"
                                        class="rounded border border-border/80 bg-background px-1.5 py-0.5 font-mono text-[10px] text-foreground"
                                    >
                                        {{ p.name }}{{ p.required ? '*' : '' }}: {{ p.enum && p.enum.length > 0 ? p.enum.join('|') : p.type }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Tool Usulan &amp; Konfirmasi ({{ writeTools.length }})</p>
                        <div class="space-y-2">
                            <div v-for="t in writeTools" :key="t.name" class="rounded-xl border bg-muted/30 p-3 text-xs">
                                <code class="font-mono font-semibold text-foreground">{{ t.name }}</code>
                                <p class="mt-1 text-muted-foreground">{{ t.description }}</p>
                                <div v-if="t.parameters.length > 0" class="mt-2 flex flex-wrap gap-1">
                                    <span
                                        v-for="p in t.parameters"
                                        :key="p.name"
                                        class="rounded border border-border/80 bg-background px-1.5 py-0.5 font-mono text-[10px] text-foreground"
                                    >
                                        {{ p.name }}{{ p.required ? '*' : '' }}: {{ p.enum && p.enum.length > 0 ? p.enum.join('|') : p.type }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Sample Prompts -->
            <div class="space-y-3 rounded-2xl border bg-card p-5 shadow-xs">
                <div class="flex items-center gap-2">
                    <Sparkles class="h-4 w-4 text-primary" />
                    <h2 class="text-base font-semibold">4. Contoh Kalimat Perintah di Claude / ChatGPT</h2>
                </div>
                <div class="space-y-2">
                    <div
                        v-for="(prompt, idx) in examplePrompts"
                        :key="idx"
                        class="flex items-center justify-between gap-3 rounded-xl border bg-muted/20 px-3 py-2 text-xs"
                    >
                        <span>{{ prompt }}</span>
                        <Button type="button" variant="ghost" size="sm" @click="copyPrompt(prompt, idx)" class="shrink-0 gap-1 text-xs">
                            <Check v-if="copiedPromptIdx === idx" class="h-3.5 w-3.5 text-emerald-600" />
                            <Copy v-else class="h-3.5 w-3.5" />
                            <span>{{ copiedPromptIdx === idx ? 'Disalin' : 'Salin' }}</span>
                        </Button>
                    </div>
                </div>
            </div>

            <!-- Active Connected MCP Sessions for User -->
            <div class="space-y-3 rounded-2xl border bg-card p-5 shadow-xs">
                <div>
                    <h2 class="text-base font-semibold">5. Aplikasi MCP Terhubung pada Akun Anda</h2>
                    <p class="text-xs text-muted-foreground">
                        Bila perangkat hilang atau Anda ingin memutus koneksi Claude/ChatGPT, tekan Cabut Akses.
                    </p>
                </div>

                <div v-if="tokens.length === 0" class="rounded-xl border border-dashed p-4 text-center text-xs text-muted-foreground">
                    Belum ada aplikasi Claude/ChatGPT yang terhubung dengan akun Anda.
                </div>

                <div v-else class="space-y-2">
                    <div
                        v-for="token in tokens"
                        :key="token.id"
                        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-muted/20 p-3 text-xs"
                    >
                        <div>
                            <p class="font-semibold">{{ token.client_name }}</p>
                            <p class="text-muted-foreground">Terhubung: {{ token.created_at }} | Kedaluwarsa: {{ token.expires_at }}</p>
                        </div>
                        <Button type="button" variant="outline" size="sm" class="gap-1.5 text-destructive hover:bg-destructive/10" @click="revokeToken(token)">
                            <Trash2 class="h-3.5 w-3.5" />
                            <span>Cabut Akses</span>
                        </Button>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
