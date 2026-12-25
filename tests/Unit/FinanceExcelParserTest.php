<?php

namespace Tests\Unit;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;
use Soranoiseki\BookGroup\Services\FinanceExcelParser;

class FinanceExcelParserTest extends TestCase
{
    /** A sheet laid out the way the treasurer's monthly report is. */
    private function sheet(): Spreadsheet
    {
        $book = new Spreadsheet();
        $ws = $book->getActiveSheet();
        $ws->setCellValue('B1', '进项');
        // income: rows 2-4, then an empty row 5 and a header row 6
        $ws->setCellValue('B2', '主日敬拜奉献')->setCellValue('C2', 1657.03);
        $ws->setCellValue('B3', '汇款奉献')->setCellValue('C3', '=SUM(8000,12.65)');
        $ws->setCellValue('B4', '吕贝克查经班奉献')->setCellValue('C4', '400,00');
        $ws->setCellValue('B6', '支出');
        // expense: rows 7-8, amounts in column D
        $ws->setCellValue('B7', '奉献FMCD吴牧师德国宣教事工')->setCellValue('D7', 2500);
        $ws->setCellValue('B8', '2026年10月清洁费')->setCellValue('D8', 290.36);
        // below the items: year to date, funds, deficit
        $ws->setCellValue('A10', '2026年 (1-10月份)')->setCellValue('C10', 114523.17)->setCellValue('D10', 124929.92)->setCellValue('E10', -10406.75);
        $ws->setCellValue('A12', '堂址维护基金截至到10月31日总进为')->setCellValue('C12', 707812.28);
        $ws->setCellValue('A13', '总支为')->setCellValue('C13', 643577.94)->setCellValue('E13', 64234.34);
        $ws->setCellValue('A15', '神学教育基金')->setCellValue('C15', 0);
        $ws->setCellValue('A16', '支持 CCG Bremen 神学生支出')->setCellValue('C16', 400);
        $ws->setCellValue('A17', '结余为')->setCellValue('C17', 12257.17);
        $ws->setCellValue('A19', '教会宣教广传事工基金')->setCellValue('C19', 0);
        $ws->setCellValue('A20', '结余')->setCellValue('C20', 1278.32);
        $ws->setCellValue('A22', '2025年年结余')->setCellValue('C22', -11457.0);
        $ws->setCellValue('A23', '2026年结余')->setCellValue('C23', -21863.71);

        return $book;
    }

    public function test_items_and_figures_are_found_by_layout_and_label(): void
    {
        $result = (new FinanceExcelParser())->parseSheet($this->sheet()->getActiveSheet());

        $this->assertSame([
            ['label' => '主日敬拜奉献', 'amount' => 1657.03],
            ['label' => '汇款奉献', 'amount' => 8012.65],      // formula
            ['label' => '吕贝克查经班奉献', 'amount' => 400.0], // "400,00": comma as decimal point
        ], $result['income']);

        $this->assertSame([
            ['label' => '奉献FMCD吴牧师德国宣教事工', 'amount' => 2500.0],
            ['label' => '2026年10月清洁费', 'amount' => 290.36],
        ], $result['expense']);

        $this->assertEquals([
            'ytd_total_income' => 114523.17,
            'ytd_total_expense' => 124929.92,
            'ytd_net_income' => -10406.75,
            'fund_building_income' => 707812.28,
            'fund_building_expense' => 643577.94,
            'fund_building_balance' => 64234.34,
            'fund_seminary_expense' => 400.0,
            'fund_seminary_balance' => 12257.17,
            'fund_mission_balance' => 1278.32,
            'accumulated_deficit' => -21863.71,   // the last "<year>年结余" row, not the carried-over one
        ], $result['figures']);
    }

    public function test_reads_a_saved_xlsx_file(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'fin') . '.xlsx';
        (new Xlsx($this->sheet()))->save($path);

        try {
            $result = (new FinanceExcelParser())->parseFile($path);
        } finally {
            unlink($path);
        }

        $this->assertCount(3, $result['income']);
        $this->assertSame(8012.65, $result['income'][1]['amount']);
        $this->assertCount(2, $result['expense']);
        $this->assertCount(10, $result['figures']);
    }

    public function test_an_empty_sheet_gives_nothing(): void
    {
        $result = (new FinanceExcelParser())->parseSheet((new Spreadsheet())->getActiveSheet());

        $this->assertSame([], $result['income']);
        $this->assertSame([], $result['expense']);
        $this->assertSame([], $result['figures']);
    }

    public function test_number_conversion(): void
    {
        $this->assertSame(1234.56, FinanceExcelParser::number('1,234.56 €'));
        $this->assertSame(12.5, FinanceExcelParser::number('12,5'));
        $this->assertSame(3.0, FinanceExcelParser::number(3));
        $this->assertNull(FinanceExcelParser::number(''));
        $this->assertNull(FinanceExcelParser::number('abc'));
        $this->assertNull(FinanceExcelParser::number(null));
    }
}
