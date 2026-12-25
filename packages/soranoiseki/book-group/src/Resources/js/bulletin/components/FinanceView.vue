<script setup lang="ts">
import type { Finance } from '../parseAuto';

// Read only view of the finance report: income and expense lists, the monthly and
// year to date totals, and the fund figures quoted under the table.
defineProps<{ finance: Finance }>();

const th = 'px-3 py-2 text-left font-semibold';
const amount = 'whitespace-nowrap px-3 py-1.5 text-right tabular-nums';
</script>

<template>
    <div class="space-y-4">
        <div class="grid gap-4 lg:grid-cols-2">
            <div v-for="(group, i) in [{ title: '进项', items: finance.income, tone: 'text-green-700 dark:text-green-400' },
                                      { title: '支出', items: finance.expense, tone: 'text-red-700 dark:text-red-400' }]" :key="i"
                class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
                <table class="min-w-full border-collapse text-sm text-main dark:text-light">
                    <thead>
                        <tr class="bg-primary-100/70 dark:bg-primary-900/30">
                            <th colspan="2" scope="col" :class="th">{{ group.title }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(item, n) in group.items" :key="n"
                            class="border-t border-gray-200 dark:border-gray-700 odd:bg-white even:bg-gray-50/70 dark:odd:bg-gray-800 dark:even:bg-gray-900/40">
                            <td class="px-3 py-1.5">{{ item.label }}</td>
                            <td :class="[amount, group.tone]">{{ item.amount }}</td>
                        </tr>
                        <tr v-if="group.items.length === 0">
                            <td class="px-3 py-3 text-gray-500">本月没有{{ group.title }}记录</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div v-if="finance.summary.length" class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
            <table class="min-w-full border-collapse text-sm text-main dark:text-light">
                <thead>
                    <tr class="bg-primary-100/70 dark:bg-primary-900/30">
                        <th scope="col" :class="th"></th>
                        <th scope="col" :class="[th, 'text-right']">总进</th>
                        <th scope="col" :class="[th, 'text-right']">总支</th>
                        <th scope="col" :class="[th, 'text-right']">结余</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(row, r) in finance.summary" :key="r"
                        class="border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 font-semibold">
                        <th scope="row" class="whitespace-nowrap px-3 py-2 text-left">{{ row[0] }}</th>
                        <td v-for="(cell, c) in row.slice(1)" :key="c" :class="amount">{{ cell }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <dl v-if="finance.footnotes.length"
            class="grid gap-x-6 gap-y-1 rounded-xl bg-gray-50/70 p-4 text-sm dark:bg-gray-900/40 sm:grid-cols-[auto_1fr]">
            <template v-for="(note, n) in finance.footnotes" :key="n">
                <dt class="font-semibold text-main dark:text-light">{{ note.label }}</dt>
                <dd class="tabular-nums text-main dark:text-light">{{ note.value }}</dd>
            </template>
        </dl>
        <p v-else class="text-sm text-gray-500">没有年度累计和基金数据，月报中对应位置会显示为“???”，需要手动补充。</p>
    </div>
</template>
