<?php

namespace Soranoiseki\BookGroup\Services;

use Soranoiseki\BookGroup\Models\Finance\FinanceInfo;
use Soranoiseki\BookGroup\Models\TaskPlan\{
    AfterLunchInfo,
    BabyInfo,
    BeforeLunchInfo,
    CleanupAfterInfo,
    CleanupRestroomInfo,
    CleanupInfo,
    CookInfo,
    HosterInfo,
    InstrumentOperatorInfo,
    KidInfo,
    MainActionerInfo,
    PianoInfo,
    PptInfo,
    PreacherInfo,
    ReceptionInfo,
    SongLeaderInfo,
    TeenageInfo,
    TopicInfo,
};

/**
 * Builds the three database driven blocks of the bulletin content file that
 * bulletin_worker.py reads: <MonthlyServiceTable>, <PreachTable> and <FinanceTable>.
 *
 * The text formats are the ones the desktop app (py_scheduler, db_opts_bulletin.py)
 * writes, because the worker parses exactly that. The builders are pure functions of
 * plain arrays so they can be tested without a database; only the fetch* methods
 * touch MongoDB.
 */
class BulletinContentService
{
    /** The service rows of the table, in the order of the printed bulletin: [model, row title]. */
    public const SERVICE_ROLES = [
        [HosterInfo::class, '司会'],
        [PianoInfo::class, '司琴'],
        [SongLeaderInfo::class, '领唱小组'],
        [MainActionerInfo::class, '主领执事'],
        [TeenageInfo::class, '少年主日学'],
        [KidInfo::class, '少儿主日学'],
        [BabyInfo::class, '幼儿主日学'],
        [PptInfo::class, 'PPT制作检查播放'],
        [InstrumentOperatorInfo::class, '音响'],
        [ReceptionInfo::class, '接待会后收拾'],
        [BeforeLunchInfo::class, '餐前准备'],
        [CookInfo::class, '主厨'],
        [AfterLunchInfo::class, '准备收拾分餐'],
        [CleanupInfo::class, '管堂组（主日前）'],
        [CleanupAfterInfo::class, '管堂组（主日后）'],
        [CleanupRestroomInfo::class, '管堂组（卫生间）'],
    ];

    /** Per-item finance fields in print order; every field has a "<field>_note" label. */
    public const INCOME_FIELDS = [
        'income_offering_onside', 'income_offering_online', 'income_offering_lubeck',
        'income_offering_kiel', 'income_offering_korea', 'income_offering_others',
        'income_offering_others2',
    ];

    public const EXPENSE_FIELDS = [
        'expense_pastor_wu', 'expense_pastor_guan', 'expense_pastor_chuandao',
        'expense_kiel', 'expense_lubeck', 'expense_nebenkosten', 'expense_software_subscribe',
        'expense_other_cost_1', 'expense_other_cost_2', 'expense_other_cost_3',
        'expense_other_cost_4', 'expense_other_cost_5', 'expense_other_cost_6',
        'expense_other_cost_7', 'expense_other_cost_8', 'expense_other_cost_9',
        'expense_other_cost_10',
    ];

    private const WEEK_FIELDS = ['1st_week', '2nd_week', '3rd_week', '4th_week', '5th_week'];

    // ---------------------------------------------------------------- database access

    /** "2026_12" - the key of the monthly task plans (year and month without a leading zero). */
    public static function taskGroupId(int $year, int $month): string
    {
        return $year . '_' . $month;
    }

    /** "2026_11月" - the key of a finance record. */
    public static function financeGroupId(int $year, int $month): string
    {
        return $year . '_' . $month . '月';
    }

    /**
     * The five weekly values of one task plan collection.
     *
     * @param class-string $model
     * @return string[] five entries, '' where the month has no record or no value
     */
    public function fetchWeeks(string $model, string $groupId): array
    {
        $record = $model::where('group_id', $groupId)->first();
        $weeks = [];
        foreach (self::WEEK_FIELDS as $field) {
            $weeks[] = $record ? trim((string) ($record->getAttribute($field) ?? '')) : '';
        }

        return $weeks;
    }

    /** The finance record of one month as an array, or null when there is none. */
    public function fetchFinance(string $groupId): ?array
    {
        $record = FinanceInfo::where('group_id', $groupId)->first();

        return $record ? $record->toArray() : null;
    }

    // ---------------------------------------------------------------------- the blocks

    /** Content of <MonthlyServiceTable> for the given (target) month. */
    public function serviceTable(int $year, int $month): string
    {
        $groupId = self::taskGroupId($year, $month);
        $rows = [];
        foreach (self::SERVICE_ROLES as [$model, $title]) {
            $rows[$title] = $this->fetchWeeks($model, $groupId);
        }

        return self::buildServiceTable($year, $month, $rows);
    }

    /** Content of <PreachTable> for the given (target) month. */
    public function preachTable(int $year, int $month): string
    {
        $groupId = self::taskGroupId($year, $month);

        return self::buildPreachTable(
            $year,
            $month,
            $this->fetchWeeks(TopicInfo::class, $groupId),
            $this->fetchWeeks(PreacherInfo::class, $groupId),
        );
    }

    /** Content of <FinanceTable> for the month the report covers (the month before the bulletin). */
    public function financeTable(int $year, int $month): string
    {
        $record = $this->fetchFinance(self::financeGroupId($year, $month));

        return self::buildFinanceTable($year, $month, $record ?? []);
    }

    // ------------------------------------------------------------------ pure builders

    /** The Sundays of a month as day numbers; a month has four or five of them. */
    public static function sundays(int $year, int $month): array
    {
        $days = [];
        $count = cal_days_in_month(CAL_GREGORIAN, $month, $year);
        for ($day = 1; $day <= $count; $day++) {
            if ((int) date('w', mktime(0, 0, 0, $month, $day, $year)) === 0) {
                $days[] = $day;
            }
        }

        return $days;
    }

    /** "12月6日,12月13日,..." */
    public static function dateHeader(int $year, int $month): array
    {
        return array_map(fn (int $day) => "{$month}月{$day}日", self::sundays($year, $month));
    }

    /**
     * @param array<string, string[]> $rows row title => five weekly values
     */
    public static function buildServiceTable(int $year, int $month, array $rows): string
    {
        $count = count(self::sundays($year, $month));
        $lines = [implode(',', array_merge(['日期'], self::dateHeader($year, $month)))];
        foreach ($rows as $title => $weeks) {
            // Only the Sundays that exist: a fifth value of a four-Sunday month would
            // make the row wider than the header.
            $lines[] = implode(',', array_merge([$title], array_slice($weeks, 0, $count)));
        }

        return implode("\n", $lines);
    }

    /**
     * Four lines: dates, topics, preachers, scripture. The topic field stores
     * "topic+scripture", which is split into the two lines.
     */
    public static function buildPreachTable(int $year, int $month, array $topicWeeks, array $preacherWeeks): string
    {
        $count = count(self::sundays($year, $month));
        $topics = [];
        $chapters = [];
        foreach (array_slice($topicWeeks, 0, $count) as $entry) {
            $parts = explode('+', $entry);
            $topics[] = trim($parts[0]);
            $chapters[] = trim($parts[1] ?? '');
        }

        return implode("\n", [
            implode(',', self::dateHeader($year, $month)),
            implode(',', $topics),
            implode(',', array_slice($preacherWeeks, 0, $count)),
            implode(',', $chapters),
        ]);
    }

    /**
     * Amount as the bulletin prints it: "1,234.56 €" (comma for thousands, point for decimals).
     */
    public static function formatMoney(float $value): string
    {
        return ($value < 0 ? '-' : '') . number_format(abs($value), 2, '.', ',') . ' €';
    }

    /**
     * @param array $record the finance document ([] when the month has none)
     */
    public static function buildFinanceTable(int $year, int $month, array $record): string
    {
        $number = function (string $field) use ($record): ?float {
            $value = $record[$field] ?? null;

            return is_numeric($value) ? (float) $value : null;
        };

        $items = function (array $fields, string $sign) use ($record, $number): array {
            $rows = [];
            foreach ($fields as $field) {
                $value = $number($field);
                if ($value === null || $value == 0.0) {
                    continue;
                }
                $note = trim((string) ($record[$field . '_note'] ?? ''));
                $rows[] = ($note === '' ? $field : $note) . '&' . $sign . self::formatMoney(abs($value));
            }

            return $rows;
        };

        $net = $number('net_income') ?? 0.0;
        $summary = implode('&', [
            "{$year}年{$month}月份",
            '+' . self::formatMoney(abs($number('total_income') ?? 0.0)),
            '-' . self::formatMoney(abs($number('total_expense') ?? 0.0)),
            ($net > 0 ? '+' : '') . self::formatMoney($net),
        ]);

        $lines = array_merge(
            $items(self::INCOME_FIELDS, '+'),
            $items(self::EXPENSE_FIELDS, '-'),
            [$summary],
            self::buildFootnoteRows($year, $month, $number),
        );

        return implode("\n", $lines);
    }

    /**
     * The '@'-tagged tail: year-to-date row plus the fund and deficit figures. A row whose
     * figures are not all present is dropped; the worker then prints '???' for it.
     *
     * @param callable(string): ?float $number
     */
    private static function buildFootnoteRows(int $year, int $month, callable $number): array
    {
        $tagged = [
            ['summary_ytd', ["{$year}年度（1-{$month}月)"], [['ytd_total_income', 'plus'], ['ytd_total_expense', 'minus'], ['ytd_net_income', 'auto']]],
            ['deficit', [], [['accumulated_deficit', 'abs']]],
            ['fund_building', [], [['fund_building_income', 'abs'], ['fund_building_expense', 'abs'], ['fund_building_balance', 'abs']]],
            ['fund_seminary', [], [['fund_seminary_expense', 'abs'], ['fund_seminary_balance', 'abs']]],
            ['fund_mission', [], [['fund_mission_balance', 'abs']]],
        ];

        $rows = [];
        foreach ($tagged as [$tag, $prefix, $fields]) {
            $values = [];
            foreach ($fields as [$field, $mode]) {
                $value = $number($field);
                if ($value === null) {
                    continue 2;
                }
                $values[] = match ($mode) {
                    'plus' => '+' . self::formatMoney(abs($value)),
                    'minus' => '-' . self::formatMoney(abs($value)),
                    'abs' => self::formatMoney(abs($value)),
                    default => ($value > 0 ? '+' : '') . self::formatMoney($value),
                };
            }
            $rows[] = implode('&', array_merge(['@' . $tag], $prefix, $values));
        }

        return $rows;
    }
}
