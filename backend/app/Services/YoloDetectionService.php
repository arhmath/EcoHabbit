<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class YoloDetectionService
{
    /** @var list<string> */
    public const WASTE_CLASSES = ['kertas', 'plastik', 'kaca', 'kardus', 'organik', 'lainnya'];

    /**
     * Mengirim foto ke layanan FastAPI YOLO dan memetakan hasilnya ke 6 kelas baku.
     *
     * @return list<array{waste_class: string, quantity: int, confidence: float, box: array{0: float, 1: float, 2: float, 3: float}|null}>
     */
    public function detect(UploadedFile $file): array
    {
        $baseUrl = rtrim((string) config('services.yolo.url'), '/');
        $timeout = (int) config('services.yolo.timeout', 15);

        $stream = fopen($file->getRealPath(), 'r');
        if ($stream === false) {
            throw new RuntimeException('Gagal membaca file gambar untuk deteksi YOLO.');
        }

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->attach('image', $stream, $file->getClientOriginalName() ?: 'scan.jpg')
                ->post($baseUrl . '/detect');
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (! $response->successful()) {
            throw new RuntimeException('Layanan deteksi sampah YOLO tidak merespons dengan benar.');
        }

        $payload = $response->json();
        $rawItems = $payload['detections'] ?? $payload['items'] ?? (is_array($payload) && array_is_list($payload) ? $payload : []);

        $normalized = [];
        foreach ($rawItems as $item) {
            if (! is_array($item)) {
                continue;
            }

            $rawClass = strtolower((string) ($item['waste_class'] ?? $item['class'] ?? $item['label'] ?? 'lainnya'));
            $wasteClass = in_array($rawClass, self::WASTE_CLASSES, true) ? $rawClass : 'lainnya';
            $quantity = max(1, (int) ($item['quantity'] ?? 1));
            $confidence = max(0.0, min(1.0, (float) ($item['confidence'] ?? $item['score'] ?? 0.0)));

            $box = null;
            if (isset($item['box']) && is_array($item['box']) && count($item['box']) === 4) {
                $box = array_map(static fn ($v) => (float) $v, array_values($item['box']));
            }

            $normalized[] = [
                'waste_class' => $wasteClass,
                'quantity'    => $quantity,
                'confidence'  => round($confidence, 4),
                'box'         => $box,
            ];
        }

        return $normalized;
    }
}
