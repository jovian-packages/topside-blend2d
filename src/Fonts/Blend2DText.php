<?php

namespace Jovian\Graphics\Blend2D\Fonts;

use Surface\Fonts\FontLoading;
use Voyager\Contracts\Core\FrameworkCore;
use Surface\Contracts\Fonts\OpensFonts;
use Surface\Contracts\Fonts\LoadedFont;
use Surface\Contracts\Fonts\TextSettingDriver;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * Sets text with Blend2D. The font is opened by Blend2D's own font loading driver, the text is
 * shaped with the font's tables and the line is measured, all in Blend2D's memory, so the run that
 * comes back is one a Blend2D painter draws.
 */
class Blend2DText implements TextSettingDriver, OpensFonts
{
    /**
     * The fonts open() opened, by file and face.
     *
     * @var array<string, LoadedFont>
     */
    protected array $opened = [];

    protected Blend2DFontsAPI $api;

    public function __construct(
        protected FrameworkCore $app,
    ) {
        $this->api = new Blend2DFontsAPI();
    }

    /**
     * The UTF-8 $text set on one line in the face $font names, at $size; null when the font does not
     * open in Blend2D or Blend2D refuses the text.
     */
    public function line(string $text, FontSource $font, float $size): ?Blend2DGlyphRun
    {
        $results = null;
        $loaded = FontLoading::driver('blend2d')?->load($font);

        if (is_null($loaded)) {
            $this->logFailure("Text was not set: font [{$font->file}] did not open in Blend2D.");
        } else {
            $bl_font = $this->api->createFont($loaded->native(), $size);
            $buffer = is_null($bl_font) ? null : $this->api->shape($bl_font, $text);
            $text_metrics = is_null($buffer) ? null : $this->api->textMetrics($bl_font, $buffer);
            $font_metrics = is_null($text_metrics) ? null : $this->api->fontMetrics($bl_font);

            if (is_null($font_metrics)) {
                $this->logFailure("Text was not set: Blend2D refused it in font [{$font->file}] at size [{$size}].");
            } else {
                $results = new Blend2DGlyphRun(
                    $buffer,
                    $this->api->glyphRun($buffer),
                    $loaded->source(),
                    $size,
                    $text_metrics->advance->x,
                    $font_metrics->ascent,
                    $font_metrics->descent,
                );
            }
        }

        return $results;
    }

    /**
     * Opens the face $font names with Blend2D's font loading driver, which sets every line in it.
     */
    public function open(FontSource $font): bool
    {
        $loaded = FontLoading::driver('blend2d')?->load($font);

        if (!is_null($loaded)) {
            $this->opened[$font->key()] = $loaded;
        }

        return !is_null($loaded);
    }

    /**
     * Closes the face open() opened for $font in Blend2D.
     */
    public function close(FontSource $font): void
    {
        $key = $font->key();
        ($this->opened[$key] ?? null)?->release();
        unset($this->opened[$key]);
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function logFailure(string $message, array $context = []): void
    {
        if ($this->app->has('log')) {
            $this->app->make('log')->warning($message, $context);
        }
    }
}
