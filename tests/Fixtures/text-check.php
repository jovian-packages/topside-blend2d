<?php

/*
 * The app, the line of text and the pixel reads the text tests share, the routed-text child included.
 */

use Surface\Fonts\Text;
use Surface\Core\Bootstrap\LoadFonts;
use Voyager\Config\Repository;
use Surface\Drawing\CommandBuffer;
use Voyager\Core\RenderedInstance;
use Surface\Fonts\FontsServiceProvider;
use Surface\Contracts\Drawing\PixelMemory;
use Jovian\Graphics\Blend2D\Fonts\Blend2DGlyphRun;
use Jovian\Graphics\Blend2D\Providers\Blend2DServiceProvider;

const BLEND2D_TEXT_WIDTH = 400;
const BLEND2D_TEXT_HEIGHT = 64;

/**
 * An application that paints with Blend2D and ships one font, from a folder each machine family
 * installs, with the Fonts component and this package registered and its fonts found as the
 * bootstrapper finds them.
 */
function makeBlend2DTextApp(?object $log = null): RenderedInstance
{
    $mac = device_os_family() === 'mac';
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([
        'painting' => ['default' => 'blend2d', 'libraries' => ['blend2d' => ['threads' => 0]]],
        'fonts' => [
            'paths' => [$mac ? '/System/Library/Fonts' : '/usr/share/fonts/truetype/dejavu'],
            'fonts' => ['body' => ['file' => $mac ? 'Helvetica.ttc' : 'DejaVuSans.ttf']],
        ],
    ]));

    if (!is_null($log)) {
        $app->registerInstance('log', $log);
    }

    $app->register(FontsServiceProvider::class);
    $app->register(Blend2DServiceProvider::class);
    (new LoadFonts())->bootstrap($app);

    return $app;
}

/**
 * One line in the font of the app made last, asked of Text as an app asks for it, and set by Blend2D.
 */
function blend2DTextLine(): ?Blend2DGlyphRun
{
    return Text::line('Hamburgefonstiv', 'body', 32.0);
}

/**
 * A recording that draws the line in white, 8 pixels in, its top 8 pixels down.
 */
function blend2DTextBuffer(Blend2DGlyphRun $run): CommandBuffer
{
    $buffer = new CommandBuffer();
    $buffer->glyphs($run, 8.0, 8.0 + $run->ascent(), 0xFFFFFFFF);
    $buffer->finish();

    return $buffer;
}

/**
 * The painted rows, read out of the target with ext-posi.
 */
function blend2DTextPixels(PixelMemory $memory): string
{
    $pixels = '';

    for ($row = 0; $row < BLEND2D_TEXT_HEIGHT; $row++) {
        $pixels .= posi_mem_read($memory->address, BLEND2D_TEXT_WIDTH * 4, $row * $memory->pitch);
    }

    return $pixels;
}

/**
 * How many pixels hold ink inside the line's box (its advance, from its ascent above the baseline
 * to its descent below it, one pixel of antialiasing around), and how many outside it.
 *
 * @return array{inside: int, outside: int}
 */
function blend2DTextInk(string $pixels, Blend2DGlyphRun $run): array
{
    $baseline = 8.0 + $run->ascent();
    $x0 = (int) floor(8.0) - 1;
    $x1 = (int) ceil(8.0 + $run->advance()) + 1;
    $y0 = (int) floor($baseline - $run->ascent()) - 1;
    $y1 = (int) ceil($baseline + $run->descent()) + 1;
    $ink = ['inside' => 0, 'outside' => 0];

    for ($y = 0; $y < BLEND2D_TEXT_HEIGHT; $y++) {
        for ($x = 0; $x < BLEND2D_TEXT_WIDTH; $x++) {
            if (ord($pixels[(($y * BLEND2D_TEXT_WIDTH) + $x) * 4 + 3]) !== 0) {
                $inside = $x >= $x0 && $x < $x1 && $y >= $y0 && $y < $y1;
                $ink[$inside ? 'inside' : 'outside']++;
            }
        }
    }

    return $ink;
}
