// All comments in English.

/** One income / expense slot as the form holds it (amount is the text of the input). */
export interface Item {
    note: string;
    amount: string;
}

/** The figures quoted in the bulletin footnote; names match FinanceRecordService::FIGURES. */
export const FIGURE_NAMES = [
    "ytd_total_income", "ytd_total_expense", "ytd_net_income", "accumulated_deficit",
    "fund_building_income", "fund_building_expense", "fund_building_balance",
    "fund_seminary_expense", "fund_seminary_balance", "fund_mission_balance",
] as const;

export type FigureName = (typeof FIGURE_NAMES)[number];
export type Figures = Record<FigureName, string>;

/** What the API returns for a record or an Excel sheet (amounts are numbers or null). */
export interface ApiItem {
    note: string;
    amount: number | null;
}

export interface ApiFinance {
    income: ApiItem[];
    expense: ApiItem[];
    figures: Record<string, number | null>;
}

export interface FinanceShow extends ApiFinance {
    year: number;
    month: number;
    exists: boolean;
}

export interface FinanceParsed extends ApiFinance {
    warnings: string[];
}

export interface ApiEnvelope<T> {
    success: boolean;
    data: T;
}
