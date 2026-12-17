<?php

namespace Soranoiseki\BookGroup\Services;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads the treasurer's monthly Excel sheet (the active worksheet), as the desktop app does
 * (py_scheduler, db_opts_finance.py: load_content_from_excel_file and
 * load_bulletin_footnote_figures).
 *
 * Layout:
 *   - income: labels in column B from row 2 down to the first empty cell, amounts in column C;
 *   - expense: starts two rows below the empty cell that ended the income block, labels in
 *     column B, amounts in column D;
 *   - the year-to-date row and the fund / deficit figures sit under the item block "in
 *     loosely fixed positions" (the treasurer moves them between months), so they are found
 *     by the label text in column A/B and read from the columns to its right.
 *
 * Nothing here touches the database.
 */
class FinanceExcelParser
{
    /** Safety limit for the label loops. */
    private const MAX_ROWS = 300;

    /**
     * @return array{income: array<int, array{label: string, amount: ?float}>,
     *               expense: array<int, array{label: string, amount: ?float}>,
     *               figures: array<string, float>}
     */
    public function parseFile(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(false);
        $spreadsheet = $reader->load($path);

        try {
            return $this->parseSheet($spreadsheet->getActiveSheet());
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    public function parseSheet(Worksheet $ws): array
    {
        $pointer = 2;
        $income = $this->items($ws, $pointer, 'C');
        // the empty row that ended the income block, plus one more (the expense header row)
        $pointer += 2;
        $expense = $this->items($ws, $pointer, 'D');

        return [
            'income' => $income,
            'expense' => $expense,
            'figures' => $this->figures($ws),
        ];
    }

    /**
     * Items from $pointer down to the first empty label; $pointer ends on that empty row.
     *
     * @return array<int, array{label: string, amount: ?float}>
     */
    private function items(Worksheet $ws, int &$pointer, string $amountColumn): array
    {
        $items = [];
        for ($i = 0; $i < self::MAX_ROWS; $i++) {
            $label = $this->text($this->value($ws, "B{$pointer}"));
            if ($label === '') {
                break;
            }
            $items[] = ['label' => $label, 'amount' => self::number($this->value($ws, "{$amountColumn}{$pointer}"))];
            $pointer++;
        }

        return $items;
    }

    /** @return array<string, float> only the figures that were found */
    private function figures(Worksheet $ws): array
    {
        // first non-empty text of column A / B per row
        $labels = [];
        $lastRow = min($ws->getHighestRow(), 2000);
        for ($row = 1; $row <= $lastRow; $row++) {
            foreach (['A', 'B'] as $column) {
                $text = $this->text($this->value($ws, "{$column}{$row}"));
                if ($text !== '') {
                    $labels[$row] = $text;
                    break;
                }
            }
        }
        $rows = array_keys($labels);

        $find = function (callable $match, int $after = 0) use ($labels, $rows): ?int {
            foreach ($rows as $row) {
                if ($row > $after && $match($labels[$row])) {
                    return $row;
                }
            }

            return null;
        };
        $num = fn (int $row, string $column): ?float => self::number($this->value($ws, "{$column}{$row}"));
        $found = [];
        $set = function (string $name, ?float $value) use (&$found): void {
            if ($value !== null) {
                $found[$name] = round($value, 2);
            }
        };

        // "2026年 (1-6月份)": the row right under the monthly one
        $ytd = $find(fn (string $t) => (bool) preg_match('/^\d{4}\s*年\s*\(?\s*1-\d+\s*月/u', $t));
        if ($ytd) {
            $set('ytd_total_income', $num($ytd, 'C'));
            $set('ytd_total_expense', $num($ytd, 'D'));
            $set('ytd_net_income', $num($ytd, 'E'));
        }

        // "堂址维护基金截至到6月31日总进为" ... "总支为" ... "结余为"; else a standalone "建堂基金结余" row
        $building = $find(fn (string $t) => str_contains($t, '堂址维护基金') && str_contains($t, '总进'));
        if ($building) {
            $set('fund_building_income', $num($building, 'C'));
            $expenseRow = $find(fn (string $t) => str_contains($t, '总支'), $building);
            $balance = null;
            if ($expenseRow) {
                $set('fund_building_expense', $num($expenseRow, 'C'));
                $balance = $num($expenseRow, 'E');
            }
            if ($balance === null) {
                $balanceRow = $find(fn (string $t) => str_contains($t, '结余'), $expenseRow ?? $building);
                $balance = $balanceRow ? $num($balanceRow, 'C') : null;
            }
            $set('fund_building_balance', $balance);
        }

        $seminary = $find(fn (string $t) => str_contains($t, '神学教育基金'));
        if ($seminary) {
            $support = $find(fn (string $t) => str_contains($t, 'Bremen') || str_contains($t, '神学生'), $seminary);
            if ($support) {
                $set('fund_seminary_expense', $num($support, 'C'));
            }
            $balanceRow = $find(fn (string $t) => str_contains($t, '结余'), $support ?? $seminary);
            if ($balanceRow) {
                $set('fund_seminary_balance', $num($balanceRow, 'C'));
            }
        }

        $mission = $find(fn (string $t) => str_contains($t, '广传事工基金') || str_contains($t, '宣教广传'));
        if ($mission) {
            $balanceRow = $find(fn (string $t) => str_contains($t, '结余'), $mission);
            if ($balanceRow) {
                $set('fund_mission_balance', $num($balanceRow, 'C'));
            }
        }

        // the cumulative deficit is the last "<year>年结余" row: "2025年年结余" above it is only
        // the carried-over part
        $candidates = array_values(array_filter($rows, fn (int $row) => preg_match('/^\d{4}\s*年结余/u', $labels[$row])));
        if ($candidates) {
            $set('accumulated_deficit', $num(end($candidates), 'C'));
        }

        return $found;
    }

    /** Cached value of a formula cell, else the calculated one; null for an empty cell. */
    private function value(Worksheet $ws, string $coordinate): mixed
    {
        if (!$ws->cellExists($coordinate)) {
            return null;
        }
        $cell = $ws->getCell($coordinate);
        $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();
        if ($value === null && $cell->isFormula()) {
            try {
                $value = $cell->getCalculatedValue();
            } catch (\Throwable) {
                $value = null;
            }
        }

        return $value;
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? trim((string) $value) : '';
    }

    /** A number from a cell: numbers as they are, text like "1,234.56 €" or "12,5" converted. */
    public static function number(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (!is_string($value)) {
            return null;
        }
        $text = trim(str_replace(['€', ' ', "\u{00A0}"], '', $value));
        if ($text === '') {
            return null;
        }
        if (str_contains($text, ',') && str_contains($text, '.')) {
            $text = str_replace(',', '', $text);
        } elseif (str_contains($text, ',')) {
            $text = str_replace(',', '.', $text);
        }

        return is_numeric($text) ? (float) $text : null;
    }
}
