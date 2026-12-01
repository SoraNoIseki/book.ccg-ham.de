<?php

namespace Soranoiseki\BookGroup\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Soranoiseki\BookGroup\Imports\Calendar\ImportBibleTexts;
use Soranoiseki\BookGroup\Imports\Calendar\ImportEvents;
use Soranoiseki\BookGroup\Models\Calendar\Calendar;
use Soranoiseki\BookGroup\Models\Calendar\Detail;
use Soranoiseki\BookGroup\Models\Calendar\Design;
use Soranoiseki\BookGroup\Models\Calendar\Event;
use Soranoiseki\BookGroup\Models\Calendar\Holiday;
use Soranoiseki\BookGroup\Services\CalendarDataBuilder;
use Soranoiseki\BookGroup\Services\CalendarDesigns;
use Soranoiseki\BookGroup\Services\CalendarImageService;
use Soranoiseki\BookGroup\Services\CalendarSettings;
use Soranoiseki\BookGroup\Services\CalendarStyles;
use Soranoiseki\BookGroup\Services\CalendarThemes;
use Soranoiseki\Core\Controllers\Controller;
use Symfony\Component\Process\Process;

/**
 * JSON API for the calendar page (Vue). PHP only collects data; the PDF itself is
 * rendered by storage/scripts/calendar/calendar_pdf.py.
 */
class CalendarApiController extends Controller
{
    public function __construct(
        private CalendarImageService $images,
        private CalendarSettings $settings,
        private CalendarStyles $styles,
        private CalendarDesigns $designs,
        private CalendarThemes $themes,
    ) {
    }

    /**
     * Calendars of earlier years are history: they can be looked at (and previewed with any design),
     * but not changed. The current calendar and later ones can be edited.
     */
    private function isEditable(Calendar $calendar): bool
    {
        return (int) $calendar->year >= $this->defaultYear();
    }

    private function lockedResponse(Calendar $calendar): ?JsonResponse
    {
        return $this->isEditable($calendar) ? null : $this->fail('历史版本不能修改，也不能下载。', 403);
    }

    /** Calendars are usually prepared at the end of the year for the next year. */
    private function defaultYear(): int
    {
        return (int) date('Y') + 1;
    }

    /**
     * GET /api/calendar?year=YYYY
     */
    public function show(Request $request): JsonResponse
    {
        $year = (int) ($request->input('year') ?: $this->defaultYear());
        $calendar = Calendar::where('year', $year)->first();

        return response()->json($this->payload($year, $calendar));
    }

    /**
     * POST /api/calendar  { year }
     */
    public function create(Request $request): JsonResponse
    {
        $year = (int) ($request->input('year') ?: $this->defaultYear());

        if ($year < 2000 || $year > 2100) {
            return $this->fail('年份无效。', 422);
        }

        if ($year < $this->defaultYear()) {
            return $this->fail('不能创建历史年份的日历。', 403);
        }

        $calendar = Calendar::where('year', $year)->first();
        if ($calendar) {
            return $this->fail($year . ' 年的日历已经存在。', 409);
        }

        $calendar = new Calendar();
        $calendar->year = $year;
        // New calendars use the design of the closest earlier year (or the first design if there is none)
        $source = Calendar::where('year', '<', $year)->whereNotNull('design_id')->orderBy('year', 'desc')->first();
        $calendar->design_id = $source?->design_id ?? Design::orderBy('id')->value('id');
        $calendar->save();

        $message = '已创建 ' . $year . ' 年日历。';
        try {
            $this->fetchHolidays($year);
        } catch (\Throwable $e) {
            $message .= '但节假日获取失败，请稍后重试。';
        }

        return response()->json($this->payload($year, $calendar) + ['message' => $message]);
    }

    /**
     * POST /api/calendar/{calendar}/events  (multipart: file = CSV with columns date,event)
     */
    public function importEvents(Request $request, Calendar $calendar): JsonResponse
    {
        if ($locked = $this->lockedResponse($calendar)) {
            return $locked;
        }

        $request->validate(['file' => 'required|file|mimes:csv,txt']);

        try {
            Event::where('calendar_id', $calendar->id)->delete();
            Excel::import(new ImportEvents($calendar), $request->file('file'));
        } catch (\Throwable $e) {
            return $this->fail('大事历导入失败：' . $e->getMessage(), 422);
        }

        return response()->json($this->payload((int) $calendar->year, $calendar) + ['message' => '大事历已导入。']);
    }

    /**
     * POST /api/calendar/{calendar}/bible-texts  (multipart: file = CSV with columns year,month,text,source)
     */
    public function importBibleTexts(Request $request, Calendar $calendar): JsonResponse
    {
        if ($locked = $this->lockedResponse($calendar)) {
            return $locked;
        }

        $request->validate(['file' => 'required|file|mimes:csv,txt']);

        try {
            Excel::import(new ImportBibleTexts($calendar), $request->file('file'));
        } catch (\Throwable $e) {
            return $this->fail('每月经文导入失败：' . $e->getMessage(), 422);
        }

        return response()->json($this->payload((int) $calendar->year, $calendar) + ['message' => '每月经文已导入。']);
    }

    /**
     * PUT /api/calendar/{calendar}/events/{event}  { date, name }
     * Edit one imported entry of the year overview. Line breaks in the text are stored as "|" like in the CSV.
     */
    public function updateEvent(Request $request, Calendar $calendar, Event $event): JsonResponse
    {
        if ($locked = $this->lockedResponse($calendar)) {
            return $locked;
        }
        if ((int) $event->calendar_id !== (int) $calendar->id) {
            return $this->fail('找不到这条大事历。', 404);
        }

        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'name' => 'required|string',
        ], [
            'date.required' => '请填写日期。',
            'date.date_format' => '日期格式应为 YYYY-MM-DD。',
            'name.required' => '事件内容为空。',
        ]);

        $date = \Carbon\Carbon::createFromFormat('!Y-m-d', $data['date']);
        $year = (int) $calendar->year;
        [$min, $max] = $this->eventRange($year);
        if ($date->lt($min) || $date->gt($max)) {
            return $this->fail('日期不在 ' . $year . ' 年内。', 422);
        }

        $name = $this->normalizeLines($data['name']);
        if ($name === '') {
            return $this->fail('事件内容为空。', 422);
        }
        if (mb_strlen($name) > 255) {
            return $this->fail('事件内容太长（最多 255 个字符）。', 422);
        }

        // One entry per day (the CSV import treats the date as the key as well)
        $taken = Event::where('calendar_id', $calendar->id)
            ->whereDate('date', $date->format('Y-m-d'))
            ->where('id', '!=', $event->id)
            ->exists();
        if ($taken) {
            return $this->fail('这一天已经有大事历，请直接编辑那一条。', 422);
        }

        $event->fill(['date' => $date->format('Y-m-d'), 'name' => $name])->save();

        return response()->json($this->payload($year, $calendar) + ['message' => '大事历已保存。']);
    }

    /**
     * PUT /api/calendar/{calendar}/bible-texts/{month}  { text, source }
     * Edit (or set, if the month has none yet) the verse of one month.
     */
    public function updateBibleText(Request $request, Calendar $calendar, int $month): JsonResponse
    {
        if ($locked = $this->lockedResponse($calendar)) {
            return $locked;
        }
        if ($month < 1 || $month > 12) {
            return $this->fail('月份应为 1 至 12。', 404);
        }

        $data = $request->validate([
            'text' => 'required|string',
            'source' => 'nullable|string|max:255',
        ], [
            'text.required' => '经文为空。',
            'source.max' => '出处太长（最多 255 个字符）。',
        ]);

        $text = $this->normalizeLines($data['text']);
        if ($text === '') {
            return $this->fail('经文为空。', 422);
        }

        Detail::updateOrCreate(
            ['calendar_id' => $calendar->id, 'year' => $calendar->year, 'month' => $month],
            ['bible_text' => $text, 'bible_source' => trim((string) ($data['source'] ?? ''))],
        );

        return response()->json($this->payload((int) $calendar->year, $calendar) + ['message' => $month . ' 月经文已保存。']);
    }

    /**
     * PUT /api/calendar/{calendar}/bible-texts/order  { order: [12 months] }
     * Rearrange the verses: order[i] is the month whose verse moves to month i + 1 (a permutation of 1..12).
     * Months without a verse move along (they just stay empty), so only existing rows change.
     */
    public function reorderBibleTexts(Request $request, Calendar $calendar): JsonResponse
    {
        if ($locked = $this->lockedResponse($calendar)) {
            return $locked;
        }

        $data = $request->validate([
            'order' => 'required|array|size:12',
            'order.*' => 'required|integer|between:1,12|distinct',
        ], [
            'order.*' => '顺序无效，请刷新页面后重试。',
        ]);

        // old month => new month
        $target = [];
        foreach (array_values($data['order']) as $i => $from) {
            $target[(int) $from] = $i + 1;
        }

        DB::transaction(function () use ($calendar, $target) {
            $rows = Detail::where('calendar_id', $calendar->id)->where('year', $calendar->year)->get();
            foreach ($rows as $row) {
                $new = $target[(int) $row->month] ?? null;
                if ($new !== null && $new !== (int) $row->month) {
                    $row->month = $new;
                    $row->save();
                }
            }
        });

        return response()->json($this->payload((int) $calendar->year, $calendar) + ['message' => '经文顺序已保存。']);
    }

    /**
     * Dates that can show up in the calendar of a year: the year itself plus the days that pad the weeks
     * of January and December (weeks run Monday-Sunday). Same rule as eventRange.ts.
     */
    private function eventRange(int $year): array
    {
        return [
            \Carbon\Carbon::create($year, 1, 1)->startOfWeek(\Carbon\Carbon::MONDAY)->startOfDay(),
            \Carbon\Carbon::create($year, 12, 31)->endOfWeek(\Carbon\Carbon::SUNDAY)->endOfDay(),
        ];
    }

    /** Text typed with real line breaks -> the "|" separated form used by the CSV files and the PDF. */
    private function normalizeLines(string $text): string
    {
        $lines = preg_split('/\r\n|\r|\n|\|/', $text) ?: [];

        return implode('|', array_values(array_filter(array_map('trim', $lines), fn ($l) => $l !== '')));
    }

    /**
     * POST /api/calendar/{calendar}/images/{slot}  (multipart: file)
     * slot = cover | 01..12 | overlay | footer
     */
    public function uploadImage(Request $request, Calendar $calendar, string $slot): JsonResponse
    {
        if ($locked = $this->lockedResponse($calendar)) {
            return $locked;
        }

        if (!$this->images->isValidSlot($slot)) {
            return $this->fail('未知的图片位置。', 404);
        }

        $request->validate([
            'file' => ($slot === 'overlay' ? 'required|image|mimes:png' : 'required|image|mimes:jpg,jpeg,png') . '|max:51200',
        ], [
            'file.mimes' => $slot === 'overlay' ? '叠加层必须是 PNG 图片。' : '图片格式必须是 JPG 或 PNG。',
            'file.max' => '图片不能超过 50 MB。',
            'file.image' => '请上传图片文件。',
        ]);

        $this->images->store($calendar->year, $slot, $request->file('file'));
        // A new picture is a different picture: the range chosen for the old one no longer fits
        $this->forgetCrop($calendar, $slot);

        return response()->json(['success' => true, 'images' => $this->images->all($calendar->year, $calendar->id), 'crops' => $this->cropsOf($calendar), 'message' => '图片已上传。']);
    }

    /**
     * PUT /api/calendar/{calendar}/images/order  { order: [12 months] }
     * Rearrange the monthly photos (and the display ranges that belong to them). order[i] is the month whose photo moves to month i + 1.
     */
    public function reorderImages(Request $request, Calendar $calendar): JsonResponse
    {
        if ($locked = $this->lockedResponse($calendar)) {
            return $locked;
        }

        $data = $request->validate([
            'order' => 'required|array|size:12',
            'order.*' => 'required|integer|between:1,12|distinct',
        ], [
            'order.*' => '顺序无效，请刷新页面后重试。',
        ]);

        $order = array_map('intval', array_values($data['order']));
        $this->images->reorderMonths($calendar->year, $order);

        $crops = $calendar->image_crops ?? [];
        if ($crops) {
            $moved = [];
            foreach ($order as $i => $from) {
                $old = sprintf('%02d', $from);
                if (isset($crops[$old])) {
                    $moved[sprintf('%02d', $i + 1)] = $crops[$old];
                }
            }
            $calendar->image_crops = $moved ?: null;
            $calendar->save();
        }

        return response()->json(['success' => true, 'images' => $this->images->all($calendar->year, $calendar->id), 'crops' => $this->cropsOf($calendar), 'message' => '图片顺序已保存。']);
    }

    /**
     * GET /api/calendar/{calendar}/images/{slot}/download
     * The stored file as it is used for the PDF (the scaled JPEG for monthly photos), named after year and slot.
     */
    public function downloadImage(Calendar $calendar, string $slot): \Symfony\Component\HttpFoundation\BinaryFileResponse|JsonResponse
    {
        if (!$this->images->isValidSlot($slot)) {
            return $this->fail('未知的图片位置。', 404);
        }

        $path = $this->images->absolutePath($calendar->year, $slot);
        if (!$path) {
            return $this->fail('图片不存在。', 404);
        }

        return response()->download($path, $calendar->year . '-' . $slot . '.' . strtolower(pathinfo($path, PATHINFO_EXTENSION)));
    }

    /**
     * GET /api/calendar/{calendar}/images/{slot}/preview/{size}   (size: thumb | view)
     * A small or medium copy of an image for the page, made on first use and cached. The URL carries a version
     * (?v=), so browsers may keep the copy for a long time.
     */
    public function imagePreview(Calendar $calendar, string $slot, string $size): \Symfony\Component\HttpFoundation\BinaryFileResponse|JsonResponse
    {
        if (!$this->images->isValidSlot($slot) || !$this->images->isValidPreviewSize($size)) {
            return $this->fail('未知的图片。', 404);
        }

        $path = $this->images->preview($calendar->year, $slot, $size);
        if (!$path) {
            return $this->fail('图片不存在。', 404);
        }

        return response()->file($path, ['Cache-Control' => 'private, max-age=31536000, immutable']);
    }

    /**
     * DELETE /api/calendar/{calendar}/images/{slot}
     */
    public function deleteImage(Calendar $calendar, string $slot): JsonResponse
    {
        if ($locked = $this->lockedResponse($calendar)) {
            return $locked;
        }

        if (!$this->images->isValidSlot($slot)) {
            return $this->fail('未知的图片位置。', 404);
        }

        $this->images->remove($calendar->year, $slot);
        $this->forgetCrop($calendar, $slot);

        return response()->json(['success' => true, 'images' => $this->images->all($calendar->year, $calendar->id), 'crops' => $this->cropsOf($calendar), 'message' => '图片已删除。']);
    }

    /**
     * PUT /api/calendar/{calendar}/images/{slot}/crop  { x, y, zoom }
     * Which part of a monthly photo shows in the header: the centre (fractions of the image, 0..1) and a zoom of 1..3.
     * The default (centred, no zoom) is stored as "nothing".
     */
    public function saveImageCrop(Request $request, Calendar $calendar, string $slot): JsonResponse
    {
        if ($locked = $this->lockedResponse($calendar)) {
            return $locked;
        }
        if (!in_array($slot, CalendarImageService::MONTH_SLOTS, true)) {
            return $this->fail('只有每月图片可以调整显示范围。', 404);
        }
        if (!$this->images->find($calendar->year, $slot)) {
            return $this->fail('请先上传这张图片。', 422);
        }

        $data = $request->validate([
            'x' => 'required|numeric|between:0,1',
            'y' => 'required|numeric|between:0,1',
            'zoom' => 'required|numeric|between:1,3',
        ], [
            'x.*' => '范围无效。',
            'y.*' => '范围无效。',
            'zoom.*' => '缩放应在 1 至 3 之间。',
        ]);

        $crop = ['x' => round((float) $data['x'], 4), 'y' => round((float) $data['y'], 4), 'zoom' => round((float) $data['zoom'], 3)];
        if ($crop === ['x' => 0.5, 'y' => 0.5, 'zoom' => 1.0]) {
            $this->forgetCrop($calendar, $slot);
        } else {
            $crops = $calendar->image_crops ?? [];
            $crops[$slot] = $crop;
            $calendar->image_crops = $crops;
            $calendar->save();
        }

        return response()->json(['success' => true, 'crops' => $this->cropsOf($calendar), 'message' => (int) $slot . ' 月图片的显示范围已保存。']);
    }

    private function forgetCrop(Calendar $calendar, string $slot): void
    {
        $crops = $calendar->image_crops ?? [];
        if (!isset($crops[$slot])) {
            return;
        }
        unset($crops[$slot]);
        $calendar->image_crops = $crops ?: null;
        $calendar->save();
    }

    /** Crops by month slot; an empty object (not an empty list) when there are none, so that the client gets a map. */
    private function cropsOf(Calendar $calendar): array|\stdClass
    {
        return ($calendar->image_crops ?? []) ?: new \stdClass();
    }

    /**
     * What the crop editor needs to draw the header like the PDF: the height/width ratio of the design the calendar
     * uses, whether the overlay shows, and how the verse looks. The verse is only an approximation of the theme's
     * stylesheet (custom CSS is not applied); the numbers are in rem, 1 rem = remRatio x the page width.
     */
    private function headerPreview(Calendar $calendar): array
    {
        $design = $calendar->effectiveDesign();
        $s = $this->settings->forDesign($design);
        $modern = ($design?->theme) === 'modern';

        return [
            'ratio' => (float) ($s['header_ratio'] ?? 0.5),
            'showOverlay' => (bool) ($s['show_overlay'] ?? true),
            'remRatio' => 35.36 / 3508, // as REM / PAGE_W in calendar_pdf.py
            'verse' => [
                'color' => (string) ($s['verse_color'] ?? '#ffffff'),
                'size' => (float) ($s['verse_size'] ?? 2),
                'sourceSize' => (float) ($s['verse_source_size'] ?? 1.75),
                // padding top, right, bottom, left (rem), as in the stylesheets of the themes
                'padding' => $modern ? [9, 6, 2, 6] : [1.5, 5, 1.5, 5],
                'lineHeight' => $modern ? 1.55 : 1.5,
                'sourceGap' => $modern ? 0.7 : 0.75,
                'gradient' => $modern,
            ],
        ];
    }

    /**
     * POST /api/calendar/{calendar}/holidays  (retry when the holiday api failed on creation)
     */
    public function refreshHolidays(Calendar $calendar): JsonResponse
    {
        if ($locked = $this->lockedResponse($calendar)) {
            return $locked;
        }

        try {
            $this->fetchHolidays((int) $calendar->year);
        } catch (\Throwable $e) {
            return $this->fail('节假日获取失败，请稍后重试。', 502);
        }

        return response()->json($this->payload((int) $calendar->year, $calendar) + ['message' => '节假日已更新。']);
    }

    /**
     * PUT /api/calendar/{calendar}/use-design  { design_id }
     * Chooses which design this calendar renders with. Designs themselves are managed in CalendarDesignController.
     */
    public function useDesign(Request $request, Calendar $calendar): JsonResponse
    {
        if ($locked = $this->lockedResponse($calendar)) {
            return $locked;
        }

        $data = $request->validate([
            'design_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('calendar_design', 'id')->whereNull('deleted_at')],
        ], ['design_id.required' => '请选择一套外观。', 'design_id.exists' => '所选的外观不存在。']);

        $calendar->design_id = $data['design_id'];
        $calendar->save();

        return response()->json($this->payload((int) $calendar->year, $calendar->refresh()) + ['message' => '已更换本日历使用的外观。']);
    }

    /**
     * POST /api/calendar/{calendar}/preview  { month: 1..12, design_id?, settings?, styles? }
     * Renders a single month as a one-page PDF. Any design can be previewed on any calendar (history included);
     * unsaved `settings` and `styles` on top of it are honoured only for users who may edit designs.
     */
    public function preview(Request $request, Calendar $calendar, CalendarDataBuilder $builder)
    {
        $monthMessage = '月份必须是 1 到 12 之间的整数。';
        $request->validate([
            'month' => 'required|integer|min:1|max:12',
            'design_id' => 'nullable|integer',
            'settings' => 'nullable|array',
            'styles' => 'nullable|string',
        ], [
            'month.required' => $monthMessage,
            'month.integer' => $monthMessage,
            'month.min' => $monthMessage,
            'month.max' => $monthMessage,
        ]);

        $design = $request->filled('design_id') ? Design::find($request->input('design_id')) : $calendar->effectiveDesign();
        if (!$design) {
            return $this->fail('所选的外观不存在。', 404);
        }

        $settings = null;
        $styles = null;
        if ($this->designs->isDesigner($request->user())) {
            if ($request->has('settings')) {
                $settings = array_replace($this->settings->forDesign($design), $this->settings->validate($request->input('settings'), $design->theme));
            }
            if ($request->has('styles')) {
                $styles = $this->styles->validate($request->input('styles'));
            }
        }

        return $this->renderPdf(
            $calendar,
            $builder->build($calendar, $settings, (int) $request->input('month'), $styles, $design),
            'calendar_' . $calendar->year . '_' . $request->input('month') . '.pdf'
        );
    }

    /**
     * POST /api/calendar/{calendar}/pdf
     * Collect data -> JSON file -> python renders the PDF -> stream it back.
     */
    public function pdf(Calendar $calendar, CalendarDataBuilder $builder)
    {
        if ($locked = $this->lockedResponse($calendar)) {
            return $locked;
        }

        return $this->renderPdf($calendar, $builder->build($calendar), 'calendar_' . $calendar->year . '.pdf');
    }

    // ----------------------------
    // internal helpers
    // ----------------------------

    /** Hand the data to the python script and stream the resulting PDF back. */
    private function renderPdf(Calendar $calendar, array $data, string $downloadName)
    {
        $dir = storage_path('app/tmp/calendar');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $base = $dir . '/calendar_' . $calendar->year . '_' . uniqid();
        $jsonPath = $base . '.json';
        $pdfPath = $base . '.pdf';

        file_put_contents($jsonPath, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

        $process = new Process([
            env('PYTHON_PATH', '/usr/bin/python3'),
            storage_path('scripts/calendar/calendar_pdf.py'),
            $jsonPath,
            $pdfPath,
        ]);
        $process->setTimeout(600);
        $process->run();

        @unlink($jsonPath);

        if (!$process->isSuccessful() || !is_file($pdfPath)) {
            @unlink($pdfPath);
            $detail = trim(implode("\n", array_slice(explode("\n", trim($process->getErrorOutput())), -6)));

            return $this->fail('生成 PDF 失败：' . ($detail !== '' ? $detail : '未知错误'), 500);
        }

        // CSS problems found by the script (unknown property, invalid value, ...), one "CSS_WARNING<TAB>text" per line
        $warnings = [];
        foreach (explode("\n", $process->getErrorOutput()) as $line) {
            if (str_starts_with($line, "CSS_WARNING\t")) {
                $warnings[] = trim(substr($line, 12));
            }
        }

        return response()
            ->download($pdfPath, $downloadName, [
                'Content-Type' => 'application/pdf',
                'X-Calendar-Warnings' => rawurlencode(json_encode(array_slice($warnings, 0, 20), JSON_UNESCAPED_UNICODE)),
            ])
            ->deleteFileAfterSend(true);
    }

    private function fail(string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }

    private function payload(int $year, ?Calendar $calendar): array
    {
        $events = [];
        $details = [];
        $images = [];

        if ($calendar) {
            $events = Event::where('year', $year)->orderBy('date')->get(['id', 'date', 'name', 'type'])
                ->map(fn ($e) => [
                    'id' => $e->id,
                    'date' => $e->date instanceof \DateTimeInterface ? $e->date->format('Y-m-d') : (string) $e->date,
                    'name' => (string) $e->name,
                    'type' => $e->type,
                ])->values();

            $details = Detail::where('year', $year)->orderBy('month')->get(['id', 'month', 'bible_text', 'bible_source'])
                ->map(fn ($d) => [
                    'id' => $d->id,
                    'month' => (int) $d->month,
                    'bible_text' => (string) $d->bible_text,
                    'bible_source' => (string) $d->bible_source,
                ])->values();

            $images = $this->images->all($year, $calendar->id);
        }

        return [
            'success' => true,
            'year' => $year,
            'defaultYear' => $this->defaultYear(),
            'calendar' => $calendar ? ['id' => $calendar->id, 'year' => (int) $calendar->year] : null,
            'versions' => Calendar::orderBy('year', 'desc')->pluck('year')->map(fn ($y) => (int) $y)->values(),
            'events' => $events,
            'details' => $details,
            'images' => $images,
            'crops' => $calendar ? $this->cropsOf($calendar) : new \stdClass(),
            'headerPreview' => $calendar ? $this->headerPreview($calendar) : null,
            'holidayCount' => Holiday::where('year', $year)->count(),
            'editable' => $calendar ? $this->isEditable($calendar) : $year >= $this->defaultYear(),
            'design_id' => $calendar?->effectiveDesign()?->id,
            'designs' => $this->designs->list(),
            'themes' => $this->themes->list(),
            'canDesign' => $this->designs->isDesigner(request()->user()),
        ];
    }

    private function fetchHolidays(int $year): void
    {
        if (Holiday::where('year', $year)->exists()) {
            return;
        }

        $json = @file_get_contents('https://feiertage-api.de/api/?jahr=' . $year . '&nur_land=HH');
        $holidays = $json ? json_decode($json, true) : null;
        if (!is_array($holidays)) {
            throw new \RuntimeException('holiday api unavailable');
        }

        foreach ($holidays as $name => $data) {
            $holiday = new Holiday();
            $holiday->year = $year;
            $holiday->date = $data['datum'];
            $holiday->name_de = $name;
            $holiday->name_cn = str_replace(
                [
                    'Neujahrstag', 'Karfreitag', 'Ostermontag', 'Tag der Arbeit', 'Christi Himmelfahrt',
                    'Pfingstmontag', 'Tag der Deutschen Einheit', 'Reformationstag', '1. Weihnachtstag', '2. Weihnachtstag',
                ],
                [
                    '元旦', '耶稣受难日', '复活节周一', '劳动节', '耶稣升天节',
                    '圣灵降临节周一', '德国国庆日', '宗教改革纪念日', '圣诞节', '圣诞节假日',
                ],
                $name
            );
            $holiday->save();
        }
    }
}
