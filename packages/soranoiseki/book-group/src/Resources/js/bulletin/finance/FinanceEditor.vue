<script setup lang="ts">
import { storeToRefs } from 'pinia';
import { useFinanceStore } from './store';
import { formatSum } from './amount';
import MessageList from '../../shared/ui/MessageList.vue';
import ItemList from './ItemList.vue';
import FigureField from './FigureField.vue';

// Editor of the finance record that the report block above reads. Saving writes the finance
// database; `saved` tells the page to read the block again.
const emit = defineEmits<{ saved: [] }>();

const finance = useFinanceStore();
const { year, month, income, expense, totalIncome, totalExpense, netIncome, isSaving, errors, warnings, infoMessage } = storeToRefs(finance);

async function save(): Promise<void> {
    if (await finance.save()) emit('saved');
}

const groupTitle = 'mb-2 text-sm font-semibold text-gray-500';
const button = 'inline-flex items-center h-10 px-5 rounded-xl text-sm font-semibold transition-all duration-300 outline-none focus-visible:ring-2 focus-visible:ring-primary-600 disabled:opacity-50 disabled:cursor-not-allowed active:scale-95';
</script>

<template>
    <div class="mb-6 space-y-6 rounded-2xl border-2 border-primary-300 p-4 dark:border-primary-700 sm:p-6">
        <div>
            <h3 class="text-base font-bold">{{ year }} 年 {{ month }} 月的财务记录</h3>
            <p class="mt-1 text-sm text-gray-500">保存后写入财务数据库，上面的财务报告会随之更新。金额都填正数，合计自动算出。</p>
        </div>

        <MessageList :errors="errors" :info="infoMessage" />
        <div v-if="warnings.length" role="alert"
            class="rounded-xl bg-amber-50 p-4 text-sm text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-200 dark:ring-amber-900">
            <div v-for="(w, i) in warnings" :key="i">{{ w }}</div>
        </div>

        <div class="grid gap-6 xl:grid-cols-2">
            <ItemList title="进项" :items="income" :total="formatSum(totalIncome)" tone="text-green-700 dark:text-green-400" />
            <ItemList title="支出" :items="expense" :total="formatSum(totalExpense)" tone="text-red-700 dark:text-red-400" />
        </div>
        <p class="text-sm tabular-nums text-gray-600 dark:text-gray-300">
            本月结余：{{ netIncome > 0 ? '+' : '' }}{{ formatSum(netIncome) }} €
        </p>

        <div class="grid gap-x-8 gap-y-6 lg:grid-cols-2">
            <div>
                <div :class="groupTitle">年度累计（1-{{ month }}月）</div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <FigureField name="ytd_total_income" label="总进" />
                    <FigureField name="ytd_total_expense" label="总支" />
                    <FigureField name="ytd_net_income" label="结余" />
                </div>
            </div>
            <div>
                <div :class="groupTitle">累计收支赤字（不含各类基金）</div>
                <div class="grid gap-3 sm:grid-cols-3"><FigureField name="accumulated_deficit" label="赤字" /></div>
            </div>
            <div>
                <div :class="groupTitle">堂址维护基金</div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <FigureField name="fund_building_income" label="总进" />
                    <FigureField name="fund_building_expense" label="总支" />
                    <FigureField name="fund_building_balance" label="结余" />
                </div>
            </div>
            <div>
                <div :class="groupTitle">神学教育基金</div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <FigureField name="fund_seminary_expense" label="支出" />
                    <FigureField name="fund_seminary_balance" label="结余" />
                </div>
            </div>
            <div>
                <div :class="groupTitle">教会宣教广传事工基金</div>
                <div class="grid gap-3 sm:grid-cols-3"><FigureField name="fund_mission_balance" label="结余" /></div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <button type="button" :disabled="isSaving" @click="save()"
                :class="[button, 'text-white bg-gradient-to-r from-primary-500 to-primary-700 shadow-md shadow-primary-700/25']">
                {{ isSaving ? '保存中...' : '保存财务记录' }}
            </button>
            <button type="button" :disabled="isSaving" @click="finance.cancel()"
                :class="[button, 'text-primary-800 bg-white ring-1 ring-primary-600/40 hover:bg-primary-100/60 dark:text-primary-200 dark:bg-gray-800 dark:ring-primary-400/50 dark:hover:bg-gray-700']">
                取消
            </button>
        </div>
    </div>
</template>
