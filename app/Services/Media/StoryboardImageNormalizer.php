<?php

namespace App\Services\Media;

use RuntimeException;

class StoryboardImageNormalizer
{
    public function normalize(string $bytes, string $aspectRatio): string
    {
        $source = @imagecreatefromstring($bytes);
        if (! $source) {
            throw new RuntimeException('Unable to decode storyboard image.');
        }

        [$targetWidth, $targetHeight] = $this->targetDimensions($aspectRatio);
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $targetRatio = $targetWidth / $targetHeight;
        $sourceRatio = $sourceWidth / max(1, $sourceHeight);

        if ($sourceRatio > $targetRatio) {
            $cropHeight = $sourceHeight;
            $cropWidth = (int) round($sourceHeight * $targetRatio);
            $cropX = (int) floor(($sourceWidth - $cropWidth) / 2);
            $cropY = 0;
        } else {
            $cropWidth = $sourceWidth;
            $cropHeight = (int) round($sourceWidth / $targetRatio);
            $cropX = 0;
            $cropY = (int) floor(($sourceHeight - $cropHeight) / 2);
        }

        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        $transparent = imagecolorallocatealpha($target, 0, 0, 0, 127);
        imagefill($target, 0, 0, $transparent);
        imagecopyresampled(
            $target,
            $source,
            0,
            0,
            $cropX,
            $cropY,
            $targetWidth,
            $targetHeight,
            $cropWidth,
            $cropHeight
        );

        ob_start();
        imagepng($target, null, 6);
        $normalized = ob_get_clean();
        imagedestroy($source);
        imagedestroy($target);

        if (! is_string($normalized) || $normalized === '') {
            throw new RuntimeException('Unable to encode normalized storyboard image.');
        }

        return $normalized;
    }

    public function targetDimensions(string $aspectRatio): array
    {
        return match ($aspectRatio) {
            '9:16' => [864, 1536],
            '1:1' => [1024, 1024],
            default => [1536, 864],
        };
    }
}
