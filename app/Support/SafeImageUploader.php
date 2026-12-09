<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SafeImageUploader
{
    private const ALLOWED_EXTENSIONS = [
        'jpeg' => 'jpg',
        'jpg' => 'jpg',
        'png' => 'png',
        'webp' => 'webp',
        'gif' => 'gif',
    ];

    /**
     * Validate actual image binary content and store with a server-derived extension.
     */
    public static function storeToPublicUploads(UploadedFile $file, string $prefix, string $subDir = 'images/uploads'): string
    {
        $realPath = $file->getRealPath();
        $imageInfo = $realPath ? @getimagesize($realPath) : false;

        if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
            throw ValidationException::withMessages([
                'image_file' => 'The uploaded file is not a valid image.',
            ]);
        }

        $guessed = strtolower((string) $file->guessExtension());
        $ext = self::ALLOWED_EXTENSIONS[$guessed] ?? null;

        if ($ext === null) {
            throw ValidationException::withMessages([
                'image_file' => 'Only JPG, PNG, WebP, and GIF images are allowed.',
            ]);
        }

        $uploadDir = public_path($subDir);
        if (! is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $slug = Str::slug($prefix) ?: 'image';
        $filename = time().'_'.Str::lower(Str::random(6)).'_'.$slug.'.'.$ext;

        $file->move($uploadDir, $filename);

        return '/'.trim($subDir, '/').'/'.$filename;
    }

    /**
     * Reject dangerous URI schemes in manual image URL inputs.
     */
    public static function sanitizeImageUrl(?string $url): ?string
    {
        $trimmed = trim((string) $url);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^\s*(javascript|data|vbscript):/i', $trimmed)) {
            throw ValidationException::withMessages([
                'image' => 'Invalid image URL scheme.',
            ]);
        }

        return $trimmed;
    }
}
