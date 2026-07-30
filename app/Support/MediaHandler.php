<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaHandler
{
    /**
     * Upload a file and return its storage path.
     */
    public static function upload($fileValidated, $path)
    {
        $extension = $fileValidated->getClientOriginalExtension();
        $fileName = Str::uuid() . '.' . $extension;
        return $fileValidated->storeAs($path, $fileName, 'public');
    }

    /**
     * Replace an existing file with a new one.
     */
    public static function updateMedia($media, $path, $storagePath = null, $disk = 'public')
    {
        if ($storagePath && Storage::disk($disk)->exists($storagePath)) {
            Storage::disk($disk)->delete($storagePath);
        }

        return self::upload($media, $path);
    }

    /**
     * Delete a file from storage.
     */
    public static function deleteMedia($storagePath, $disk = 'public')
    {
        if ($storagePath && Storage::disk($disk)->exists($storagePath)) {
            Storage::disk($disk)->delete($storagePath);
        }
    }
}
