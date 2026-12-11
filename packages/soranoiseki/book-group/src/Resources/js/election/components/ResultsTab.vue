<script setup lang="ts">
import { storeToRefs } from 'pinia';
import { useElectionStore } from '../store/election';

const store = useElectionStore();
const { results, resultsLoaded } = storeToRefs(store);

function formatDate(iso: string): string {
    const [y, m, d] = iso.split('-');
    return `${y}年${Number(m)}月${Number(d)}日`;
}
</script>

<template>
    <section class="rounded-2xl bg-white dark:bg-gray-800 shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-700 p-4 sm:p-6 text-main dark:text-gray-100">
        <p class="mb-4 text-sm text-gray-500">已保存的结果只能查看，不能修改。</p>
        <div v-if="!resultsLoaded" class="text-sm text-gray-500">正在加载…</div>
        <div v-else-if="!results.length" class="text-sm text-gray-500">还没有保存过结果。</div>
        <ul v-else class="divide-y divide-gray-100 dark:divide-gray-700">
            <li v-for="r in results" :key="r.id">
                <button type="button" @click="store.showResult(r.id)"
                    class="flex w-full items-center justify-between gap-4 rounded-lg px-2 py-3 text-left hover:bg-gray-50 dark:hover:bg-gray-900 outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                    <span class="min-w-0">
                        <span class="block truncate font-semibold">{{ r.title }}</span>
                        <span class="block text-xs text-gray-500">{{ formatDate(r.heldOn) }}<template v-if="r.createdBy"> · {{ r.createdBy }} 保存</template></span>
                    </span>
                    <span class="shrink-0 text-right text-sm tabular-nums text-gray-600 dark:text-gray-300">
                        {{ r.ballots }} 张 · {{ r.totalVotes }} 票
                    </span>
                </button>
            </li>
        </ul>
    </section>
</template>
