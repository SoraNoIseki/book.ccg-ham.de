<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Soranoiseki\BookGroup\Models\Bulletin\BulletinInfo;
use Soranoiseki\BookGroup\Models\Bulletin\YearScripture;
use Soranoiseki\BookGroup\Services\BulletinRecordService as S;

class BulletinRecordServiceTest extends TestCase
{
    public function test_group_ids_match_the_desktop_app(): void
    {
        // month records: year and month without a leading zero; the year record: the year alone
        $this->assertSame('2026_10', S::groupId(BulletinInfo::class, 2026, 10));
        $this->assertSame('2026_8', S::groupId(BulletinInfo::class, 2026, 8));
        $this->assertSame('2026', S::groupId(YearScripture::class, 2026, 8));
    }

    public function test_every_page_field_maps_to_a_collection_field(): void
    {
        $this->assertCount(10, S::FIELDS);
        foreach (S::FIELDS as $name => [$model, $field]) {
            $this->assertTrue(class_exists($model), $name);
            $this->assertNotSame('', $field, $name);
        }
        $this->assertSame(array_keys(S::FIELDS), S::fieldNames());
    }
}
