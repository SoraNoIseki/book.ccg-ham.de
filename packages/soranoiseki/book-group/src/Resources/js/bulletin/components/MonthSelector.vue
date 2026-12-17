<script setup lang="ts">
import { computed } from 'vue';
import { storeToRefs } from 'pinia';
import { useBulletinStore } from '../store/bulletin';

defineProps<{ compact?: boolean }>();

const bulletin = useBulletinStore();
const { year, month, isLoading, isDirty, nextMonth } = storeToRefs(bulletin);

const thisYear = new Date().getFullYear();
const years = computed(() => {
    const list: number[] = [];
    for (let y = thisYear + 1; y >= Math.min(2023, year.value); y--) list.push(y);
    if (!list.includes(year.value)) list.push(year.value);
    return list.sort((a, b) => b - a);
});

// The selects show the stored month until select() has accepted the change
// (it can be cancelled when there are unsaved edits), so they are not v-model bound.
async function change(newYear: number, newMonth: number, event: Event): Promise<void> {
    const ok = await bulletin.select(newYear, newMonth);
    if (!ok) (event.target as HTMLSelectElement).value = String((event.target as HTMLSelectElement).dataset.current);
}

const selectClass = 'rounded-xl border border-gray-200 bg-white dark:bg-gray-900 text-main dark:text-light py-2 pl-3 pr-8 text-base outline-none focus:ring-2 focus:ring-primary-500/40 focus:border-primary-500 disabled:opacity-50';
</script>

<template>
    <div class="flex items-center gap-3">
        <div class="flex items-center justify-center rounded-xl bg-primary-100 text-primary-800 dark:bg-primary-900/50 dark:text-primary-200 transition-all duration-300 ease-out"
            :class="compact ? 'w-8 h-8' : 'w-11 h-11'">
            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="4" width="18" height="18" rx="2" />
                <path d="M16 2v4M8 2v4M3 10h18" />
            </svg>
        </div>
        <div>
            <div class="text-xs text-gray-500 overflow-hidden transition-all duration-300 ease-out"
                :class="compact ? 'max-h-0 opacity-0' : 'max-h-5 opacity-100'">制作月份</div>
            <div class="flex items-center gap-2">
                <select :value="year" :data-current="year" :disabled="isLoading" aria-label="年份" :class="selectClass"
                    @change="change(Number(($event.target as HTMLSelectElement).value), month, $event)">
                    <option v-for="y in years" :key="y" :value="y">{{ y }} 年</option>
                </select>
                <select :value="month" :data-current="month" :disabled="isLoading" aria-label="月份" :class="selectClass"
                    @change="change(year, Number(($event.target as HTMLSelectElement).value), $event)">
                    <option v-for="m in 12" :key="m" :value="m">{{ m }} 月</option>
                </select>
                <span class="whitespace-nowrap text-sm text-gray-500" title="月报标题的月份是制作月份的下一个月">
                    → <span class="font-semibold text-main dark:text-light">{{ nextMonth.year }} 年 {{ nextMonth.month }} 月份月报</span>
                </span>
                <span v-if="isDirty"
                    class="px-2 py-0.5 rounded-full text-xs font-semibold bg-orange-100 text-orange-700 dark:bg-orange-900/40 dark:text-orange-300">未保存</span>
            </div>
        </div>
    </div>
</template>
