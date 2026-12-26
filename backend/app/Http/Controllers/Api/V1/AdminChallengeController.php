<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ChallengeResource;
use App\Models\Challenge;
use App\Models\Level;
use App\Models\Streak;
use App\Models\User;
use App\Models\WasteSubmission;
use App\Services\YoloDetectionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminChallengeController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $challenges = Challenge::with('level')
            ->orderByDesc('id')
            ->get();

        return ChallengeResource::collection($challenges);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateChallenge($request);
        $data['created_by'] = $request->user()->id;

        $challenge = Challenge::create($data)->load('level');

        return response()->json([
            'message' => 'Tantangan berhasil dibuat.',
            'data'    => new ChallengeResource($challenge),
        ], 201);
    }

    public function update(Request $request, Challenge $challenge): JsonResponse
    {
        $data = $this->validateChallenge($request, $challenge);
        $challenge->update($data);

        return response()->json([
            'message' => 'Tantangan berhasil diperbarui.',
            'data'    => new ChallengeResource($challenge->load('level')),
        ]);
    }

    public function toggle(Request $request, Challenge $challenge): JsonResponse
    {
        $isActive = $request->has('is_active')
            ? $request->boolean('is_active')
            : ! $challenge->is_active;

        $challenge->is_active = $isActive;
        $challenge->save();

        return response()->json([
            'message' => $isActive ? 'Tantangan diaktifkan.' : 'Tantangan dinonaktifkan.',
            'data'    => new ChallengeResource($challenge->load('level')),
        ]);
    }

    public function users(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'active', 'inactive'])],
            'sort'   => ['nullable', Rule::in(['xp', 'points', 'streak', 'name'])],
            'page'   => ['nullable', 'integer', 'min:1'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $status = $validated['status'] ?? 'all';
        $sort = $validated['sort'] ?? 'xp';

        $query = User::query()
            ->with(['level', 'streak'])
            ->where('role', 'user')
            ->withCount([
                'userChallenges as verified_total' => fn ($q) => $q->where('status', 'completed'),
                'wasteSubmissions as scans_total' => fn ($q) => $q->where('status', 'confirmed')->whereNull('challenge_id'),
            ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        match ($sort) {
            'points' => $query->orderByDesc('points_balance'),
            'streak' => $query->orderByDesc(
                Streak::select('current_streak')
                    ->whereColumn('streaks.user_id', 'users.id')
                    ->limit(1)
            ),
            'name'   => $query->orderBy('name'),
            default  => $query->orderByDesc('total_xp'),
        };

        $paginator = $query->paginate(15);
        $userIds = collect($paginator->items())->pluck('id')->all();
        $weeklyXpByUser = $this->computeWeeklyXpByUser($userIds);

        $items = collect($paginator->items())->map(fn (User $u) => [
            'id'             => $u->id,
            'name'           => $u->name,
            'email'          => $u->email,
            'level'          => (int) ($u->level?->level_number ?? 1),
            'xp'             => (int) $u->total_xp,
            'points'         => (int) $u->points_balance,
            'streak_current' => (int) ($u->streak?->current_streak ?? 0),
            'verified_total' => (int) $u->verified_total,
            'scans_total'    => (int) $u->scans_total,
            'weekly_xp'      => $weeklyXpByUser[$u->id] ?? array_fill(0, 7, 0),
            'last_active_at' => ($u->streak?->last_activity_date?->toIso8601String())
                ?? $u->updated_at?->toIso8601String()
                ?? $u->created_at?->toIso8601String(),
            'is_active'      => (bool) $u->is_active,
        ])->values()->all();

        return response()->json([
            'data' => $items,
            'meta' => [
                'page'     => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total'    => $paginator->total(),
            ],
        ]);
    }

    public function updateUserStatus(Request $request, User $user): JsonResponse
    {
        if ($user->role === 'admin') {
            return response()->json(['message' => 'Status akun admin tidak dapat diubah di sini.'], 422);
        }

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $user->is_active = (bool) $validated['is_active'];
        $user->save();

        if (! $user->is_active) {
            $user->tokens()->delete();
        }

        return response()->json([
            'message' => $user->is_active ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.',
            'data'    => [
                'id'        => $user->id,
                'is_active' => (bool) $user->is_active,
            ],
        ]);
    }

    private function validateChallenge(Request $request, ?Challenge $existing = null): array
    {
        $normalizedStart = $request->input('starts_at') ?? $request->input('start_at');
        $normalizedEnd = $request->input('ends_at') ?? $request->input('end_at');
        $request->merge([
            'resolved_start_at' => $normalizedStart,
            'resolved_end_at'   => $normalizedEnd,
        ]);

        $validated = $request->validate([
            'title'              => ['required', 'string', 'min:3', 'max:255'],
            'description'        => ['nullable', 'string', 'max:1000'],
            'category'           => ['nullable', 'string', 'max:100'],
            'criteria'           => ['nullable', 'string', 'max:1000'],
            'type'               => ['nullable', Rule::in(['daily', 'dynamic'])],
            'is_ad_hoc'          => ['nullable', 'boolean'],
            'level_required'     => ['nullable', 'integer', 'min:1', 'max:5'],
            'required_level'     => ['nullable', 'integer', 'min:1', 'max:5'],
            'verification'       => ['required', Rule::in(['yolo', 'photo', 'none'])],
            'daily_quota'        => ['nullable', 'integer', 'min:1', 'max:100'],
            'target_waste_class' => ['nullable', Rule::in(YoloDetectionService::WASTE_CLASSES)],
            'target_count'       => ['nullable', 'integer', 'min:1', 'max:1000'],
            'xp_reward'          => ['required', 'integer', 'min:1', 'max:10000'],
            'points_reward'      => ['nullable', 'integer', 'min:0', 'max:10000'],
            'point_reward'       => ['nullable', 'integer', 'min:0', 'max:10000'],
            'is_active'          => ['nullable', 'boolean'],
            'resolved_start_at'  => ['nullable', 'date', 'required_with:resolved_end_at'],
            'resolved_end_at'    => ['nullable', 'date', 'after:resolved_start_at'],
        ]);

        $levelNumber = (int) ($validated['level_required'] ?? $validated['required_level'] ?? 1);
        $levelId = Level::where('level_number', $levelNumber)->value('id')
            ?? Level::orderBy('level_number')->value('id');

        $isYolo = $validated['verification'] === 'yolo';
        $isAdHoc = array_key_exists('type', $validated) && $validated['type'] !== null
            ? $validated['type'] === 'dynamic'
            : (array_key_exists('is_ad_hoc', $validated) ? (bool) $validated['is_ad_hoc'] : (bool) ($existing?->is_ad_hoc ?? false));

        $isActive = array_key_exists('is_active', $validated) && $validated['is_active'] !== null
            ? (bool) $validated['is_active']
            : (bool) ($existing?->is_active ?? true);

        return [
            'level_id'           => $levelId,
            'title'              => trim($validated['title']),
            'description'        => trim((string) ($validated['description'] ?? '')),
            'category'           => trim((string) ($validated['category'] ?? 'Umum')) ?: 'Umum',
            'criteria'           => isset($validated['criteria']) ? trim((string) $validated['criteria']) : null,
            'verification'       => $validated['verification'],
            'daily_quota'        => (int) ($validated['daily_quota'] ?? ($existing?->daily_quota ?? 1)),
            'target_waste_class' => $isYolo ? ($validated['target_waste_class'] ?? null) : null,
            'target_count'       => $isYolo ? (int) ($validated['target_count'] ?? 1) : 1,
            'xp_reward'          => (int) $validated['xp_reward'],
            'point_reward'       => (int) ($validated['points_reward'] ?? $validated['point_reward'] ?? 0),
            'is_ad_hoc'          => $isAdHoc,
            'is_active'          => $isActive,
            'start_at'           => $validated['resolved_start_at'] ?? null,
            'end_at'             => $validated['resolved_end_at'] ?? null,
        ];
    }

    /**
     * @param list<int> $userIds
     * @return array<int, list<int>>
     */
    private function computeWeeklyXpByUser(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $todayWib = CarbonImmutable::now('Asia/Jakarta');
        $startWib = $todayWib->subDays(6)->startOfDay();
        $startUtc = $startWib->utc();
        $endUtc = $todayWib->endOfDay()->utc();

        $dates = [];
        for ($i = 0; $i < 7; $i++) {
            $dates[] = $startWib->addDays($i)->toDateString();
        }

        $buckets = [];
        foreach ($userIds as $uid) {
            $buckets[$uid] = array_fill_keys($dates, 0);
        }

        $challengeRows = DB::table('user_challenges')
            ->join('challenges', 'challenges.id', '=', 'user_challenges.challenge_id')
            ->whereIn('user_challenges.user_id', $userIds)
            ->where('user_challenges.status', 'completed')
            ->whereBetween('user_challenges.completed_at', [$startUtc, $endUtc])
            ->get(['user_challenges.user_id', 'user_challenges.completed_at', 'challenges.xp_reward']);

        foreach ($challengeRows as $row) {
            $d = CarbonImmutable::parse((string) $row->completed_at, 'UTC')->setTimezone('Asia/Jakarta')->toDateString();
            if (isset($buckets[$row->user_id][$d])) {
                $buckets[$row->user_id][$d] += (int) $row->xp_reward;
            }
        }

        $scanRows = WasteSubmission::whereIn('user_id', $userIds)
            ->where('status', 'confirmed')
            ->whereNull('challenge_id')
            ->whereBetween('confirmed_at', [$startUtc, $endUtc])
            ->get(['user_id', 'confirmed_at', 'xp_awarded']);

        foreach ($scanRows as $row) {
            $d = $row->confirmed_at?->setTimezone('Asia/Jakarta')->toDateString();
            if ($d !== null && isset($buckets[$row->user_id][$d])) {
                $buckets[$row->user_id][$d] += (int) $row->xp_awarded;
            }
        }

        $result = [];
        foreach ($buckets as $uid => $byDate) {
            $result[$uid] = array_values($byDate);
        }

        return $result;
    }
}
