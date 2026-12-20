<script setup lang="ts">
import { computed, ref } from 'vue';
import type { RankRow } from '../types';

// Ranking with a bar per name; used live while counting and for saved results.
// `limit`: show only the first rows (ties with the last shown row included) until expanded.
const props = defineProps<{ rows: RankRow[]; limit?: number }>();
const max = computed(() => Math.max(1, ...props.rows.map((r) => r.votes)));

const expanded = ref(false);
const shown = computed(() => {
    if (expanded.value || !props.limit || props.rows.length <= props.limit) return props.rows;
    const lastRank = props.rows[props.limit - 1].rank;
    return props.rows.filter((r, i) => i < props.limit! || r.rank === lastRank);
});
</script>

<template>
    <ol class="space-y-1">
        <li v-for="r in shown" :key="r.index" class="relative overflow-hidden rounded-lg px-2 py-1.5"
            :class="r.elected ? 'bg-green-50 dark:bg-green-950/30' : ''">
            <span class="absolute inset-y-0 left-0 rounded-lg transition-[width] duration-300"
                :class="r.elected ? 'bg-green-200/60 dark:bg-green-800/40' : 'bg-gray-100 dark:bg-gray-700/50'"
                :style="{ width: `${(r.votes / max) * 100}%` }" aria-hidden="true"></span>
            <span class="relative flex items-center gap-2 text-sm">
                <span class="w-7 shrink-0 text-right tabular-nums text-gray-500">{{ r.rank }}</span>
                <span class="min-w-0 flex-1 truncate font-medium" :class="r.elected ? 'text-green-900 dark:text-green-200' : ''">
                    {{ r.name }}
                    <span v-if="r.tied" class="ml-1 rounded bg-amber-100 px-1 text-[11px] font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">并列</span>
                </span>
                <span class="shrink-0 font-bold tabular-nums">{{ r.votes }}</span>
            </span>
        </li>
    </ol>
    <button v-if="limit && rows.length > shown.length || expanded" type="button" @click="expanded = !expanded"
        class="mt-2 w-full rounded-lg py-1.5 text-sm font-semibold text-primary-700 dark:text-primary-300 hover:bg-gray-50 dark:hover:bg-gray-700">
        {{ expanded ? '收起' : `显示全部 ${rows.length} 人` }}
    </button>
</template>
