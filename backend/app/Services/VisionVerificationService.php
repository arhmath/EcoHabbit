<?php

namespace App\Services;

use App\Exceptions\ExternalServiceException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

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

        $primaryModel = (string) config('services.gemma.model', 'gemma-4-31b-it');
        $fallbacks = (array) config('services.gemma.fallback_models', []);
        $models = array_values(array_unique(array_filter([$primaryModel, ...$fallbacks])));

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
            'Jangan tulis analisis, bullet list, atau markdown. Langsung mulai jawaban dengan karakter { dan akhiri dengan }.',
        ]);

        $response = null;
        $usedModel = null;

        foreach ($models as $model) {
            try {
                $attempt = Http::timeout($timeout)
                    ->retry(
                        2,
                        500,
                        fn (\Throwable $exception) =>
                            $exception instanceof ConnectionException ||
                            ($exception instanceof RequestException && in_array($exception->response->status(), [429, 500, 502, 503, 504], true)),
                        throw: false
                    )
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
                continue;
            }

            if ($attempt->successful()) {
                $response = $attempt;
                $usedModel = $model;
                break;
            }

            // Jika bukan karena rate-limit / server penuh (misal 400/401/403), jangan retry ke model lain
            if (! in_array($attempt->status(), [429, 500, 502, 503, 504], true)) {
                throw new ExternalServiceException('Layanan verifikasi foto gagal merespons.', 502);
            }

            $response = $attempt;
            $usedModel = $model;
        }

        if (! $response) {
            throw new ExternalServiceException('Layanan verifikasi foto tidak dapat dihubungi.', 503);
        }

        if (! $response->successful()) {
            throw new ExternalServiceException('Layanan verifikasi foto gagal merespons.', 502);
        }

        $parts = (array) data_get($response->json(), 'candidates.0.content.parts', []);
        $text = '';

        foreach ($parts as $part) {
            if (! is_array($part) || ! empty($part['thought'])) {
                continue;
            }

            if (isset($part['text']) && is_string($part['text'])) {
                $text .= "\n" . $part['text'];
            }
        }

        $cleaned = trim(preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $text) ?? $text);
        $decoded = json_decode($cleaned, true);

        if (! is_array($decoded) || ! array_key_exists('verified', $decoded)) {
            $decoded = null;

            if (preg_match_all('/\{[^{}]*"verified"\s*:\s*(?:true|false)[^{}]*\}/is', $cleaned, $matches)) {
                foreach (array_reverse($matches[0]) as $candidate) {
                    $parsed = json_decode($candidate, true);
                    if (is_array($parsed) && array_key_exists('verified', $parsed)) {
                        $decoded = $parsed;
                        break;
                    }
                }
            }
        }

        if (! is_array($decoded) || ! array_key_exists('verified', $decoded)) {
            Log::warning('Gemma vision invalid response', [
                'model'         => $usedModel,
                'raw_text'      => $text,
                'finish_reason' => data_get($response->json(), 'candidates.0.finishReason'),
            ]);

            throw new ExternalServiceException('Respons layanan verifikasi foto tidak valid.', 502);
        }

        return [
            'verified' => (bool) $decoded['verified'],
            'reason'   => (string) ($decoded['reason'] ?? ($decoded['verified'] ? 'Bukti foto sesuai.' : 'Bukti foto belum sesuai kriteria misi.')),
        ];
    }
}