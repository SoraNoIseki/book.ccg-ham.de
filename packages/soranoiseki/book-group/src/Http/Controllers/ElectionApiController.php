<?php

namespace Soranoiseki\BookGroup\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Soranoiseki\BookGroup\Models\Election\Namelist;
use Soranoiseki\BookGroup\Models\Election\Result;
use Soranoiseki\Core\Controllers\Controller;

/**
 * JSON API for the vote counter page (Vue). Everyone with the "election" role may count and save
 * results; changing name lists needs "election_namelist" or "admin".
 * Saved results are read-only: there is deliberately no update or delete endpoint for them.
 */
class ElectionApiController extends Controller
{
    public const NAMELIST_ROLE = 'election_namelist';

    public const MAX_CANDIDATES = 60;

    /** GET /api/election/summary */
    public function summary(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'canEditNamelists' => $this->canEditNamelists($request),
            'namelists' => Namelist::orderByDesc('updated_at')->get()->map(fn ($n) => $this->namelistPayload($n))->values(),
        ]);
    }

    // ---- name lists ----------------------------------------------------------------------------

    /** POST /api/election/namelists */
    public function storeNamelist(Request $request): JsonResponse
    {
        if ($denied = $this->denyUnlessNamelistEditor($request)) {
            return $denied;
        }

        $data = $this->validateNamelist($request);
        $namelist = Namelist::create($data + ['updated_by' => $request->user()->id]);

        return response()->json(['success' => true, 'message' => '名单已创建。', 'namelist' => $this->namelistPayload($namelist)]);
    }

    /** PUT /api/election/namelists/{namelist} */
    public function updateNamelist(Request $request, Namelist $namelist): JsonResponse
    {
        if ($denied = $this->denyUnlessNamelistEditor($request)) {
            return $denied;
        }

        if ($namelist->isExpired()) {
            return $this->fail('这份名单已过有效期，不能再修改。', 423);
        }

        // Saved results keep their own copy of the names, so editing a list never changes a result.
        $namelist->update($this->validateNamelist($request) + ['updated_by' => $request->user()->id]);

        return response()->json(['success' => true, 'message' => '名单已保存。', 'namelist' => $this->namelistPayload($namelist)]);
    }

    /** DELETE /api/election/namelists/{namelist} */
    public function destroyNamelist(Request $request, Namelist $namelist): JsonResponse
    {
        if ($denied = $this->denyUnlessNamelistEditor($request)) {
            return $denied;
        }

        if ($namelist->isExpired()) {
            return $this->fail('这份名单已过有效期，不能删除。', 423);
        }

        $namelist->delete();

        return response()->json(['success' => true, 'message' => '名单已删除。']);
    }

    // ---- results -------------------------------------------------------------------------------

    /** GET /api/election/results */
    public function results(): JsonResponse
    {
        $results = Result::with('creator')->orderByDesc('held_on')->orderByDesc('id')->get();

        return response()->json([
            'success' => true,
            'results' => $results->map(fn ($r) => $this->resultSummary($r))->values(),
        ]);
    }

    /** GET /api/election/results/{result} */
    public function showResult(Result $result): JsonResponse
    {
        $result->load('creator');

        return response()->json(['success' => true, 'result' => $this->resultSummary($result) + $result->data]);
    }

    /**
     * POST /api/election/results
     * The page sends the candidates and the counting log; the vote numbers are counted here from
     * the log, so the stored numbers always match the stored sequence.
     */
    public function storeResult(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'heldOn' => ['required', 'date'],
            'namelistId' => ['nullable', 'integer'],
            'namelistTitle' => ['nullable', 'string', 'max:255'],
            'votesPerBallot' => ['required', 'integer', 'min:1', 'max:' . self::MAX_CANDIDATES],
            'candidates' => ['required', 'array', 'min:1', 'max:' . self::MAX_CANDIDATES],
            'candidates.*.code' => ['required', 'string', 'max:20'],
            'candidates.*.name' => ['required', 'string', 'max:100'],
            'log' => ['present', 'array', 'max:100000'],
            'log.*' => ['integer', 'min:-1'],
        ], [], [
            'title' => '标题',
            'heldOn' => '日期',
            'votesPerBallot' => '每张选票可选人数',
            'candidates' => '候选人',
        ]);

        $count = count($data['candidates']);
        $votes = array_fill(0, $count, 0);
        $ballots = 0;
        foreach ($data['log'] as $entry) {
            if ($entry === -1) {
                $ballots++;
                continue;
            }
            if ($entry >= $count) {
                throw ValidationException::withMessages(['log' => '计票记录与候选人名单不一致。']);
            }
            $votes[$entry]++;
        }

        $candidates = [];
        foreach ($data['candidates'] as $i => $c) {
            $candidates[] = ['code' => trim($c['code']), 'name' => trim($c['name']), 'votes' => $votes[$i]];
        }

        $namelistId = isset($data['namelistId']) && Namelist::whereKey($data['namelistId'])->exists()
            ? $data['namelistId'] : null;

        $result = Result::create([
            'title' => trim($data['title']),
            'held_on' => $data['heldOn'],
            'namelist_id' => $namelistId,
            'ballots' => $ballots,
            'total_votes' => array_sum($votes),
            'data' => [
                'namelistTitle' => $data['namelistTitle'] ?? null,
                'votesPerBallot' => $data['votesPerBallot'],
                'candidates' => $candidates,
                'log' => array_values($data['log']),
            ],
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['success' => true, 'message' => '结果已保存，之后不能再修改。', 'result' => $this->resultSummary($result->load('creator'))]);
    }

    // ---- helpers -------------------------------------------------------------------------------

    /** @return array{title: string, valid_until: string, candidates: array<int, array{code: string, name: string}>} */
    private function validateNamelist(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            // Not in the past: that would lock the list the moment it is saved.
            'validUntil' => ['required', 'date_format:Y-m-d', 'after_or_equal:' . Namelist::today()],
            'candidates' => ['required', 'array', 'min:1', 'max:' . self::MAX_CANDIDATES],
            'candidates.*.code' => ['required', 'string', 'max:20'],
            'candidates.*.name' => ['required', 'string', 'max:100'],
        ], [
            'validUntil.after_or_equal' => '有效期不能早于今天。',
        ], [
            'title' => '名单名称',
            'validUntil' => '有效期',
            'candidates' => '候选人',
            'candidates.*.code' => '代号',
            'candidates.*.name' => '姓名',
        ]);

        $candidates = array_map(fn ($c) => [
            'code' => strtoupper(trim($c['code'])),
            'name' => trim(preg_replace('/\s+/u', ' ', $c['name'])),
        ], $data['candidates']);

        // Codes are typed in for quick entry, so they must be unique; duplicate names would be ambiguous too.
        $validator = Validator::make([], []);
        foreach (['code' => '代号', 'name' => '姓名'] as $field => $label) {
            $values = array_column($candidates, $field);
            $dupes = array_unique(array_diff_assoc($values, array_unique($values)));
            if ($dupes) {
                $validator->errors()->add('candidates', $label . '重复：' . implode('、', $dupes));
            }
        }
        if ($validator->errors()->isNotEmpty()) {
            throw new ValidationException($validator);
        }

        return ['title' => trim($data['title']), 'valid_until' => $data['validUntil'], 'candidates' => $candidates];
    }

    private function namelistPayload(Namelist $namelist): array
    {
        return [
            'id' => $namelist->id,
            'title' => $namelist->title,
            'candidates' => $namelist->candidates,
            'validUntil' => $namelist->valid_until?->toDateString(),
            'expired' => $namelist->isExpired(),
            'updatedAt' => $namelist->updated_at?->toIso8601String(),
        ];
    }

    private function resultSummary(Result $result): array
    {
        return [
            'id' => $result->id,
            'title' => $result->title,
            'heldOn' => $result->held_on->toDateString(),
            'ballots' => $result->ballots,
            'totalVotes' => $result->total_votes,
            'createdBy' => $result->creator?->name,
            'createdAt' => $result->created_at?->toIso8601String(),
        ];
    }

    private function canEditNamelists(Request $request): bool
    {
        $user = $request->user();

        return $user && ($user->hasRole(self::NAMELIST_ROLE) || $user->hasRole('admin'));
    }

    private function denyUnlessNamelistEditor(Request $request): ?JsonResponse
    {
        return $this->canEditNamelists($request) ? null : $this->fail('你没有修改名单的权限。', 403);
    }

    private function fail(string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
