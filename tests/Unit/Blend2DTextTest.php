<?php

use Surface\Fonts\Text;
use Surface\Fonts\FontLoading;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Painting\Testing\WatchedScript;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\FontSource;
use Surface\Painting\Testing\SceneLog as RecordingLog;
use Jovian\Graphics\Blend2D\Fonts\Blend2DText;
use Jovian\Graphics\Blend2D\Painting\Blend2DPaintingBridge;

require_once dirname(__DIR__).'/Fixtures/text-check.php';

/**
 * The line painted by a Blend2D painter in this process, as read out of its target.
 */
function paintBlend2DLineHere(): array
{
    $log = new RecordingLog();
    $app = makeBlend2DTextApp($log);
    $run = blend2DTextLine();
    $bridge = new Blend2DPaintingBridge($app);
    $pitch = BLEND2D_TEXT_WIDTH * 4;
    $target = posi_mem_alloc($pitch * BLEND2D_TEXT_HEIGHT);
    $result = ['run' => $run, 'log' => $log, 'painted' => false, 'pixels' => ''];

    expect($bridge->bringOnline())->toBeTrue();
    $painter = $bridge->painter('text');

    try {
        $prepared = $painter->prepare(
            new SurfaceGeometry(BLEND2D_TEXT_WIDTH, BLEND2D_TEXT_HEIGHT),
            PixelFormat::ARGB8888,
            new PixelMemory($target, $pitch),
        );

        if ($prepared && !is_null($run)) {
            $result['painted'] = $painter->render(blend2DTextBuffer($run));
            $result['pixels'] = blend2DTextPixels($painter->memory());
        }
    } finally {
        $painter->release();
        $bridge->takeOffline();
        posi_mem_free($target);
    }

    return $result;
}

it('sets a line in the app\'s font with blend2d, and its painter draws it inside the line\'s box', function () {
    $here = paintBlend2DLineHere();
    $run = $here['run'];

    expect($run)->not->toBeNull()
        ->and($run->library())->toBe('blend2d')
        ->and($run->outline())->toBeNull()
        ->and($run->count())->toBe(strlen('Hamburgefonstiv'))
        ->and($run->placement())->toBe(BL_GLYPH_PLACEMENT_TYPE_ADVANCE_OFFSET)
        ->and($run->advance())->toBeGreaterThan(0.0)
        ->and($run->ascent())->toBeGreaterThan(0.0)
        ->and($run->descent())->toBeGreaterThan(0.0)
        ->and($here['painted'])->toBeTrue()
        ->and($here['log']->warnings())->toBe([]);

    $ink = blend2DTextInk($here['pixels'], $run);

    expect($ink['inside'])->toBeGreaterThan(0)
        ->and($ink['outside'])->toBe(0);
});

it('paints the line through the thread route as it paints it here', function () {
    $here = md5(paintBlend2DLineHere()['pixels']);
    $run = WatchedScript::run(dirname(__DIR__).'/Fixtures/routed-text.php', ['thread'], 60.0);

    expect($run['timed_out'])->toBeFalse('The thread route hung.')
        ->and($run['result'])->toBe(['error' => null, 'pixels' => $here], $run['output']);
})->skip(! extension_loaded('parallel'), 'the thread route runs in a parallel\\Runtime, which needs ext-parallel on a thread-safe PHP');

it('paints the line through the process route as it paints it here', function () {
    $here = md5(paintBlend2DLineHere()['pixels']);
    $run = WatchedScript::run(dirname(__DIR__).'/Fixtures/routed-text.php', ['process'], 60.0);

    expect($run['timed_out'])->toBeFalse('The process route hung.')
        ->and($run['result'])->toBe(['error' => null, 'pixels' => $here], $run['output']);
});

it('sets no line when the font\'s file is not there, and says why', function () {
    $log = new RecordingLog();
    $text = new Blend2DText(makeBlend2DTextApp($log));

    expect($text->line('Hamburgefonstiv', new FontSource('/no/such/font.ttf'), 32.0))->toBeNull()
        ->and($log->logged('Font [/no/such/font.ttf] was not loaded: there is no file there.'))->toBeTrue()
        ->and($log->logged('Text was not set: font [/no/such/font.ttf] did not open in Blend2D.'))->toBeTrue();
});

it('opens the app\'s font in blend2d as the app boots, before any line is set, and lets it go on close', function () {
    $log = new RecordingLog();
    makeBlend2DTextApp($log);
    $loader = FontLoading::driver('blend2d');

    // A font loading driver with a font open refuses to go offline.
    expect($loader->takeOffline())->toBeFalse()
        ->and($log->logged('Blend2D font library refused to go offline: a font is still open.'))->toBeTrue();

    Text::close();

    expect($loader->takeOffline())->toBeTrue();
});
