<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Soranoiseki\BookGroup\Services\BulletinGenerator as G;

class BulletinGeneratorTest extends TestCase
{
    public function test_content_file_has_all_blocks_in_order(): void
    {
        $text = G::contentFile([
            'YearScripture' => "主题\n经文",
            'MonthlyScripture' => '金句',
            'MonthlyServiceTable' => "日期,12月6日\n司会,甲",
            'Report' => "a) 一\n\n  \nb) 二\n",
            'Pray' => '代祷',
            'LastMonthRecord' => "日　期,11月1日\n成人 / 少儿,1 / 2",
            'FinanceTable' => "进项&+1.00 €\n合计&+1.00 €&-0.00 €&+1.00 €",
            'PreachTable' => "12月6日\n题\n甲\n经文",
        ]);

        preg_match_all('/^<(\w+)>$/m', $text, $opened);
        $this->assertSame(G::BLOCKS, $opened[1]);
        preg_match_all('/^<\/(\w+)>$/m', $text, $closed);
        $this->assertSame(G::BLOCKS, $closed[1]);
    }

    public function test_paragraph_blocks_drop_empty_lines_but_tables_keep_theirs(): void
    {
        $text = G::contentFile([
            'Report' => "一\r\n\r\n二\r\n",
            'MonthlyServiceTable' => "日期,12月6日\n司会,",
        ]);

        $this->assertStringContainsString("<Report>\n一\n二\n</Report>", $text);
        $this->assertStringContainsString("<MonthlyServiceTable>\n日期,12月6日\n司会,\n</MonthlyServiceTable>", $text);
    }

    public function test_missing_blocks_are_written_empty(): void
    {
        $text = G::contentFile([]);

        $this->assertStringContainsString("<Pray>\n\n</Pray>", $text);
        $this->assertSame(count(G::BLOCKS), substr_count($text, "\n</"));
    }
}
