<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\Level;
use App\Models\User;
use App\Models\WasteSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WasteScanAndChallengeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Level::insert([
            ['level_number' => 1, 'name' => 'Bibit', 'min_xp' => 0, 'can_create_event' => false],
            ['level_number' => 2, 'name' => 'Tunas', 'min_xp' => 100, 'can_create_event' => false],
        ]);
    }

    public function test_upload_dan_konfirmasi_scan_dengan_koreksi_menyelesaikan_misi_yolo(): void
    {
        Storage::fake('s3');
        Http::fake([
            '*/predict' => Http::response([
                'width'      => 1000,
                'height'     => 1000,
                'count'      => 1,
                'detections' => [
                    [
                        'label'      => 'kertas',
                        'class_id'   => 0,
                        'confidence' => 0.85,
                        'bbox'       => ['x1' => 100.0, 'y1' => 100.0, 'x2' => 400.0, 'y2' => 400.0],
                    ],
                ],
            ], 200),
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'level_id' => 2]);
        $user = User::factory()->create(['role' => 'user', 'level_id' => 1, 'total_xp' => 0, 'points_balance' => 0]);
        $token = $user->createToken('test')->plainTextToken;

        $yoloChallenge = Challenge::create([
            'level_id'           => 1,
            'title'              => 'Kumpulkan 2 Plastik',
            'description'        => 'Scan 2 botol plastik',
            'category'           => 'Sampah',
            'criteria'           => 'Scan plastik dengan kamera',
            'verification'       => 'yolo',
            'daily_quota'        => 1,
            'target_waste_class' => 'plastik',
            'target_count'       => 2,
            'xp_reward'          => 60,
            'point_reward'       => 25,
            'is_ad_hoc'          => false,
            'is_active'          => true,
            'created_by'         => $admin->id,
        ]);

        $this->withToken($token)->postJson("/api/v1/challenges/{$yoloChallenge->id}/join")->assertCreated();

        // 1. Upload foto scan -> pending + waste_detections
        $photo = $this->fakeJpeg('sampah.jpg');
        $scanRes = $this->withToken($token)
            ->post('/api/v1/scans', ['image' => $photo])
            ->assertCreated()
            ->assertJsonPath('data.detections.0.waste_class', 'kertas');

        $submissionId = $scanRes->json('data.submission_id');
        $submission = WasteSubmission::findOrFail($submissionId);

        $this->assertSame('pending', $submission->status);
        Storage::disk('s3')->assertExists($submission->image_key);
        $this->assertDatabaseHas('waste_detections', [
            'submission_id' => $submissionId,
            'waste_class'   => 'kertas',
            'quantity'      => 1,
            'is_corrected'  => false,
        ]);

        // 2. Konfirmasi scan dengan koreksi menjadi 2 plastik -> XP/poin + streak + misi YOLO selesai
        $confirmRes = $this->withToken($token)
            ->postJson("/api/v1/scans/{$submissionId}/confirm", [
                'items' => [
                    ['waste_class' => 'plastik', 'quantity' => 2, 'is_corrected' => true],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.total_items', 2)
            ->assertJsonPath('data.daily_bonus', true)
            ->assertJsonPath('data.completed_challenges.0.challenge_id', $yoloChallenge->id);

        $this->assertDatabaseHas('waste_submissions', [
            'id'     => $submissionId,
            'status' => 'confirmed',
        ]);
        $this->assertDatabaseHas('waste_detections', [
            'submission_id' => $submissionId,
            'waste_class'   => 'plastik',
            'quantity'      => 2,
            'is_corrected'  => true,
        ]);
        $this->assertDatabaseHas('user_challenges', [
            'user_id'      => $user->id,
            'challenge_id' => $yoloChallenge->id,
            'progress'     => 2,
            'status'       => 'completed',
        ]);

        $user->refresh();
        // 2 item * 10 XP + 25 daily bonus + 60 challenge reward = 105 XP (naik ke Level 2)
        $this->assertSame(105, $user->total_xp);
        // 2 item * 5 pts + 15 daily bonus + 25 challenge reward = 50 pts
        $this->assertSame(50, $user->points_balance);
        $this->assertSame(1, $user->streak->current_streak);
        $this->assertNotEmpty($confirmRes->json('data.reward'));
    }

    public function test_konfirmasi_scan_tanpa_koreksi_mempertahankan_confidence_yolo(): void
    {
        Storage::fake('s3');
        Http::fake([
            '*/predict' => Http::response([
                'width'      => 1000,
                'height'     => 1000,
                'count'      => 2,
                'detections' => [
                    [
                        'label'      => 'plastik',
                        'class_id'   => 1,
                        'confidence' => 0.9123,
                        'bbox'       => ['x1' => 100.0, 'y1' => 100.0, 'x2' => 500.0, 'y2' => 500.0],
                    ],
                    [
                        'label'      => 'plastik',
                        'class_id'   => 1,
                        'confidence' => 0.9123,
                        'bbox'       => ['x1' => 520.0, 'y1' => 120.0, 'x2' => 820.0, 'y2' => 520.0],
                    ],
                ],
            ], 200),
        ]);

        $user = User::factory()->create(['role' => 'user', 'level_id' => 1]);
        $token = $user->createToken('test')->plainTextToken;

        $scanRes = $this->withToken($token)
            ->post('/api/v1/scans', ['image' => $this->fakeJpeg('botol.jpg')])
            ->assertCreated();

        $submissionId = $scanRes->json('data.submission_id');

        $this->withToken($token)
            ->postJson("/api/v1/scans/{$submissionId}/confirm", [
                'items' => [
                    ['waste_class' => 'plastik', 'quantity' => 2, 'is_corrected' => false],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('waste_detections', [
            'submission_id' => $submissionId,
            'waste_class'   => 'plastik',
            'quantity'      => 2,
            'confidence'    => 0.9123,
            'is_corrected'  => false,
        ]);
    }

    public function test_verifikasi_foto_misi_kebiasaan_via_gemma_4(): void
    {
        Storage::fake('s3');
        config()->set('services.gemma.api_key', 'fake-gemini-key');

        $admin = User::factory()->create(['role' => 'admin', 'level_id' => 2]);
        $user = User::factory()->create(['role' => 'user', 'level_id' => 1, 'total_xp' => 0, 'points_balance' => 0]);
        $token = $user->createToken('test')->plainTextToken;

        $habitChallenge = Challenge::create([
            'level_id'     => 1,
            'title'        => 'Bawa Tumbler Sendiri',
            'description'  => 'Gunakan tumbler pribadi hari ini',
            'category'     => 'Konsumsi',
            'criteria'     => 'Foto tumbler milikmu terlihat jelas',
            'verification' => 'photo',
            'daily_quota'  => 1,
            'target_count' => 1,
            'xp_reward'    => 30,
            'point_reward' => 15,
            'is_active'    => true,
            'created_by'   => $admin->id,
        ]);

        $this->withToken($token)->postJson("/api/v1/challenges/{$habitChallenge->id}/join")->assertCreated();

        // 1. Gemma 4 menolak foto -> 422, 2. Gemma 4 menyetujui foto -> 200
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => json_encode(['verified' => false, 'reason' => 'Foto tidak menampilkan tumbler.'])]]],
                    ]],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => json_encode(['verified' => true, 'reason' => 'Tumbler terlihat jelas.'])]]],
                    ]],
                ], 200),
        ]);

        $badPhoto = $this->fakeJpeg('blur.jpg');
        $this->withToken($token)
            ->post("/api/v1/challenges/{$habitChallenge->id}/complete", ['photo' => $badPhoto], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'Foto tidak menampilkan tumbler.');

        $this->assertDatabaseHas('user_challenges', [
            'user_id'      => $user->id,
            'challenge_id' => $habitChallenge->id,
            'status'       => 'joined',
        ]);

        $goodPhoto = $this->fakeJpeg('tumbler.jpg');
        $this->withToken($token)
            ->post("/api/v1/challenges/{$habitChallenge->id}/complete", ['photo' => $goodPhoto], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.reward.xp_earned', 30)
            ->assertJsonPath('data.reward.points_earned', 15);
    }

    public function test_admin_crud_tantangan_dan_nonaktifkan_user_memblokir_login(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'level_id' => 2]);
        $adminToken = $admin->createToken('admin')->plainTextToken;

        $user = User::factory()->create([
            'role'      => 'user',
            'level_id'  => 1,
            'email'     => 'andi@example.com',
            'password'  => 'Rahasia123',
            'is_active' => true,
        ]);

        // 1. Admin buat tantangan YOLO
        $createRes = $this->withToken($adminToken)
            ->postJson('/api/v1/admin/challenges', [
                'title'              => 'Pilah 3 Botol Kaca',
                'description'        => 'Kumpulkan botol kaca bekas',
                'category'           => 'Sampah',
                'criteria'           => 'Scan 3 botol kaca',
                'type'               => 'daily',
                'level_required'     => 1,
                'verification'       => 'yolo',
                'daily_quota'        => 1,
                'target_waste_class' => 'kaca',
                'target_count'       => 3,
                'xp_reward'          => 50,
                'points_reward'      => 20,
                'is_active'          => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.verification', 'yolo')
            ->assertJsonPath('data.target_waste_class', 'kaca')
            ->assertJsonPath('data.target_count', 3);

        $challengeId = $createRes->json('data.id');

        // 2. Toggle nonaktif tantangan
        $this->withToken($adminToken)
            ->patchJson("/api/v1/admin/challenges/{$challengeId}/toggle", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        // 3. Monitoring user & nonaktifkan user
        $this->withToken($adminToken)
            ->getJson('/api/v1/admin/users?search=andi')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'andi@example.com');

        $this->withToken($adminToken)
            ->patchJson("/api/v1/admin/users/{$user->id}/status", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        // 4. User nonaktif ditolak login (403)
        $this->postJson('/api/v1/login', [
            'email'    => 'andi@example.com',
            'password' => 'Rahasia123',
        ])->assertStatus(403);
    }

    private function fakeJpeg(string $name): UploadedFile
    {
        $jpeg = base64_decode(
            '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/'
            . '2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/'
            . 'wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAv/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFQEBAQAAAAAAAAAAAAAAAAAAAAX/'
            . 'xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIRAxEAPwCdABmX/9k='
        );

        return UploadedFile::fake()->createWithContent($name, $jpeg);
    }
}
