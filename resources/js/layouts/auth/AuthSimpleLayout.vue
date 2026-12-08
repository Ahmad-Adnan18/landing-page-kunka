<script setup lang="ts">
import { useAppearance } from '@/composables/useAppearance';
import { Link } from '@inertiajs/vue3';
import { Moon, Sun } from 'lucide-vue-next';
import { computed } from 'vue';

defineProps<{
    title?: string;
    description?: string;
}>();

const { isDark, toggleLightDark } = useAppearance();
const isAdminLogin = computed(() => typeof window !== 'undefined' && window.location.pathname === '/admin/login');
</script>

<template>
    <div class="relative flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 text-foreground md:p-10">
        <button
            type="button"
            @click="toggleLightDark($event)"
            :aria-label="isDark ? 'Aktifkan mode terang' : 'Aktifkan mode gelap'"
            class="fixed right-4 top-4 inline-flex min-h-[40px] items-center gap-2 rounded-xl border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-accent"
        >
            <Sun v-if="isDark" class="h-4 w-4 text-[#FBCF0D]" aria-hidden="true" />
            <Moon v-else class="h-4 w-4" aria-hidden="true" />
            <span>{{ isDark ? 'Mode Terang' : 'Mode Gelap' }}</span>
        </button>

        <div class="w-full max-w-md rounded-2xl border border-border bg-card p-6 text-card-foreground shadow-sm sm:p-8">
            <div class="flex flex-col gap-6">
                <div class="flex flex-col items-center gap-3 text-center">
                    <div
                        v-if="isAdminLogin"
                        class="inline-flex items-center gap-2 rounded-xl bg-white p-2 ring-1 ring-border"
                    >
                        <img src="/images/logo-kun-karima.png" alt="Pondok Pesantren Kun Karima" class="h-12 w-auto object-contain" />
                    </div>
                    <Link v-else :href="route('home')" class="inline-flex items-center gap-2 rounded-xl bg-white p-2 ring-1 ring-border">
                        <img src="/images/logo-kun-karima.png" alt="Pondok Pesantren Kun Karima" class="h-12 w-auto object-contain" />
                    </Link>
                    <div class="space-y-1">
                        <h1 class="text-xl font-bold tracking-tight text-card-foreground">{{ title }}</h1>
                        <p class="text-sm text-muted-foreground">{{ description }}</p>
                    </div>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
