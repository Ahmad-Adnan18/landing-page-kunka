import { usePage } from '@inertiajs/vue3';
import {
    BookOpen,
    FileText,
    Globe,
    GraduationCap,
    HeartHandshake,
    History,
    LayoutGrid,
    Menu,
    Newspaper,
    Plug,
    Settings,
    Sparkles,
    Users,
    Video,
} from 'lucide-vue-next';
import { computed, type Component } from 'vue';

export interface AdminNavItem {
    title: string;
    shortTitle?: string;
    description?: string;
    href: string;
    icon: Component;
    permission?: string;
    isExternal?: boolean;
}

const CONTENT_NAV_ITEMS: AdminNavItem[] = [
    {
        title: 'Dasbor',
        shortTitle: 'Dasbor',
        description: 'Ringkasan konten dan statistik kunjungan',
        href: '/admin',
        icon: LayoutGrid,
    },
    {
        title: 'Halaman',
        shortTitle: 'Halaman',
        description: 'Hero beranda, slider layanan, dan profil pondok',
        href: '/admin/halaman',
        icon: FileText,
        permission: 'manage_pages',
    },
    {
        title: 'Program & Jadwal',
        shortTitle: 'Program',
        description: 'Jenjang pendidikan dan jadwal harian santri',
        href: '/admin/program',
        icon: GraduationCap,
        permission: 'manage_programs',
    },
    {
        title: 'PSB & FAQ',
        shortTitle: 'PSB',
        description: 'Periode penerimaan santri baru, brosur, dan FAQ',
        href: '/admin/psb',
        icon: BookOpen,
        permission: 'manage_psb',
    },
    {
        title: 'Donasi',
        shortTitle: 'Donasi',
        description: 'Program donasi, narahubung, dan informasi rekening',
        href: '/admin/donasi',
        icon: HeartHandshake,
        permission: 'manage_donations',
    },
    {
        title: 'Berita',
        shortTitle: 'Berita',
        description: 'Artikel berita dan pengumuman resmi pondok',
        href: '/admin/berita',
        icon: Newspaper,
        permission: 'manage_posts',
    },
    {
        title: 'Video',
        shortTitle: 'Video',
        description: 'Video kegiatan YouTube santri Kun Karima',
        href: '/admin/video',
        icon: Video,
        permission: 'manage_videos',
    },
];

const SUPERADMIN_NAV_ITEMS: AdminNavItem[] = [
    {
        title: 'Pengaturan Situs',
        shortTitle: 'Pengaturan',
        description: 'Identitas situs, AI BYOK, MCP, dan cadangan data',
        href: '/admin/pengaturan',
        icon: Settings,
    },
    {
        title: 'Pengguna',
        shortTitle: 'Pengguna',
        description: 'Kelola akun Superadmin, Editor, dan akses menu',
        href: '/admin/pengguna',
        icon: Users,
    },
    {
        title: 'Log Aktivitas',
        shortTitle: 'Log',
        description: 'Riwayat perubahan konten oleh pengurus dan AI',
        href: '/admin/log',
        icon: History,
    },
];

const FOOTER_NAV_ITEMS: AdminNavItem[] = [
    {
        title: 'Lihat Web Publik',
        shortTitle: 'Website',
        description: 'Buka halaman utama website pondok',
        href: '/',
        icon: Globe,
        isExternal: true,
    },
];

const CONTENT_TOOL_PERMISSIONS = ['manage_pages', 'manage_programs', 'manage_psb', 'manage_posts', 'manage_videos'];

export function useAdminNavigation() {
    const page = usePage();

    const authUser = computed(
        () => page.props.auth?.user as { name?: string; email?: string; roles?: string[]; permissions?: string[] } | null,
    );
    const isSuperadmin = computed(() => (authUser.value?.roles ?? []).includes('superadmin'));
    const userPermissions = computed(() => authUser.value?.permissions ?? []);
    const aiAssistantEnabled = computed(() => Boolean((page.props as { aiAssistantEnabled?: boolean }).aiAssistantEnabled));

    const canUseAssistant = computed(
        () => isSuperadmin.value || (aiAssistantEnabled.value && userPermissions.value.includes('use_ai_assistant')),
    );

    const canAccessMcpGuide = computed(
        () => isSuperadmin.value || userPermissions.value.some((perm) => CONTENT_TOOL_PERMISSIONS.includes(perm)),
    );

    const visibleContentNavItems = computed<AdminNavItem[]>(() => {
        const items = CONTENT_NAV_ITEMS.filter(
            (item) => !item.permission || isSuperadmin.value || userPermissions.value.includes(item.permission),
        );

        if (canUseAssistant.value) {
            items.push({
                title: 'Asisten Konten AI',
                shortTitle: 'Asisten AI',
                description: 'Buat draf berita dan pembaruan konten via AI',
                href: '/admin/asisten',
                icon: Sparkles,
            });
        }

        if (canAccessMcpGuide.value) {
            items.push({
                title: 'Panduan MCP',
                shortTitle: 'MCP',
                description: 'Hubungkan Claude atau ChatGPT dengan CMS',
                href: '/admin/panduan-mcp',
                icon: Plug,
            });
        }

        return items;
    });

    const superadminNavItems = computed<AdminNavItem[]>(() => (isSuperadmin.value ? SUPERADMIN_NAV_ITEMS : []));

    const isUrlActive = (href: string): boolean => {
        const currentPath = page.url.split('?')[0];
        if (href === '/admin') {
            return currentPath === '/admin';
        }
        return currentPath === href || currentPath.startsWith(`${href}/`);
    };

    const mobileBottomNavItems = computed<AdminNavItem[]>(() => {
        const items: AdminNavItem[] = [
            {
                title: 'Dasbor',
                shortTitle: 'Dasbor',
                href: '/admin',
                icon: LayoutGrid,
            },
        ];

        const postsItem = visibleContentNavItems.value.find((item) => item.href === '/admin/berita');
        if (postsItem) {
            items.push(postsItem);
        } else {
            const firstModule = visibleContentNavItems.value.find(
                (item) => !['/admin', '/admin/asisten', '/admin/panduan-mcp'].includes(item.href),
            );
            if (firstModule) {
                items.push(firstModule);
            }
        }

        const assistantItem = visibleContentNavItems.value.find((item) => item.href === '/admin/asisten');
        if (assistantItem) {
            items.push(assistantItem);
        }

        items.push({
            title: 'Semua Menu',
            shortTitle: 'Menu',
            href: '/admin/menu',
            icon: Menu,
        });

        return items;
    });

    const isBottomMenuTabActive = computed(() => {
        const currentPath = page.url.split('?')[0];
        if (currentPath === '/admin/menu') {
            return true;
        }
        const directTabHrefs = mobileBottomNavItems.value.filter((i) => i.href !== '/admin/menu').map((i) => i.href);
        return !directTabHrefs.some((href) => isUrlActive(href));
    });

    return {
        authUser,
        isSuperadmin,
        userPermissions,
        visibleContentNavItems,
        superadminNavItems,
        footerNavItems: FOOTER_NAV_ITEMS,
        mobileBottomNavItems,
        isUrlActive,
        isBottomMenuTabActive,
    };
}
