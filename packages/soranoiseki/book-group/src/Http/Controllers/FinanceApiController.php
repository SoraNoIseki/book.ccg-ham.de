<?php

namespace Soranoiseki\BookGroup\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Soranoiseki\BookGroup\Http\Requests\SaveFinanceRequest;
use Soranoiseki\BookGroup\Services\FinanceExcelParser;
use Soranoiseki\BookGroup\Services\FinanceRecordService;
use Soranoiseki\Core\Controllers\Controller;
use Soranoiseki\Core\Traits\ApiResponser;

class FinanceApiController extends Controller
{
    use ApiResponser;

    public function __construct(
        protected FinanceRecordService $records,
        protected FinanceExcelParser $parser,
    ) {
    }

    /**
     * GET /api/finance?year=YYYY&month=M
     *
     * The record of the month the report covers (default: last month).
     */
    public function show(Request $request)
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
        ]);
        $default = Carbon::now()->subMonthNoOverflow();
        $year = (int) ($data['year'] ?? $default->year);
        $month = (int) ($data['month'] ?? $default->month);

        return $this->respondSuccess(['year' => $year, 'month' => $month] + $this->records->load($year, $month));
    }

    /**
     * POST /api/finance/parse (multipart, field "file")
     *
     * Reads the treasurer's Excel sheet and returns what it holds in the shape of the page.
     * Nothing is saved; the page shows it for checking first.
     */
    public function parse(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
        ], [], ['file' => 'Excel 文件']);

        try {
            $parsed = $this->parser->parseFile($request->file('file')->getRealPath());
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'message' => '无法读取这个 Excel 文件，请确认它是财务月报表（.xlsx）。'], 422);
        }

        [$income, $incomeLeft] = FinanceRecordService::fillSlots($parsed['income'], count(FinanceRecordService::INCOME_SLOTS));
        [$expense, $expenseLeft] = FinanceRecordService::fillSlots($parsed['expense'], count(FinanceRecordService::EXPENSE_SLOTS));

        $warnings = [];
        if ($incomeLeft > 0) {
            $warnings[] = "进项有 {$incomeLeft} 项放不下（最多 " . count(FinanceRecordService::INCOME_SLOTS) . ' 项），没有载入，请合并后再填。';
        }
        if ($expenseLeft > 0) {
            $warnings[] = "支出有 {$expenseLeft} 项放不下（最多 " . count(FinanceRecordService::EXPENSE_SLOTS) . ' 项），没有载入，请合并后再填。';
        }
        $missing = array_diff(FinanceRecordService::FIGURES, array_keys($parsed['figures']));
        if ($missing) {
            $warnings[] = '表格里没有找到 ' . count($missing) . ' 个年度累计、基金或赤字数字，请核对（月报中对应位置会显示“???”）。';
        }
        if (!$parsed['income'] && !$parsed['expense']) {
            $warnings[] = '没有读到任何进项或支出，请确认选的是正确的财务月报表。';
        }

        return $this->respondSuccess([
            'income' => $income,
            'expense' => $expense,
            'figures' => array_merge(array_fill_keys(FinanceRecordService::FIGURES, null), $parsed['figures']),
            'warnings' => $warnings,
        ]);
    }

    /**
     * PUT /api/finance
     */
    public function save(SaveFinanceRequest $request)
    {
        $data = $request->validated();
        $this->records->save((int) $data['year'], (int) $data['month'], $data['income'], $data['expense'], $data['figures']);

        return $this->respondSuccess(['message' => '已保存。']);
    }
}
