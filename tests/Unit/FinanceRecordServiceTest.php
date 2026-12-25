<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Soranoiseki\BookGroup\Services\FinanceRecordService as S;

class FinanceRecordServiceTest extends TestCase
{
    public function test_slot_counts_match_the_record(): void
    {
        $this->assertCount(7, S::INCOME_SLOTS);
        $this->assertCount(17, S::EXPENSE_SLOTS);
        $this->assertCount(10, S::FIGURES);
    }

    public function test_excel_items_fill_the_slots_and_report_what_did_not_fit(): void
    {
        $items = [];
        for ($i = 1; $i <= 9; $i++) {
            $items[] = ['label' => "项目{$i}", 'amount' => (float) $i];
        }

        [$slots, $left] = S::fillSlots($items, 7);

        $this->assertCount(7, $slots);
        $this->assertSame(2, $left);
        $this->assertSame(['note' => '项目7', 'amount' => 7.0], $slots[6]);

        [$slots, $left] = S::fillSlots([['label' => '甲', 'amount' => 1.5]], 3);
        $this->assertSame([['note' => '甲', 'amount' => 1.5], ['note' => '', 'amount' => null], ['note' => '', 'amount' => null]], $slots);
        $this->assertSame(0, $left);
    }

    public function test_document_has_totals_and_drops_blank_figures(): void
    {
        $income = array_fill(0, 7, ['note' => '', 'amount' => null]);
        $income[0] = ['note' => ' 主日奉献 ', 'amount' => '1000.50'];
        $income[1] = ['note' => '汇款', 'amount' => 200];
        $expense = array_fill(0, 17, ['note' => '', 'amount' => null]);
        $expense[0] = ['note' => '牧师', 'amount' => 3000];

        [$set, $unset] = S::document($income, $expense, ['ytd_total_income' => '5000', 'accumulated_deficit' => '', 'fund_mission_balance' => 12.5]);

        $this->assertSame(1000.5, $set['income_offering_onside']);
        $this->assertSame('主日奉献', $set['income_offering_onside_note']);
        $this->assertSame(0.0, $set['income_offering_kiel']);          // an empty slot is stored as 0
        $this->assertSame(1200.5, $set['total_income']);
        $this->assertSame(3000.0, $set['total_expense']);
        $this->assertSame(-1799.5, $set['net_income']);
        $this->assertSame(5000.0, $set['ytd_total_income']);
        $this->assertSame(12.5, $set['fund_mission_balance']);
        $this->assertArrayNotHasKey('accumulated_deficit', $set);
        $this->assertContains('accumulated_deficit', $unset);          // blank: removed from the record
        $this->assertContains('fund_building_income', $unset);         // not given: removed too
        $this->assertNotContains('ytd_total_income', $unset);
        $this->assertCount(7 * 2 + 17 * 2 + 3 + 2, $set);              // slots + notes + totals + 2 figures
    }

    public function test_slots_read_amounts_and_notes_from_a_record(): void
    {
        $slots = S::slots(['income_offering_onside', 'income_offering_online'], [
            'income_offering_onside' => 1657.03, 'income_offering_onside_note' => '主日回应奉献',
            'income_offering_online' => '0', 'income_offering_online_note' => '',
        ]);

        $this->assertSame([['note' => '主日回应奉献', 'amount' => 1657.03], ['note' => '', 'amount' => 0.0]], $slots);
    }
}
