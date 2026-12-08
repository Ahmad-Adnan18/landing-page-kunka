<script setup lang="ts">
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useAdminNavigation } from '@/composables/useAdminNavigation';
import { useAdminPwa } from '@/composables/useAdminPwa';
import { Link } from '@inertiajs/vue3';
import { Download } from 'lucide-vue-next';
import AppLogo from './AppLogo.vue';

const { isSuperadmin, visibleContentNavItems, superadminNavItems, footerNavItems } = useAdminNavigation();
const { canInstall, iosGuideOpen, promptInstall } = useAdminPwa();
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
