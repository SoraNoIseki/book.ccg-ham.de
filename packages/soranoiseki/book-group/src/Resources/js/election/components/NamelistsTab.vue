<script setup lang="ts">
import { storeToRefs } from 'pinia';
import { useElectionStore } from '../store/election';
import type { Namelist } from '../types';

const store = useElectionStore();
const { namelists } = storeToRefs(store);

function remove(n: Namelist): void {
    if (confirm(`删除名单“${n.title}”？已保存的结果不受影响。`)) store.deleteNamelist(n);
}
</script>

<template>
    <section class="rounded-2xl bg-white dark:bg-gray-800 shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-700 p-4 sm:p-6 text-main dark:text-gray-100">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-gray-500">修改名单不会影响已保存的结果，结果里保存了当时的名单。</p>
            <button type="button" @click="store.editNamelist(null)"
                class="rounded-xl bg-primary-700 hover:bg-primary-800 px-4 py-2 text-sm font-semibold text-white">
                新建名单
            </button>
        </div>

        <div v-if="!namelists.length" class="text-sm text-gray-500">还没有名单。</div>
        <ul v-else class="grid gap-3 md:grid-cols-2">
            <li v-for="n in namelists" :key="n.id" class="rounded-xl ring-1 ring-gray-200 dark:ring-gray-700 p-4"
                :class="n.expired ? 'bg-gray-50 dark:bg-gray-900/50' : ''">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="truncate font-semibold">{{ n.title }}</h3>
                        <p class="text-xs text-gray-500">
                            {{ n.candidates.length }} 位候选人 ·
                            <span v-if="n.expired" class="font-semibold text-gray-600 dark:text-gray-300">已于 {{ n.validUntil }} 到期</span>
                            <span v-else-if="n.validUntil">有效期至 {{ n.validUntil }}</span>
                            <span v-else class="text-amber-700 dark:text-amber-300">未设置有效期</span>
                        </p>
                    </div>
                    <div v-if="!n.expired" class="flex shrink-0 gap-1">
                        <button type="button" @click="store.editNamelist(n)" class="rounded-lg px-3 py-1.5 text-sm font-semibold ring-1 ring-gray-300 dark:ring-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700">编辑</button>
                        <button type="button" @click="remove(n)" class="rounded-lg px-3 py-1.5 text-sm font-semibold text-red-700 dark:text-red-300 hover:bg-red-50 dark:hover:bg-red-950/40">删除</button>
                    </div>
                    <span v-else class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-gray-100 dark:bg-gray-900 px-2.5 py-1.5 text-xs font-semibold text-gray-500" title="已过有效期，不能再修改或删除">
                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2" /><path d="M8 11V7a4 4 0 0 1 8 0v4" /></svg>
                        已锁定
                    </span>
                </div>
                <p class="mt-2 line-clamp-2 text-sm text-gray-600 dark:text-gray-300">
                    {{ n.candidates.map((c) => `${c.name}（${c.code}）`).join('、') }}
                </p>
            </li>
        </ul>
    </section>
</template>
