<?php

namespace App\Support;

use RuntimeException;

/** Fotografije preuzete s drugih servera smanjuju se prije spremanja. */
class Photo
{
    /** @return array{0: string, 1: string} sadržaj i nastavak datoteke */
    public static function shrink(string $content): array
    {
        $info = @getimagesizefromstring($content);
        $extension = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
        if ($extension === null || $info[0] * $info[1] > 40_000_000) {
            throw new RuntimeException('Datoteka nije ispravna fotografija.');
        }

        if (! function_exists('imagewebp') || ! $image = @imagecreatefromstring($content)) {
            return [$content, $extension];
        }

        imagepalettetotruecolor($image);
        $scale = min(1, 1200 / max($info[0], $info[1]));
        if ($scale < 1) {
            $image = imagescale($image, (int) round($info[0] * $scale), (int) round($info[1] * $scale));
        }
        ob_start();
        imagewebp($image, null, 82);

        return [(string) ob_get_clean(), 'webp'];
    }
}
