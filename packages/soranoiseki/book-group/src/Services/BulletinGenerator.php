<?php

namespace Soranoiseki\BookGroup\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Makes the bulletin .docx: collects the eight content blocks, writes the content file
 * that bulletin_worker.py reads and runs the script.
 *
 * `$year`/`$month` are the month the bulletin is made in; the bulletin is titled with the
 * following month (service and preach tables of that month, finance of the month before).
 */
class BulletinGenerator
{
    /** Block order of the content file, as the desktop app writes it. */
    public const BLOCKS = [
        'YearScripture', 'MonthlyScripture', 'MonthlyServiceTable', 'Report',
        'Pray', 'LastMonthRecord', 'FinanceTable', 'PreachTable',
    ];

    /** Blocks whose content is a list of paragraphs: empty lines would become empty items. */
    private const PARAGRAPH_BLOCKS = ['YearScripture', 'MonthlyScripture', 'Report', 'Pray'];

    public function __construct(protected BulletinContentService $content)
    {
    }

    /**
     * Content file text from the blocks (block name => text).
     *
     * @param array<string, string> $blocks
     */
    public static function contentFile(array $blocks): string
    {
        $out = '';
        foreach (self::BLOCKS as $name) {
            $text = str_replace(["\r\n", "\r"], "\n", (string) ($blocks[$name] ?? ''));
            $lines = explode("\n", $text);
            if (in_array($name, self::PARAGRAPH_BLOCKS, true)) {
                $lines = array_values(array_filter($lines, fn (string $line) => trim($line) !== ''));
            }
            $out .= "<{$name}>\n" . implode("\n", $lines) . "\n</{$name}>\n";
        }

        return $out;
    }

    /**
     * The blocks of a bulletin: hand-filled fields (page field names, see BulletinRecordService)
     * plus the tables read from the databases.
     *
     * @param array<string, string> $content
     * @return array<string, string>
     */
    public function blocks(int $year, int $month, array $content): array
    {
        $first = Carbon::create($year, $month, 1);
        $next = $first->copy()->addMonthNoOverflow();
        $previous = $first->copy()->subMonthNoOverflow();
        $get = fn (string $field) => (string) ($content[$field] ?? '');

        return [
            'YearScripture' => $get('year_scripture'),
            'MonthlyScripture' => $get('month_scripture'),
            'MonthlyServiceTable' => $this->content->serviceTable($next->year, $next->month),
            'Report' => $get('reports'),
            'Pray' => $get('pray_items'),
            'LastMonthRecord' => implode("\n", array_map(
                $get,
                ['sunday_date', 'sunday_attendence', 'sunday_offerings', 'bible_date', 'bible_onsite', 'bible_online'],
            )),
            'FinanceTable' => $this->content->financeTable($previous->year, $previous->month),
            'PreachTable' => $this->content->preachTable($next->year, $next->month),
        ];
    }

    /** Folder of the content file and the .docx (shared with the PPT content). */
    public function folder(): string
    {
        $folder = storage_path('pyworship/content');
        File::ensureDirectoryExists($folder);

        return $folder;
    }

    /**
     * Writes the content file, runs bulletin_worker.py and returns the path of the .docx.
     *
     * @param array<string, string> $content hand-filled fields
     * @throws ProcessFailedException when the script fails
     */
    public function generate(int $year, int $month, array $content): string
    {
        $folder = $this->folder();
        $contentFile = "{$folder}/bulletin_{$year}-{$month}.txt";
        $docx = "{$folder}/bulletin_{$year}-{$month}.docx";

        File::put($contentFile, self::contentFile($this->blocks($year, $month, $content)));

        $process = new Process([
            env('PYTHON_PATH', '/usr/bin/python3'),
            storage_path('pyworship/pygod/apps/bulletin_worker/scripts/bulletin_worker.py'),
            (string) $year,
            (string) $month,
            $contentFile,
            '--out', $docx,
        ]);
        $process->setTimeout(180);
        $process->mustRun();

        return $docx;
    }
}
