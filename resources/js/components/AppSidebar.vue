<script setup lang="ts">
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { BookOpen, FileText, Globe, GraduationCap, HeartHandshake, History, LayoutGrid, Newspaper, Plug, Settings, Sparkles, Users, Video } from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from './AppLogo.vue';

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
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
