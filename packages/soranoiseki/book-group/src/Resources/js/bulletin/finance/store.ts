import { defineStore } from "pinia";
import axios from "axios";
import { extractErrors } from "@book/shared/http";
import { fromNumber, toNumber } from "./amount";
import { FIGURE_NAMES } from "./types";
import type { ApiEnvelope, ApiItem, FinanceParsed, FinanceShow, Figures, Item } from "./types";

function emptyFigures(): Figures {
    return Object.fromEntries(FIGURE_NAMES.map((n) => [n, ""])) as Figures;
}

function itemsFromApi(items: ApiItem[]): Item[] {
    return items.map((i) => ({ note: i.note, amount: fromNumber(i.amount) }));
}

function figuresFromApi(figures: Record<string, number | null>): Figures {
    const out = emptyFigures();
    for (const name of FIGURE_NAMES) out[name] = fromNumber(figures[name]);
    return out;
}

function sum(items: Item[]): number {
    return Math.round(items.reduce((total, i) => total + (toNumber(i.amount) ?? 0), 0) * 100) / 100;
}

/**
 * Editor for the finance record of one month (the month the bulletin reports on). It is opened by
 * importing an Excel sheet or by editing the stored record; nothing is stored before save().
 */
export const useFinanceStore = defineStore("finance", {
    state: () => ({
        open: false,
        year: 0,
        month: 0,
        income: [] as Item[],
        expense: [] as Item[],
        figures: emptyFigures(),
        isBusy: false,
        isSaving: false,
        errors: [] as string[],
        warnings: [] as string[],
        infoMessage: null as string | null,
    }),

    getters: {
        totalIncome: (state): number => sum(state.income),
        totalExpense: (state): number => sum(state.expense),
        netIncome(): number {
            return Math.round((this.totalIncome - this.totalExpense) * 100) / 100;
        },
    },

    actions: {
        reset(year: number, month: number): void {
            this.year = year;
            this.month = month;
            this.errors = [];
            this.warnings = [];
            this.infoMessage = null;
        },

        /** Read an Excel sheet into the form; nothing is saved. */
        async importExcel(file: File, year: number, month: number): Promise<void> {
            this.reset(year, month);
            this.isBusy = true;
            try {
                const body = new FormData();
                body.append("file", file);
                const { data } = await axios.post<ApiEnvelope<FinanceParsed>>("/api/finance/parse", body);
                const parsed = data.data;
                this.income = itemsFromApi(parsed.income);
                this.expense = itemsFromApi(parsed.expense);
                this.figures = figuresFromApi(parsed.figures);
                this.warnings = parsed.warnings;
                this.infoMessage = `已从“${file.name}”载入，还没有保存。请核对后点“保存财务记录”。`;
            } catch (e) {
                this.errors = await extractErrors(e, "无法读取这个 Excel 文件。");
            } finally {
                this.isBusy = false;
                this.open = true;
            }
        },

        /** Open the stored record of the month for editing. */
        async edit(year: number, month: number): Promise<void> {
            this.reset(year, month);
            this.isBusy = true;
            try {
                const { data } = await axios.get<ApiEnvelope<FinanceShow>>("/api/finance", { params: { year, month } });
                const record = data.data;
                this.income = itemsFromApi(record.income);
                this.expense = itemsFromApi(record.expense);
                this.figures = figuresFromApi(record.figures);
                if (!record.exists) this.infoMessage = "这个月还没有财务记录，可以导入 Excel 或直接填写。";
            } catch (e) {
                this.errors = await extractErrors(e, "有错误发生，请稍后重试。");
            } finally {
                this.isBusy = false;
                this.open = true;
            }
        },

        /** Returns true when stored. */
        async save(): Promise<boolean> {
            this.errors = [];
            this.isSaving = true;
            try {
                const toApi = (i: Item) => ({ note: i.note, amount: toNumber(i.amount) });
                await axios.put("/api/finance", {
                    year: this.year,
                    month: this.month,
                    income: this.income.map(toApi),
                    expense: this.expense.map(toApi),
                    figures: Object.fromEntries(FIGURE_NAMES.map((n) => [n, toNumber(this.figures[n])])),
                });
                this.open = false;
                return true;
            } catch (e) {
                this.errors = await extractErrors(e, "有错误发生，请稍后重试。");
                return false;
            } finally {
                this.isSaving = false;
            }
        },

        cancel(): void {
            this.open = false;
        },
    },
});
