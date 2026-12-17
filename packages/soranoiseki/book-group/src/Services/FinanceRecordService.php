<?php

namespace Soranoiseki\BookGroup\Services;

use Soranoiseki\BookGroup\Models\Finance\FinanceInfo;

/**
 * The monthly finance record in the "ccg-finance" database (collection finance_info, key
 * "<year>_<month>月"), the same record the desktop app keeps and the bulletin reads.
 *
 * The record has 7 income and 17 expense slots (an amount plus a "<slot>_note" label), the
 * three totals, and ten figures for the bulletin footnote (year to date, deficit, funds).
 */
class FinanceRecordService
{
    public const INCOME_SLOTS = BulletinContentService::INCOME_FIELDS;

    public const EXPENSE_SLOTS = BulletinContentService::EXPENSE_FIELDS;

    /** Figures quoted in the bulletin footnote; not per-item lines. */
    public const FIGURES = [
        'ytd_total_income', 'ytd_total_expense', 'ytd_net_income', 'accumulated_deficit',
        'fund_building_income', 'fund_building_expense', 'fund_building_balance',
        'fund_seminary_expense', 'fund_seminary_balance', 'fund_mission_balance',
    ];

    /**
     * @return array{exists: bool, income: array, expense: array, figures: array<string, ?float>}
     *         income/expense: one entry per slot, [{note, amount}]
     */
    public function load(int $year, int $month): array
    {
        $record = FinanceInfo::where('group_id', BulletinContentService::financeGroupId($year, $month))->first();
        $data = $record ? $record->toArray() : [];

        return [
            'exists' => $record !== null,
            'income' => self::slots(self::INCOME_SLOTS, $data),
            'expense' => self::slots(self::EXPENSE_SLOTS, $data),
            'figures' => self::figures($data),
        ];
    }

    /**
     * Writes the record, creating it when the month has none. Fields of the record that the
     * page does not know (such as weekly_offering_note) stay as they are.
     *
     * @param array<int, array{note?: ?string, amount?: mixed}> $income one entry per slot
     * @param array<int, array{note?: ?string, amount?: mixed}> $expense
     * @param array<string, mixed> $figures
     */
    public function save(int $year, int $month, array $income, array $expense, array $figures): void
    {
        [$set, $unset] = self::document($income, $expense, $figures);
        $groupId = BulletinContentService::financeGroupId($year, $month);

        $update = ['$set' => $set + ['group_id' => $groupId]];
        if ($unset) {
            $update['$unset'] = array_fill_keys($unset, '');
        }
        FinanceInfo::raw(fn ($collection) => $collection->updateOne(['group_id' => $groupId], $update, ['upsert' => true]));
    }

    // ------------------------------------------------------------------ pure helpers

    /**
     * Page slots from a record or an Excel result.
     *
     * @param string[] $fields slot names
     * @param array<string, mixed> $data record fields
     * @return array<int, array{note: string, amount: ?float}>
     */
    public static function slots(array $fields, array $data): array
    {
        return array_map(fn (string $field) => [
            'note' => trim((string) ($data[$field . '_note'] ?? '')),
            'amount' => FinanceExcelParser::number($data[$field] ?? null),
        ], $fields);
    }

    /** @return array<string, ?float> */
    public static function figures(array $data): array
    {
        $out = [];
        foreach (self::FIGURES as $name) {
            $out[$name] = FinanceExcelParser::number($data[$name] ?? null);
        }

        return $out;
    }

    /**
     * Excel items into the fixed slots.
     *
     * @param array<int, array{label: string, amount: ?float}> $items
     * @return array{0: array<int, array{note: string, amount: ?float}>, 1: int} the slots and how many
     *         items did not fit
     */
    public static function fillSlots(array $items, int $slotCount): array
    {
        $slots = array_fill(0, $slotCount, ['note' => '', 'amount' => null]);
        foreach (array_slice($items, 0, $slotCount) as $i => $item) {
            $slots[$i] = ['note' => $item['label'], 'amount' => $item['amount']];
        }

        return [$slots, max(0, count($items) - $slotCount)];
    }

    /**
     * The document fields to write and the figures to remove (a blank figure means "no value",
     * and the bulletin then leaves that line to be filled by hand).
     *
     * @return array{0: array<string, mixed>, 1: string[]}
     */
    public static function document(array $income, array $expense, array $figures): array
    {
        $set = [];
        $unset = [];
        $sums = ['income' => 0.0, 'expense' => 0.0];

        foreach ([['income', self::INCOME_SLOTS, $income], ['expense', self::EXPENSE_SLOTS, $expense]] as [$kind, $fields, $entries]) {
            foreach ($fields as $i => $field) {
                $amount = FinanceExcelParser::number($entries[$i]['amount'] ?? null) ?? 0.0;
                $set[$field] = $amount;
                $set[$field . '_note'] = trim((string) ($entries[$i]['note'] ?? '')) ?: self::placeholder($field);
                $sums[$kind] += $amount;
            }
        }

        $set['total_income'] = round($sums['income'], 4);
        $set['total_expense'] = round($sums['expense'], 4);
        $set['net_income'] = round($sums['income'] - $sums['expense'], 4);

        foreach (self::FIGURES as $name) {
            $value = FinanceExcelParser::number($figures[$name] ?? null);
            if ($value === null) {
                $unset[] = $name;
            } else {
                $set[$name] = $value;
            }
        }

        return [$set, $unset];
    }

    /** The desktop program names the empty "other" slots like this; keep that so both agree. */
    private static function placeholder(string $field): string
    {
        return match (true) {
            $field === 'income_offering_others' => '其它进项1',
            $field === 'income_offering_others2' => '其它进项2',
            (bool) preg_match('/^expense_other_cost_(\d+)$/', $field, $m) => '其它费用' . $m[1],
            default => '',
        };
    }
}
