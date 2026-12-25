<?php

namespace Soranoiseki\BookGroup\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Soranoiseki\Core\Controllers\Controller;
use Soranoiseki\Core\Traits\ApiResponser;
use Soranoiseki\BookGroup\Http\Requests\GenerateBulletinRequest;
use Soranoiseki\BookGroup\Http\Requests\SaveBulletinRequest;
use Soranoiseki\BookGroup\Services\BulletinGenerator;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Soranoiseki\BookGroup\Services\BulletinContentService;
use Soranoiseki\BookGroup\Services\BulletinRecordService;

class BulletinApiController extends Controller
{
    use ApiResponser;

    public function __construct(
        protected BulletinContentService $content,
        protected BulletinRecordService $records,
        protected BulletinGenerator $generator,
    ) {
    }

    /**
     * GET /api/bulletin?year=YYYY&month=M
     *
     * The hand-filled content of the bulletin month (default: the current month).
     */
    public function show(Request $request)
    {
        [$year, $month] = $this->month($request);

        return $this->respondSuccess(['year' => $year, 'month' => $month] + $this->records->load($year, $month));
    }

    /**
     * PUT /api/bulletin
     */
    public function save(SaveBulletinRequest $request)
    {
        $data = $request->validated();
        $this->records->save((int) $data['year'], (int) $data['month'], $data['content']);

        return $this->respondSuccess(['message' => '已保存。']);
    }

    /**
     * POST /api/bulletin/generate
     *
     * Saves the hand-filled content and returns the bulletin as a .docx download.
     */
    public function generate(GenerateBulletinRequest $request)
    {
        $data = $request->validated();
        $year = (int) $data['year'];
        $month = (int) $data['month'];

        $this->records->save($year, $month, $data['content']);

        try {
            $docx = $this->generator->generate($year, $month, $data['content']);
        } catch (ProcessFailedException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }

        return response()->download($docx, "bulletin-{$year}-{$month}.docx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }

    /**
     * GET /api/bulletin/auto?year=YYYY&month=M
     *
     * The three blocks of a bulletin that come from the database, in the text format
     * bulletin_worker.py reads. `year`/`month` name the bulletin month (default: the
     * current month): the service and preach tables are those of the NEXT month, the
     * finance table is the report of the PREVIOUS month - as in the desktop app.
     */
    public function auto(Request $request)
    {
        [$year, $month] = $this->month($request);

        $first = Carbon::create($year, $month, 1);
        $next = $first->copy()->addMonthNoOverflow();
        $previous = $first->copy()->subMonthNoOverflow();

        return $this->respondSuccess([
            'year' => $year,
            'month' => $month,
            'keys' => [
                'service' => BulletinContentService::taskGroupId($next->year, $next->month),
                'finance' => BulletinContentService::financeGroupId($previous->year, $previous->month),
            ],
            'service_table' => $this->content->serviceTable($next->year, $next->month),
            'preach_table' => $this->content->preachTable($next->year, $next->month),
            'finance_table' => $this->content->financeTable($previous->year, $previous->month),
        ]);
    }

    /** @return array{0: int, 1: int} year and month of the request, defaulting to the current month */
    private function month(Request $request): array
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
        ]);

        $now = Carbon::now();

        return [(int) ($data['year'] ?? $now->year), (int) ($data['month'] ?? $now->month)];
    }
}
