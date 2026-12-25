// Turns the text blocks of GET /api/bulletin/auto (the format bulletin_worker.py reads)
// into rows for display. Read only: nothing here is sent back.

export type Rows = string[][];

/** Cell text where "+" separates several names that are shown on separate lines. */
export function cellLines(cell: string): string[] {
    return cell.split("+").map((s) => s.trim());
}

function lines(text: string | null | undefined): string[] {
    return (text ?? "").split("\n").map((l) => l.replace(/\s+$/, "")).filter((l) => l.trim() !== "");
}

/** Service table: first line is the header ("日期,11月1日,..."), then one line per role. */
export function parseServiceTable(text: string | null | undefined): Rows {
    return lines(text).map((l) => l.split(","));
}

/**
 * Preach table: dates, topics, preachers, scripture - the lines have no row title, so
 * the titles are added here. Empty cells are kept so the columns stay aligned.
 */
export function parsePreachTable(text: string | null | undefined): Rows {
    const titles = ["日期", "主题", "证道", "经文"];
    const rawLines = (text ?? "").split("\n");
    if (rawLines.length < 4) return [];
    return rawLines.slice(0, 4).map((l, i) => [titles[i], ...l.split(",")]);
}

export interface FinanceItem {
    label: string;
    amount: string;
}

export interface FinanceFootnote {
    label: string;
    value: string;
}

export interface Finance {
    income: FinanceItem[];
    expense: FinanceItem[];
    /** [label, income, expense, balance] for the month, then the year to date when present */
    summary: Rows;
    footnotes: FinanceFootnote[];
}

/**
 * Finance table: "label&+1,000.00 €" lines (income starts with +, expense with -), then the
 * month summary row, then '@'-tagged rows with the year to date and the fund figures.
 */
export function parseFinance(text: string | null | undefined): Finance | null {
    const all = lines(text);
    if (all.length === 0) return null;

    const income: FinanceItem[] = [];
    const expense: FinanceItem[] = [];
    const summary: Rows = [];
    const footnotes: FinanceFootnote[] = [];
    const tagged: Record<string, string[]> = {};

    for (const line of all) {
        const cells = line.split("&");
        if (line.startsWith("@")) {
            tagged[cells[0].slice(1)] = cells.slice(1);
        } else if (cells.length >= 4) {
            summary.push(cells);
        } else if (cells.length === 2) {
            const item = { label: cells[0], amount: cells[1] };
            (cells[1].trim().startsWith("-") ? expense : income).push(item);
        }
    }

    if (tagged.summary_ytd) summary.push(tagged.summary_ytd);

    const add = (label: string, value: string | undefined) => {
        if (value !== undefined) footnotes.push({ label, value });
    };
    add("累计收支赤字（不含各类基金）", tagged.deficit?.[0]);
    if (tagged.fund_building) {
        const [inc, out, rest] = tagged.fund_building;
        add("堂址维护基金", `总进 ${inc}，总支 ${out}，结余 ${rest}`);
    }
    if (tagged.fund_seminary) {
        const [out, rest] = tagged.fund_seminary;
        add("神学教育基金", `支出 ${out}，结余 ${rest}`);
    }
    add("教会宣教广传事工基金", tagged.fund_mission ? `结余 ${tagged.fund_mission[0]}` : undefined);

    return { income, expense, summary, footnotes };
}
