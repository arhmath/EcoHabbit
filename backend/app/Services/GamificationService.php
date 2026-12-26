<?php

namespace App\Services;

use App\Models\Level;
use App\Models\PointTransaction;
use App\Models\Streak;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class GamificationService
{
    public function rewardActivity(
        User $user,
        int $xp,
        int $points,
        string $sourceType,
        ?int $sourceId = null,
        bool $deduplicateBySource = true
    ): array {
        if ($xp < 0 || $points < 0) {
            throw new InvalidArgumentException('XP dan poin reward tidak boleh bernilai negatif.');
        }

        return DB::transaction(function () use ($user, $xp, $points, $sourceType, $sourceId, $deduplicateBySource) {
            $lockedUser = User::with('level')->whereKey($user->id)->lockForUpdate()->firstOrFail();

            // Idempotency check prevents duplicate rewards without mutating existing streak state.
            if ($deduplicateBySource && $sourceId !== null) {
                $alreadyRewarded = PointTransaction::where('user_id', $lockedUser->id)
                    ->where('source_type', $sourceType)
                    ->where('source_id', $sourceId)
                    ->exists();

                if ($alreadyRewarded) {
                    $existingStreak = Streak::where('user_id', $lockedUser->id)->first()
                        ?? new Streak(['current_streak' => 0, 'longest_streak' => 0]);

                    return $this->buildSummary($lockedUser, 0, 0, false, null, $existingStreak);
                }
            }

            [$leveledUp, $newLevel] = $this->applyXpAndLevel($lockedUser, $xp);
            $this->applyPoints($lockedUser, $points, $sourceType, $sourceId, $xp);

            // 4. Simpan ke tabel users cukup 1x query UPDATE
            $lockedUser->save();

            // 5. Perbarui streak harian (WIB)
            $streak = $this->touchStreak($lockedUser);

            return $this->buildSummary($lockedUser, $xp, $points, $leveledUp, $newLevel, $streak);
        });
    }

    /**
     * @return array{0: bool, 1: Level|null}
     */
    private function applyXpAndLevel(User $user, int $xp): array
    {
        $previousLevelNumber = $user->level?->level_number ?? 1;
        $user->total_xp += $xp;

        $targetLevel = Level::where('min_xp', '<=', $user->total_xp)
            ->orderByDesc('level_number')
            ->first();

        $leveledUp = false;
        if ($targetLevel && $targetLevel->id !== $user->level_id) {
            $user->level_id = $targetLevel->id;
            $user->setRelation('level', $targetLevel);
            $leveledUp = $targetLevel->level_number > $previousLevelNumber;
        }

        return [$leveledUp, $leveledUp ? $targetLevel : null];
    }

    private function applyPoints(User $user, int $points, string $sourceType, ?int $sourceId, int $xp = 0): void
    {
        if ($points === 0 && ($xp === 0 || $sourceId === null)) {
            return;
        }

        $user->points_balance += $points;

        PointTransaction::create([
            'user_id'     => $user->id,
            'type'        => 'earn',
            'amount'      => $points,
            'source_type' => $sourceType,
            'source_id'   => $sourceId,
            'created_at'  => now(),
        ]);
    }

    public function touchStreak(User $user): Streak
    {
        $nowWib = CarbonImmutable::now('Asia/Jakarta');
        $todayWib = $nowWib->toDateString();
        $yesterdayWib = $nowWib->subDay()->toDateString();

        $streak = Streak::where('user_id', $user->id)->lockForUpdate()->first();

        if (! $streak) {
            return Streak::create([
                'user_id'            => $user->id,
                'current_streak'     => 1,
                'longest_streak'     => 1,
                'last_activity_date' => $todayWib,
            ]);
        }

        $lastDate = $streak->last_activity_date?->toDateString();

        if ($lastDate === $todayWib) {
            return $streak;
        }

        $streak->current_streak = ($lastDate === $yesterdayWib) ? $streak->current_streak + 1 : 1;
        $streak->longest_streak = max($streak->longest_streak, $streak->current_streak);
        $streak->last_activity_date = $todayWib;
        $streak->save();

        return $streak;
    }

    private function buildSummary(
        User $user,
        int $xpEarned,
        int $pointsEarned,
        bool $leveledUp,
        ?Level $newLevel,
        Streak $streak
    ): array {
        $currentLevelNumber = $user->level?->level_number ?? 1;
        $nextLevelXp = Level::where('level_number', '>', $currentLevelNumber)
            ->orderBy('level_number')
            ->value('min_xp');

        return [
            'xp_earned'      => $xpEarned,
            'points_earned'  => $pointsEarned,
            'total_xp'       => $user->total_xp,
            'next_level_xp'  => $nextLevelXp, // null jika sudah mencapai level maksimal (Level 5)
            'points_balance' => $user->points_balance,
            'leveled_up'     => $leveledUp,
            'new_level'      => $newLevel?->level_number,
            'new_level_name' => $newLevel?->name,
            'current_streak' => $streak->current_streak,
        ];
    }
}