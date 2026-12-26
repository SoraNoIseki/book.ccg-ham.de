<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { storeToRefs } from 'pinia';
import { useBulletinStore } from './store/bulletin';
import StickyToolbar from '../shared/ui/StickyToolbar.vue';
import MessageList from '../shared/ui/MessageList.vue';
import MonthSelector from './components/MonthSelector.vue';
import ContentField from './components/ContentField.vue';
import LastMonthTables from './components/LastMonthTables.vue';
import AutoBlock from './components/AutoBlock.vue';
import AutoTable from './components/AutoTable.vue';
import FinanceView from './components/FinanceView.vue';
import FinanceEditor from './finance/FinanceEditor.vue';
import { useFinanceStore } from './finance/store';
import { formatText } from './formatText';
import { parseFinance, parsePreachTable, parseServiceTable } from './parseAuto';

const bulletin = useBulletinStore();
const { isLoading, isSaving, isGenerating, isDirty, canGenerate, errors, successMessage, infoMessage, auto, autoError, nextMonth, previousMonth, year, month } = storeToRefs(bulletin);

onMounted(() => bulletin.load());

const financeEditor = useFinanceStore();
const fileInput = ref<HTMLInputElement | null>(null);

async function onFile(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (file) await financeEditor.importExcel(file, previousMonth.value.year, previousMonth.value.month);
    input.value = ''; // the same file can be chosen again
}

const financeButton = 'inline-flex items-center h-9 px-4 rounded-xl text-sm font-semibold text-primary-800 bg-white ring-1 ring-primary-600/40 hover:bg-primary-100/60 active:scale-95 transition-all duration-300 outline-none focus-visible:ring-2 focus-visible:ring-primary-600 disabled:opacity-50 disabled:cursor-not-allowed dark:text-primary-200 dark:bg-gray-800 dark:ring-primary-400/50 dark:hover:bg-gray-700';

// The blocks arrive as the text the bulletin script reads; show them as tables.
const serviceRows = computed(() => parseServiceTable(auto.value?.service_table));
const preachRows = computed(() => parsePreachTable(auto.value?.preach_table));
const finance = computed(() => parseFinance(auto.value?.finance_table));

const sectionClass = 'rounded-2xl bg-white dark:bg-gray-800 shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-700 p-5 sm:p-8 text-main dark:text-gray-100 transition-opacity';
</script>

<template>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-12">
        <StickyToolbar v-slot="{ stuck }">
            <div class="flex flex-wrap justify-between gap-x-4 transition-all duration-300 ease-out"
                :class="stuck ? 'items-center gap-y-2' : 'items-end gap-y-4'">
                <MonthSelector :compact="stuck" />
                <div class="flex flex-wrap items-center gap-3">
                <button type="button" :disabled="isSaving || isGenerating || isLoading || !isDirty" @click="bulletin.save()"
                    :class="stuck ? 'h-9' : 'h-11'"
                    class="inline-flex items-center gap-2 px-5 rounded-xl text-sm font-semibold text-white bg-gradient-to-r from-primary-500 to-primary-700 shadow-md shadow-primary-700/25 hover:shadow-lg hover:-translate-y-0.5 active:translate-y-0 active:scale-95 transition-all duration-300 ease-out disabled:opacity-50 disabled:shadow-none disabled:hover:translate-y-0 disabled:cursor-not-allowed focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-primary-600 outline-none">
                    <svg v-if="!isSaving" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2Z" />
                        <path d="M17 21v-8H7v8M7 3v5h8" />
                    </svg>
                    <svg v-else class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3" />
                        <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
                    </svg>
                    {{ isSaving ? '保存中...' : '保存' }}
                </button>
                <button type="button" :disabled="isSaving || isGenerating || isLoading || !canGenerate"
                    :title="canGenerate ? '' : '请先填写年度主题、本月金句、报告事项和代祷事项'" @click="bulletin.generate()"
                    :class="stuck ? 'h-9' : 'h-11'"
                    class="inline-flex items-center gap-2 px-5 rounded-xl text-sm font-semibold text-white bg-gradient-to-r from-primary-500 to-primary-700 shadow-md shadow-primary-700/25 hover:shadow-lg hover:-translate-y-0.5 active:translate-y-0 active:scale-95 transition-all duration-300 ease-out disabled:opacity-50 disabled:shadow-none disabled:hover:translate-y-0 disabled:cursor-not-allowed focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-primary-600 outline-none">
                    <svg v-if="!isGenerating" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3" />
                    </svg>
                    <svg v-else class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3" />
                        <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
                    </svg>
                    {{ isGenerating ? '生成中...' : '保存并生成月报' }}
                </button>
                </div>
            </div>
        </StickyToolbar>

        <div class="my-6">
            <MessageList :errors="errors" :success="successMessage" :info="infoMessage" />
        </div>

        <div class="space-y-6" :class="isLoading ? 'opacity-60 pointer-events-none' : ''" :aria-busy="isLoading">
            <section :class="sectionClass">
                <h2 class="mb-6 text-lg font-bold">手填内容</h2>

                <ContentField field="year_scripture" label="年度主题和经文" :rows="3"
                    tip="第一行是年度主题，第二行是经文。出处用 | 隔开，月报里会排在经文下一行靠右，如：……常常服事主。|罗马书 12:11" />
                <ContentField field="month_scripture" label="本月金句" :rows="2"
                    tip="出处用 | 隔开，月报里会排在经文下一行靠右，如：……就完全了基督的律法。|加拉太书 6:2" />
                <ContentField field="reports" label="报告事项" :rows="12" tip="每行一条，不用手动编号" :format="formatText" />
                <ContentField field="pray_items" label="代祷事项" :rows="10" tip="每行一条，不用手动编号" :format="formatText" />

                <div class="mt-10">
                    <LastMonthTables />
                </div>
            </section>

            <section :class="sectionClass">
                <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-bold">自动读取</h2>
                        <p class="mt-1 text-sm text-gray-500">这些内容来自服事安排和财务数据库。服事表和讲道表在这里只读，要修改请到服事安排页面；财务报告可以导入 Excel 更新。</p>
                    </div>
                    <button type="button" :disabled="isLoading" @click="bulletin.loadAuto()"
                        class="inline-flex items-center gap-2 h-10 px-4 rounded-xl text-sm font-semibold text-primary-800 bg-white ring-1 ring-primary-600/40 hover:bg-primary-100/60 active:scale-95 transition-all duration-300 outline-none focus-visible:ring-2 focus-visible:ring-primary-600 disabled:opacity-50 dark:text-primary-200 dark:bg-gray-800 dark:ring-primary-400/50 dark:hover:bg-gray-700">
                        重新读取
                    </button>
                </div>

                <MessageList :errors="autoError ? [autoError] : []" />

                <AutoBlock :title="`主日崇拜服事表（${nextMonth.year} 年 ${nextMonth.month} 月）`"
                    :source="`服事安排 · ${auto?.keys.service ?? '--'}`" :empty="serviceRows.length < 2">
                    <AutoTable :rows="serviceRows" split-cells />
                </AutoBlock>
                <AutoBlock :title="`讲道表（${nextMonth.year} 年 ${nextMonth.month} 月）`"
                    :source="`服事安排 · ${auto?.keys.service ?? '--'}`" :empty="preachRows.length < 4">
                    <AutoTable :rows="preachRows" />
                </AutoBlock>
                <AutoBlock :title="`财务报告（${previousMonth.year} 年 ${previousMonth.month} 月）`"
                    :source="`财务 · ${auto?.keys.finance ?? '--'}`">
                    <div class="mb-4 flex flex-wrap items-center gap-3">
                        <input ref="fileInput" type="file" accept=".xlsx,.xls" class="sr-only" tabindex="-1" @change="onFile" />
                        <button type="button" :disabled="financeEditor.isBusy || financeEditor.isSaving" :class="financeButton"
                            @click="fileInput?.click()">
                            {{ financeEditor.isBusy ? '读取中...' : '导入财务 Excel' }}
                        </button>
                        <button type="button" :disabled="financeEditor.isBusy || financeEditor.isSaving" :class="financeButton"
                            @click="financeEditor.edit(previousMonth.year, previousMonth.month)">
                            手动编辑
                        </button>
                    </div>
                    <FinanceEditor v-if="financeEditor.open" @saved="bulletin.loadAuto()" />
                    <FinanceView v-if="finance" :finance="finance" />
                    <p v-else-if="!financeEditor.open" class="rounded-xl border border-dashed border-gray-300 dark:border-gray-600 p-4 text-sm text-gray-500">这个月还没有财务数据，可以导入 Excel。</p>
                </AutoBlock>
            </section>
        </div>
    </div>
</template>
