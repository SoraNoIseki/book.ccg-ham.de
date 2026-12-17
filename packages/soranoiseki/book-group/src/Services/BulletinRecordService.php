<?php

namespace Soranoiseki\BookGroup\Services;

use Soranoiseki\BookGroup\Models\Bulletin\AttendenceInfoBibleStudy;
use Soranoiseki\BookGroup\Models\Bulletin\AttendenceInfoSunday;
use Soranoiseki\BookGroup\Models\Bulletin\BulletinInfo;
use Soranoiseki\BookGroup\Models\Bulletin\YearScripture;

/**
 * Reads and writes the hand-filled part of a bulletin in the "ccg-bulletin" database,
 * the same records the desktop app (py_scheduler) keeps:
 *
 *   bulletin_info                month_scripture, reports, pray_items   key "<year>_<month>"
 *   attendence_info_sunday       date, attendence, offerings            key "<year>_<month>"
 *   attendence_info_bible_study  date, attendence_onsite, attendence_online
 *   year_scripture               scripture                              key "<year>"
 *
 * The page works with flat field names; FIELDS maps each of them to its collection and
 * field. Fields the page does not know are never touched on save.
 */
class BulletinRecordService
{
    /** page field => [model, field in the collection] */
    public const FIELDS = [
        'year_scripture' => [YearScripture::class, 'scripture'],
        'month_scripture' => [BulletinInfo::class, 'month_scripture'],
        'reports' => [BulletinInfo::class, 'reports'],
        'pray_items' => [BulletinInfo::class, 'pray_items'],
        'sunday_date' => [AttendenceInfoSunday::class, 'date'],
        'sunday_attendence' => [AttendenceInfoSunday::class, 'attendence'],
        'sunday_offerings' => [AttendenceInfoSunday::class, 'offerings'],
        'bible_date' => [AttendenceInfoBibleStudy::class, 'date'],
        'bible_onsite' => [AttendenceInfoBibleStudy::class, 'attendence_onsite'],
        'bible_online' => [AttendenceInfoBibleStudy::class, 'attendence_online'],
    ];

    /** "2026_10" for a month record, "2026" for the year record. */
    public static function groupId(string $model, int $year, int $month): string
    {
        return $model === YearScripture::class ? (string) $year : $year . '_' . $month;
    }

    /** @return string[] the page fields */
    public static function fieldNames(): array
    {
        return array_keys(self::FIELDS);
    }

    /**
     * @return array{exists: bool, content: array<string, string>} `exists` is true when the
     *         month has a bulletin_info record; every field is a string ('' when unset)
     */
    public function load(int $year, int $month): array
    {
        $records = [];
        $content = [];
        foreach (self::FIELDS as $name => [$model, $field]) {
            $records[$model] ??= $model::where('group_id', self::groupId($model, $year, $month))->first();
            $value = $records[$model]?->getAttribute($field);
            $content[$name] = is_string($value) ? $value : '';
        }

        return [
            'exists' => $records[BulletinInfo::class] !== null,
            'content' => $content,
        ];
    }

    /**
     * Writes the given page fields, creating the records that do not exist yet.
     * Fields that are not in $content stay as they are.
     *
     * @param array<string, string|null> $content
     */
    public function save(int $year, int $month, array $content): void
    {
        $perModel = [];
        foreach (self::FIELDS as $name => [$model, $field]) {
            if (array_key_exists($name, $content)) {
                $perModel[$model][$field] = (string) ($content[$name] ?? '');
            }
        }

        foreach ($perModel as $model => $values) {
            $model::updateOrCreate(['group_id' => self::groupId($model, $year, $month)], $values);
        }
    }
}
