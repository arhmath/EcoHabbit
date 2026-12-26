<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdatePasswordRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\Challenge;
use App\Models\PointTransaction;
use App\Models\Redemption;
use App\Models\UserChallenge;
use App\Models\WasteSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'data' => new UserResource($request->user()->load(['level', 'streak'])),
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        if (isset($data['name'])) {
            $data['name'] = trim($data['name']);
        }

        $user->fill(collect($data)->only(['name', 'email'])->all());

        $oldAvatar = $user->avatar_url;
        $shouldDeleteOldAvatar = false;

        if ($request->hasFile('avatar')) {
            $user->avatar_url = $request->file('avatar')->store('avatars', 'public');
            $shouldDeleteOldAvatar = $oldAvatar !== null;
        } elseif ($request->boolean('remove_avatar') || (array_key_exists('avatar_url', $data) && $data['avatar_url'] === null)) {
            $user->avatar_url = null;
            $shouldDeleteOldAvatar = $oldAvatar !== null;
        } elseif (! empty($data['avatar_url'])) {
            $user->avatar_url = $data['avatar_url'];
        }

        $user->save();

        if ($shouldDeleteOldAvatar && $oldAvatar !== $user->avatar_url) {
            $this->deleteAvatar($oldAvatar);
        }

        return response()->json([
            'message' => 'Profil berhasil diperbarui.',
            'data'    => new UserResource($user->load(['level', 'streak'])),
        ]);
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->password = $request->validated()['password'];
        $user->save();

        $current = $user->currentAccessToken();
        $user->tokens()->when($current?->id, fn ($q, $id) => $q->where('id', '!=', $id))->delete();

        return response()->json(['message' => 'Password berhasil diganti.']);
    }

    public function history(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query('page', 1));
        $perPage = 5;
        $userId = $request->user()->id;

        $missions = UserChallenge::with('challenge')
            ->where('user_id', $userId)
            ->where('status', 'completed')
            ->whereNotNull('completed_at')
            ->orderByDesc('completed_at')
            ->get()
            ->map(fn (UserChallenge $uc) => [
                'id'     => 'm-' . $uc->id,
                'type'   => 'mission',
                'title'  => $uc->challenge?->title ?? 'Misi',
                'detail' => 'Misi terverifikasi',
                'xp'     => (int) ($uc->challenge?->xp_reward ?? 0),
                'points' => (int) ($uc->challenge?->point_reward ?? 0),
                'at'     => $uc->completed_at?->toIso8601String() ?? now()->toIso8601String(),
            ]);

        $scans = WasteSubmission::withSum('detections as items_sum', 'quantity')
            ->where('user_id', $userId)
            ->where('status', 'confirmed')
            ->whereNull('challenge_id')
            ->whereNotNull('confirmed_at')
            ->orderByDesc('confirmed_at')
            ->get()
            ->map(fn (WasteSubmission $ws) => [
                'id'     => 's-' . $ws->id,
                'type'   => 'scan',
                'title'  => 'Scan sampah',
                'detail' => ((int) ($ws->items_sum ?? 0)) . ' item terdeteksi',
                'xp'     => (int) $ws->xp_awarded,
                'points' => (int) $ws->points_awarded,
                'at'     => $ws->confirmed_at?->toIso8601String() ?? now()->toIso8601String(),
            ]);

        $merged = $missions->concat($scans)
            ->sortByDesc('at')
            ->values();

        $total = $merged->count();
        $items = $merged->slice(($page - 1) * $perPage, $perPage)->values()->all();

        return response()->json([
            'data' => $items,
            'meta' => [
                'page'     => $page,
                'per_page' => $perPage,
                'total'    => $total,
            ],
        ]);
    }

    public function pointTransactions(Request $request): JsonResponse
    {
        $txs = PointTransaction::where('user_id', $request->user()->id)
            ->where('amount', '!=', 0)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $challengeIds = $txs->where('source_type', 'challenge')->pluck('source_id')->filter()->unique()->all();
        $redemptionIds = $txs->where('source_type', 'redemption')->pluck('source_id')->filter()->unique()->all();

        $challengeTitles = $challengeIds !== []
            ? Challenge::whereIn('id', $challengeIds)->pluck('title', 'id')->all()
            : [];

        $redemptionTitles = $redemptionIds !== []
            ? Redemption::with('reward')->whereIn('id', $redemptionIds)->get()->mapWithKeys(fn (Redemption $r) => [
                $r->id => $r->reward?->title ?? 'Reward',
            ])->all()
            : [];

        $items = $txs->map(function (PointTransaction $tx) use ($challengeTitles, $redemptionTitles) {
            $label = match ($tx->source_type) {
                'challenge'  => 'Misi: ' . ($challengeTitles[$tx->source_id] ?? 'Tantangan'),
                'waste_scan' => 'Scan sampah',
                'redemption' => 'Penukaran: ' . ($redemptionTitles[$tx->source_id] ?? 'Reward'),
                default      => 'Penyesuaian poin',
            };

            return [
                'id'     => (int) $tx->id,
                'label'  => $label,
                'amount' => (int) $tx->amount,
                'at'     => $tx->created_at?->toIso8601String() ?? now()->toIso8601String(),
            ];
        })->values()->all();

        return response()->json(['data' => $items]);
    }

    private function deleteAvatar(?string $path): void
    {
        if ($path && ! str_starts_with($path, 'http://') && ! str_starts_with($path, 'https://') && ! str_starts_with($path, 'data:')) {
            Storage::disk('public')->delete($path);
        }
    }
}
