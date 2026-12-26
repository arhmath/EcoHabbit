<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LevelSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('levels')->upsert([
            ['level_number' => 1, 'name' => 'Bibit',          'min_xp' => 0,    'can_create_event' => false, 'description' => 'Awal perjalanan hijau'],
            ['level_number' => 2, 'name' => 'Tunas',          'min_xp' => 100,  'can_create_event' => false, 'description' => 'Mulai konsisten memilah sampah'],
            ['level_number' => 3, 'name' => 'Tanaman muda',   'min_xp' => 300,  'can_create_event' => true,  'description' => 'Kebiasaan ramah lingkungan terbentuk'],
            ['level_number' => 4, 'name' => 'Tanaman dewasa', 'min_xp' => 650,  'can_create_event' => true,  'description' => 'Siap menggerakkan komunitas sekitar'],
            ['level_number' => 5, 'name' => 'Pohon',          'min_xp' => 1100, 'can_create_event' => true,  'description' => 'Level tertinggi penjaga lingkungan'],
        ], ['level_number'], ['name', 'min_xp', 'can_create_event', 'description']);
    }
}