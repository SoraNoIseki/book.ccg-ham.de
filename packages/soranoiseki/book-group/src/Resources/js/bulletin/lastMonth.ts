// The "last month" record of the bulletin: attendance and offerings of the Sundays and
// the Bible study attendance of the Fridays of the PREVIOUS month.
//
// The page edits it as two tables; the database (and bulletin_worker.py, and the desktop
// app) keep it as six comma separated lines, e.g.
//   日　期,9月6日,9月13日        成人 / 少儿,93 / 12+16+22+2,65 / 10+10+15+2
//   奉　献,258.68 €,173.23 €      日　期,9月4日,9月9/11日
//   福音查经,12,8                  线上查经班,-,11
// This module computes the dates and converts between the two forms.

export const SUNDAY = 0;
export const WEDNESDAY = 3;
export const FRIDAY = 5;

export interface SundayCell {
    adult: string;
    /** may be a sum of groups such as "12+16+22+2" */
    child: string;
    offering: string;
}

export interface BibleCell {
    onsite: string;
    online: string;
}

export interface LastMonthTable {
    /** keyed by the day of the month of the Sunday */
    sunday: Record<number, SundayCell>;
    /** keyed by the day of the month of the Friday */
    bible: Record<number, BibleCell>;
}

/** The six stored lines. */
export interface LastMonthLines {
    sunday_date: string;
    sunday_attendence: string;
    sunday_offerings: string;
    bible_date: string;
    bible_onsite: string;
    bible_online: string;
}

export const TITLE = {
    date: "日　期",
    attendance: "成人 / 少儿",
    offering: "奉　献",
    onsite: "福音查经",
    online: "线上查经班",
};

/** Placeholder shown for a Sunday value that was not filled in, so the gap stays visible. */
const UNFILLED = "?";
/** Bible study with nobody / no meeting. */
const NONE = "-";

/** Days of the month (1-based) that fall on the given weekday (0 = Sunday ... 6 = Saturday). */
export function daysOnWeekday(year: number, month: number, weekday: number): number[] {
    const days: number[] = [];
    const count = new Date(year, month, 0).getDate();
    for (let day = 1; day <= count; day++) {
        if (new Date(year, month - 1, day).getDay() === weekday) days.push(day);
    }
    return days;
}

export function emptyTable(): LastMonthTable {
    return { sunday: {}, bible: {} };
}

export function sundayCell(table: LastMonthTable, day: number): SundayCell {
    return (table.sunday[day] ??= { adult: "", child: "", offering: "" });
}

export function bibleCell(table: LastMonthTable, day: number): BibleCell {
    return (table.bible[day] ??= { onsite: "", online: "" });
}

/** The Wednesday of the week of the given Friday, as { month, day }. */
function wednesdayBefore(year: number, month: number, fridayDay: number): { month: number; day: number } {
    const wednesday = new Date(year, month - 1, fridayDay - (FRIDAY - WEDNESDAY));
    return { month: wednesday.getMonth() + 1, day: wednesday.getDate() };
}

export function isValidCount(value: string): boolean {
    return /^\d+$/.test(value.trim());
}

/** "9月4日", or "9月9/11日" when that Friday also has an online Wednesday meeting. */
export function bibleDateLabel(year: number, month: number, fridayDay: number, hasOnline: boolean): string {
    if (!hasOnline) return `${month}月${fridayDay}日`;
    const wed = wednesdayBefore(year, month, fridayDay);
    // a Friday on the 1st or 2nd can have its Wednesday in the month before
    return wed.month === month
        ? `${month}月${wed.day}/${fridayDay}日`
        : `${wed.month}月${wed.day}/${month}月${fridayDay}日`;
}

export function sundayDateLabel(month: number, day: number): string {
    return `${month}月${day}日`;
}

// ------------------------------------------------------------------ input cleaning

/** Digits only. */
export function cleanCount(value: string): string {
    return value.replace(/\D/g, "");
}

/** Digits and "+" (the children are counted per group, e.g. 12+16+22+2). */
export function cleanChildren(value: string): string {
    return value.replace(/[^\d+]/g, "");
}

/** A decimal number: digits and one point; a comma is taken as the decimal point. */
export function cleanAmount(value: string): string {
    const cleaned = value.replace(",", ".").replace(/[^\d.]/g, "");
    const firstPoint = cleaned.indexOf(".");
    return firstPoint < 0 ? cleaned : cleaned.slice(0, firstPoint + 1) + cleaned.slice(firstPoint + 1).replace(/\./g, "");
}

/** "258.68" -> "258.68 €", "1234.5" -> "1,234.50 €"; empty or not a number -> placeholder. */
export function formatOffering(value: string): string {
    const n = Number(value);
    if (value.trim() === "" || !Number.isFinite(n)) return UNFILLED;
    return `${n.toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 })} €`;
}

// --------------------------------------------------------------------------- assemble

/** Table -> the six stored lines. `year`/`month` are the previous month (the one the record is about). */
export function assemble(year: number, month: number, table: LastMonthTable): LastMonthLines {
    const sundays = daysOnWeekday(year, month, SUNDAY);
    const fridays = daysOnWeekday(year, month, FRIDAY);
    const line = (title: string, cells: string[]) => [title, ...cells].join(",");

    return {
        sunday_date: line(TITLE.date, sundays.map((d) => sundayDateLabel(month, d))),
        sunday_attendence: line(
            TITLE.attendance,
            sundays.map((d) => {
                const c = table.sunday[d];
                return `${c?.adult.trim() || UNFILLED} / ${c?.child.trim() || UNFILLED}`;
            }),
        ),
        sunday_offerings: line(TITLE.offering, sundays.map((d) => formatOffering(table.sunday[d]?.offering ?? ""))),
        bible_date: line(
            TITLE.date,
            fridays.map((d) => bibleDateLabel(year, month, d, isValidCount(table.bible[d]?.online ?? ""))),
        ),
        bible_onsite: line(
            TITLE.onsite,
            fridays.map((d) => (isValidCount(table.bible[d]?.onsite ?? "") ? table.bible[d].onsite.trim() : NONE)),
        ),
        bible_online: line(
            TITLE.online,
            fridays.map((d) => (isValidCount(table.bible[d]?.online ?? "") ? table.bible[d].online.trim() : NONE)),
        ),
    };
}

// ----------------------------------------------------------------------------- parse

export interface ParseResult {
    table: LastMonthTable;
    /** columns of the stored record that no Sunday / Friday of the month matches, e.g. "9月27日" */
    unmatched: string[];
}

/** The last number in a date header: "9月6日" -> 6, "9月9/11日" -> 11, "8月30/9月1日" -> 1. */
function lastNumber(header: string): number | null {
    const numbers = header.match(/\d+/g);
    return numbers ? Number(numbers[numbers.length - 1]) : null;
}

function cells(line: string | undefined): string[] {
    // drop the row title; the stored lines use a full width space in some of them
    return (line ?? "").split(",").slice(1).map((c) => c.trim());
}

/** A stored value that means "nothing": "-", "?", "？", "—" */
function isNothing(value: string): boolean {
    return value === "" || /^[-?？—–]+$/.test(value);
}

/**
 * The stored six lines -> table. Columns are matched to the Sundays / Fridays by the day of
 * the month in the stored date header, so a record that has a different number of columns
 * still lands in the right place; what cannot be matched is reported in `unmatched`.
 */
export function parse(year: number, month: number, lines: LastMonthLines): ParseResult {
    const table = emptyTable();
    const unmatched: string[] = [];
    const sundays = new Set(daysOnWeekday(year, month, SUNDAY));
    const fridays = new Set(daysOnWeekday(year, month, FRIDAY));

    const sundayHeader = cells(lines.sunday_date);
    const attendance = cells(lines.sunday_attendence);
    const offerings = cells(lines.sunday_offerings);
    sundayHeader.forEach((header, i) => {
        const day = lastNumber(header);
        const hasData = !isNothing(attendance[i] ?? "") || !isNothing(offerings[i] ?? "");
        if (day === null || !sundays.has(day)) {
            if (hasData || header !== "") unmatched.push(header);
            return;
        }
        const cell = sundayCell(table, day);
        const [adult, ...rest] = (attendance[i] ?? "").split("/");
        const child = rest.join("/").trim();
        cell.adult = isNothing(adult.trim()) ? "" : cleanCount(adult);
        cell.child = isNothing(child) ? "" : cleanChildren(child);
        const amount = (offerings[i] ?? "").replace(/[€\s,]/g, "");
        cell.offering = isNothing(amount) || !Number.isFinite(Number(amount)) ? "" : amount;
    });

    const bibleHeader = cells(lines.bible_date);
    const onsite = cells(lines.bible_onsite);
    const online = cells(lines.bible_online);
    bibleHeader.forEach((header, i) => {
        const day = lastNumber(header);
        if (day === null || !fridays.has(day)) {
            if (header !== "") unmatched.push(header);
            return;
        }
        const cell = bibleCell(table, day);
        cell.onsite = isNothing(onsite[i] ?? "") ? "" : cleanCount(onsite[i]);
        cell.online = isNothing(online[i] ?? "") ? "" : cleanCount(online[i]);
    });

    return { table, unmatched };
}
