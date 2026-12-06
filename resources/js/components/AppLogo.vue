<script setup lang="ts">
interface Props {
    class?: string;
}

defineProps<Props>();
</script>

<template>
    <div class="flex aspect-square size-8 items-center justify-center overflow-hidden rounded-md bg-white p-0.5 ring-1 ring-border">
        <img src="/images/logo-kun-karima.png" alt="Logo Kun Karima" class="h-full w-full object-contain" />
    </div>
    <div class="ml-1 grid flex-1 text-left text-sm">
        <span class="mb-0.5 truncate font-semibold leading-none">Kun Karima</span>
        <span class="truncate text-xs text-muted-foreground">Panel Pengurus</span>
    </div>
</template>
