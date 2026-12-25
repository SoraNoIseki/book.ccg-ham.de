<script setup lang="ts">
import { computed } from 'vue';
import { storeToRefs } from 'pinia';
import { useBulletinStore } from '../store/bulletin';
import {
    bibleDateLabel, cleanAmount, cleanChildren, cleanCount, daysOnWeekday, FRIDAY, isValidCount, SUNDAY,
    sundayDateLabel,
} from '../lastMonth';

// The attendance and offering record of the previous month as two tables. The dates are
// computed (Sundays and Fridays of that month); the stored lines are assembled on save.
const bulletin = useBulletinStore();
const { lastMonth, lastMonthUnmatched, previousMonth } = storeToRefs(bulletin);

const sundays = computed(() => daysOnWeekday(previousMonth.value.year, previousMonth.value.month, SUNDAY));
const fridays = computed(() => daysOnWeekday(previousMonth.value.year, previousMonth.value.month, FRIDAY));

function fridayLabel(day: number): string {
    const online = lastMonth.value.bible[day]?.online ?? '';
    return bibleDateLabel(previousMonth.value.year, previousMonth.value.month, day, isValidCount(online));
}

const input = 'w-full rounded-lg border border-gray-200 bg-gray-50/60 dark:bg-gray-900 py-1.5 px-2.5 text-base text-main dark:text-light placeholder:text-gray-400 outline-none transition focus:bg-white dark:focus:bg-gray-900 focus:ring-2 focus:ring-primary-500/40 focus:border-primary-500';
const th = 'whitespace-nowrap px-3 py-2 text-left font-semibold';
const rowTitle = 'whitespace-nowrap px-3 py-2 text-left align-middle font-semibold';
const row = 'border-t border-gray-200 dark:border-gray-700';
</script>

<template>
    <div>
        <div class="mb-4 flex flex-wrap items-baseline gap-x-3">
            <h3 class="text-base font-bold">上月记录</h3>
            <span class="rounded-full bg-primary-100 px-2.5 py-0.5 text-sm font-semibold text-primary-800 dark:bg-primary-900/50 dark:text-primary-200">
                {{ previousMonth.year }} 年 {{ previousMonth.month }} 月
            </span>
        </div>

        <div v-if="lastMonthUnmatched.length" role="alert"
            class="mb-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-200 dark:ring-amber-900">
            已保存的记录里有 {{ lastMonthUnmatched.length }} 列的日期（{{ lastMonthUnmatched.join('、') }}）不是该月的周日或周五，没有载入表格。
            保存后会按上面的日期重新生成，请先核对。
        </div>

        <!-- Sundays: attendance (adults / children) and offering -->
        <div class="mb-2 text-sm font-semibold text-gray-500">主日出席和奉献</div>
        <div class="mb-8 overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
            <table class="min-w-full border-collapse text-sm text-main dark:text-light">
                <thead>
                    <tr class="bg-primary-100/70 dark:bg-primary-900/30">
                        <th scope="col" :class="th">日期</th>
                        <th v-for="d in sundays" :key="d" scope="col" :class="th">{{ sundayDateLabel(previousMonth.month, d) }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr :class="row">
                        <th scope="row" :class="rowTitle">出席人数</th>
                        <td v-for="d in sundays" :key="d" class="px-2 py-2">
                            <div class="flex min-w-[9.5rem] items-center gap-1.5">
                                <input type="text" inputmode="numeric" placeholder="成人" :aria-label="`${sundayDateLabel(previousMonth.month, d)} 成人人数`"
                                    :value="lastMonth.sunday[d]?.adult"
                                    @input="lastMonth.sunday[d].adult = cleanCount(($event.target as HTMLInputElement).value)" :class="input" />
                                <span class="text-gray-400" aria-hidden="true">/</span>
                                <input type="text" inputmode="numeric" placeholder="少儿" :aria-label="`${sundayDateLabel(previousMonth.month, d)} 少儿人数`"
                                    :value="lastMonth.sunday[d]?.child"
                                    @input="lastMonth.sunday[d].child = cleanChildren(($event.target as HTMLInputElement).value)" :class="input" />
                            </div>
                        </td>
                    </tr>
                    <tr :class="row">
                        <th scope="row" :class="rowTitle">奉献</th>
                        <td v-for="d in sundays" :key="d" class="px-2 py-2">
                            <div class="relative min-w-[9.5rem]">
                                <input type="text" inputmode="decimal" placeholder="0.00" :aria-label="`${sundayDateLabel(previousMonth.month, d)} 奉献（欧元）`"
                                    :value="lastMonth.sunday[d]?.offering"
                                    @input="lastMonth.sunday[d].offering = cleanAmount(($event.target as HTMLInputElement).value)"
                                    :class="[input, 'pr-8 text-right tabular-nums']" />
                                <span class="pointer-events-none absolute inset-y-0 right-2.5 flex items-center text-gray-500" aria-hidden="true">€</span>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="-mt-5 mb-8 text-sm text-gray-500">少儿人数可以按班级相加，例如 12+16+22+2。没填的格子在月报里显示为“?”。</p>

        <!-- Fridays: Bible study attendance -->
        <div class="mb-2 text-sm font-semibold text-gray-500">查经班出席</div>
        <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
            <table class="min-w-full border-collapse text-sm text-main dark:text-light">
                <thead>
                    <tr class="bg-primary-100/70 dark:bg-primary-900/30">
                        <th scope="col" :class="th">日期</th>
                        <th v-for="d in fridays" :key="d" scope="col" :class="th">{{ fridayLabel(d) }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr :class="row">
                        <th scope="row" :class="rowTitle">福音查经</th>
                        <td v-for="d in fridays" :key="d" class="px-2 py-2">
                            <input type="text" inputmode="numeric" placeholder="-" :aria-label="`${previousMonth.month}月${d}日 福音查经人数`"
                                :value="lastMonth.bible[d]?.onsite"
                                @input="lastMonth.bible[d].onsite = cleanCount(($event.target as HTMLInputElement).value)"
                                :class="[input, 'min-w-[5rem] text-right tabular-nums']" />
                        </td>
                    </tr>
                    <tr :class="row">
                        <th scope="row" :class="rowTitle">线上查经</th>
                        <td v-for="d in fridays" :key="d" class="px-2 py-2">
                            <input type="text" inputmode="numeric" placeholder="-" :aria-label="`${previousMonth.month}月${d}日 线上查经人数`"
                                :value="lastMonth.bible[d]?.online"
                                @input="lastMonth.bible[d].online = cleanCount(($event.target as HTMLInputElement).value)"
                                :class="[input, 'min-w-[5rem] text-right tabular-nums']" />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="mt-2 text-sm text-gray-500">只填数字，留空在月报里显示为“-”。填了线上查经人数的那一列，日期会自动加上当周的周三。</p>
    </div>
</template>
