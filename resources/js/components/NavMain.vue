<script setup lang="ts">
import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

withDefaults(
    defineProps<{
        items: NavItem[];
        label?: string;
    }>(),
    {
        label: 'Konten Publik',
    },
);

const page = usePage<SharedData>();
const currentPath = computed(() => page.url.split('?')[0]);

const isItemActive = (href: string) => {
    if (href === '/admin') {
        return currentPath.value === '/admin';
    }
    return currentPath.value === href || currentPath.value.startsWith(`${href}/`);
};
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel>{{ label }}</SidebarGroupLabel>
        <SidebarMenu>
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton as-child :is-active="isItemActive(item.href)" :tooltip="item.title">
                    <Link :href="item.href" class="!cursor-pointer select-none">
                        <component :is="item.icon" class="pointer-events-none" aria-hidden="true" />
                        <span class="pointer-events-none group-data-[collapsible=icon]:hidden">{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
