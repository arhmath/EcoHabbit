<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class WasteStorageService
{
    /**
     * Mengunggah foto scan atau bukti misi ke S3 dan mengembalikan image_key.
     */
    public function storeScanPhoto(UploadedFile $file, int $userId, string $prefix = 'waste-scans'): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'jpg');
        $filename = Str::uuid()->toString() . '.' . $ext;
        $directory = trim($prefix, '/') . '/' . $userId;

        $key = Storage::disk('s3')->putFileAs($directory, $file, $filename);

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('Gagal mengunggah foto ke penyimpanan objek (S3).');
        }

        return $key;
    }

    /**
     * Menghasilkan URL publik/akses untuk image_key di S3.
     */
    public function url(string $imageKey): string
    {
        return Storage::disk('s3')->url($imageKey);
    }
}
