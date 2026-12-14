<?php

use Surface\Images\Testing\ImageFixtures;
use Surface\Painting\Testing\SceneLog;
use Jovian\Graphics\Blend2D\Images\Blend2DImageBridge;
use Jovian\Graphics\Blend2D\Painting\Blend2DPaintingBridge;

require_once dirname(__DIR__).'/Fixtures/scene-check.php';

it('decodes every fixture and draws one through its painter', function () {
    $app = makeBlend2DApp(new SceneLog());
    $images = new Blend2DImageBridge($app);
    $painting = new Blend2DPaintingBridge($app);
    // Blend2D's memory is copied into posi's first: posi reads only memory it allocated.
    $read = function (int $address, int $bytes, int $offset): string {
        $copy = posi_mem_alloc($bytes);
        memcpy($copy, $address + $offset, $bytes);
        $results = posi_mem_read($copy, $bytes, 0);
        posi_mem_free($copy);

        return $results;
    };

    expect($images->bringOnline())->toBeTrue()
        ->and($painting->bringOnline())->toBeTrue();

    foreach (array_keys(ImageFixtures::files()) as $file) {
        $image = $images->image(ImageFixtures::path($file));

        expect($image)->not->toBeNull("{$file} was not decoded")
            ->and(ImageFixtures::check($file, $image, $read))->toBe([]);
    }

    expect(ImageFixtures::drawCheck(
        'alpha.png',
        $images->image(ImageFixtures::path('alpha.png')),
        $painting,
        fn(int $bytes) => posi_mem_alloc($bytes),
        $read,
        fn(int $address) => posi_mem_free($address),
    ))->toBe([]);

    foreach (array_keys(ImageFixtures::files()) as $file) {
        $images->image(ImageFixtures::path($file))->release();
    }

    expect($images->takeOffline())->toBeTrue()
        ->and($painting->takeOffline())->toBeTrue();
});
