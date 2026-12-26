<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RedemptionResource;
use App\Http\Resources\RewardResource;
use App\Models\PointTransaction;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RewardController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $rewards = Reward::where('is_active', true)
            ->orderBy('point_cost')
            ->orderBy('id')
            ->get();

        return RewardResource::collection($rewards);
    }

    public function show(Reward $reward): JsonResponse
    {
        if (! $reward->is_active) {
            return response()->json(['message' => 'Reward tidak ditemukan.'], 404);
        }

        return response()->json([
            'data' => new RewardResource($reward),
        ]);
    }

    public function redeem(Request $request, Reward $reward): JsonResponse
    {
        $user = $request->user();
        $idempotencyKey = $request->header('Idempotency-Key');
        if (is_string($idempotencyKey)) {
            $idempotencyKey = substr(trim($idempotencyKey), 0, 64) ?: null;
        } else {
            $idempotencyKey = null;
        }

        $result = DB::transaction(function () use ($user, $reward, $idempotencyKey) {
            // Lock reward then user; no other transaction locks rewards, avoiding lock-order cycles.
            $lockedReward = Reward::whereKey($reward->id)->lockForUpdate()->firstOrFail();
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($idempotencyKey !== null) {
                $existing = Redemption::with('reward')
                    ->where('user_id', $lockedUser->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing) {
                    return ['ok' => true, 'redemption' => $existing];
                }
            }

            if (! $lockedReward->is_active) {
                return ['ok' => false, 'status' => 404, 'message' => 'Reward tidak ditemukan.'];
            }

            $todayWib = CarbonImmutable::now('Asia/Jakarta')->toDateString();
            if ($lockedReward->valid_until && $lockedReward->valid_until->format('Y-m-d') < $todayWib) {
                return ['ok' => false, 'status' => 422, 'message' => 'Masa berlaku reward ini sudah berakhir.'];
            }

            if ($lockedReward->stock <= 0) {
                return ['ok' => false, 'status' => 422, 'message' => 'Stok reward ini sudah habis.'];
            }

            $cost = (int) $lockedReward->point_cost;
            if ((int) $lockedUser->points_balance < $cost) {
                return ['ok' => false, 'status' => 422, 'message' => 'Poinmu belum cukup untuk menukar reward ini.'];
            }

            $lockedReward->stock -= 1;
            $lockedReward->save();

            $lockedUser->points_balance -= $cost;
            $lockedUser->save();

            $code = $this->generateUniqueCode();

            $redemption = Redemption::create([
                'user_id'         => $lockedUser->id,
                'reward_id'       => $lockedReward->id,
                'points_spent'    => $cost,
                'code'            => $code,
                'status'          => 'issued',
                'redeemed_at'     => now(),
                'idempotency_key' => $idempotencyKey,
            ]);

            PointTransaction::create([
                'user_id'     => $lockedUser->id,
                'type'        => 'redeem',
                'amount'      => -$cost,
                'source_type' => 'redemption',
                'source_id'   => $redemption->id,
                'created_at'  => now(),
            ]);

            $redemption->setRelation('reward', $lockedReward);

            return ['ok' => true, 'redemption' => $redemption];
        });

        if (! $result['ok']) {
            return response()->json(['message' => $result['message']], $result['status']);
        }

        return response()->json([
            'message' => 'Penukaran reward berhasil.',
            'data'    => new RedemptionResource($result['redemption']),
        ], 201);
    }

    public function myRedemptions(Request $request): AnonymousResourceCollection
    {
        $redemptions = Redemption::with('reward')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('redeemed_at')
            ->orderByDesc('id')
            ->get();

        return RedemptionResource::collection($redemptions);
    }

    public function adminIndex(): AnonymousResourceCollection
    {
        $rewards = Reward::orderByDesc('id')->get();

        return RewardResource::collection($rewards);
    }

    public function adminStore(Request $request): JsonResponse
    {
        $data = $this->validateReward($request);
        $data['created_by'] = $request->user()->id;

        $reward = Reward::create($data);

        return response()->json([
            'message' => 'Reward berhasil ditambahkan.',
            'data'    => new RewardResource($reward),
        ], 201);
    }

    public function adminUpdate(Request $request, Reward $reward): JsonResponse
    {
        $data = $this->validateReward($request, $reward);
        $reward->update($data);

        return response()->json([
            'message' => 'Reward berhasil diperbarui.',
            'data'    => new RewardResource($reward),
        ]);
    }

    public function adminRedemptions(): AnonymousResourceCollection
    {
        $redemptions = Redemption::with(['reward', 'user'])
            ->orderByDesc('redeemed_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return RedemptionResource::collection($redemptions);
    }

    private function validateReward(Request $request, ?Reward $existing = null): array
    {
        $validated = $request->validate([
            'title'        => ['required', 'string', 'min:3', 'max:255'],
            'description'  => ['nullable', 'string', 'max:1000'],
            'terms'        => ['nullable', 'string', 'max:1000'],
            'partner'      => ['nullable', 'string', 'max:150'],
            'type'         => ['required', Rule::in(['voucher', 'merchandise', 'donasi', 'reward'])],
            'points_price' => ['required_without:point_cost', 'integer', 'min:1', 'max:1000000'],
            'point_cost'   => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'stock'        => ['required', 'integer', 'min:0', 'max:1000000'],
            'valid_until'  => ['nullable', 'date'],
            'is_active'    => ['nullable', 'boolean'],
        ]);

        $rawCategory = $validated['type'];
        $rewardCategory = $rawCategory === 'reward' ? 'merchandise' : $rawCategory;
        $legacyEnumType = $rewardCategory === 'voucher' ? 'voucher' : 'reward';

        $isActive = array_key_exists('is_active', $validated) && $validated['is_active'] !== null
            ? (bool) $validated['is_active']
            : (bool) ($existing?->is_active ?? true);

        return [
            'title'           => trim($validated['title']),
            'description'     => trim((string) ($validated['description'] ?? '')),
            'terms'           => trim((string) ($validated['terms'] ?? '')),
            'partner'         => trim((string) ($validated['partner'] ?? 'EcoHabbit')) ?: 'EcoHabbit',
            'type'            => $legacyEnumType,
            'reward_category' => $rewardCategory,
            'point_cost'      => (int) ($validated['points_price'] ?? $validated['point_cost']),
            'stock'           => (int) $validated['stock'],
            'valid_until'     => $validated['valid_until'] ?? ($existing?->valid_until?->format('Y-m-d')),
            'is_active'       => $isActive,
        ];
    }

    private function generateUniqueCode(): string
    {
        for ($i = 0; $i < 10; $i++) {
            $code = sprintf(
                'ECO-%s-%s',
                strtoupper(Str::random(4)),
                strtoupper(Str::random(4))
            );
            if (! Redemption::where('code', $code)->exists()) {
                return $code;
            }
        }

        return 'ECO-' . strtoupper(Str::random(10));
    }
}
