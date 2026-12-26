<?php

namespace App\Services;

use App\Exceptions\ExternalServiceException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

class VisionVerificationService
{
    /**
     * @return array{verified: bool, reason: string}
     */
    public function verifyHabitPhoto(UploadedFile $file, string $title, ?string $criteria = null): array
    {
        if (config('services.gemma.mock_allow') === true && ! app()->isProduction()) {
            return [
                'verified' => true,
                'reason'   => 'Verifikasi foto disetujui (mode pengembangan lokal).',
            ];
        }

        $apiKey = (string) config('services.gemma.api_key');
        if ($apiKey === '') {
            throw new ExternalServiceException('Layanan verifikasi foto belum dikonfigurasi.', 503);
        }

        $model = (string) config('services.gemma.model', 'gemma-4-31b-it');
        $baseUrl = rtrim((string) config('services.gemma.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $timeout = (int) config('services.gemma.timeout', 20);

        $contents = file_get_contents($file->getRealPath());
        if ($contents === false) {
            throw new ExternalServiceException('Gagal membaca file foto bukti.', 400);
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

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->post("{$baseUrl}/models/{$model}:generateContent", [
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
                        'temperature' => 0.1,
                    ],
                ]);
        } catch (ConnectionException) {
            throw new ExternalServiceException('Layanan verifikasi foto tidak dapat dihubungi.', 503);
        }

        if (! $response->successful()) {
            throw new ExternalServiceException('Layanan verifikasi foto gagal merespons.', 502);
        }

        $text = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
        $cleaned = trim(preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $text) ?? $text);
        if (! str_starts_with($cleaned, '{') && preg_match('/\{[\s\S]*\}/', $cleaned, $matches)) {
            $cleaned = $matches[0];
        }
        $decoded = json_decode($cleaned, true);

        if (! is_array($decoded) || ! array_key_exists('verified', $decoded)) {
            throw new ExternalServiceException('Respons layanan verifikasi foto tidak valid.', 502);
        }

        return [
            'verified' => (bool) $decoded['verified'],
            'reason'   => (string) ($decoded['reason'] ?? ($decoded['verified'] ? 'Bukti foto sesuai.' : 'Bukti foto belum sesuai kriteria misi.')),
        ];
    }
}
