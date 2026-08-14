<?php

use App\Services\Media\CharacterReferenceComposer;

function referenceImageBytes(int $width, int $height, array $rgb): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]));
    ob_start();
    imagepng($image);
    $bytes = ob_get_clean();
    imagedestroy($image);

    return (string) $bytes;
}

it('combines up to three character identity sheets into one image reference', function () {
    $bytes = app(CharacterReferenceComposer::class)->compose([
        referenceImageBytes(40, 20, [255, 0, 0]),
        referenceImageBytes(40, 20, [0, 255, 0]),
        referenceImageBytes(40, 20, [0, 0, 255]),
    ]);

    $image = imagecreatefromstring($bytes);

    expect($image)->not->toBeFalse()
        ->and(imagesx($image))->toBe(40)
        ->and(imagesy($image))->toBe(92);

    imagedestroy($image);
});

it('keeps a single character identity sheet unchanged', function () {
    $source = referenceImageBytes(40, 20, [255, 0, 0]);

    expect(app(CharacterReferenceComposer::class)->compose([$source]))->toBe($source);
});
