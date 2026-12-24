<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\Level;
use App\Models\Streak;
use App\Models\User;
use App\Models\UserChallenge;
use App\Models\WasteDetection;
use App\Models\WasteSubmission;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Level::insert([
            ['level_number' => 1, 'name' => 'Bibit', 'min_xp' => 0, 'can_create_event' => false],
            ['level_number' => 2, 'name' => 'Tunas', 'min_xp' => 100, 'can_create_event' => false],
            ['level_number' => 3, 'name' => 'Pohon Muda', 'min_xp' => 300, 'can_create_event' => false],
            ['level_number' => 4, 'name' => 'Pohon Rindang', 'min_xp' => 600, 'can_create_event' => true],
            ['level_number' => 5, 'name' => 'Hutan Lestari', 'min_xp' => 1000, 'can_create_event' => true],
        ]);
    }

    public function test_admin_stats_ditolak_tanpa_token_dan_oleh_user_biasa(): void
    {
        $this->getJson('/api/v1/admin/stats')->assertUnauthorized();

        $user = User::factory()->create(['role' => 'user', 'level_id' => 1]);
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/admin/stats')
            ->assertForbidden();
    }

    public function test_admin_stats_mengembalikan_metrik_dan_tren_14_hari_akurat(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Jakarta'));

        $admin = User::factory()->create([
            'role'           => 'admin',
            'level_id'       => 5,
            'points_balance' => 9999, // harus dikecualikan dari metrik user
        ]);
        $user1 = User::factory()->create([
            'role'           => 'user',
            'level_id'       => 1,
            'points_balance' => 150,
        ]);
        $user2 = User::factory()->create([
            'role'           => 'user',
            'level_id'       => 2,
            'points_balance' => 250,
        ]);

        $todayWib = CarbonImmutable::now('Asia/Jakarta');

        // Streak: user1 aktif hari ini, user2 aktif 8 hari lalu (di luar 7d), admin aktif hari ini (dikecualikan)
        Streak::create([
            'user_id'            => $user1->id,
            'current_streak'     => 3,
            'longest_streak'     => 5,
            'last_activity_date' => $todayWib->toDateString(),
        ]);
        Streak::create([
            'user_id'            => $user2->id,
            'current_streak'     => 1,
            'longest_streak'     => 2,
            'last_activity_date' => $todayWib->subDays(8)->toDateString(),
        ]);
        Streak::create([
            'user_id'            => $admin->id,
            'current_streak'     => 10,
            'longest_streak'     => 10,
            'last_activity_date' => $todayWib->toDateString(),
        ]);

        $challenge = Challenge::create([
            'level_id'           => 1,
            'title'              => 'Bawa Tumbler',
            'description'        => 'Kurangi botol plastik',
            'target_waste_class' => null,
            'target_count'       => 1,
            'xp_reward'          => 50,
            'point_reward'       => 20,
            'is_ad_hoc'          => false,
            'is_active'          => true,
            'created_by'         => $admin->id,
        ]);

        // user1 & user2 menyelesaikan challenge hari ini (WIB)
        UserChallenge::create([
            'user_id'      => $user1->id,
            'challenge_id' => $challenge->id,
            'progress'     => 1,
            'status'       => 'completed',
            'joined_at'    => $todayWib->subHour()->utc(),
            'completed_at' => $todayWib->subMinutes(30)->utc(),
        ]);
        UserChallenge::create([
            'user_id'      => $user2->id,
            'challenge_id' => $challenge->id,
            'progress'     => 0,
            'status'       => 'joined', // belum selesai, tidak dihitung
            'joined_at'    => $todayWib->subHour()->utc(),
        ]);

        // Waste submissions: user1 confirmed hari ini, user2 confirmed 2 hari lalu, user2 pending (tidak dihitung)
        $sub1 = WasteSubmission::create([
            'user_id'        => $user1->id,
            'challenge_id'   => null,
            'image_key'      => 'scans/1.jpg',
            'status'         => 'confirmed',
            'xp_awarded'     => 30,
            'points_awarded' => 15,
            'submitted_at'   => $todayWib->subMinutes(20)->utc(),
            'confirmed_at'   => $todayWib->subMinutes(10)->utc(),
        ]);
        WasteDetection::create(['submission_id' => $sub1->id, 'waste_class' => 'plastik', 'quantity' => 4]);
        WasteDetection::create(['submission_id' => $sub1->id, 'waste_class' => 'kertas', 'quantity' => 2]);

        $sub2 = WasteSubmission::create([
            'user_id'        => $user2->id,
            'challenge_id'   => null,
            'image_key'      => 'scans/2.jpg',
            'status'         => 'confirmed',
            'xp_awarded'     => 25,
            'points_awarded' => 10,
            'submitted_at'   => $todayWib->subDays(2)->utc(),
            'confirmed_at'   => $todayWib->subDays(2)->utc(),
        ]);
        WasteDetection::create(['submission_id' => $sub2->id, 'waste_class' => 'organik', 'quantity' => 5]);

        $subPending = WasteSubmission::create([
            'user_id'      => $user2->id,
            'challenge_id' => null,
            'image_key'    => 'scans/3.jpg',
            'status'       => 'pending',
            'submitted_at' => $todayWib->utc(),
        ]);
        WasteDetection::create(['submission_id' => $subPending->id, 'waste_class' => 'kaca', 'quantity' => 99]);

        // Redemptions: issued + used dihitung, cancelled dikecualikan
        $rewardId = DB::table('rewards')->insertGetId([
            'title'      => 'Voucher Kopi',
            'type'       => 'voucher',
            'point_cost' => 100,
            'stock'      => 10,
            'is_active'  => true,
            'created_by' => $admin->id,
        ]);
        DB::table('redemptions')->insert([
            [
                'user_id'      => $user1->id,
                'reward_id'    => $rewardId,
                'points_spent' => 100,
                'code'         => 'ECO-001',
                'status'       => 'issued',
                'redeemed_at'  => $todayWib->utc(),
            ],
            [
                'user_id'      => $user2->id,
                'reward_id'    => $rewardId,
                'points_spent' => 200,
                'code'         => 'ECO-002',
                'status'       => 'used',
                'redeemed_at'  => $todayWib->utc(),
            ],
            [
                'user_id'      => $user1->id,
                'reward_id'    => $rewardId,
                'points_spent' => 500,
                'code'         => 'ECO-003',
                'status'       => 'cancelled',
                'redeemed_at'  => $todayWib->utc(),
            ],
        ]);

        $adminToken = $admin->createToken('admin')->plainTextToken;
        $response = $this->withToken($adminToken)->getJson('/api/v1/admin/stats');

        $response->assertOk()
            ->assertJsonPath('data.total_users', 2)
            ->assertJsonPath('data.active_users_7d', 1)
            ->assertJsonPath('data.missions_verified', 3) // 1 completed challenge + 2 confirmed submissions
            ->assertJsonPath('data.points_circulating', 400)
            ->assertJsonPath('data.points_redeemed', 300)
            ->assertJsonPath('data.events_pending', 0)
            ->assertJsonPath('data.pending_events', [])
            ->assertJsonCount(14, 'data.trend')
            ->assertJsonCount(6, 'data.waste_by_category')
            ->assertJsonPath('data.waste_by_category', [
                ['category' => 'kertas', 'quantity' => 2],
                ['category' => 'plastik', 'quantity' => 4],
                ['category' => 'kaca', 'quantity' => 0],
                ['category' => 'kardus', 'quantity' => 0],
                ['category' => 'organik', 'quantity' => 5],
                ['category' => 'lainnya', 'quantity' => 0],
            ]);

        // Cek elemen terakhir trend (hari ini): 1 challenge + 1 submission = 2 verified, 1 active_user (user1)
        $trend = $response->json('data.trend');
        $lastDay = end($trend);
        $this->assertSame($todayWib->toDateString(), $lastDay['date']);
        $this->assertSame(2, $lastDay['verified']);
        $this->assertSame(1, $lastDay['active_users']);

        // Cek 2 hari lalu: 1 submission oleh user2
        $twoDaysAgo = $trend[11];
        $this->assertSame($todayWib->subDays(2)->toDateString(), $twoDaysAgo['date']);
        $this->assertSame(1, $twoDaysAgo['verified']);
        $this->assertSame(1, $twoDaysAgo['active_users']);

        CarbonImmutable::setTestNow();
    }

    public function test_dashboard_summary_dan_activity_ditolak_tanpa_token(): void
    {
        $this->getJson('/api/v1/dashboard/summary')->assertUnauthorized();
        $this->getJson('/api/v1/dashboard/activity')->assertUnauthorized();
    }

    public function test_dashboard_summary_mengembalikan_profil_level_streak_misi_dan_totals(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 01:30:00', 'Asia/Jakarta'));

        $admin = User::factory()->create(['role' => 'admin', 'level_id' => 5]);
        $user = User::factory()->create([
            'role'           => 'user',
            'level_id'       => 2,
            'total_xp'       => 180,
            'points_balance' => 75,
        ]);

        $todayWib = CarbonImmutable::now('Asia/Jakarta');

        Streak::create([
            'user_id'            => $user->id,
            'current_streak'     => 2,
            'longest_streak'     => 4,
            'last_activity_date' => $todayWib->toDateString(),
        ]);

        // Misi level 1 (terbuka) dan level 3 (terkunci untuk user level 2)
        $challengeLvl1 = Challenge::create([
            'level_id'     => 1,
            'title'        => 'Misi Level 1',
            'xp_reward'    => 40,
            'point_reward' => 10,
            'is_active'    => true,
            'created_by'   => $admin->id,
        ]);
        Challenge::create([
            'level_id'     => 3,
            'title'        => 'Misi Level 3',
            'xp_reward'    => 100,
            'point_reward' => 50,
            'is_active'    => true,
            'created_by'   => $admin->id,
        ]);

        UserChallenge::create([
            'user_id'      => $user->id,
            'challenge_id' => $challengeLvl1->id,
            'progress'     => 1,
            'status'       => 'completed',
            'joined_at'    => $todayWib->subMinutes(30)->utc(),
            'completed_at' => $todayWib->subMinutes(15)->utc(), // 01:15 WIB = masih 2026-12-07 WIB meski UTC 2026-12-06 18:15!
        ]);

        // Scan terkait misi (challenge_id != null) & scan bebas (challenge_id == null)
        $subMission = WasteSubmission::create([
            'user_id'        => $user->id,
            'challenge_id'   => $challengeLvl1->id,
            'image_key'      => 'scans/m1.jpg',
            'status'         => 'confirmed',
            'xp_awarded'     => 20,
            'points_awarded' => 10,
            'submitted_at'   => $todayWib->subDays(3)->utc(),
            'confirmed_at'   => $todayWib->subDays(3)->utc(),
        ]);
        WasteDetection::create(['submission_id' => $subMission->id, 'waste_class' => 'kardus', 'quantity' => 3]);

        $subFree = WasteSubmission::create([
            'user_id'        => $user->id,
            'challenge_id'   => null,
            'image_key'      => 'scans/free.jpg',
            'status'         => 'confirmed',
            'xp_awarded'     => 15,
            'points_awarded' => 5,
            'submitted_at'   => $todayWib->subDays(1)->utc(),
            'confirmed_at'   => $todayWib->subDays(1)->utc(),
        ]);
        WasteDetection::create(['submission_id' => $subFree->id, 'waste_class' => 'kaca', 'quantity' => 2]);

        $token = $user->createToken('test')->plainTextToken;
        $response = $this->withToken($token)->getJson('/api/v1/dashboard/summary');

        $response->assertOk()
            ->assertJsonPath('data.profile.level', 2)
            ->assertJsonPath('data.profile.level_name', 'Tunas')
            ->assertJsonPath('data.profile.xp', 180)
            ->assertJsonPath('data.profile.level_min_xp', 100)
            ->assertJsonPath('data.profile.next_level_xp', 300)
            ->assertJsonPath('data.profile.points', 75)
            ->assertJsonPath('data.profile.streak_current', 2)
            ->assertJsonPath('data.profile.streak_longest', 4)
            ->assertJsonPath('data.profile.active_today', true)
            ->assertJsonCount(1, 'data.missions_today')
            ->assertJsonPath('data.missions_today.0.title', 'Misi Level 1')
            ->assertJsonCount(7, 'data.streak_week')
            ->assertJsonPath('data.totals.missions_verified', 1) // hanya hitung user_challenge completed (hindari double counting)
            ->assertJsonPath('data.totals.waste_items', 5); // 3 kardus + 2 kaca

        $streakWeek = $response->json('data.streak_week');
        $this->assertTrue($streakWeek[6]['active']); // hari ini (2026-12-07 WIB)
        $this->assertTrue($streakWeek[5]['active']); // kemarin
        $this->assertFalse($streakWeek[4]['active']); // 2 hari lalu
        $this->assertTrue($streakWeek[3]['active']); // 3 hari lalu

        // Uji Level 5 memiliki next_level_xp = null
        $user->forceFill(['level_id' => 5, 'total_xp' => 1200])->save();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson('/api/v1/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('data.profile.level', 5)
            ->assertJsonPath('data.profile.next_level_xp', null);

        CarbonImmutable::setTestNow();
    }

    public function test_dashboard_activity_mengembalikan_grafik_xp_dan_kategori_sampah(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 12:00:00', 'Asia/Jakarta'));

        $admin = User::factory()->create(['role' => 'admin', 'level_id' => 5]);
        $user = User::factory()->create(['role' => 'user', 'level_id' => 1]);
        $todayWib = CarbonImmutable::now('Asia/Jakarta');

        $challenge = Challenge::create([
            'level_id'     => 1,
            'title'        => 'Kompos Harian',
            'xp_reward'    => 60,
            'point_reward' => 20,
            'is_active'    => true,
            'created_by'   => $admin->id,
        ]);

        // Hari ini: 60 XP dari challenge + 25 XP dari scan = 85 XP
        UserChallenge::create([
            'user_id'      => $user->id,
            'challenge_id' => $challenge->id,
            'progress'     => 1,
            'status'       => 'completed',
            'joined_at'    => $todayWib->subHour()->utc(),
            'completed_at' => $todayWib->subMinutes(20)->utc(),
        ]);

        $subToday = WasteSubmission::create([
            'user_id'        => $user->id,
            'challenge_id'   => null,
            'image_key'      => 'scans/a1.jpg',
            'status'         => 'confirmed',
            'xp_awarded'     => 25,
            'points_awarded' => 10,
            'submitted_at'   => $todayWib->subMinutes(15)->utc(),
            'confirmed_at'   => $todayWib->subMinutes(10)->utc(),
        ]);
        WasteDetection::create(['submission_id' => $subToday->id, 'waste_class' => 'plastik', 'quantity' => 3]);
        WasteDetection::create(['submission_id' => $subToday->id, 'waste_class' => 'organik', 'quantity' => 2]);

        // 10 hari lalu (di luar range 7d, tapi di dalam range 14d)
        $subOld = WasteSubmission::create([
            'user_id'        => $user->id,
            'challenge_id'   => null,
            'image_key'      => 'scans/old.jpg',
            'status'         => 'confirmed',
            'xp_awarded'     => 40,
            'points_awarded' => 15,
            'submitted_at'   => $todayWib->subDays(10)->utc(),
            'confirmed_at'   => $todayWib->subDays(10)->utc(),
        ]);
        WasteDetection::create(['submission_id' => $subOld->id, 'waste_class' => 'lainnya', 'quantity' => 7]);

        $token = $user->createToken('test')->plainTextToken;

        $res7d = $this->withToken($token)->getJson('/api/v1/dashboard/activity');
        $res7d->assertOk()
            ->assertJsonCount(7, 'data.xp_by_day')
            ->assertJsonPath('data.waste_by_category', [
                ['category' => 'kertas', 'quantity' => 0],
                ['category' => 'plastik', 'quantity' => 3],
                ['category' => 'kaca', 'quantity' => 0],
                ['category' => 'kardus', 'quantity' => 0],
                ['category' => 'organik', 'quantity' => 2],
                ['category' => 'lainnya', 'quantity' => 0],
            ]);

        $xp7d = $res7d->json('data.xp_by_day');
        $this->assertSame($todayWib->toDateString(), $xp7d[6]['date']);
        $this->assertSame(85, $xp7d[6]['xp']);

        // Range 14d harus menyertakan transaksi 10 hari lalu
        $res14d = $this->withToken($token)->getJson('/api/v1/dashboard/activity?range=14d');
        $res14d->assertOk()
            ->assertJsonCount(14, 'data.xp_by_day')
            ->assertJsonPath('data.waste_by_category.5', ['category' => 'lainnya', 'quantity' => 7]);

        // Range tidak valid harus ditolak 422
        $this->withToken($token)
            ->getJson('/api/v1/dashboard/activity?range=99d')
            ->assertUnprocessable();

        CarbonImmutable::setTestNow();
    }
}
