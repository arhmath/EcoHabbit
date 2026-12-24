<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\Level;
use App\Models\User;
use App\Models\UserChallenge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaderboardAndLevelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Pastikan master data level tersedia untuk setiap skenario test
        Level::insert([
            ['level_number' => 1, 'name' => 'Bibit', 'min_xp' => 0, 'can_create_event' => false],
            ['level_number' => 2, 'name' => 'Tunas', 'min_xp' => 100, 'can_create_event' => false],
        ]);
    }

    public function test_user_dapat_melihat_daftar_level(): void
    {
        $user = User::factory()->create(['level_id' => 1]);
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/levels')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Bibit')
            ->assertJsonPath('data.1.min_xp', 100);
    }

    public function test_leaderboard_all_time_mengurutkan_berdasarkan_total_xp_dan_menandai_me(): void
    {
        $budi = User::factory()->create(['name' => 'Budi', 'total_xp' => 250, 'level_id' => 2]);
        $siti = User::factory()->create(['name' => 'Siti', 'total_xp' => 400, 'level_id' => 2]);
        $admin = User::factory()->create(['name' => 'Admin', 'total_xp' => 9999, 'level_id' => 2]);
        $admin->forceFill(['role' => 'admin'])->save();

        $token = $budi->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/leaderboard?period=all')
            ->assertOk()
            ->assertJsonPath('data.period', 'all')
            ->assertJsonCount(2, 'data.entries') // Admin tidak boleh muncul di leaderboard
            ->assertJsonPath('data.entries.0.name', 'Siti')
            ->assertJsonPath('data.entries.0.rank', 1)
            ->assertJsonPath('data.entries.0.is_me', false)
            ->assertJsonPath('data.entries.1.name', 'Budi')
            ->assertJsonPath('data.entries.1.rank', 2)
            ->assertJsonPath('data.entries.1.is_me', true)
            ->assertJsonPath('data.me.rank', 2);
    }

    public function test_leaderboard_weekly_hanya_menghitung_xp_minggu_ini(): void
    {
        $budi = User::factory()->create(['name' => 'Budi', 'total_xp' => 500, 'level_id' => 2]);
        $siti = User::factory()->create(['name' => 'Siti', 'total_xp' => 120, 'level_id' => 2]);

        $challenge = Challenge::create([
            'level_id'           => 1,
            'title'              => 'Bawa Tumbler',
            'description'        => 'Gunakan botol minum sendiri',
            'target_waste_class' => 'plastik',
            'target_count'       => 1,
            'xp_reward'          => 50,
            'point_reward'       => 20,
            'is_ad_hoc'          => false,
            'is_active'          => true,
            'created_by'         => $budi->id,
        ]);

        // Siti menyelesaikan misi hari ini (+50 XP minggu ini)
        UserChallenge::create([
            'user_id'      => $siti->id,
            'challenge_id' => $challenge->id,
            'progress'     => 1,
            'status'       => 'completed',
            'joined_at'    => now(),
            'completed_at' => now(),
        ]);

        // Budi punya total_xp besar, tapi misinya bulan lalu (0 XP minggu ini)
        UserChallenge::create([
            'user_id'      => $budi->id,
            'challenge_id' => $challenge->id,
            'progress'     => 1,
            'status'       => 'completed',
            'joined_at'    => now()->subMonth(),
            'completed_at' => now()->subMonth(),
        ]);

        $token = $budi->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/leaderboard?period=weekly')
            ->assertOk()
            ->assertJsonPath('data.entries.0.name', 'Siti')
            ->assertJsonPath('data.entries.0.xp', 50)
            ->assertJsonPath('data.entries.1.name', 'Budi')
            ->assertJsonPath('data.entries.1.xp', 0);
    }

    public function test_leaderboard_menolak_parameter_period_tidak_valid(): void
    {
        $user = User::factory()->create(['level_id' => 1]);
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/leaderboard?period=yearly')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['period']);
    }
}