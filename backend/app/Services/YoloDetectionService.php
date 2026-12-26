<?php

namespace App\Services;

use App\Exceptions\ExternalServiceException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

class YoloDetectionService
{
    /** @var list<string> */
    public const WASTE_CLASSES = ['kertas', 'plastik', 'kaca', 'kardus', 'organik', 'lainnya'];

    /**
     * @return list<array{waste_class: string, quantity: int, confidence: float, box: array{0: float, 1: float, 2: float, 3: float}|null}>
     */
    public function detect(UploadedFile $file): array
    {
        $baseUrl = rtrim((string) config('services.yolo.url'), '/');
        $timeout = (int) config('services.yolo.timeout', 15);
        $mimeType = $file->getMimeType() ?: 'image/jpeg';

        $stream = fopen($file->getRealPath(), 'r');
        if ($stream === false) {
            throw new ExternalServiceException('Gagal membaca file gambar untuk deteksi YOLO.', 400);
        }

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->attach('file', $stream, $file->getClientOriginalName() ?: 'scan.jpg', [
                    'Content-Type' => $mimeType,
                ])
                ->post($baseUrl . '/predict');
        } catch (ConnectionException) {
            throw new ExternalServiceException('Layanan deteksi sampah YOLO tidak dapat dihubungi.', 503);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (! $response->successful()) {
            throw new ExternalServiceException('Layanan deteksi sampah YOLO tidak merespons dengan benar.', 502);
        }

        $payload = $response->json();
        $imgWidth = is_array($payload) && isset($payload['width']) ? (float) $payload['width'] : 0.0;
        $imgHeight = is_array($payload) && isset($payload['height']) ? (float) $payload['height'] : 0.0;

        $rawItems = is_array($payload)
            ? ($payload['detections'] ?? $payload['results'] ?? $payload['items'] ?? (array_is_list($payload) ? $payload : []))
            : [];

        $normalized = [];
        foreach ($rawItems as $item) {
            if (! is_array($item)) {
                continue;
            }

            $rawClass = strtolower((string) ($item['waste_class'] ?? $item['class'] ?? $item['label'] ?? 'lainnya'));
            $wasteClass = in_array($rawClass, self::WASTE_CLASSES, true) ? $rawClass : 'lainnya';
            $quantity = max(1, (int) ($item['quantity'] ?? $item['jumlah'] ?? 1));
            $confidence = max(0.0, min(1.0, (float) ($item['confidence'] ?? $item['score'] ?? 0.0)));
            $box = $this->normalizeBox($item, $imgWidth, $imgHeight);

            $normalized[] = [
                'waste_class' => $wasteClass,
                'quantity'    => $quantity,
                'confidence'  => round($confidence, 4),
                'box'         => $box,
            ];
        }

        return $normalized;
    }

    /**
     * Converts pixel bbox {x1,y1,x2,y2} or [x,y,w,h] into normalized [x, y, width, height] in 0..1.
     *
     * @param array<string, mixed> $item
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    private function normalizeBox(array $item, float $imgWidth, float $imgHeight): ?array
    {
        if (isset($item['bbox']) && is_array($item['bbox'])) {
            $b = $item['bbox'];
            if (isset($b['x1'], $b['y1'], $b['x2'], $b['y2']) && $imgWidth > 0 && $imgHeight > 0) {
                $x = max(0.0, min(1.0, ((float) $b['x1']) / $imgWidth));
                $y = max(0.0, min(1.0, ((float) $b['y1']) / $imgHeight));
                $w = max(0.0, min(1.0 - $x, (((float) $b['x2']) - ((float) $b['x1'])) / $imgWidth));
                $h = max(0.0, min(1.0 - $y, (((float) $b['y2']) - ((float) $b['y1'])) / $imgHeight));

                return [round($x, 4), round($y, 4), round($w, 4), round($h, 4)];
            }
        }

        if (isset($item['box']) && is_array($item['box']) && count($item['box']) === 4) {
            $vals = array_map(static fn ($v) => (float) $v, array_values($item['box']));
            if (max($vals) > 1.0 && $imgWidth > 0 && $imgHeight > 0) {
                $x = max(0.0, min(1.0, $vals[0] / $imgWidth));
                $y = max(0.0, min(1.0, $vals[1] / $imgHeight));
                $w = max(0.0, min(1.0 - $x, $vals[2] / $imgWidth));
                $h = max(0.0, min(1.0 - $y, $vals[3] / $imgHeight));

                return [round($x, 4), round($y, 4), round($w, 4), round($h, 4)];
            }

            return [round($vals[0], 4), round($vals[1], 4), round($vals[2], 4), round($vals[3], 4)];
        }

        return null;
    }
}
