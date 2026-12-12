<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class VisionVerificationService
{
    /**
     * Memverifikasi foto bukti misi kebiasaan menggunakan Google Gemma 4 API.
     *
     * @return array{verified: bool, reason: string}
     */
    public function verifyHabitPhoto(UploadedFile $file, string $title, ?string $criteria = null): array
    {
        $apiKey = (string) config('services.gemma.api_key');
        if ($apiKey === '') {
            throw new RuntimeException('Konfigurasi GEMINI_API_KEY belum diisi.');
        }

        $model = (string) config('services.gemma.model', 'gemma-4-31b-it');
        $baseUrl = rtrim((string) config('services.gemma.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $timeout = (int) config('services.gemma.timeout', 20);

        $contents = file_get_contents($file->getRealPath());
        if ($contents === false) {
            throw new RuntimeException('Gagal membaca file foto bukti.');
        }

        $mimeType = $file->getMimeType() ?: 'image/jpeg';
        $criteriaText = $criteria ? "Kriteria bukti: {$criteria}." : 'Pastikan foto relevan dengan aksi ramah lingkungan pada judul misi.';

        $prompt = implode("\n", [
            'Kamu adalah verifikator misi ramah lingkungan EcoHabbit.',
            "Judul misi: \"{$title}\".",
            $criteriaText,
            'Periksa apakah foto bukti ini valid dan menunjukkan pelaksanaan misi tersebut.',
            'Jawab HANYA dengan JSON valid berformat: {"verified": boolean, "reason": string} dalam Bahasa Indonesia yang singkat dan jelas.',
        ]);

        $response = Http::timeout($timeout)
            ->acceptJson()
            ->post("{$baseUrl}/models/{$model}:generateContent?key={$apiKey}", [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt],
                            [
                                'inline_data' => [
                                    'mime_type' => $mimeType,
                                    'data'      => base64_encode($contents),
                                ],
                            ],
                        ],
                    ],
                ],
                'generationConfig' => [
                    'temperature'      => 0.1,
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Layanan verifikasi foto Gemma 4 gagal merespons.');
        }

        $text = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
        $cleaned = trim(preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $text) ?? $text);
        $decoded = json_decode($cleaned, true);

        if (! is_array($decoded) || ! array_key_exists('verified', $decoded)) {
            throw new RuntimeException('Respons verifikasi foto tidak valid.');
        }

        return [
            'verified' => (bool) $decoded['verified'],
            'reason'   => (string) ($decoded['reason'] ?? ($decoded['verified'] ? 'Bukti foto sesuai.' : 'Bukti foto belum sesuai kriteria misi.')),
        ];
    }
}
