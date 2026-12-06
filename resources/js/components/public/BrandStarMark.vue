<script setup lang="ts">
withDefaults(
    defineProps<{
        size?: number;
        color?: string;
    }>(),
    {
        size: 16,
        color: 'currentColor',
    },
);
</script>

<template>
    <svg
        :width="size"
        :height="size"
        viewBox="0 0 24 24"
        fill="none"
        aria-hidden="true"
        class="shrink-0"
    >
        <rect x="4.5" y="4.5" width="15" height="15" :fill="color" />
        <rect x="4.5" y="4.5" width="15" height="15" transform="rotate(45 12 12)" :fill="color" />
    </svg>
</template>
