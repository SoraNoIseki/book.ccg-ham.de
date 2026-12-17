// Automatic formatting of the free text of the bulletin (reports and prayer items).
// Works line by line; one line is one paragraph. Formatting twice gives the same result.
//
// 1. Spaces: Chinese next to Chinese or to Chinese punctuation has no space; a number or
//    an English word next to Chinese is separated by ONE half-width space; Chinese
//    punctuation next to a number or English word has no space.
// 2. God ("神"): preceded by one full-width space (U+3000), except at the start of the
//    paragraph and in words where it does not mean God (别神, 神学, 精神 ...).
//
// 3. List marker at the start of the paragraph ("a)", "1)", "b）"): followed by exactly
//    one half-width space (a single tab that is already there is kept).
//
// Other full-width spaces (as in names like "邵　颢") are left alone.

const CJK = "\\u3400-\\u4dbf\\u4e00-\\u9fff";
// Chinese punctuation: the full-width forms, curly quotes, ellipsis, dashes, middle dot
const CJK_PUNCT = "，。、；：？！“”‘’（）【】《》〈〉「」『』〔〕…—·～";
const ALNUM = "A-Za-z0-9%";
const SPACE = "[ \\t]";

const cjk = new RegExp(`[${CJK}]`);
const cjkOrPunct = `${CJK}${CJK_PUNCT}`;

/**
 * Words that contain "神" without meaning God. No space is put before the 神 in them.
 * 万神之神 and 别神 are listed because the 神 in them is not preceded by a space in the
 * church's texts either. Extend this list when a word is wrongly changed.
 */
export const NOT_GOD = [
    "万神之神", "别神", "诸神", "众神", "女神", "男神", "鬼神", "偶像之神",
    "精神", "眼神", "心神", "神学", "神经", "神迹", "神奇", "神情", "神秘", "神话", "神圣", "神童",
    "神父", "神职", "神明",
];

const notGod = new RegExp(NOT_GOD.map((w) => w.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")).join("|"), "g");

function formatSpaces(line: string): string {
    return line
        // Chinese (or its punctuation) with spaces between: remove them
        .replace(new RegExp(`([${cjkOrPunct}])${SPACE}+(?=[${cjkOrPunct}])`, "g"), "$1")
        // punctuation next to a number / English word: no space
        .replace(new RegExp(`([${CJK_PUNCT}])${SPACE}+(?=[${ALNUM}])`, "g"), "$1")
        .replace(new RegExp(`([${ALNUM}])${SPACE}+(?=[${CJK_PUNCT}])`, "g"), "$1")
        // a Chinese character and a number / English word: exactly one space
        .replace(new RegExp(`([${CJK}])${SPACE}+(?=[${ALNUM}])`, "g"), "$1 ")
        .replace(new RegExp(`([${ALNUM}])${SPACE}+(?=[${CJK}])`, "g"), "$1 ")
        .replace(new RegExp(`([${CJK}])(?=[${ALNUM}])`, "g"), "$1 ")
        .replace(new RegExp(`([${ALNUM}])(?=[${CJK}])`, "g"), "$1 ");
}

function formatGod(line: string): string {
    const protectedRanges: Array<[number, number]> = [];
    for (const m of line.matchAll(notGod)) protectedRanges.push([m.index!, m.index! + m[0].length]);
    const isProtected = (i: number) => protectedRanges.some(([from, to]) => i >= from && i < to);

    let result = "";
    for (let i = 0; i < line.length; i++) {
        const ch = line[i];
        if (ch !== "神" || isProtected(i)) {
            result += ch;
            continue;
        }
        // right after a list marker the 神 counts as the start of the text: keep that gap
        if (/^[A-Za-z0-9]{1,2}[)）][ \t]$/.test(result)) {
            result += ch;
            continue;
        }
        // drop the spaces in front of it, then put exactly one full-width space unless
        // nothing comes before it in the paragraph
        result = result.replace(/[ \t　]+$/, "");
        result += (result === "" ? "" : "　") + ch;
    }
    return result;
}

// A marker such as "a)" or "12）" at the start of the paragraph, then (optional) white space and text
const listMarker = /^([A-Za-z0-9]{1,2}[)）])([ \t\u3000]*)(?=\S)/;

function formatListMarker(line: string): string {
    return line.replace(listMarker, (_all, marker: string, gap: string) => marker + (gap === "\t" ? "\t" : " "));
}

export function formatLine(line: string): string {
    // the marker comes before the God rule, so a 神 right after it keeps just one space
    return formatGod(formatListMarker(formatSpaces(line.replace(/^[ \t]+|[ \t]+$/g, ""))));
}

/** Format a text; the line breaks are kept. */
export function formatText(text: string): string {
    return text.split("\n").map((line) => formatLine(line.replace(/\r$/, ""))).join("\n");
}

/** Chinese characters present? (used to skip text that has nothing to format) */
export function hasChinese(text: string): boolean {
    return cjk.test(text);
}
