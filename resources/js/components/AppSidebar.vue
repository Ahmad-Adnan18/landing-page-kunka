<script setup lang="ts">
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useAdminPwa } from '@/composables/useAdminPwa';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { BookOpen, Download, FileText, Globe, GraduationCap, HeartHandshake, History, LayoutGrid, Newspaper, Plug, Settings, Sparkles, Users, Video } from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from './AppLogo.vue';

const { canInstall, iosGuideOpen, promptInstall } = useAdminPwa();

const page = usePage();
const authUser = computed(() => page.props.auth?.user as { roles?: string[]; permissions?: string[] } | null);
const isSuperadmin = computed(() => (authUser.value?.roles ?? []).includes('superadmin'));
const userPermissions = computed(() => authUser.value?.permissions ?? []);
const aiAssistantEnabled = computed(() => Boolean((page.props as { aiAssistantEnabled?: boolean }).aiAssistantEnabled));

const allContentNavItems: Array<NavItem & { permission?: string }> = [
    {
        title: 'Dasbor',
        href: '/admin',
        icon: LayoutGrid,
    },
    {
        title: 'Halaman',
        href: '/admin/halaman',
        icon: FileText,
        permission: 'manage_pages',
    },
    {
        title: 'Program & Jadwal',
        href: '/admin/program',
        icon: GraduationCap,
        permission: 'manage_programs',
    },
    {
        title: 'PSB & FAQ',
        href: '/admin/psb',
        icon: BookOpen,
        permission: 'manage_psb',
    },
    {
        title: 'Donasi',
        href: '/admin/donasi',
        icon: HeartHandshake,
        permission: 'manage_donations',
    },
    {
        title: 'Berita',
        href: '/admin/berita',
        icon: Newspaper,
        permission: 'manage_posts',
    },
    {
        title: 'Video',
        href: '/admin/video',
        icon: Video,
        permission: 'manage_videos',
    },
];

const visibleContentNavItems = computed<NavItem[]>(() => {
    const base = allContentNavItems.filter(
        (item) => !item.permission || isSuperadmin.value || userPermissions.value.includes(item.permission),
    );

    if (isSuperadmin.value || (aiAssistantEnabled.value && userPermissions.value.includes('use_ai_assistant'))) {
        base.push({
            title: 'Asisten Konten AI',
            href: '/admin/asisten',
            icon: Sparkles,
        });
    }

    if (
        isSuperadmin.value ||
        userPermissions.value.some((perm) =>
            ['manage_pages', 'manage_programs', 'manage_psb', 'manage_posts', 'manage_videos'].includes(perm),
        )
    ) {
        base.push({
            title: 'Panduan MCP',
            href: '/admin/panduan-mcp',
            icon: Plug,
        });
    }

    return base;
});

const superadminNavItems: NavItem[] = [
    {
        title: 'Pengaturan Situs',
        href: '/admin/pengaturan',
        icon: Settings,
    },
    {
        title: 'Pengguna',
        href: '/admin/pengguna',
        icon: Users,
    },
    {
        title: 'Log Aktivitas',
        href: '/admin/log',
        icon: History,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Lihat Web Publik',
        href: '/',
        icon: Globe,
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="route('admin.dashboard')">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="visibleContentNavItems" label="Konten Publik" />
            <NavMain v-if="isSuperadmin" :items="superadminNavItems" label="Administrasi" />
        </SidebarContent>

        <SidebarFooter>
            <SidebarMenu v-if="canInstall">
                <SidebarMenuItem>
                    <SidebarMenuButton tooltip="Pasang Aplikasi Admin" @click="promptInstall">
                        <Download />
                        <span>Pasang Aplikasi</span>
                    </SidebarMenuButton>
                </SidebarMenuItem>
                <div
                    v-if="iosGuideOpen"
                    class="mx-2 mb-1 rounded-lg border border-sidebar-border bg-sidebar-accent/70 p-2.5 text-[11px] leading-relaxed text-sidebar-foreground group-data-[collapsible=icon]:hidden"
                >
                    Ketuk ikon <strong>Bagikan (Share)</strong> di Safari lalu pilih <strong>Tambah ke Layar Utama</strong>.
                </div>
            </SidebarMenu>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
