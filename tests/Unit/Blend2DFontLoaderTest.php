<?php

use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Fonts\FontLoading;
use Surface\Fonts\FontsServiceProvider;
use Surface\Contracts\Drawing\Commands\FontSource;
use Surface\Painting\Testing\SceneLog as RecordingLog;
use Jovian\Graphics\Blend2D\Fonts\Blend2DFontLoader;
use Jovian\Graphics\Blend2D\Providers\Blend2DServiceProvider;

/**
 * A font file each machine family installs, with a face in it other than the first where the file
 * holds several.
 */
function blend2dSystemFont(): FontSource
{
    return device_os_family() === 'mac'
        ? new FontSource('/System/Library/Fonts/Helvetica.ttc', 1)
        : new FontSource('/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf');
}

beforeEach(function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));
    $app->registerInstance('log', new RecordingLog());

    test()->app = $app;
});

it('opens a system font into blend2d once, refuses a face the file does not have, and closes it on release', function () {
    $source = blend2dSystemFont();
    $loader = new Blend2DFontLoader(test()->app);
    $log = test()->app->make('log');

    expect($loader->load($source))->toBeNull()
        ->and($log->logged('its library is offline'))->toBeTrue()
        ->and($loader->bringOnline())->toBeTrue();

    $font = $loader->load($source);

    expect($font->native())->toBeInstanceOf(BLFontFaceCore::class)
        ->and($font->source()->file)->toBe(realpath($source->file))
        ->and($font->source()->face_index)->toBe($source->face_index)
        ->and($loader->load($source))->toBe($font)
        ->and($loader->load(new FontSource($source->file, 99)))->toBeNull()
        ->and($log->logged("face [99] instance [0] was not loaded: its library refused it."))->toBeTrue()
        ->and($loader->load(new FontSource($source->file, 0, [], 1)))->toBeNull()
        ->and($log->logged("face [0] instance [1] was not loaded: its library refused it."))->toBeTrue()
        ->and($loader->takeOffline())->toBeFalse();

    $font->release();

    expect($font->loaded())->toBeFalse()
        ->and($font->native())->toBeNull()
        ->and($loader->takeOffline())->toBeTrue()
        ->and($loader->online())->toBeFalse();
});

it('is added to topside\'s font loading manager by its provider, as "blend2d"', function () {
    (new FontsServiceProvider(test()->app))->register();
    (new Blend2DServiceProvider(test()->app))->register();

    $loader = FontLoading::driver('blend2d');
    $font = $loader->load(blend2dSystemFont());

    expect($loader)->toBeInstanceOf(Blend2DFontLoader::class)
        ->and($loader->online())->toBeTrue()
        ->and($font->native())->toBeInstanceOf(BLFontFaceCore::class);

    $font->release();

    expect($loader->takeOffline())->toBeTrue();
});
