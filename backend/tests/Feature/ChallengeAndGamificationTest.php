<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\Level;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChallengeAndGamificationTest extends TestCase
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

    public function test_user_dapat_melihat_join_dan_menyelesaikan_misi_serta_naik_level(): void
    {
        $creator = User::factory()->create(['level_id' => 1]);
        $user = User::factory()->create(['level_id' => 1, 'total_xp' => 0, 'points_balance' => 0]);
        $token = $user->createToken('test')->plainTextToken;

        $challenge = Challenge::create([
            'level_id'           => 1,
            'title'              => 'Bawa Tumbler Pribadi',
            'description'        => 'Hindari botol plastik sekali pakai',
            'verification'       => 'none',
            'target_waste_class' => null,
            'target_count'       => 1,
            'xp_reward'          => 120,
            'point_reward'       => 30,
            'is_ad_hoc'          => false,
            'is_active'          => true,
            'created_by'         => $creator->id,
        ]);

        // 1. Lihat daftar misi
        $this->withToken($token)
            ->getJson('/api/v1/challenges')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_progress', null);

        // 2. Join misi
        $this->withToken($token)
            ->postJson("/api/v1/challenges/{$challenge->id}/join")
            ->assertCreated()
            ->assertJsonPath('data.status', 'joined');

        // 3. Complete misi -> memicu GamificationService (naik ke Level 2, +30 poin, streak = 1)
        $this->withToken($token)
            ->postJson("/api/v1/challenges/{$challenge->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.reward.xp_earned', 120)
            ->assertJsonPath('data.reward.points_earned', 30)
            ->assertJsonPath('data.reward.leveled_up', true)
            ->assertJsonPath('data.reward.new_level', 2)
            ->assertJsonPath('data.reward.current_streak', 1);

        // 4. Pastikan database tercatat akurat
        $this->assertDatabaseHas('users', [
            'id'             => $user->id,
            'level_id'       => 2,
            'total_xp'       => 120,
            'points_balance' => 30,
        ]);

        $this->assertDatabaseHas('point_transactions', [
            'user_id'     => $user->id,
            'type'        => 'earn',
            'amount'      => 30,
            'source_type' => 'challenge',
            'source_id'   => $challenge->id,
        ]);

        // 5. Klaim ulang misi yang sama harus ditolak (409 Conflict)
        $this->withToken($token)
            ->postJson("/api/v1/challenges/{$challenge->id}/complete")
            ->assertStatus(409);
    }

    public function test_misi_kategori_sampah_tidak_bisa_diselesaikan_manual(): void
    {
        $user = User::factory()->create(['level_id' => 1]);
        $token = $user->createToken('test')->plainTextToken;

        $scanChallenge = Challenge::create([
            'level_id'           => 1,
            'title'              => 'Kumpulkan 3 Plastik',
            'description'        => 'Scan 3 botol plastik',
            'target_waste_class' => 'plastik',
            'target_count'       => 3,
            'xp_reward'          => 50,
            'point_reward'       => 20,
            'is_ad_hoc'          => false,
            'is_active'          => true,
            'created_by'         => $user->id,
        ]);

        $this->withToken($token)
            ->postJson("/api/v1/challenges/{$scanChallenge->id}/join")
            ->assertCreated();

        $this->withToken($token)
            ->postJson("/api/v1/challenges/{$scanChallenge->id}/complete")
            ->assertUnprocessable();
    }
}