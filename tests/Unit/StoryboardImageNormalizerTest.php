<?php

use App\Services\Media\StoryboardImageNormalizer;

it('center crops a three by two image to true sixteen by nine', function () {
    $source = imagecreatetruecolor(1536, 1024);
    $background = imagecolorallocate($source, 240, 120, 40);
    imagefill($source, 0, 0, $background);
    ob_start();
    imagepng($source);
    $bytes = ob_get_clean();
    imagedestroy($source);

    $normalized = app(StoryboardImageNormalizer::class)->normalize((string) $bytes, '16:9');
    $size = getimagesizefromstring($normalized);

    expect($size)->not->toBeFalse()
        ->and($size[0])->toBe(1536)
        ->and($size[1])->toBe(864);
});
