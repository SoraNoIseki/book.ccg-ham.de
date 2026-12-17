<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Soranoiseki\BookGroup\Services\BulletinContentService as S;

class BulletinContentServiceTest extends TestCase
{
    public function test_sundays_of_a_month(): void
    {
        $this->assertSame([6, 13, 20, 27], S::sundays(2026, 12));
        $this->assertSame([1, 8, 15, 22, 29], S::sundays(2026, 11));
        $this->assertSame(['12月6日', '12月13日', '12月20日', '12月27日'], S::dateHeader(2026, 12));
    }

    public function test_service_table_has_one_cell_per_sunday(): void
    {
        $text = S::buildServiceTable(2026, 12, [
            '司会' => ['甲', '乙', '丙', '丁', ''],
            '司琴' => ['', '', '', '', ''],
            '领唱小组' => ['A+B', 'C+D', '', '', ''],
        ]);

        $this->assertSame(implode("\n", [
            '日期,12月6日,12月13日,12月20日,12月27日',
            '司会,甲,乙,丙,丁',
            '司琴,,,,',
            '领唱小组,A+B,C+D,,',
        ]), $text);
    }

    public function test_preach_table_splits_topic_and_scripture(): void
    {
        $text = S::buildPreachTable(
            2026,
            12,
            ['善仆与恶仆+ 路19:11-28', '只有主题', '', '主题+经文'],
            ['甲', '乙', '丙', '丁'],
        );

        $this->assertSame(implode("\n", [
            '12月6日,12月13日,12月20日,12月27日',
            '善仆与恶仆,只有主题,,主题',
            '甲,乙,丙,丁',
            '路19:11-28,,,经文',
        ]), $text);
    }

    public function test_format_money(): void
    {
        $this->assertSame('1,612.88 €', S::formatMoney(1612.88));
        $this->assertSame('-1,571.10 €', S::formatMoney(-1571.1));
        $this->assertSame('0.00 €', S::formatMoney(0));
    }

    public function test_finance_table_skips_zero_items_and_marks_footnotes(): void
    {
        $record = [
            'income_offering_onside' => '1000', 'income_offering_onside_note' => '主日敬拜奉献',
            'income_offering_online' => '0', 'income_offering_online_note' => '转账',
            'expense_pastor_wu' => 3000, 'expense_pastor_wu_note' => '',
            'total_income' => '1000', 'total_expense' => '3000', 'net_income' => '-2000',
            'ytd_total_income' => '5000', 'ytd_total_expense' => '9000', 'ytd_net_income' => '-4000',
            'accumulated_deficit' => '-4000',
            // no fund_* figures: those footnote rows have to be dropped
        ];

        $lines = explode("\n", S::buildFinanceTable(2026, 11, $record));

        $this->assertSame([
            '主日敬拜奉献&+1,000.00 €',
            'expense_pastor_wu&-3,000.00 €',
            '2026年11月份&+1,000.00 €&-3,000.00 €&-2,000.00 €',
            '@summary_ytd&2026年度（1-11月)&+5,000.00 €&-9,000.00 €&-4,000.00 €',
            '@deficit&4,000.00 €',
        ], $lines);
    }

    public function test_finance_table_without_record_still_has_a_summary_row(): void
    {
        $this->assertSame(
            '2026年11月份&+0.00 €&-0.00 €&0.00 €',
            S::buildFinanceTable(2026, 11, [])
        );
    }
}
