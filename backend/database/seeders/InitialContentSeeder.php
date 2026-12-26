<?php

namespace Database\Seeders;

use App\Models\Challenge;
use App\Models\Level;
use App\Models\LevelModule;
use App\Models\Reward;
use App\Models\User;
use Illuminate\Database\Seeder;

class InitialContentSeeder extends Seeder
{
    /**
     * @return list<array{level: int, title: string, intro: string, questions: list<string>}>
     */
    public static function defaultModules(): array
    {
        return [
            [
                'level'     => 1,
                'title'     => 'Mengenal kebiasaanku',
                'intro'     => 'Sebelum mulai, lihat dulu kebiasaan harianmu. Tidak ada jawaban benar atau salah.',
                'questions' => [
                    'Kebiasaan apa yang paling sering kamu lakukan dan menghasilkan sampah?',
                    'Apa alasan utamamu bergabung di EcoHabbit?',
                    'Satu kebiasaan kecil apa yang ingin kamu ubah minggu ini?',
                ],
            ],
            [
                'level'     => 2,
                'title'     => 'Jejak sampahku',
                'intro'     => 'Mulai perhatikan ke mana sampahmu pergi setelah dibuang.',
                'questions' => [
                    'Jenis sampah apa yang paling banyak kamu hasilkan dalam sehari?',
                    'Apa yang membuatmu malas memilah sampah, jika ada?',
                    'Bagaimana caramu memastikan sampah terpilah dengan benar di rumah?',
                ],
            ],
            [
                'level'     => 3,
                'title'     => 'Dari diriku ke lingkungan',
                'intro'     => 'Kebiasaan pribadimu mulai berdampak. Saatnya melihat gambaran yang lebih besar.',
                'questions' => [
                    'Dampak apa yang sudah kamu rasakan sejak mengubah kebiasaan?',
                    'Siapa di sekitarmu yang bisa kamu ajak ikut berubah?',
                    'Tantangan terbesar apa yang kamu hadapi dalam menjaga konsistensi?',
                ],
            ],
            [
                'level'     => 4,
                'title'     => 'Mengajak orang lain',
                'intro'     => 'Di level ini tantangan makin berat dan melibatkan orang lain.',
                'questions' => [
                    'Bagaimana caramu mengajak orang lain tanpa terkesan menggurui?',
                    'Kegiatan komunitas seperti apa yang ingin kamu adakan?',
                    'Apa yang akan kamu lakukan jika ajakanmu ditolak?',
                ],
            ],
            [
                'level'     => 5,
                'title'     => 'Warisan hijau',
                'intro'     => 'Level tertinggi. Renungkan perjalananmu dan apa yang ingin kamu tinggalkan.',
                'questions' => [
                    'Perubahan terbesar apa yang kamu alami sejak level 1?',
                    'Kebiasaan mana yang sudah menjadi bagian dirimu?',
                    'Apa yang ingin kamu wariskan kepada lingkungan dan orang di sekitarmu?',
                ],
            ],
        ];
    }

    public function run(): void
    {
        $levelsByNumber = Level::pluck('id', 'level_number');

        foreach (self::defaultModules() as $mod) {
            $levelId = $levelsByNumber[$mod['level']] ?? null;
            if (! $levelId) {
                continue;
            }

            LevelModule::updateOrCreate(
                ['level_id' => $levelId, 'order_no' => 0],
                [
                    'title'   => $mod['title'],
                    'content' => json_encode([
                        'intro'     => $mod['intro'],
                        'questions' => $mod['questions'],
                    ], JSON_UNESCAPED_UNICODE),
                ]
            );
        }

        $admin = User::where('role', 'admin')->first();
        if (! $admin) {
            return;
        }

        if (Challenge::count() === 0) {
            $starterChallenges = [
                ['level' => 1, 'title' => 'Bawa tumbler sendiri', 'description' => 'Gunakan tumbler atau botol isi ulang, bukan botol plastik sekali pakai.', 'criteria' => 'Foto tumbler milikmu terlihat jelas, idealnya sedang terisi minuman.', 'category' => 'Konsumsi', 'is_ad_hoc' => false, 'xp_reward' => 25, 'point_reward' => 15, 'verification' => 'photo', 'daily_quota' => 1],
                ['level' => 1, 'title' => 'Pilah sampah rumah tangga', 'description' => 'Pisahkan sampah organik dan anorganik di rumahmu hari ini.', 'criteria' => 'Foto dua wadah atau kantong terpisah beserta isinya.', 'category' => 'Sampah', 'is_ad_hoc' => false, 'xp_reward' => 30, 'point_reward' => 20, 'verification' => 'photo', 'daily_quota' => 1],
                ['level' => 1, 'title' => 'Matikan lampu yang tidak terpakai', 'description' => 'Biasakan mematikan lampu dan perangkat saat meninggalkan ruangan.', 'criteria' => 'Tanpa foto. Tekan selesai setelah kamu melakukannya.', 'category' => 'Energi', 'is_ad_hoc' => false, 'xp_reward' => 15, 'point_reward' => 10, 'verification' => 'none', 'daily_quota' => 1],
                ['level' => 2, 'title' => 'Jalan kaki atau bersepeda', 'description' => 'Tempuh perjalanan pendek tanpa kendaraan bermotor.', 'criteria' => 'Foto sepeda atau rute jalan kakimu, lengkap dengan lokasi yang terlihat.', 'category' => 'Transportasi', 'is_ad_hoc' => false, 'xp_reward' => 40, 'point_reward' => 25, 'verification' => 'photo', 'daily_quota' => 1],
                ['level' => 2, 'title' => 'Tolak sedotan plastik', 'description' => 'Minta minumanmu tanpa sedotan plastik.', 'criteria' => 'Tanpa foto. Tekan selesai setelah kamu melakukannya.', 'category' => 'Konsumsi', 'is_ad_hoc' => false, 'xp_reward' => 20, 'point_reward' => 10, 'verification' => 'none', 'daily_quota' => 1],
                ['level' => 3, 'title' => 'Buat kompos dari sisa makanan', 'description' => 'Olah sisa sayur dan buah menjadi kompos sederhana.', 'criteria' => 'Foto wadah kompos beserta bahan yang kamu masukkan.', 'category' => 'Sampah', 'is_ad_hoc' => true, 'xp_reward' => 60, 'point_reward' => 40, 'verification' => 'photo', 'daily_quota' => 1],
            ];

            foreach ($starterChallenges as $item) {
                $levelId = $levelsByNumber[$item['level']] ?? $levelsByNumber->first();
                if (! $levelId) {
                    continue;
                }

                Challenge::create([
                    'level_id'     => $levelId,
                    'title'        => $item['title'],
                    'description'  => $item['description'],
                    'criteria'     => $item['criteria'],
                    'category'     => $item['category'],
                    'verification' => $item['verification'],
                    'daily_quota'  => $item['daily_quota'],
                    'target_count' => 1,
                    'xp_reward'    => $item['xp_reward'],
                    'point_reward' => $item['point_reward'],
                    'is_ad_hoc'    => $item['is_ad_hoc'],
                    'is_active'    => true,
                    'created_by'   => $admin->id,
                ]);
            }
        }

        if (Reward::count() === 0) {
            $starterRewards = [
                ['title' => 'Voucher kopi gratis', 'description' => 'Satu minuman ukuran reguler di gerai mitra.', 'terms' => 'Berlaku satu kali per kode. Tidak dapat digabung dengan promo lain.', 'partner' => 'Kopi Hijau', 'reward_category' => 'voucher', 'point_cost' => 120, 'stock' => 14, 'valid_until' => '2027-06-30'],
                ['title' => 'Isi ulang sabun cair 500 ml', 'description' => 'Isi ulang sabun cair di toko refill, bawa wadahmu sendiri.', 'terms' => 'Wajib membawa wadah sendiri.', 'partner' => 'Toko Refill Bumi', 'reward_category' => 'voucher', 'point_cost' => 90, 'stock' => 8, 'valid_until' => '2027-06-30'],
                ['title' => 'Tote bag daur ulang', 'description' => 'Tas kain dari limbah tekstil EcoHabbit.', 'terms' => 'Diambil di titik penukaran. Maksimal satu per akun.', 'partner' => 'Thrift Daun', 'reward_category' => 'merchandise', 'point_cost' => 250, 'stock' => 5, 'valid_until' => '2027-06-30'],
                ['title' => 'Donasi bibit pohon', 'description' => 'Poinmu diubah menjadi satu bibit pohon yang ditanam mitra.', 'terms' => 'Bukti penanaman dikirim ke email akunmu maksimal 30 hari.', 'partner' => 'Bank Sampah', 'reward_category' => 'donasi', 'point_cost' => 150, 'stock' => 40, 'valid_until' => '2027-12-31'],
            ];

            foreach ($starterRewards as $item) {
                Reward::create([
                    'title'           => $item['title'],
                    'description'     => $item['description'],
                    'terms'           => $item['terms'],
                    'partner'         => $item['partner'],
                    'type'            => $item['reward_category'] === 'voucher' ? 'voucher' : 'reward',
                    'reward_category' => $item['reward_category'],
                    'point_cost'      => $item['point_cost'],
                    'stock'           => $item['stock'],
                    'valid_until'     => $item['valid_until'],
                    'is_active'       => true,
                    'created_by'      => $admin->id,
                ]);
            }
        }
    }
}
