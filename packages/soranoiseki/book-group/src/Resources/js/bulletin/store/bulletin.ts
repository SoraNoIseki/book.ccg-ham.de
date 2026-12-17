import { defineStore } from "pinia";
import axios from "axios";
import type { ApiEnvelope, BulletinAuto, BulletinContent, BulletinShow } from "../types";
import { getQueryParam, setQueryParam } from "@book/ppt/url";
import { setupAxiosCsrf, extractErrors, downloadBlob } from "@book/shared/http";
import { assemble, bibleCell, daysOnWeekday, emptyTable, FRIDAY, parse, SUNDAY, sundayCell } from "../lastMonth";
import type { LastMonthTable } from "../lastMonth";

const FALLBACK_ERROR = "有错误发生，请稍后重试。";

// The six "last month" lines are edited as tables and assembled on save, so they are not
// compared as text.
const LAST_MONTH_FIELDS = [
    "sunday_date", "sunday_attendence", "sunday_offerings", "bible_date", "bible_onsite", "bible_online",
] as const;

function emptyContent(): BulletinContent {
    return {
        year_scripture: "",
        month_scripture: "",
        reports: "",
        pray_items: "",
        sunday_date: "",
        sunday_attendence: "",
        sunday_offerings: "",
        bible_date: "",
        bible_onsite: "",
        bible_online: "",
    };
}

function intParam(key: string, fallback: number): number {
    const n = Number(getQueryParam(key));
    return Number.isInteger(n) && n > 0 ? n : fallback;
}

export const useBulletinStore = defineStore("bulletin", {
    state: () => {
        setupAxiosCsrf();
        const now = new Date();

        return {
            year: intParam("year", now.getFullYear()),
            month: intParam("month", now.getMonth() + 1),

            content: emptyContent(),
            // Snapshot of what is stored, to tell whether there are unsaved changes
            saved: emptyContent(),
            // false: this month has no record yet (the fields are empty, saving creates it)
            exists: true,
            auto: null as BulletinAuto | null,

            // The last month record as tables, and the JSON of the stored state to detect changes
            lastMonth: emptyTable(),
            lastMonthSaved: JSON.stringify(emptyTable()),
            // Stored columns that no Sunday / Friday of the last month matches
            lastMonthUnmatched: [] as string[],

            isLoading: false,
            isSaving: false,
            isGenerating: false,
            autoError: null as string | null,
            errors: [] as string[],
            successMessage: null as string | null,
            infoMessage: null as string | null,
        };
    },

    getters: {
        isDirty(state): boolean {
            const textChanged = (Object.keys(state.content) as Array<keyof BulletinContent>)
                .filter((k) => !(LAST_MONTH_FIELDS as readonly string[]).includes(k))
                .some((k) => state.content[k] !== state.saved[k]);
            return textChanged || JSON.stringify(state.lastMonth) !== state.lastMonthSaved;
        },

        /** The bulletin needs these paragraphs; the rest comes from the databases. */
        canGenerate(state): boolean {
            return (["year_scripture", "month_scripture", "reports", "pray_items"] as const)
                .every((k) => state.content[k].trim() !== "");
        },

        /**
         * The selected month is the month the bulletin is MADE in (it is the record key and the file
         * name). The bulletin itself is titled with the next month, and its service and preach tables
         * are that month's; the finance report and the attendance record are the previous month's.
         */
        nextMonth(state): { year: number; month: number } {
            return state.month === 12
                ? { year: state.year + 1, month: 1 }
                : { year: state.year, month: state.month + 1 };
        },
        previousMonth(state): { year: number; month: number } {
            return state.month === 1
                ? { year: state.year - 1, month: 12 }
                : { year: state.year, month: state.month - 1 };
        },
    },

    actions: {
        /** Load the stored content and the database blocks of the selected month. */
        async load(): Promise<void> {
            this.errors = [];
            this.successMessage = null;
            this.infoMessage = null;
            this.isLoading = true;
            const params = { year: this.year, month: this.month };

            try {
                const { data } = await axios.get<ApiEnvelope<BulletinShow>>("/api/bulletin", { params });
                this.content = { ...data.data.content };
                this.saved = { ...data.data.content };
                this.loadLastMonth();
                this.exists = data.data.exists;
                if (!data.data.exists) {
                    this.infoMessage = `${this.year} 年 ${this.month} 月（${this.nextMonth.year} 年 ${this.nextMonth.month} 月份月报）还没有记录，填写后保存即可创建。`;
                }
                setQueryParam("year", String(this.year));
                setQueryParam("month", String(this.month));
            } catch (e) {
                this.errors = await extractErrors(e, FALLBACK_ERROR);
            } finally {
                this.isLoading = false;
            }

            await this.loadAuto();
        },

        /** Fill the last month tables from the stored lines; every Sunday / Friday gets its cell. */
        loadLastMonth(): void {
            const { year, month } = this.previousMonth;
            const { table, unmatched } = parse(year, month, this.content);
            for (const day of daysOnWeekday(year, month, SUNDAY)) sundayCell(table, day);
            for (const day of daysOnWeekday(year, month, FRIDAY)) bibleCell(table, day);
            this.lastMonth = table as LastMonthTable;
            this.lastMonthSaved = JSON.stringify(table);
            this.lastMonthUnmatched = unmatched;
        },

        /** Read only blocks from the database. A failure here must not block editing. */
        async loadAuto(): Promise<void> {
            this.autoError = null;
            this.auto = null;
            try {
                const { data } = await axios.get<ApiEnvelope<BulletinAuto>>("/api/bulletin/auto", {
                    params: { year: this.year, month: this.month },
                });
                this.auto = data.data;
            } catch (e) {
                this.autoError = (await extractErrors(e, "无法读取服事表和财务数据。"))[0];
            }
        },

        async save(): Promise<void> {
            this.errors = [];
            this.successMessage = null;
            this.infoMessage = null;
            this.isSaving = true;

            try {
                // The stored form of the last month record is assembled from the tables
                const lines = assemble(this.previousMonth.year, this.previousMonth.month, this.lastMonth);
                const content = { ...this.content, ...lines };
                await axios.put("/api/bulletin", {
                    year: this.year,
                    month: this.month,
                    content,
                });
                this.content = content;
                this.saved = { ...content };
                this.lastMonthSaved = JSON.stringify(this.lastMonth);
                this.lastMonthUnmatched = [];
                this.exists = true;
                this.successMessage = `已保存 ${this.year} 年 ${this.month} 月（${this.nextMonth.year} 年 ${this.nextMonth.month} 月份月报）的内容。`;
            } catch (e) {
                this.errors = await extractErrors(e, FALLBACK_ERROR);
            } finally {
                this.isSaving = false;
            }
        },

        /** Save, make the bulletin on the server and download the .docx. */
        async generate(): Promise<void> {
            this.errors = [];
            this.successMessage = null;
            this.infoMessage = null;
            this.isGenerating = true;

            try {
                const lines = assemble(this.previousMonth.year, this.previousMonth.month, this.lastMonth);
                const content = { ...this.content, ...lines };
                const res = await axios.post<Blob>(
                    "/api/bulletin/generate",
                    { year: this.year, month: this.month, content },
                    { responseType: "blob" },
                );
                downloadBlob(res, `bulletin-${this.year}-${this.month}.docx`);
                // the server saved the content before making the bulletin
                this.content = content;
                this.saved = { ...content };
                this.lastMonthSaved = JSON.stringify(this.lastMonth);
                this.lastMonthUnmatched = [];
                this.exists = true;
                this.successMessage = `已保存并生成 ${this.nextMonth.year} 年 ${this.nextMonth.month} 月份月报。请用 Word 打开检查排版，再导出 PDF。`;
            } catch (e) {
                this.errors = await extractErrors(e, "生成月报失败，请稍后重试。");
            } finally {
                this.isGenerating = false;
            }
        },

        /** Switch month; asks first when there are unsaved changes. Returns false when cancelled. */
        async select(year: number, month: number): Promise<boolean> {
            if (this.isLoading) return false;
            if (this.isDirty && !window.confirm("当前月份有未保存的修改，切换后会丢失。要继续吗？")) {
                return false;
            }
            this.year = year;
            this.month = month;
            await this.load();
            return true;
        },
    },
});
