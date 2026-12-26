<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ChallengeResource;
use App\Http\Resources\EventResource;
use App\Models\Challenge;
use App\Models\Event;
use App\Models\Level;
use App\Models\Streak;
use App\Models\User;
use App\Models\UserChallenge;
use App\Models\WasteDetection;
use App\Models\WasteSubmission;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    private const TIMEZONE = 'Asia/Jakarta';

    /** @var list<string> */
    private const WASTE_CLASSES = ['kertas', 'plastik', 'kaca', 'kardus', 'organik', 'lainnya'];

    public function adminPing(): JsonResponse
    {
        return response()->json(['message' => 'pong, admin']);
    }

    /**
     * Ringkasan analitik sistem untuk Dashboard Admin.
     */
    public function adminStats(Request $request): JsonResponse
    {
        [$startWib, $todayWib, $startUtc, $endUtc] = $this->wibWindow(14);

        $totalUsers = User::where('role', 'user')->count();

        $activeUsers7d = Streak::whereHas('user', fn ($q) => $q->where('role', 'user'))
            ->where('last_activity_date', '>=', $todayWib->subDays(6)->toDateString())
            ->count();

        $missionsVerified = UserChallenge::where('status', 'completed')
            ->whereHas('user', fn ($q) => $q->where('role', 'user'))
            ->count()
            + WasteSubmission::where('status', 'confirmed')
                ->whereNull('challenge_id')
                ->whereHas('user', fn ($q) => $q->where('role', 'user'))
                ->count();

        $pointsCirculating = (int) User::where('role', 'user')->sum('points_balance');

        $pointsRedeemed = (int) DB::table('redemptions')
            ->join('users', 'users.id', '=', 'redemptions.user_id')
            ->where('users.role', 'user')
            ->where('redemptions.status', '!=', 'cancelled')
            ->sum('redemptions.points_spent');

        $pendingEventsModels = Event::with('creator')
            ->where('moderation_status', 'pending')
            ->orderByDesc('id')
            ->get();

        $trend = $this->buildAdminTrend($startWib, $todayWib, $startUtc, $endUtc);
        $wasteByCategory = $this->aggregateWasteByCategory();

        return response()->json([
            'data' => [
                'total_users'        => $totalUsers,
                'active_users_7d'    => $activeUsers7d,
                'missions_verified'  => $missionsVerified,
                'waste_by_category'  => $wasteByCategory,
                'points_circulating' => $pointsCirculating,
                'points_redeemed'    => $pointsRedeemed,
                'events_pending'     => $pendingEventsModels->count(),
                'trend'              => $trend,
                'pending_events'     => EventResource::collection($pendingEventsModels)->resolve($request),
            ],
        ]);
    }

    /**
     * Ringkasan profil, level, streak, misi hari ini, dan total capaian untuk Dashboard User.
     */
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user()->loadMissing(['level', 'streak']);
        [$startWib, $todayWib, $startUtc, $endUtc] = $this->wibWindow(7);

        $currentLevelNumber = $user->level?->level_number ?? 1;
        $nextLevelXp = Level::where('level_number', '>', $currentLevelNumber)
            ->orderBy('level_number')
            ->value('min_xp');

        $todayStartUtc = $todayWib->startOfDay()->utc();
        $todayEndUtc = $todayWib->endOfDay()->utc();

        $now = now();
        $missionsToday = Challenge::with([
            'level',
            'userChallenges' => fn ($q) => $q->where('user_id', $user->id),
            'todaySubmissions' => fn ($q) => $q->where('user_id', $user->id)
                ->whereBetween('submitted_at', [$todayStartUtc, $todayEndUtc]),
        ])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('start_at')->orWhere('start_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('end_at')->orWhere('end_at', '>=', $now))
            ->whereHas('level', fn ($q) => $q->where('level_number', '<=', $currentLevelNumber))
            ->orderBy('level_id')
            ->orderBy('id')
            ->get();

        $activeDates = $this->getUserActiveDates($user->id, $startUtc, $endUtc);
        $streakWeek = [];
        for ($i = 0; $i < 7; $i++) {
            $date = $startWib->addDays($i)->toDateString();
            $streakWeek[] = [
                'date'   => $date,
                'active' => isset($activeDates[$date]),
            ];
        }

        $missionsVerified = UserChallenge::where('user_id', $user->id)
            ->where('status', 'completed')
            ->count();

        $scanToday = WasteSubmission::where('user_id', $user->id)
            ->where('status', 'confirmed')
            ->whereNull('challenge_id')
            ->whereBetween('confirmed_at', [$todayStartUtc, $todayEndUtc])
            ->exists();

        $wasteItems = (int) WasteDetection::whereHas(
            'submission',
            fn ($q) => $q->where('user_id', $user->id)->where('status', 'confirmed')
        )->sum('quantity');

        $avatarUrl = null;
        if ($user->avatar_url) {
            $avatarUrl = (str_starts_with($user->avatar_url, 'http://') || str_starts_with($user->avatar_url, 'https://') || str_starts_with($user->avatar_url, 'data:'))
                ? $user->avatar_url
                : Storage::disk('public')->url($user->avatar_url);
        }

        return response()->json([
            'data' => [
                'profile' => [
                    'id'             => $user->id,
                    'name'           => $user->name,
                    'email'          => $user->email,
                    'role'           => $user->role,
                    'avatar_url'     => $avatarUrl,
                    'level'          => $currentLevelNumber,
                    'level_name'     => $user->level?->name ?? 'Bibit',
                    'xp'             => (int) $user->total_xp,
                    'level_min_xp'   => (int) ($user->level?->min_xp ?? 0),
                    'next_level_xp'  => $nextLevelXp !== null ? (int) $nextLevelXp : null,
                    'points'         => (int) $user->points_balance,
                    'streak_current' => (int) ($user->streak?->current_streak ?? 0),
                    'streak_longest' => (int) ($user->streak?->longest_streak ?? 0),
                    'active_today'   => $user->streak?->last_activity_date?->toDateString() === $todayWib->toDateString(),
                ],
                'missions_today' => ChallengeResource::collection($missionsToday)->resolve($request),
                'streak_week'    => $streakWeek,
                'scan_today'     => $scanToday,
                'totals'         => [
                    'missions_verified' => $missionsVerified,
                    'waste_items'       => $wasteItems,
                ],
            ],
        ]);
    }

    /**
     * Grafik XP harian dan distribusi sampah per kategori untuk Dashboard User.
     */
    public function activity(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'range' => ['nullable', Rule::in(['7d', '14d', '30d'])],
        ]);

        $range = $validated['range'] ?? '7d';
        $days = match ($range) {
            '14d' => 14,
            '30d' => 30,
            default => 7,
        };

        $userId = $request->user()->id;
        [$startWib, , $startUtc, $endUtc] = $this->wibWindow($days);

        $xpTotalsByDate = [];

        $completedChallenges = DB::table('user_challenges')
            ->join('challenges', 'challenges.id', '=', 'user_challenges.challenge_id')
            ->where('user_challenges.user_id', $userId)
            ->where('user_challenges.status', 'completed')
            ->whereBetween('user_challenges.completed_at', [$startUtc, $endUtc])
            ->get(['user_challenges.completed_at', 'challenges.xp_reward']);

        foreach ($completedChallenges as $row) {
            $date = $this->toWibDateString($row->completed_at);
            if ($date !== null) {
                $xpTotalsByDate[$date] = ($xpTotalsByDate[$date] ?? 0) + (int) $row->xp_reward;
            }
        }

        $confirmedSubmissions = WasteSubmission::where('user_id', $userId)
            ->where('status', 'confirmed')
            ->whereBetween('confirmed_at', [$startUtc, $endUtc])
            ->get(['confirmed_at', 'xp_awarded']);

        foreach ($confirmedSubmissions as $submission) {
            $date = $this->toWibDateString($submission->confirmed_at);
            if ($date !== null) {
                $xpTotalsByDate[$date] = ($xpTotalsByDate[$date] ?? 0) + (int) $submission->xp_awarded;
            }
        }

        $xpByDay = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $startWib->addDays($i)->toDateString();
            $xpByDay[] = [
                'date' => $date,
                'xp'   => $xpTotalsByDate[$date] ?? 0,
            ];
        }

        return response()->json([
            'data' => [
                'xp_by_day'         => $xpByDay,
                'waste_by_category' => $this->aggregateWasteByCategory($startUtc, $endUtc, $userId),
            ],
        ]);
    }

    /**
     * Menghitung batas awal & akhir rentang hari dalam zona waktu WIB beserta padanan UTC-nya.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable, 3: CarbonImmutable}
     */
    private function wibWindow(int $days): array
    {
        $todayWib = CarbonImmutable::now(self::TIMEZONE);
        $startWib = $todayWib->subDays($days - 1)->startOfDay();
        $endUtc = $todayWib->endOfDay()->utc();

        return [$startWib, $todayWib, $startWib->utc(), $endUtc];
    }

    /**
     * Mengonversi timestamp UTC dari database menjadi tanggal YYYY-MM-DD di zona waktu WIB.
     */
    private function toWibDateString(mixed $timestamp): ?string
    {
        if ($timestamp === null) {
            return null;
        }

        if ($timestamp instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($timestamp)->setTimezone(self::TIMEZONE)->toDateString();
        }

        return CarbonImmutable::parse((string) $timestamp, 'UTC')
            ->setTimezone(self::TIMEZONE)
            ->toDateString();
    }

    /**
     * Mengagregasi jumlah sampah terkonfirmasi per kelas dalam urutan tetap 6 kelas.
     *
     * @return list<array{category: string, quantity: int}>
     */
    private function aggregateWasteByCategory(
        ?CarbonImmutable $startUtc = null,
        ?CarbonImmutable $endUtc = null,
        ?int $userId = null
    ): array {
        $query = DB::table('waste_detections')
            ->join('waste_submissions', 'waste_submissions.id', '=', 'waste_detections.submission_id')
            ->join('users', 'users.id', '=', 'waste_submissions.user_id')
            ->where('waste_submissions.status', 'confirmed');

        if ($userId !== null) {
            $query->where('waste_submissions.user_id', $userId);
        } else {
            $query->where('users.role', 'user');
        }

        if ($startUtc !== null && $endUtc !== null) {
            $query->whereBetween('waste_submissions.confirmed_at', [$startUtc, $endUtc]);
        }

        $counts = $query
            ->groupBy('waste_detections.waste_class')
            ->selectRaw('waste_detections.waste_class, SUM(waste_detections.quantity) as total_quantity')
            ->pluck('total_quantity', 'waste_class')
            ->all();

        $result = [];
        foreach (self::WASTE_CLASSES as $class) {
            $result[] = [
                'category' => $class,
                'quantity' => (int) ($counts[$class] ?? 0),
            ];
        }

        return $result;
    }

    /**
     * Membangun array tren 14 hari terakhir (verified count & active_users unik per tanggal WIB).
     *
     * @return list<array{date: string, verified: int, active_users: int}>
     */
    private function buildAdminTrend(
        CarbonImmutable $startWib,
        CarbonImmutable $todayWib,
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc
    ): array {
        $buckets = [];
        $days = $startWib->diffInDays($todayWib->startOfDay()) + 1;
        for ($i = 0; $i < $days; $i++) {
            $date = $startWib->addDays($i)->toDateString();
            $buckets[$date] = ['verified' => 0, 'users' => []];
        }

        $challenges = DB::table('user_challenges')
            ->join('users', 'users.id', '=', 'user_challenges.user_id')
            ->where('users.role', 'user')
            ->where('user_challenges.status', 'completed')
            ->whereBetween('user_challenges.completed_at', [$startUtc, $endUtc])
            ->get(['user_challenges.user_id', 'user_challenges.completed_at']);

        foreach ($challenges as $row) {
            $date = $this->toWibDateString($row->completed_at);
            if ($date !== null && isset($buckets[$date])) {
                $buckets[$date]['verified']++;
                $buckets[$date]['users'][$row->user_id] = true;
            }
        }

        $submissions = DB::table('waste_submissions')
            ->join('users', 'users.id', '=', 'waste_submissions.user_id')
            ->where('users.role', 'user')
            ->where('waste_submissions.status', 'confirmed')
            ->whereNull('waste_submissions.challenge_id')
            ->whereBetween('waste_submissions.confirmed_at', [$startUtc, $endUtc])
            ->get(['waste_submissions.user_id', 'waste_submissions.confirmed_at']);

        foreach ($submissions as $row) {
            $date = $this->toWibDateString($row->confirmed_at);
            if ($date !== null && isset($buckets[$date])) {
                $buckets[$date]['verified']++;
                $buckets[$date]['users'][$row->user_id] = true;
            }
        }

        $trend = [];
        foreach ($buckets as $date => $bucket) {
            $trend[] = [
                'date'         => $date,
                'verified'     => $bucket['verified'],
                'active_users' => count($bucket['users']),
            ];
        }

        return $trend;
    }

    /**
     * Mengambil himpunan tanggal WIB yang memiliki aktivitas terkonfirmasi untuk user tertentu.
     *
     * @return array<string, true>
     */
    private function getUserActiveDates(int $userId, CarbonImmutable $startUtc, CarbonImmutable $endUtc): array
    {
        $activeDates = [];

        $challengeDates = UserChallenge::where('user_id', $userId)
            ->where('status', 'completed')
            ->whereBetween('completed_at', [$startUtc, $endUtc])
            ->pluck('completed_at');

        foreach ($challengeDates as $ts) {
            $date = $this->toWibDateString($ts);
            if ($date !== null) {
                $activeDates[$date] = true;
            }
        }

        $submissionDates = WasteSubmission::where('user_id', $userId)
            ->where('status', 'confirmed')
            ->whereBetween('confirmed_at', [$startUtc, $endUtc])
            ->pluck('confirmed_at');

        foreach ($submissionDates as $ts) {
            $date = $this->toWibDateString($ts);
            if ($date !== null) {
                $activeDates[$date] = true;
            }
        }

        return $activeDates;
    }
}
