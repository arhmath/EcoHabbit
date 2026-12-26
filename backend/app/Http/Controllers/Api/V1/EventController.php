<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Models\Level;
use App\Services\WasteStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class EventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user()->loadMissing('level');
        [$minLevelNumber, $minLevelXp] = $this->eventMinLevelRequirement();

        $events = Event::with('creator')
            ->where(function ($q) use ($user) {
                $q->where('moderation_status', 'approved')
                    ->orWhere('created_by', $user->id);
            })
            ->orderByDesc('event_date')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => [
                'events'       => EventResource::collection($events)->resolve($request),
                'min_level'    => $minLevelNumber,
                'user_level'   => (int) ($user->level?->level_number ?? 1),
                'min_level_xp' => $minLevelXp,
                'user_xp'      => (int) $user->total_xp,
            ],
        ]);
    }

    public function store(Request $request, WasteStorageService $storage): JsonResponse
    {
        $user = $request->user()->loadMissing('level');
        [$minLevelNumber] = $this->eventMinLevelRequirement();
        $userLevel = (int) ($user->level?->level_number ?? 1);

        if ($user->role !== 'admin' && $userLevel < $minLevelNumber) {
            return response()->json([
                'message' => "Pengajuan event terbuka mulai level {$minLevelNumber}.",
            ], 403);
        }

        $validated = $request->validate([
            'title'       => ['required', 'string', 'min:5', 'max:255'],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'location'    => ['required', 'string', 'min:2', 'max:255'],
            'starts_at'   => ['required', 'date', 'after:now'],
            'ends_at'     => ['required', 'date', 'after:starts_at'],
            'quota'       => ['required', 'integer', 'min:1', 'max:1000'],
            'poster'      => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $posterKey = null;
        if ($request->hasFile('poster')) {
            $posterKey = $storage->storeScanPhoto($request->file('poster'), $user->id, 'event-posters');
        }

        try {
            $event = Event::create([
                'created_by'        => $user->id,
                'title'             => trim($validated['title']),
                'description'       => trim($validated['description']),
                'location'          => trim($validated['location']),
                'event_date'        => $validated['starts_at'],
                'ends_at'           => $validated['ends_at'],
                'capacity'          => (int) $validated['quota'],
                'status'            => 'active',
                'moderation_status' => 'pending',
                'review_note'       => null,
                'poster_key'        => $posterKey,
            ]);
        } catch (\Throwable $e) {
            $storage->delete($posterKey);
            throw $e;
        }

        $event->setRelation('creator', $user);

        return response()->json([
            'message' => 'Event berhasil diajukan dan menunggu peninjauan admin.',
            'data'    => new EventResource($event),
        ], 201);
    }

    public function adminIndex(): AnonymousResourceCollection
    {
        $events = Event::with('creator')
            ->orderByRaw("CASE WHEN moderation_status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('event_date')
            ->orderByDesc('id')
            ->get();

        return EventResource::collection($events);
    }

    public function adminReview(Request $request, Event $event): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'note'     => ['nullable', 'string', 'max:500'],
        ]);

        $note = trim((string) ($validated['note'] ?? ''));
        if ($validated['decision'] === 'rejected' && $note === '') {
            return response()->json([
                'message' => 'Data yang dikirim belum valid.',
                'errors'  => [
                    'note' => ['Alasan penolakan wajib diisi.'],
                ],
            ], 422);
        }

        $event->moderation_status = $validated['decision'];
        $event->status = $validated['decision'] === 'approved' ? 'active' : 'cancelled';
        $event->review_note = $note !== '' ? $note : null;
        $event->reviewed_by = $request->user()->id;
        $event->reviewed_at = now();
        $event->save();

        return response()->json([
            'message' => $validated['decision'] === 'approved' ? 'Event disetujui.' : 'Event ditolak.',
            'data'    => new EventResource($event->load('creator')),
        ]);
    }

    public function adminUpdateStatus(Request $request, Event $event): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['cancelled', 'approved'])],
            'note'   => ['nullable', 'string', 'max:500'],
        ]);

        $event->moderation_status = $validated['status'];
        $event->status = $validated['status'] === 'cancelled' ? 'cancelled' : 'active';
        if (isset($validated['note']) && trim($validated['note']) !== '') {
            $event->review_note = trim($validated['note']);
        }
        $event->reviewed_by = $request->user()->id;
        $event->reviewed_at = now();
        $event->save();

        return response()->json([
            'message' => $validated['status'] === 'cancelled' ? 'Event dibatalkan.' : 'Status event diperbarui.',
            'data'    => new EventResource($event->load('creator')),
        ]);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function eventMinLevelRequirement(): array
    {
        $eligibleLevel = Level::where('can_create_event', true)
            ->orderBy('level_number')
            ->first();

        if ($eligibleLevel) {
            return [(int) $eligibleLevel->level_number, (int) $eligibleLevel->min_xp];
        }

        $fallbackLevel = Level::where('level_number', 3)->first();

        return [3, (int) ($fallbackLevel?->min_xp ?? 300)];
    }
}
