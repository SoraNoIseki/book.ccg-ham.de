<script setup lang="ts">
import { computed, ref } from 'vue';
import { storeToRefs } from 'pinia';
import { useLibraryStore } from '../store/library';
import type { BookEdit, BookInfo } from '../types';

// Edit the details of an existing book (managers). Changing the catalogue number renames the
// copies too (CODE.1, CODE.2 ...), so labels that are already stuck on the books no longer match.
const props = defineProps<{ book: BookInfo }>();
const emit = defineEmits<{ (e: 'done'): void }>();

const lib = useLibraryStore();
const { isBusy } = storeToRefs(lib);

const form = ref<BookEdit>({
    code: props.book.code,
    title: props.book.title,
    subtitle: props.book.subtitle ?? '',
    isbn: props.book.isbn ?? '',
    author: props.book.author ?? '',
    publisher: props.book.publisher ?? '',
    category: props.book.category ?? '',
});

const coverUrl = ref<string | null>(null); // set by a re-scan, saved together with the other fields
const { isLookingUpIsbn } = storeToRefs(lib);
const rescanned = ref(false);

/** Ask Google Books again and fill the form with the answer; the manager still has to press save. */
async function rescan(): Promise<void> {
    const m = await lib.rescanIsbn(form.value.isbn.trim());
    if (!m) return;
    form.value.title = m.title ?? form.value.title;
    form.value.subtitle = m.subtitle ?? '';
    form.value.author = m.author ?? '';
    form.value.publisher = m.publisher ?? '';
    coverUrl.value = m.cover_url;
    rescanned.value = true;
}

const codeChanged = computed(() => form.value.code.trim() !== props.book.code);

async function save(): Promise<void> {
    const fields: BookEdit = coverUrl.value ? { ...form.value, cover_url: coverUrl.value } : form.value;
    if (await lib.updateBook(props.book, fields)) emit('done');
}

// ---- Delete (managers) ----
const copyLocked = (c: { loan: unknown }) => !!c.loan || props.book.copies.length <= 1;

async function removeCopy(id: number, code: string): Promise<void> {
    if (!window.confirm(`确定删除 ${code} 吗？这一册的借阅记录也会一起删除，不能恢复。`)) return;
    await lib.deleteCopy(id);
}

async function removeBook(): Promise<void> {
    const n = props.book.copies.length;
    if (!window.confirm(`确定删除《${props.book.title}》吗？\n\n共 ${n} 册和它们的借阅记录都会被删除，不能恢复。`)) return;
    if (await lib.deleteBook(props.book)) emit('done');
}

const field = 'w-full h-11 mt-1 px-3 rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-sm focus:border-primary-500 focus:ring-primary-500';
</script>

<template>
    <form @submit.prevent="save" class="space-y-3">
        <label class="block text-xs text-gray-500">书名 *
            <input v-model="form.title" type="text" required :class="field" />
        </label>
        <label class="block text-xs text-gray-500">副标题
            <input v-model="form.subtitle" type="text" :class="field" />
        </label>
        <div class="grid grid-cols-2 gap-3">
            <label class="block text-xs text-gray-500">作者
                <input v-model="form.author" type="text" :class="field" class="min-w-0" />
            </label>
            <label class="block text-xs text-gray-500">出版社
                <input v-model="form.publisher" type="text" :class="field" class="min-w-0" />
            </label>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <label class="block text-xs text-gray-500">分类
                <input v-model="form.category" type="text" :class="field" class="min-w-0" />
            </label>
            <label class="block text-xs text-gray-500">编号 *
                <input v-model="form.code" type="text" required autocomplete="off" :class="field" class="min-w-0 font-mono" />
            </label>
        </div>
        <div v-if="codeChanged" class="p-3 text-sm rounded-xl bg-amber-50 text-amber-900 ring-1 ring-amber-200">
            册的编号会一起改成
            <span v-for="(c, i) in book.copies" :key="c.id" class="font-mono">{{ form.code.trim() }}.{{ c.number }}{{ i < book.copies.length - 1 ? '、' : '' }}</span>。
            已经贴在书上的旧标签需要重新打印。
        </div>
        <label class="block text-xs text-gray-500">ISBN
            <input v-model="form.isbn" type="text" inputmode="numeric" autocomplete="off" placeholder="10 或 13 位，可留空" :class="field" />
        </label>
        <button type="button" @click="rescan" :disabled="isLookingUpIsbn || !form.isbn.trim()"
            class="w-full h-11 rounded-xl text-sm font-semibold text-primary-800 dark:text-primary-300 ring-1 ring-primary-600/40 disabled:opacity-50 active:scale-95 transition">
            {{ isLookingUpIsbn ? '查询中...' : '按 ISBN 重新扫描图书信息' }}
        </button>
        <p v-if="rescanned" class="text-xs text-green-700 dark:text-green-400">
            已用在线资料更新上面的书名、作者等（编号和分类不变）。检查后点“保存”才会生效。
        </p>

        <div class="flex gap-2 pt-2">
            <button type="button" @click="emit('done')"
                class="h-12 px-5 rounded-xl text-sm font-semibold text-gray-600 ring-1 ring-gray-300 active:scale-95 transition">取消</button>
            <button type="submit" :disabled="isBusy || !form.title.trim() || !form.code.trim()"
                class="flex-1 h-12 rounded-xl text-sm font-semibold text-white bg-gradient-to-r from-primary-500 to-primary-700 shadow-md shadow-primary-700/25 disabled:opacity-50 active:scale-95 transition">
                {{ isBusy ? '保存中...' : '保存' }}
            </button>
        </div>

        <!-- Danger zone -->
        <div class="mt-4 pt-4 space-y-2 border-t border-red-200 dark:border-red-900/60">
            <h4 class="text-xs font-semibold text-red-700 dark:text-red-400">删除</h4>
            <ul class="space-y-2">
                <li v-for="c in book.copies" :key="c.id" class="flex items-center gap-3">
                    <span class="flex-1 min-w-0 font-mono text-sm truncate">{{ c.code }}</span>
                    <span v-if="c.loan" class="text-xs text-gray-500">借出中</span>
                    <span v-else-if="book.copies.length <= 1" class="text-xs text-gray-500">最后一册</span>
                    <button type="button" :disabled="isBusy || copyLocked(c)" @click="removeCopy(c.id, c.code)"
                        class="h-9 px-3 rounded-lg text-sm font-semibold text-red-700 ring-1 ring-red-300 disabled:opacity-40 active:scale-95 transition">删除这一册</button>
                </li>
            </ul>
            <button type="button" :disabled="isBusy" @click="removeBook"
                class="w-full h-11 rounded-xl text-sm font-semibold text-white bg-red-600 disabled:opacity-50 active:scale-95 transition">删除整本书（{{ book.copies.length }} 册）</button>
            <p class="text-xs text-gray-500">有借出未还的册不能删除。删除后借阅记录一起消失，不能恢复。</p>
        </div>
    </form>
</template>
