<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\Level;
use App\Models\Reward;
use App\Models\User;
use Database\Seeders\LevelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FullFeaturesContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LevelSeeder::class);
    }

    public function test_alur_waste_logs_1_step_dan_live_detect_sesuai_kontrak_frontend(): void
    {
        Storage::fake('s3');
        Http::fake([
            '*/predict' => Http::response([
                'width'      => 1000,
                'height'     => 500,
                'count'      => 2,
                'detections' => [
                    ['label' => 'plastik', 'class_id' => 1, 'confidence' => 0.88, 'bbox' => ['x1' => 100, 'y1' => 50, 'x2' => 300, 'y2' => 250]],
                    ['label' => 'kardus',  'class_id' => 3, 'confidence' => 0.76, 'bbox' => ['x1' => 400, 'y1' => 100, 'x2' => 800, 'y2' => 400]],
                ],
            ], 200),
        ]);

        $level1Id = Level::where('level_number', 1)->value('id');
        $user = User::factory()->create(['role' => 'user', 'level_id' => $level1Id, 'total_xp' => 0, 'points_balance' => 0]);
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/waste-categories')
            ->assertOk()
            ->assertJsonCount(6, 'data')
            ->assertJsonPath('data.0.code', 'kertas');

        $this->withToken($token)
            ->post('/api/v1/waste-logs/detect', ['frame' => $this->fakeJpeg('frame.jpg')])
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.category', 'plastik')
            ->assertJsonPath('data.0.box', [0.1, 0.1, 0.2, 0.4]);

        $logRes = $this->withToken($token)
            ->post('/api/v1/waste-logs', ['photo' => $this->fakeJpeg('scan.jpg')])
            ->assertCreated()
            ->assertJsonPath('data.total_items', 2)
            ->assertJsonPath('data.daily_bonus', true)
            ->assertJsonPath('data.xp_earned', 45)
            ->assertJsonPath('data.points_earned', 25);

        $this->assertNotEmpty($logRes->json('data.image_url'));
    }

    public function test_submissions_challenge_mendukung_rejected_dan_verified_serta_kuota_harian(): void
    {
        Storage::fake('s3');
        config()->set('services.gemma.api_key', 'fake-key');

        $level1Id = Level::where('level_number', 1)->value('id');
        $admin = User::factory()->create(['role' => 'admin', 'level_id' => $level1Id]);
        $user = User::factory()->create(['role' => 'user', 'level_id' => $level1Id, 'total_xp' => 0, 'points_balance' => 0]);
        $token = $user->createToken('test')->plainTextToken;

        $challenge = Challenge::create([
            'level_id'     => $level1Id,
            'title'        => 'Bawa Tumbler',
            'description'  => 'Gunakan tumbler isi ulang',
            'criteria'     => 'Tumbler terlihat jelas',
            'category'     => 'Konsumsi',
            'verification' => 'photo',
            'daily_quota'  => 1,
            'target_count' => 1,
            'xp_reward'    => 30,
            'point_reward' => 15,
            'is_active'    => true,
            'created_by'   => $admin->id,
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['candidates' => [['content' => ['parts' => [['text' => '{"verified":false,"reason":"Foto terlalu gelap."}']]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => '{"verified":true,"reason":"Tumbler terlihat jelas."}']]]]]], 200),
        ]);

        $this->withToken($token)
            ->post("/api/v1/challenges/{$challenge->id}/submissions", ['photo' => $this->fakeJpeg('dark.jpg')])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'Foto terlalu gelap.');

        $this->withToken($token)
            ->getJson('/api/v1/challenges')
            ->assertOk()
            ->assertJsonPath('data.0.today_status', 'rejected')
            ->assertJsonPath('data.0.quota_left', 1);

        $this->withToken($token)
            ->post("/api/v1/challenges/{$challenge->id}/submissions", ['photo' => $this->fakeJpeg('clear.jpg')])
            ->assertCreated()
            ->assertJsonPath('data.status', 'verified')
            ->assertJsonPath('data.result.xp_earned', 30);

        $this->withToken($token)
            ->post("/api/v1/challenges/{$challenge->id}/submissions", ['photo' => $this->fakeJpeg('extra.jpg')])
            ->assertStatus(429);
    }

    public function test_level_modules_rewards_redemptions_dan_community_events(): void
    {
        $level1 = Level::where('level_number', 1)->firstOrFail();
        $level3 = Level::where('level_number', 3)->firstOrFail();

        $admin = User::factory()->create(['role' => 'admin', 'level_id' => $level3->id]);
        $user = User::factory()->create(['role' => 'user', 'level_id' => $level3->id, 'total_xp' => 350, 'points_balance' => 200]);

        $adminToken = $admin->createToken('admin')->plainTextToken;
        $userToken = $user->createToken('user')->plainTextToken;

        // Modul & refleksi
        $this->withToken($userToken)
            ->getJson('/api/v1/levels/modules')
            ->assertOk()
            ->assertJsonCount(5, 'data');

        $this->withToken($userToken)
            ->putJson('/api/v1/levels/1/reflection', [
                'answers' => [
                    'Masih sering membeli minuman kemasan plastik.',
                    'Ingin hidup lebih ramah lingkungan setiap hari.',
                    'Mulai membawa botol minum sendiri ke kampus.',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.completed', true);

        // Admin tambah reward & user tukar poin
        $this->app['auth']->forgetGuards();
        $rewardRes = $this->withToken($adminToken)
            ->postJson('/api/v1/admin/rewards', [
                'title'        => 'Voucher Kopi Hijau',
                'description'  => 'Satu minuman reguler di Kopi Hijau',
                'terms'        => 'Berlaku satu kali per kode',
                'partner'      => 'Kopi Hijau',
                'type'         => 'voucher',
                'points_price' => 120,
                'stock'        => 1,
                'valid_until'  => '2027-12-31',
                'is_active'    => true,
            ])
            ->assertCreated();

        $rewardId = $rewardRes->json('data.id');

        $this->app['auth']->forgetGuards();
        $this->withToken($userToken)
            ->postJson("/api/v1/rewards/{$rewardId}/redeem")
            ->assertCreated()
            ->assertJsonPath('data.points_spent', 120)
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('users', [
            'id'             => $user->id,
            'points_balance' => 80,
        ]);

        // Stok habis -> 422
        $this->withToken($userToken)
            ->postJson("/api/v1/rewards/{$rewardId}/redeem")
            ->assertStatus(422);

        $this->withToken($userToken)->getJson('/api/v1/me/redemptions')->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($userToken)->getJson('/api/v1/me/point-transactions')->assertOk()->assertJsonCount(1, 'data');

        // User level 3 ajukan event & admin setujui
        $eventRes = $this->withToken($userToken)
            ->postJson('/api/v1/events', [
                'title'       => 'Aksi Bersih Pantai',
                'description' => 'Memungut sampah plastik bersama komunitas akhir pekan.',
                'location'    => 'Pantai Parangtritis',
                'starts_at'   => now()->addDays(7)->toIso8601String(),
                'ends_at'     => now()->addDays(7)->addHours(3)->toIso8601String(),
                'quota'       => 30,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $eventId = $eventRes->json('data.id');

        $this->app['auth']->forgetGuards();
        $this->withToken($adminToken)
            ->patchJson("/api/v1/admin/events/{$eventId}/review", ['decision' => 'rejected', 'note' => ''])
            ->assertStatus(422);

        $this->withToken($adminToken)
            ->patchJson("/api/v1/admin/events/{$eventId}/review", ['decision' => 'approved', 'note' => 'Siap dijalankan'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
    }

    public function test_confirm_scan_menolak_manipulasi_jumlah_item_berlebihan(): void
    {
        Storage::fake('s3');
        Http::fake([
            '*/predict' => Http::response([
                'width'      => 640,
                'height'     => 640,
                'count'      => 1,
                'detections' => [
                    ['label' => 'plastik', 'class_id' => 1, 'confidence' => 0.9, 'bbox' => ['x1' => 10, 'y1' => 10, 'x2' => 200, 'y2' => 200]],
                ],
            ], 200),
        ]);

        $level1 = Level::where('level_number', 1)->firstOrFail();
        $user = User::factory()->create(['role' => 'user', 'level_id' => $level1->id]);
        $token = $user->createToken('test')->plainTextToken;

        $scanRes = $this->withToken($token)
            ->post('/api/v1/scans', ['image' => $this->fakeJpeg('a.jpg')])
            ->assertCreated();

        $subId = $scanRes->json('data.submission_id');

        $this->withToken($token)
            ->postJson("/api/v1/scans/{$subId}/confirm", [
                'items' => [
                    ['waste_class' => 'plastik', 'quantity' => 999],
                ],
            ])
            ->assertStatus(422);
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
