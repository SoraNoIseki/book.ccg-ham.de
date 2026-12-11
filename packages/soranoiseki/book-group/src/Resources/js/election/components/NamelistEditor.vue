<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { storeToRefs } from 'pinia';
import { localDate, useElectionStore } from '../store/election';
import BottomSheet from '../../shared/ui/BottomSheet.vue';
import MessageList from '../../shared/ui/MessageList.vue';
import type { Candidate } from '../types';

const store = useElectionStore();
const { namelistDraft: draft, namelists, isBusy, errors } = storeToRefs(store);

// Newest first, so the preselected (latest created) list is at the top.
const copySources = computed(() => [...namelists.value].sort((a, b) => b.id - a.id));

// Switching the source replaces the rows, so ask first when names were already changed.
// The snapshot is taken whenever the rows are replaced as a whole (opening, copying, pasting).
let copiedSnapshot = '';
watch(() => draft.value?.candidates, () => {
    copiedSnapshot = JSON.stringify(draft.value?.candidates ?? []);
}, { immediate: true });

function onCopyChange(e: Event): void {
    const select = e.target as HTMLSelectElement;
    const id = select.value === '' ? null : Number(select.value);
    const edited = JSON.stringify(draft.value?.candidates ?? []) !== copiedSnapshot;
    if (edited && !confirm('换成另一个名单会替换下面已经改过的姓名和代号，继续吗？')) {
        select.value = draft.value?.copiedFrom == null ? '' : String(draft.value.copiedFrom);
        return;
    }
    store.copyIntoDraft(id);
}

const pasteOpen = ref(false);
const pasteText = ref('');

const duplicateCodes = computed(() => {
    const seen = new Map<string, number>();
    for (const c of draft.value?.candidates ?? []) {
        const code = c.code.trim().toUpperCase();
        if (code) seen.set(code, (seen.get(code) ?? 0) + 1);
    }
    return new Set([...seen].filter(([, n]) => n > 1).map(([code]) => code));
});
const filled = computed(() => draft.value?.candidates.filter((c) => c.name.trim() && c.code.trim()).length ?? 0);

const MAX_CANDIDATES = 60;

/**
 * The number of candidates is set here, rows cannot be added or removed one by one.
 * More: empty rows are added at the end. Fewer: rows are cut from the end (after asking, if they have names).
 * Applied on change, not on every keystroke, so typing "27" does not first cut the list to 2.
 */
function onCountChange(e: Event): void {
    const input = e.target as HTMLInputElement;
    const list = draft.value?.candidates;
    if (!list) return;
    const count = Math.min(MAX_CANDIDATES, Math.max(1, Math.round(Number(input.value)) || list.length));
    input.value = String(count);
    if (count === list.length) return;

    if (count > list.length) {
        list.push(...Array.from({ length: count - list.length }, (): Candidate => ({ code: '', name: '' })));
        return;
    }
    const cut = list.slice(count).filter((c) => c.name.trim() || c.code.trim());
    if (cut.length && !confirm(`减少到 ${count} 人会删掉最后 ${list.length - count} 行，其中有：${cut.map((c) => c.name || c.code).join('、')}。继续吗？`)) {
        input.value = String(list.length);
        return;
    }
    list.splice(count);
}

const hasAnyEntry = computed(() => !!draft.value?.candidates.some((c) => c.name.trim() || c.code.trim()));

const pinyin = new Intl.Collator('zh-Hans-CN-u-co-pinyin');

/**
 * Sort the rows by code (A-Z) or by name (pinyin). Rows without the sort key go to the end.
 * The order is the order on the counting page, so this changes the layout there.
 */
function sortBy(key: 'code' | 'name'): void {
    const list = draft.value?.candidates;
    if (!list) return;
    const value = (c: Candidate) => (key === 'code' ? c.code.trim().toUpperCase() : c.name.replace(/\s+/g, ''));
    list.sort((a, b) => {
        const va = value(a);
        const vb = value(b);
        if (!va || !vb) return va ? -1 : vb ? 1 : 0;
        return key === 'code' ? va.localeCompare(vb, 'en') : pinyin.compare(va, vb);
    });
}

/** Empty every name and code; the number of candidates stays. */
function clearAll(): void {
    const list = draft.value?.candidates;
    if (!list || !hasAnyEntry.value) return;
    if (!confirm(`清空全部 ${list.length} 位候选人的姓名和代号？人数保持不变。保存之前，原来的名单不会改变。`)) return;
    for (const c of list) {
        c.name = '';
        c.code = '';
    }
}

const missing = computed(() => (draft.value?.candidates.length ?? 0) - filled.value);

function move(i: number, step: number): void {
    const list = draft.value?.candidates;
    const j = i + step;
    if (!list || j < 0 || j >= list.length) return;
    [list[i], list[j]] = [list[j], list[i]];
}

/**
 * Lines of "姓名 代号" (tab, comma or spaces; the last word is the code). Rows copied from the old
 * Excel sheet have three name/code pairs side by side: those are taken row by row, left to right,
 * which is how the counting page lays them out.
 */
function parsePaste(text: string): Candidate[] {
    const lines = text.split(/\r?\n/).map((l) => l.trim()).filter(Boolean);
    const result: Candidate[] = [];
    for (const line of lines) {
        const cells = line.includes('\t') ? line.split('\t').map((c) => c.trim()) : null;
        const pairs: Candidate[] = [];
        if (cells && cells.length >= 2) {
            for (let k = 0; k + 1 < cells.length; k += 2) {
                if (cells[k] || cells[k + 1]) pairs.push({ name: cells[k], code: cells[k + 1] });
            }
        } else {
            const m = line.match(/^(.+?)[\s,，;；]+([A-Za-z0-9]+)$/);
            pairs.push(m ? { name: m[1].trim(), code: m[2] } : { name: line, code: '' });
        }
        result.push(...pairs);
    }
    return result.map((c) => ({ name: c.name, code: c.code.toUpperCase() }));
}

function applyPaste(): void {
    if (!draft.value) return;
    const parsed = parsePaste(pasteText.value);
    if (!parsed.length) return;
    draft.value.candidates = parsed;
    pasteText.value = '';
    pasteOpen.value = false;
}

function close(): void {
    draft.value = null;
    pasteOpen.value = false;
}
</script>

<template>
    <BottomSheet :open="!!draft" :title="draft?.id ? '编辑名单' : '新建名单'" wide @close="close">
        <form v-if="draft" class="space-y-4" @submit.prevent="store.saveNamelist()">
            <MessageList :errors="errors" />

            <label class="block">
                <span class="text-sm font-semibold">名单名称</span>
                <input v-model="draft.title" required maxlength="255" placeholder="例如：2026 年执事选举"
                    class="mt-1 w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-900 focus:border-primary-600 focus:ring-primary-600" />
            </label>

            <label class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span class="text-sm font-semibold">有效期至</span>
                <input v-model="draft.validUntil" type="date" required :min="localDate()"
                    class="w-48 rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-900 focus:border-primary-600 focus:ring-primary-600" />
                <span class="w-full text-xs text-gray-500">这一天之后名单就锁定了，不能再修改或删除，但仍然可以用来计票和复制。</span>
            </label>

            <label v-if="!draft.id" class="block">
                <span class="text-sm font-semibold">复制过往名单</span>
                <select :value="draft.copiedFrom ?? ''" @change="onCopyChange"
                    class="mt-1 w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-900 focus:border-primary-600 focus:ring-primary-600">
                    <option value="">不复制（空白名单）</option>
                    <option v-for="n in copySources" :key="n.id" :value="n.id">{{ n.title }}（{{ n.candidates.length }} 人）</option>
                </select>
                <span class="mt-1 block text-xs text-gray-500">复制后可以在下面修改姓名和代号，原来的名单不受影响。</span>
            </label>

            <label class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span class="text-sm font-semibold">候选人人数</span>
                <input type="number" min="1" :max="MAX_CANDIDATES" :value="draft.candidates.length" @change="onCountChange"
                    class="w-32 rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-900 focus:border-primary-600 focus:ring-primary-600" />
                <span class="w-full text-xs text-gray-500">每位候选人都要填姓名和代号。批量粘贴时人数会按粘贴的行数自动调整。</span>
            </label>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-sm text-gray-500">已填 {{ filled }} / {{ draft.candidates.length }} 位 · 顺序就是计票页上的顺序（每行三位，从左到右）</span>
                <span class="flex flex-wrap gap-4">
                    <button type="button" @click="sortBy('code')" :disabled="!hasAnyEntry" title="按代号的字母顺序 A-Z 排列"
                        class="text-sm font-semibold text-primary-700 dark:text-primary-300 underline disabled:opacity-30 disabled:no-underline">
                        按代号排序
                    </button>
                    <button type="button" @click="sortBy('name')" :disabled="!hasAnyEntry" title="按姓名的拼音顺序排列"
                        class="text-sm font-semibold text-primary-700 dark:text-primary-300 underline disabled:opacity-30 disabled:no-underline">
                        按姓名拼音排序
                    </button>
                    <button type="button" @click="pasteOpen = !pasteOpen" class="text-sm font-semibold text-primary-700 dark:text-primary-300 underline">
                        批量粘贴
                    </button>
                    <button type="button" @click="clearAll" :disabled="!hasAnyEntry"
                        class="text-sm font-semibold text-red-700 dark:text-red-300 underline disabled:opacity-30 disabled:no-underline">
                        清空
                    </button>
                </span>
            </div>

            <div v-if="pasteOpen" class="space-y-2 rounded-xl bg-gray-50 dark:bg-gray-900 p-3">
                <p class="text-xs text-gray-500">每行一位：“姓名 代号”。也可以直接从原来的 Excel 名单表复制粘贴。会替换下面的整个列表。</p>
                <textarea v-model="pasteText" rows="6" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 font-mono text-sm"
                    placeholder="张三 ZS&#10;李四 LS"></textarea>
                <button type="button" @click="applyPaste" class="rounded-lg bg-primary-700 px-3 py-1.5 text-sm font-semibold text-white">替换列表</button>
            </div>

            <ol class="space-y-1.5">
                <li v-for="(c, i) in draft.candidates" :key="i" class="flex items-center gap-2">
                    <span class="w-6 shrink-0 text-right text-xs tabular-nums text-gray-400">{{ i + 1 }}</span>
                    <input v-model="c.name" placeholder="姓名" maxlength="100" :aria-label="`第 ${i + 1} 位姓名`"
                        class="min-w-0 flex-1 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 py-1.5 text-sm focus:border-primary-600 focus:ring-primary-600" />
                    <input v-model="c.code" @input="c.code = c.code.toUpperCase()" placeholder="代号" maxlength="20" :aria-label="`第 ${i + 1} 位代号`"
                        class="w-20 rounded-lg dark:bg-gray-900 py-1.5 font-mono text-sm uppercase focus:border-primary-600 focus:ring-primary-600"
                        :class="duplicateCodes.has(c.code.trim().toUpperCase()) ? 'border-red-500 ring-1 ring-red-500' : 'border-gray-300 dark:border-gray-600'" />
                    <span class="flex shrink-0">
                        <button type="button" @click="move(i, -1)" :disabled="i === 0" aria-label="上移" class="h-8 w-7 rounded text-gray-400 hover:text-main disabled:opacity-20">↑</button>
                        <button type="button" @click="move(i, 1)" :disabled="i === draft.candidates.length - 1" aria-label="下移" class="h-8 w-7 rounded text-gray-400 hover:text-main disabled:opacity-20">↓</button>
                    </span>
                </li>
            </ol>
            <p v-if="duplicateCodes.size" class="text-sm text-red-600">代号重复：{{ [...duplicateCodes].join('、') }}</p>
            <p v-if="missing > 0" class="text-sm text-amber-700 dark:text-amber-300">还有 {{ missing }} 位没有填完整姓名和代号。</p>

            <div class="flex flex-wrap gap-2 pt-2">
                <button type="submit" :disabled="isBusy || !!duplicateCodes.size || missing > 0"
                    class="flex-1 rounded-xl bg-primary-700 hover:bg-primary-800 disabled:opacity-40 px-4 py-2.5 font-semibold text-white">
                    {{ isBusy ? '正在保存…' : '保存名单' }}
                </button>
            </div>
        </form>
    </BottomSheet>
</template>
