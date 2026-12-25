<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { useBulletinStore } from '../store/bulletin';
import type { ContentField } from '../types';

// A labelled textarea (rows > 1) or single line input (rows = 1) bound to one stored field.
// "tip" is the always visible one-line reminder of the format.
// "format": show an auto format button that runs this function over the text; the last
// formatting can be undone until the text is edited again.
const props = withDefaults(defineProps<{
    field: ContentField;
    label: string;
    rows?: number;
    tip?: string;
    format?: (text: string) => string;
}>(), { rows: 1 });

const bulletin = useBulletinStore();

const value = computed({
    get: () => bulletin.content[props.field],
    set: (v: string) => { bulletin.content[props.field] = v; },
});

// Auto format: remember the text before it, so it can be put back
const before = ref<string | null>(null);
const formatNote = ref('');
let noteTimer: number | undefined;

function runFormat(): void {
    if (!props.format) return;
    const original = value.value;
    const formatted = props.format(original);
    window.clearTimeout(noteTimer);
    if (formatted === original) {
        before.value = null;
        formatNote.value = '没有需要调整的内容';
        noteTimer = window.setTimeout(() => (formatNote.value = ''), 3000);
        return;
    }
    before.value = original;
    value.value = formatted;
    formatNote.value = '已格式化';
}

function undoFormat(): void {
    if (before.value === null) return;
    value.value = before.value;
    before.value = null;
    formatNote.value = '已撤销';
    window.clearTimeout(noteTimer);
    noteTimer = window.setTimeout(() => (formatNote.value = ''), 3000);
}

// Typing after formatting makes "undo" meaningless
function onInput(): void {
    before.value = null;
    if (formatNote.value === '已格式化') formatNote.value = '';
}

onBeforeUnmount(() => window.clearTimeout(noteTimer));

const inputClass = 'w-full rounded-xl border border-gray-200 bg-gray-50/60 dark:bg-gray-900 py-2.5 px-4 text-base text-main dark:text-light placeholder:text-gray-400 outline-none transition focus:bg-white dark:focus:bg-gray-900 focus:ring-2 focus:ring-primary-500/40 focus:border-primary-500';
</script>

<template>
    <div class="mb-6">
        <div class="mb-2 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
            <label :for="`bulletin-${field}`" class="block text-sm font-semibold text-main dark:text-light">{{ label }}</label>
            <div v-if="format" class="flex items-center gap-3 text-sm">
                <span v-if="formatNote" role="status" class="text-gray-500">{{ formatNote }}</span>
                <button v-if="before !== null" type="button" @click="undoFormat"
                    class="font-semibold text-primary-800 underline-offset-2 hover:underline dark:text-primary-300 outline-none focus-visible:ring-2 focus-visible:ring-primary-600 rounded">撤销</button>
                <button type="button" @click="runFormat"
                    class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 font-semibold text-primary-800 ring-1 ring-primary-600/40 hover:bg-primary-100/60 active:scale-95 transition-all duration-300 dark:text-primary-200 dark:ring-primary-400/50 dark:hover:bg-gray-700 outline-none focus-visible:ring-2 focus-visible:ring-primary-600"
                    title="加空格、清理多余空格、在“神”前加全角空格">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3 6h18M3 12h12M3 18h18" />
                        <path d="m17 14 2 2 3-4" />
                    </svg>
                    自动格式化
                </button>
            </div>
        </div>
        <textarea v-if="rows > 1" :id="`bulletin-${field}`" v-model="value" :rows="rows" :placeholder="label" @input="onInput"
            :class="[inputClass, 'resize-y leading-snug']" />
        <input v-else :id="`bulletin-${field}`" v-model="value" type="text" :placeholder="label" :class="inputClass" />
        <p v-if="tip" class="mt-2 flex items-start gap-1.5 text-sm text-primary-800 dark:text-primary-300">
            <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-6h2v6Zm0-8h-2V7h2v2Z" />
            </svg>
            <span>{{ tip }}</span>
        </p>
    </div>
</template>
