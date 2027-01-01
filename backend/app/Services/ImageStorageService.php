<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ImageStorageService
{
    public function product(UploadedFile $file): string
    {
        return $this->store($file, 'public', 'products', 1400, 1400, 'jpeg', 84);
    }

    public function receipt(UploadedFile $file): string
    {
        return $this->store($file, 'local', 'receipts', 1800, 2400, 'jpeg', 84);
    }

    public function qrCode(UploadedFile $file): string
    {
        return $this->store($file, 'local', 'payment-qr', 1200, 1200, 'png', 8);
    }

    public function messageAttachment(UploadedFile $file): string
    {
        return $this->store($file, 'local', 'message-attachments', 1800, 1800, 'jpeg', 84);
    }

    public function profilePhoto(UploadedFile $file): string
    {
        return $this->store($file, 'local', 'profile-photos', 640, 640, 'jpeg', 84);
    }

    public function feedbackPhoto(UploadedFile $file): string
    {
        return $this->store($file, 'local', 'feedback-photos', 1600, 1600, 'jpeg', 84);
    }

    public function successStory(UploadedFile $file): string
    {
        $mime = $file->getMimeType();
        if ($mime === 'image/webp' && ! (gd_info()['WebP Support'] ?? false)) {
            throw ValidationException::withMessages(['image' => 'This PHP installation requires WebP to be converted before upload. Choose the image in the admin dashboard.']);
        }
        $format = match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpeg',
        };
        return $this->store($file, 'public', 'success-stories', 2000, 2400, $format, $format === 'png' ? 7 : 86);
    }

    private function store(
        UploadedFile $file,
        string $disk,
        string $directory,
        int $maxWidth,
        int $maxHeight,
        string $format,
        int $quality,
    ): string {
        $contents = file_get_contents($file->getRealPath());
        $source = $contents === false ? false : @imagecreatefromstring($contents);

        if ($source === false) {
            throw ValidationException::withMessages(['image' => 'The uploaded image could not be processed.']);
        }

        $source = $this->orient($source, $file);
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $maxWidth / $width, $maxHeight / $height);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $target = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($format === 'webp' || $format === 'png') {
            imagealphablending($target, false);
            imagesavealpha($target, true);
            $transparent = imagecolorallocatealpha($target, 255, 255, 255, 127);
            imagefill($target, 0, 0, $transparent);
        } else {
            $white = imagecolorallocate($target, 255, 255, 255);
            imagefill($target, 0, 0, $white);
        }

        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        ob_start();
        $encoded = match ($format) {
            'webp' => imagewebp($target, null, $quality),
            'png' => imagepng($target, null, $quality),
            default => imagejpeg($target, null, $quality),
        };
        $optimized = ob_get_clean();
        imagedestroy($source);
        imagedestroy($target);

        if (! $encoded || ! is_string($optimized)) {
            throw ValidationException::withMessages(['image' => 'The uploaded image could not be optimized.']);
        }

        $extension = $format === 'jpeg' ? 'jpg' : $format;
        $path = $directory.'/'.Str::uuid().'.'.$extension;

        if (! Storage::disk($disk)->put($path, $optimized)) {
            throw ValidationException::withMessages(['image' => 'The optimized image could not be saved.']);
        }

        return $path;
    }

    private function orient(\GdImage $image, UploadedFile $file): \GdImage
    {
        if (! function_exists('exif_read_data') || $file->getMimeType() !== 'image/jpeg') {
            return $image;
        }

        $exif = @exif_read_data($file->getRealPath());
        $orientation = (int) ($exif['Orientation'] ?? 1);

        return match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };
    }
}
