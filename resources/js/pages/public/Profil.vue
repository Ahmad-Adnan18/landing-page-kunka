<script setup lang="ts">
import BrandStarMark from '@/components/public/BrandStarMark.vue';
import PublicLayout, { type PublicSiteInfo } from '@/layouts/PublicLayout.vue';
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';

interface Caretaker {
    name: string;
    role: string;
    bio: string;
    photo: string | null;
}

defineProps<{
    publicSite: PublicSiteInfo;
    profil: {
        title: string;
        image: string | null;
        content: {
            history?: string;
            vision?: string;
            missions?: string[];
            caretakers?: Caretaker[];
            legality?: string;
        } | null;
    } | null;
    seo: {
        title: string;
        description: string;
    };
}>();

const profilImageBroken = ref(false);

const getInitials = (name: string) =>
    name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() || '')
        .join('');
</script>

<template>
    <Head :title="seo.title">
        <meta name="description" :content="seo.description" />
    </Head>

    <PublicLayout :site="publicSite">
        <div class="mx-auto max-w-5xl space-y-12 px-4 py-10 sm:px-6 lg:py-14">
            <div class="space-y-4">
                <div class="flex items-center gap-2 text-sm font-semibold text-[#9B1F23]">
                    <BrandStarMark :size="14" color="#9B1F23" />
                    <span>Profil Lembaga</span>
                </div>
                <h1 class="max-w-[24ch] text-[clamp(1.85rem,4vw,2.75rem)] font-extrabold leading-tight tracking-tight text-[#181615]">
                    {{ profil?.title || `Profil ${publicSite.name}` }}
                </h1>
                <img
                    v-if="profil?.image && !profilImageBroken"
                    :src="profil.image"
                    :alt="profil.title"
                    fetchpriority="high"
                    width="1200"
                    height="600"
                    class="mt-4 max-h-96 w-full rounded-2xl border border-[#E7E2D9] object-cover"
                    @error="profilImageBroken = true"
                />
            </div>

            <section v-if="profil?.content?.history" class="rounded-2xl border border-[#E7E2D9] bg-white p-6 sm:p-8">
                <h2 class="text-xl font-bold text-[#9B1F23]">Sejarah Pondok</h2>
                <p class="mt-3 max-w-[68ch] whitespace-pre-line text-base leading-relaxed text-[#181615]">{{ profil.content.history }}</p>
            </section>

            <section
                v-if="profil?.content?.vision || (profil?.content?.missions && profil.content.missions.length > 0)"
                class="grid gap-8 md:grid-cols-12"
            >
                <div v-if="profil?.content?.vision" class="rounded-2xl bg-[#9B1F23] p-6 text-white md:col-span-5 sm:p-8">
                    <h2 class="text-sm font-semibold text-[#FBCF0D]">Visi Pondok</h2>
                    <p class="mt-3 font-serif text-xl italic leading-relaxed text-white">{{ profil.content.vision }}</p>
                </div>

                <div
                    v-if="profil?.content?.missions && profil.content.missions.length > 0"
                    class="rounded-2xl border border-[#E7E2D9] bg-white p-6 sm:p-8"
                    :class="profil?.content?.vision ? 'md:col-span-7' : 'md:col-span-12'"
                >
                    <h2 class="text-xl font-bold text-[#181615]">Misi</h2>
                    <ul class="mt-4 space-y-3 text-base leading-relaxed text-[#5C554E]">
                        <li v-for="(mission, idx) in profil.content.missions" :key="idx" class="flex items-start gap-3">
                            <BrandStarMark :size="10" color="#9B1F23" class="mt-2" />
                            <span>{{ mission }}</span>
                        </li>
                    </ul>
                </div>
            </section>

            <section v-if="profil?.content?.caretakers && profil.content.caretakers.length > 0" class="space-y-5">
                <h2 class="text-2xl font-bold tracking-tight text-[#181615]">Pengasuh dan Pimpinan Pondok</h2>
                <div class="grid gap-5 sm:grid-cols-2">
                    <div
                        v-for="(person, idx) in profil.content.caretakers"
                        :key="idx"
                        class="flex items-start gap-4 rounded-2xl border border-[#E7E2D9] bg-white p-5"
                    >
                        <img
                            v-if="person.photo"
                            :src="person.photo"
                            :alt="person.name"
                            loading="lazy"
                            decoding="async"
                            width="64"
                            height="64"
                            class="h-16 w-16 shrink-0 rounded-full border border-[#E7E2D9] object-cover"
                        />
                        <div
                            v-else
                            aria-hidden="true"
                            class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-[#F8ECEC] text-base font-bold text-[#9B1F23]"
                        >
                            {{ getInitials(person.name) }}
                        </div>
                        <div class="space-y-1">
                            <h3 class="text-base font-bold text-[#181615]">{{ person.name }}</h3>
                            <p v-if="person.role" class="text-xs font-semibold text-[#9B1F23]">{{ person.role }}</p>
                            <p v-if="person.bio" class="text-sm leading-relaxed text-[#5C554E]">{{ person.bio }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <section v-if="profil?.content?.legality" class="rounded-2xl border border-[#E7E2D9] bg-white p-6">
                <h2 class="text-lg font-bold text-[#181615]">Legalitas Lembaga</h2>
                <p class="mt-2 max-w-[68ch] whitespace-pre-line text-sm leading-relaxed text-[#5C554E]">{{ profil.content.legality }}</p>
            </section>
        </div>
    </PublicLayout>
</template>
