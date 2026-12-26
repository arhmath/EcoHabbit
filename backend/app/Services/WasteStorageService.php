<?php

namespace App\Services;

use App\Exceptions\ExternalServiceException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class WasteStorageService
{
    public function diskName(): string
    {
        $configured = config('filesystems.waste_disk');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        if (app()->environment('testing') || (string) config('filesystems.disks.s3.bucket') !== '') {
            return 's3';
        }

        return 'public';
    }

    public function storeScanPhoto(UploadedFile $file, int $userId, string $prefix = 'waste-scans'): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'jpg');
        $filename = Str::uuid()->toString() . '.' . $ext;
        $directory = trim($prefix, '/') . '/' . $userId;
        $disk = $this->diskName();

        try {
            $key = Storage::disk($disk)->putFileAs($directory, $file, $filename);
        } catch (Throwable) {
            throw new ExternalServiceException('Gagal mengunggah foto ke penyimpanan.', 503);
        }

        if (! is_string($key) || $key === '') {
            throw new ExternalServiceException('Gagal mengunggah foto ke penyimpanan.', 503);
        }

        return $key;
    }

    public function url(string $imageKey): string
    {
        if (str_starts_with($imageKey, 'http://') || str_starts_with($imageKey, 'https://')) {
            return $imageKey;
        }

        return Storage::disk($this->diskName())->url($imageKey);
    }

    public function delete(?string $imageKey): void
    {
        if (! $imageKey || str_starts_with($imageKey, 'http://') || str_starts_with($imageKey, 'https://')) {
            return;
        }

        try {
            Storage::disk($this->diskName())->delete($imageKey);
        } catch (Throwable) {
        }
    }
}
