<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    settings: {
        site_name: string;
        site_tagline: string;
        site_logo: string;
        wa_psb_number: string;
        wa_psb_message: string;
        address: string;
        maps_embed_url: string;
        maps_link_url: string;
        instagram_url: string;
        youtube_url: string;
        facebook_url: string;
        umami_website_id: string;
        umami_script_url: string;
        ga4_measurement_id: string;
    };
}>();

const form = useForm({
    site_name: props.settings.site_name,
    site_tagline: props.settings.site_tagline,
    site_logo: null as File | null,
    wa_psb_number: props.settings.wa_psb_number,
    wa_psb_message: props.settings.wa_psb_message,
    address: props.settings.address,
    maps_embed_url: props.settings.maps_embed_url,
    maps_link_url: props.settings.maps_link_url,
    instagram_url: props.settings.instagram_url,
    youtube_url: props.settings.youtube_url,
    facebook_url: props.settings.facebook_url,
    umami_website_id: props.settings.umami_website_id,
    umami_script_url: props.settings.umami_script_url,
    ga4_measurement_id: props.settings.ga4_measurement_id,
});

const submit = () => {
    form.post(route('admin.settings.update'), {
        forceFormData: true,
        preserveScroll: true,
    });
};
</script>

<template>
    <Head title="Pengaturan Situs" />

    <AppLayout :breadcrumbs="[{ title: 'Dasbor', href: '/admin' }, { title: 'Pengaturan Situs', href: '/admin/pengaturan' }]">
        <div class="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Pengaturan Situs & WhatsApp</h1>
                <p class="text-sm text-muted-foreground">Hanya Superadmin yang dapat mengubah identitas pondok, nomor WhatsApp resmi, dan analitik.</p>
            </div>

            <form @submit.prevent="submit" class="space-y-6">
                <div class="space-y-4 rounded-xl border bg-card p-5 shadow-sm">
                    <h2 class="text-base font-semibold">Identitas Pondok</h2>

                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="site_name">Nama Pondok Pesantren</Label>
                            <Input id="site_name" v-model="form.site_name" required />
                            <InputError :message="form.errors.site_name" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="site_tagline">Slogan / Tagline</Label>
                            <Input id="site_tagline" v-model="form.site_tagline" />
                            <InputError :message="form.errors.site_tagline" />
                        </div>
                    </div>

                    <div class="space-y-2">
                        <Label for="site_logo">Logo Pondok (JPG/PNG/WebP maks 2 MB)</Label>
                        <div class="flex flex-wrap items-center gap-4">
                            <img :src="settings.site_logo" alt="Logo saat ini" class="h-14 w-auto rounded border bg-white p-1" />
                            <input
                                id="site_logo"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                class="text-sm"
                                @change="form.site_logo = ($event.target as HTMLInputElement).files?.[0] ?? null"
                            />
                        </div>
                        <InputError :message="form.errors.site_logo" />
                    </div>
                </div>

                <div class="space-y-4 rounded-xl border bg-card p-5 shadow-sm">
                    <h2 class="text-base font-semibold">WhatsApp Resmi PSB</h2>
                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="wa_psb_number">Nomor WhatsApp PSB (diawali 62, 10–15 digit)</Label>
                            <Input id="wa_psb_number" v-model="form.wa_psb_number" placeholder="6281234567890" required />
                            <InputError :message="form.errors.wa_psb_number" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="wa_psb_message">Pesan Otomatis Tombol WhatsApp</Label>
                            <Input id="wa_psb_message" v-model="form.wa_psb_message" />
                            <InputError :message="form.errors.wa_psb_message" />
                        </div>
                    </div>
                </div>

                <div class="space-y-4 rounded-xl border bg-card p-5 shadow-sm">
                    <h2 class="text-base font-semibold">Alamat, Peta & Media Sosial</h2>
                    <div class="space-y-1.5">
                        <Label for="address">Alamat Lengkap</Label>
                        <textarea
                            id="address"
                            v-model="form.address"
                            rows="2"
                            class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                        />
                        <InputError :message="form.errors.address" />
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="maps_link_url">Tautan Google Maps (https://...)</Label>
                            <Input id="maps_link_url" v-model="form.maps_link_url" placeholder="https://maps.google.com/..." />
                            <InputError :message="form.errors.maps_link_url" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="maps_embed_url">Tautan Embed Iframe Google Maps (https://...)</Label>
                            <Input id="maps_embed_url" v-model="form.maps_embed_url" placeholder="https://www.google.com/maps/embed?..." />
                            <InputError :message="form.errors.maps_embed_url" />
                        </div>
                    </div>

                    <div class="grid gap-4 md:grid-cols-3">
                        <div class="space-y-1.5">
                            <Label for="instagram_url">Instagram (https://...)</Label>
                            <Input id="instagram_url" v-model="form.instagram_url" placeholder="https://instagram.com/..." />
                            <InputError :message="form.errors.instagram_url" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="youtube_url">YouTube (https://...)</Label>
                            <Input id="youtube_url" v-model="form.youtube_url" placeholder="https://youtube.com/@..." />
                            <InputError :message="form.errors.youtube_url" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="facebook_url">Facebook (https://...)</Label>
                            <Input id="facebook_url" v-model="form.facebook_url" placeholder="https://facebook.com/..." />
                            <InputError :message="form.errors.facebook_url" />
                        </div>
                    </div>
                </div>

                <div class="space-y-4 rounded-xl border bg-card p-5 shadow-sm">
                    <h2 class="text-base font-semibold">Analitik Tambahan (Opsional)</h2>
                    <p class="text-xs text-muted-foreground">Analitik event internal (klik WA, donasi, unduh brosur, video, share berita) selalu aktif otomatis.</p>
                    <div class="grid gap-4 md:grid-cols-3">
                        <div class="space-y-1.5">
                            <Label for="umami_website_id">Umami Website ID</Label>
                            <Input id="umami_website_id" v-model="form.umami_website_id" />
                            <InputError :message="form.errors.umami_website_id" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="umami_script_url">Umami Script URL (https://...)</Label>
                            <Input id="umami_script_url" v-model="form.umami_script_url" />
                            <InputError :message="form.errors.umami_script_url" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="ga4_measurement_id">GA4 Measurement ID</Label>
                            <Input id="ga4_measurement_id" v-model="form.ga4_measurement_id" placeholder="G-XXXXXXXXXX" />
                            <InputError :message="form.errors.ga4_measurement_id" />
                        </div>
                    </div>
                </div>

                <div class="flex justify-end">
                    <Button type="submit" :disabled="form.processing">
                        {{ form.processing ? 'Menyimpan...' : 'Simpan Pengaturan' }}
                    </Button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
