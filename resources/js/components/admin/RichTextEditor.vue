<script setup lang="ts">
import Image from '@tiptap/extension-image';
import Link from '@tiptap/extension-link';
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import { Bold, Heading2, Heading3, ImagePlus, Italic, Link2, List, ListOrdered, LoaderCircle, Maximize2, Minimize2, Quote, Unlink } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps<{
    modelValue: string;
}>();

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
}>();

const fileInput = ref<HTMLInputElement | null>(null);
const uploadingImage = ref(false);
const uploadError = ref('');
const isFullscreen = ref(false);

const editor = useEditor({
    content: props.modelValue || '',
    extensions: [
        StarterKit,
        Image.configure({
            HTMLAttributes: {
                class: 'my-4 max-w-full rounded-lg',
                loading: 'lazy',
            },
        }),
        Link.configure({
            openOnClick: false,
            HTMLAttributes: {
                rel: 'noopener noreferrer',
                target: '_blank',
                class: 'text-primary dark:text-[#F59A9D] underline',
            },
        }),
    ],
    editorProps: {
        attributes: {
            class: 'prose prose-sm dark:prose-invert max-w-none min-h-[260px] p-4 focus:outline-none',
        },
    },
    onUpdate: ({ editor: instance }) => {
        emit('update:modelValue', instance.getHTML());
    },
});

watch(
    () => props.modelValue,
    (value) => {
        if (editor.value && editor.value.getHTML() !== value) {
            editor.value.commands.setContent(value || '', false);
        }
    },
);

const toggleFullscreen = () => {
    isFullscreen.value = !isFullscreen.value;
    if (typeof document !== 'undefined') {
        document.body.style.overflow = isFullscreen.value ? 'hidden' : '';
    }
    editor.value?.commands.focus();
};

const handleKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && isFullscreen.value) {
        isFullscreen.value = false;
        if (typeof document !== 'undefined') {
            document.body.style.overflow = '';
        }
    }
};

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
    if (typeof document !== 'undefined') {
        document.body.style.overflow = '';
    }
    editor.value?.destroy();
});

const setLink = () => {
    if (!editor.value) return;
    const previousUrl = editor.value.getAttributes('link').href || 'https://';
    const url = window.prompt('Masukkan tautan URL (diawali https://):', previousUrl);
    if (url === null) return;
    if (url.trim() === '') {
        editor.value.chain().focus().extendMarkRange('link').unsetLink().run();
        return;
    }
    editor.value.chain().focus().extendMarkRange('link').setLink({ href: url.trim() }).run();
};

const triggerImagePicker = () => {
    uploadError.value = '';
    fileInput.value?.click();
};

const handleImageUpload = async (event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file || !editor.value) return;

    uploadingImage.value = true;
    uploadError.value = '';

    try {
        const formData = new FormData();
        formData.append('image', file);

        const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content || '';
        const response = await fetch(route('admin.media.upload'), {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                Accept: 'application/json',
            },
            body: formData,
        });

        const data = await response.json();
        if (!response.ok) {
            uploadError.value = data?.errors?.image?.[0] || data?.message || 'Gagal mengunggah gambar.';
            return;
        }

        editor.value.chain().focus().setImage({ src: data.url, alt: file.name.replace(/\.[^.]+$/, '') }).run();
    } catch {
        uploadError.value = 'Terjadi kesalahan saat mengunggah gambar.';
    } finally {
        uploadingImage.value = false;
        input.value = '';
    }
};
</script>

<template>
    <Teleport to="body" :disabled="!isFullscreen">
        <div
            :class="
                isFullscreen
                    ? 'fixed inset-0 z-[9999] flex flex-col bg-background pt-[env(safe-area-inset-top)] pb-[env(safe-area-inset-bottom)]'
                    : 'flex flex-col rounded-lg border bg-background'
            "
        >
            <div
                v-if="editor"
                :class="
                    isFullscreen
                        ? 'flex shrink-0 flex-wrap items-center justify-between gap-2 border-b bg-card px-3 py-2.5 shadow-xs md:px-6'
                        : 'sticky top-0 z-10 flex flex-wrap items-center justify-between gap-1 rounded-t-lg border-b bg-muted p-2'
                "
            >
            <div class="flex flex-wrap items-center gap-1">
                <button
                    type="button"
                    @click="editor.chain().focus().toggleBold().run()"
                    :class="['rounded p-1.5 hover:bg-accent', editor.isActive('bold') ? 'bg-accent text-primary dark:text-[#F59A9D]' : '']"
                    title="Tebal"
                >
                    <Bold class="h-4 w-4" />
                </button>
                <button
                    type="button"
                    @click="editor.chain().focus().toggleItalic().run()"
                    :class="['rounded p-1.5 hover:bg-accent', editor.isActive('italic') ? 'bg-accent text-primary dark:text-[#F59A9D]' : '']"
                    title="Miring"
                >
                    <Italic class="h-4 w-4" />
                </button>
                <button
                    type="button"
                    @click="editor.chain().focus().toggleHeading({ level: 2 }).run()"
                    :class="[
                        'rounded p-1.5 hover:bg-accent',
                        editor.isActive('heading', { level: 2 }) ? 'bg-accent text-primary dark:text-[#F59A9D]' : '',
                    ]"
                    title="Subjudul H2"
                >
                    <Heading2 class="h-4 w-4" />
                </button>
                <button
                    type="button"
                    @click="editor.chain().focus().toggleHeading({ level: 3 }).run()"
                    :class="[
                        'rounded p-1.5 hover:bg-accent',
                        editor.isActive('heading', { level: 3 }) ? 'bg-accent text-primary dark:text-[#F59A9D]' : '',
                    ]"
                    title="Subjudul H3"
                >
                    <Heading3 class="h-4 w-4" />
                </button>
                <button
                    type="button"
                    @click="editor.chain().focus().toggleBulletList().run()"
                    :class="['rounded p-1.5 hover:bg-accent', editor.isActive('bulletList') ? 'bg-accent text-primary dark:text-[#F59A9D]' : '']"
                    title="Daftar poin"
                >
                    <List class="h-4 w-4" />
                </button>
                <button
                    type="button"
                    @click="editor.chain().focus().toggleOrderedList().run()"
                    :class="['rounded p-1.5 hover:bg-accent', editor.isActive('orderedList') ? 'bg-accent text-primary dark:text-[#F59A9D]' : '']"
                    title="Daftar bernomor"
                >
                    <ListOrdered class="h-4 w-4" />
                </button>
                <button
                    type="button"
                    @click="editor.chain().focus().toggleBlockquote().run()"
                    :class="['rounded p-1.5 hover:bg-accent', editor.isActive('blockquote') ? 'bg-accent text-primary dark:text-[#F59A9D]' : '']"
                    title="Kutipan"
                >
                    <Quote class="h-4 w-4" />
                </button>
                <button type="button" @click="setLink" class="rounded p-1.5 hover:bg-accent" title="Tambah tautan">
                    <Link2 class="h-4 w-4" />
                </button>
                <button
                    v-if="editor.isActive('link')"
                    type="button"
                    @click="editor.chain().focus().unsetLink().run()"
                    class="rounded p-1.5 hover:bg-accent"
                    title="Hapus tautan"
                >
                    <Unlink class="h-4 w-4" />
                </button>

                <div class="mx-1 h-5 w-px bg-border" />

                <button
                    type="button"
                    @click="triggerImagePicker"
                    :disabled="uploadingImage"
                    class="inline-flex items-center gap-1.5 rounded bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary hover:bg-primary/20 disabled:opacity-50 dark:bg-primary/20 dark:text-[#F59A9D]"
                >
                    <LoaderCircle v-if="uploadingImage" class="h-3.5 w-3.5 animate-spin" />
                    <ImagePlus v-else class="h-3.5 w-3.5" />
                    <span>{{ uploadingImage ? 'Mengunggah...' : 'Sisipkan Gambar' }}</span>
                </button>
                <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="handleImageUpload" />
            </div>

            <button
                type="button"
                @click="toggleFullscreen"
                :title="isFullscreen ? 'Keluar layar penuh (Esc)' : 'Edit layar penuh'"
                class="inline-flex items-center gap-1.5 rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium text-foreground transition-colors hover:bg-accent"
            >
                <Minimize2 v-if="isFullscreen" class="h-3.5 w-3.5" />
                <Maximize2 v-else class="h-3.5 w-3.5" />
                <span>{{ isFullscreen ? 'Selesai' : 'Layar Penuh' }}</span>
            </button>
        </div>

        <p v-if="uploadError" class="shrink-0 border-b bg-red-50 px-3 py-1.5 text-xs text-red-700 dark:bg-red-950/60 dark:text-red-200">
            {{ uploadError }}
        </p>

        <div :class="isFullscreen ? 'flex-1 overflow-y-auto px-3 py-4 md:px-6' : 'max-h-[65vh] overflow-y-auto'">
            <div :class="isFullscreen ? 'mx-auto min-h-full max-w-4xl rounded-xl border border-border bg-card shadow-xs' : ''">
                <EditorContent :editor="editor" />
            </div>
        </div>
        </div>
    </Teleport>
</template>
