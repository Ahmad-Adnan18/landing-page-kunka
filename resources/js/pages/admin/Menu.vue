<script setup lang="ts">
import { useAdminNavigation } from '@/composables/useAdminNavigation';
import { useAdminPwa } from '@/composables/useAdminPwa';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronRight, Download, Globe, LogOut, ShieldCheck, UserCog } from 'lucide-vue-next';

const { authUser, isSuperadmin, visibleContentNavItems, superadminNavItems, isUrlActive } = useAdminNavigation();
const { canInstall, isInstalled, iosGuideOpen, promptInstall } = useAdminPwa();

const logout = () => {
    router.post(isInstalled.value ? route('admin.logout') : route('logout'));
};
</script>

<template>
    <Head title="Semua Menu Admin" />

    <AppLayout :breadcrumbs="[{ title: 'Dasbor', href: '/admin' }, { title: 'Menu', href: '/admin/menu' }]">
        <div class="mx-auto w-full max-w-3xl space-y-5 p-4 md:p-6">
            <!-- Account Summary Card -->
            <div class="flex items-center justify-between gap-3 rounded-2xl border border-border bg-card p-4 shadow-xs">
                <div class="min-w-0">
                    <p class="truncate text-base font-bold text-foreground">{{ authUser?.name || 'Pengurus' }}</p>
                    <p class="truncate text-xs text-muted-foreground">{{ authUser?.email }}</p>
                </div>
                <span
                    class="inline-flex shrink-0 items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold"
                    :class="
                        isSuperadmin
                            ? 'bg-primary/12 text-primary dark:bg-[#9B1F23]/25 dark:text-[#F59A9D]'
                            : 'bg-accent text-accent-foreground'
                    "
                >
                    <ShieldCheck class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>{{ isSuperadmin ? 'Superadmin' : 'Editor' }}</span>
                </span>
            </div>

            <!-- Konten Publik & AI -->
            <section class="space-y-2.5">
                <h2 class="px-1 text-xs font-semibold uppercase tracking-wider text-muted-foreground">Konten Publik &amp; Asisten</h2>
                <div class="divide-y divide-border overflow-hidden rounded-2xl border border-border bg-card shadow-xs">
                    <Link
                        v-for="item in visibleContentNavItems"
                        :key="item.href"
                        :href="item.href"
                        class="flex min-h-[56px] items-center gap-3 px-4 py-3 transition-colors hover:bg-accent/50"
                        :class="isUrlActive(item.href) ? 'bg-primary/5 dark:bg-[#9B1F23]/15' : ''"
                    >
                        <span
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-background text-foreground"
                            :class="isUrlActive(item.href) ? 'border-primary/40 text-primary dark:text-[#F59A9D]' : ''"
                        >
                            <component :is="item.icon" class="h-4 w-4" aria-hidden="true" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-foreground">{{ item.title }}</p>
                            <p v-if="item.description" class="truncate text-xs text-muted-foreground">{{ item.description }}</p>
                        </div>
                        <ChevronRight class="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                    </Link>
                </div>
            </section>

            <!-- Administrasi (Superadmin Only) -->
            <section v-if="superadminNavItems.length > 0" class="space-y-2.5">
                <h2 class="px-1 text-xs font-semibold uppercase tracking-wider text-muted-foreground">Administrasi</h2>
                <div class="divide-y divide-border overflow-hidden rounded-2xl border border-border bg-card shadow-xs">
                    <Link
                        v-for="item in superadminNavItems"
                        :key="item.href"
                        :href="item.href"
                        class="flex min-h-[56px] items-center gap-3 px-4 py-3 transition-colors hover:bg-accent/50"
                        :class="isUrlActive(item.href) ? 'bg-primary/5 dark:bg-[#9B1F23]/15' : ''"
                    >
                        <span
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-background text-foreground"
                            :class="isUrlActive(item.href) ? 'border-primary/40 text-primary dark:text-[#F59A9D]' : ''"
                        >
                            <component :is="item.icon" class="h-4 w-4" aria-hidden="true" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-foreground">{{ item.title }}</p>
                            <p v-if="item.description" class="truncate text-xs text-muted-foreground">{{ item.description }}</p>
                        </div>
                        <ChevronRight class="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                    </Link>
                </div>
            </section>

            <!-- Akun & Aplikasi -->
            <section class="space-y-2.5">
                <h2 class="px-1 text-xs font-semibold uppercase tracking-wider text-muted-foreground">Akun &amp; Aplikasi</h2>
                <div class="divide-y divide-border overflow-hidden rounded-2xl border border-border bg-card shadow-xs">
                    <Link
                        :href="route('profile.edit')"
                        class="flex min-h-[56px] items-center gap-3 px-4 py-3 transition-colors hover:bg-accent/50"
                    >
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-background text-foreground">
                            <UserCog class="h-4 w-4" aria-hidden="true" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-foreground">Pengaturan Akun</p>
                            <p class="truncate text-xs text-muted-foreground">Ubah profil, kata sandi, dan tampilan</p>
                        </div>
                        <ChevronRight class="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                    </Link>

                    <button
                        v-if="canInstall"
                        type="button"
                        @click="promptInstall"
                        class="flex min-h-[56px] w-full items-center gap-3 px-4 py-3 text-left transition-colors hover:bg-accent/50"
                    >
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-background text-primary dark:text-[#F59A9D]">
                            <Download class="h-4 w-4" aria-hidden="true" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-foreground">Pasang Aplikasi Admin</p>
                            <p class="truncate text-xs text-muted-foreground">Tambahkan ikon ke layar utama perangkat</p>
                        </div>
                        <ChevronRight class="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                    </button>

                    <div
                        v-if="iosGuideOpen"
                        class="bg-muted/40 px-4 py-3 text-xs leading-relaxed text-muted-foreground"
                    >
                        Di Safari iOS: ketuk ikon <strong class="text-foreground">Bagikan (Share)</strong> lalu pilih
                        <strong class="text-foreground">Tambah ke Layar Utama</strong>.
                    </div>

                    <a
                        href="/"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="flex min-h-[56px] items-center gap-3 px-4 py-3 transition-colors hover:bg-accent/50"
                    >
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-background text-foreground">
                            <Globe class="h-4 w-4" aria-hidden="true" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-foreground">Lihat Web Publik</p>
                            <p class="truncate text-xs text-muted-foreground">Buka halaman website utama di tab baru</p>
                        </div>
                        <ChevronRight class="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                    </a>

                    <button
                        type="button"
                        @click="logout"
                        class="flex min-h-[56px] w-full items-center gap-3 px-4 py-3 text-left text-destructive transition-colors hover:bg-destructive/10"
                    >
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-destructive/30 bg-background text-destructive">
                            <LogOut class="h-4 w-4" aria-hidden="true" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold">Keluar (Log out)</p>
                            <p class="truncate text-xs text-muted-foreground">Akhiri sesi akun pengurus</p>
                        </div>
                    </button>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
