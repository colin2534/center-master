<?php

use App\Services\Audio\FishAudioTextMarkup;

it('adds a restrained emotion tag to storybook dialogue', function () {
    $text = app(FishAudioTextMarkup::class)->forStorybookShot([
        'english' => 'I found it!',
        'emotion' => '惊喜、开心',
    ]);

    expect($text)->toBe('[excited] I found it!');
});

it('keeps explicit fish audio direction tags as the source of truth', function () {
    $source = '[soft] sweetie [short pause] wake [emphasis] up';

    $text = app(FishAudioTextMarkup::class)->forStorybookShot([
        'english' => $source,
        'emotion' => '开心',
    ]);

    expect($text)->toBe($source);
});

it('turns explicit performance cues and ellipses into fish audio tags', function () {
    $text = app(FishAudioTextMarkup::class)->forStorybookShot([
        'english' => '(sighs) I thought... we missed it.',
        'emotion' => '失落',
    ]);

    expect($text)->toBe('[sad] [sighing] I thought [pause] we missed it.');
});

it('does not invent sound effects for neutral or emotional narration', function () {
    $service = app(FishAudioTextMarkup::class);

    expect($service->forStorybookShot([
        'english' => 'The little fox walked home.',
        'emotion' => '自然',
    ]))->toBe('The little fox walked home.')
        ->and($service->forStorybookShot([
            'english' => 'The little fox felt sad.',
            'emotion' => '难过',
        ]))->toBe('[sad] The little fox felt sad.')
        ->not->toContain('[sobbing]');
});

