<?php

namespace App\Services\Media;

use RuntimeException;

class CharacterReferenceComposer
{
    private const GAP = 16;

    public function compose(array $sources): string
    {
        $sources = array_slice(array_values(array_filter($sources, fn ($bytes) => is_string($bytes) && $bytes !== '')), 0, 3);
        if (count($sources) === 0) {
            throw new RuntimeException('No character reference images were provided.');
        }
        if (count($sources) === 1) {
            return $sources[0];
        }

        $images = [];
        $targetWidth = 0;
        foreach ($sources as $bytes) {
            $image = @imagecreatefromstring($bytes);
            if (! $image) {
                $this->destroy($images);
                throw new RuntimeException('Unable to decode a character reference image.');
            }
            $images[] = $image;
            $targetWidth = max($targetWidth, imagesx($image));
        }

        $scaledHeights = array_map(
            fn ($image) => (int) round(imagesy($image) * ($targetWidth / max(1, imagesx($image)))),
            $images
        );
        $targetHeight = array_sum($scaledHeights) + self::GAP * (count($images) - 1);
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));

        $y = 0;
        foreach ($images as $index => $image) {
            imagecopyresampled(
                $canvas,
                $image,
                0,
                $y,
                0,
                0,
                $targetWidth,
                $scaledHeights[$index],
                imagesx($image),
                imagesy($image)
            );
            $y += $scaledHeights[$index] + self::GAP;
        }

        ob_start();
        imagepng($canvas, null, 6);
        $result = ob_get_clean();
        $this->destroy($images);
        imagedestroy($canvas);

        if (! is_string($result) || $result === '') {
            throw new RuntimeException('Unable to encode the combined character reference image.');
        }

        return $result;
    }

    private function destroy(array $images): void
    {
        foreach ($images as $image) {
            imagedestroy($image);
        }
    }
}
