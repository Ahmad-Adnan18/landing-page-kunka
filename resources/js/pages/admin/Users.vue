<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface UserItem {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    role: string;
    permissions: string[];
    created_at: string | null;
}

const props = defineProps<{
    users: UserItem[];
    availablePermissions: Record<string, string>;
}>();

const page = usePage();
const currentUserId = computed(() => (page.props.auth?.user as { id: number } | null)?.id);
const allPermissionKeys = computed(() => Object.keys(props.availablePermissions));

const editingId = ref<number | null>(null);

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    role: 'editor',
    permissions: [...allPermissionKeys.value] as string[],
    is_active: true,
});

const startCreate = () => {
    editingId.value = null;
    form.reset();
    form.role = 'editor';
    form.permissions = [...allPermissionKeys.value];
    form.is_active = true;
    form.clearErrors();
};

const startEdit = (user: UserItem) => {
    editingId.value = user.id;
    form.name = user.name;
    form.email = user.email;
    form.password = '';
    form.password_confirmation = '';
    form.role = user.role;
    form.permissions = user.role === 'superadmin' ? [...allPermissionKeys.value] : [...user.permissions];
    form.is_active = user.is_active;
    form.clearErrors();
};

const selectAllPermissions = () => {
    form.permissions = [...allPermissionKeys.value];
};

const clearPermissions = () => {
    form.permissions = [];
};

const submit = () => {
    if (editingId.value) {
        form.put(route('admin.users.update', editingId.value), {
            preserveScroll: true,
            onSuccess: () => startCreate(),
        });
    } else {
        form.post(route('admin.users.store'), {
            preserveScroll: true,
            onSuccess: () => startCreate(),
        });
    }
};

const deleteUser = (user: UserItem) => {
    if (confirm(`Hapus akun ${user.name}?`)) {
        router.delete(route('admin.users.destroy', user.id), { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Kelola Pengguna" />

    <AppLayout :breadcrumbs="[{ title: 'Dasbor', href: '/admin' }, { title: 'Pengguna', href: '/admin/pengguna' }]">
        <div class="mx-auto grid w-full max-w-6xl gap-6 p-4 md:grid-cols-3 md:p-6">
            <div class="min-w-0 space-y-4 md:col-span-2">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight">Kelola Pengguna</h1>
                    <p class="text-sm text-muted-foreground">
                        Atur akun Superadmin dan Editor. Akun Editor dapat diberi akses penuh konten atau dibatasi hanya ke menu tertentu.
                    </p>
                </div>

                <div class="overflow-x-auto rounded-xl border bg-card shadow-sm">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b bg-muted/40 text-xs uppercase text-muted-foreground">
                            <tr>
                                <th class="px-4 py-3">Nama & Email</th>
                                <th class="px-4 py-3">Peran & Akses Menu</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="user in users" :key="user.id">
                                <td class="px-4 py-3">
                                    <p class="font-medium">{{ user.name }}</p>
                                    <p class="text-xs text-muted-foreground">{{ user.email }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-medium capitalize">{{ user.role }}</p>
                                    <p v-if="user.role === 'superadmin'" class="text-xs text-muted-foreground">Akses penuh semua menu</p>
                                    <p v-else-if="user.permissions.length === allPermissionKeys.length" class="text-xs text-muted-foreground">
                                        Semua akses menu ({{ user.permissions.length }})
                                    </p>
                                    <div v-else class="mt-1 flex flex-wrap gap-1">
                                        <span
                                            v-for="perm in user.permissions"
                                            :key="perm"
                                            class="rounded bg-accent px-2 py-0.5 text-[11px] font-medium text-accent-foreground"
                                        >
                                            {{ availablePermissions[perm] || perm }}
                                        </span>
                                        <span v-if="user.permissions.length === 0" class="text-xs text-destructive">Belum ada akses menu</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium"
                                        :class="
                                            user.is_active
                                                ? 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200'
                                                : 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200'
                                        "
                                    >
                                        {{ user.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex items-center gap-1">
                                        <Button variant="ghost" size="sm" @click="startEdit(user)" title="Ubah">
                                            <Pencil class="h-4 w-4" />
                                        </Button>
                                        <Button
                                            v-if="user.id !== currentUserId"
                                            variant="ghost"
                                            size="sm"
                                            class="text-destructive"
                                            @click="deleteUser(user)"
                                            title="Hapus"
                                        >
                                            <Trash2 class="h-4 w-4" />
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="rounded-xl border bg-card p-5 shadow-sm">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-base font-semibold">{{ editingId ? 'Edit Pengguna' : 'Tambah Pengguna' }}</h2>
                    <Button v-if="editingId" variant="ghost" size="sm" @click="startCreate">
                        <Plus class="mr-1 h-3.5 w-3.5" /> Baru
                    </Button>
                </div>

                <form @submit.prevent="submit" class="space-y-4">
                    <div class="space-y-1.5">
                        <Label for="user_name">Nama</Label>
                        <Input id="user_name" v-model="form.name" required />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="user_email">Email</Label>
                        <Input id="user_email" v-model="form.email" type="email" required />
                        <InputError :message="form.errors.email" />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="user_role">Peran</Label>
                        <select id="user_role" v-model="form.role" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm">
                            <option value="editor">Editor (sesuai akses menu)</option>
                            <option value="superadmin">Superadmin (akses penuh)</option>
                        </select>
                        <InputError :message="form.errors.role" />
                    </div>

                    <div v-if="form.role === 'editor'" class="space-y-2 rounded-lg border border-border bg-background/60 p-3">
                        <div class="flex items-center justify-between">
                            <Label class="text-xs font-semibold">Akses Menu Editor</Label>
                            <div class="flex gap-2 text-xs">
                                <button type="button" @click="selectAllPermissions" class="text-primary hover:underline dark:text-[#F59A9D]">
                                    Semua
                                </button>
                                <button type="button" @click="clearPermissions" class="text-muted-foreground hover:underline">Kosongkan</button>
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <label v-for="(label, key) in availablePermissions" :key="key" class="flex items-center gap-2 text-sm">
                                <input v-model="form.permissions" :value="key" type="checkbox" class="rounded border-input" />
                                <span>{{ label }}</span>
                            </label>
                        </div>
                        <InputError :message="form.errors.permissions" />
                    </div>

                    <p v-else class="rounded-lg border border-border bg-muted/40 p-3 text-xs text-muted-foreground">
                        Superadmin otomatis memiliki akses ke semua menu konten, pengaturan situs, manajemen pengguna, dan log aktivitas.
                    </p>

                    <div class="space-y-1.5">
                        <Label for="user_password">{{ editingId ? 'Kata Sandi Baru (kosongkan jika tetap)' : 'Kata Sandi' }}</Label>
                        <Input id="user_password" v-model="form.password" type="password" :required="!editingId" />
                        <InputError :message="form.errors.password" />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="user_password_confirm">Konfirmasi Kata Sandi</Label>
                        <Input id="user_password_confirm" v-model="form.password_confirmation" type="password" :required="!editingId" />
                    </div>

                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="form.is_active" type="checkbox" class="rounded border-input" />
                        <span>Akun aktif (dapat masuk)</span>
                    </label>
                    <InputError :message="form.errors.is_active" />

                    <Button type="submit" class="w-full" :disabled="form.processing">
                        {{ form.processing ? 'Menyimpan...' : editingId ? 'Perbarui Pengguna' : 'Buat Pengguna' }}
                    </Button>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
