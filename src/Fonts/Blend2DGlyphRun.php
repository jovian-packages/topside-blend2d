<?php

namespace Jovian\Graphics\Blend2D\Fonts;

use BLGlyphRun;
use BLGlyphBufferCore;
use Surface\Contracts\Fonts\SetLine;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\FontSource;

/**
 * A line of text Blend2D set. Its glyph ids and placements stay in Blend2D's glyph buffer, which this
 * run holds so they live as long as it does. Only a Blend2D painter draws it.
 */
final readonly class Blend2DGlyphRun implements SetLine
{
    /**
     * @param BLGlyphRun $run the buffer's glyph run, its addresses pointing into $buffer
     */
    public function __construct(
        private BLGlyphBufferCore $buffer,
        private BLGlyphRun $run,
        private FontSource $font,
        private float $size,
        private float $advance,
        private float $ascent,
        private float $descent,
    ) {}

    public function count(): int
    {
        return $this->run->size;
    }

    public function glyphs(): int
    {
        return $this->run->glyph_data;
    }

    public function glyphStride(): int
    {
        return $this->run->glyph_advance;
    }

    public function positions(): int
    {
        return $this->run->placement_data;
    }

    public function positionStride(): int
    {
        return $this->run->placement_advance;
    }

    /**
     * Blend2D's BLGlyphPlacementType: after shaping, an offset and an advance in design units.
     */
    public function placement(): int
    {
        return $this->run->placement_type;
    }

    public function size(): float
    {
        return $this->size;
    }

    public function font(): FontSource
    {
        return $this->font;
    }

    public function library(): string
    {
        return 'blend2d';
    }

    /**
     * Blend2D sets its glyphs into memory, so the run keeps no text.
     */
    public function text(): ?string
    {
        return null;
    }

    public function outline(): ?Path
    {
        return null;
    }

    /**
     * How far the line moves along its baseline, in pixels at its size.
     */
    public function advance(): float
    {
        return $this->advance;
    }

    /**
     * How far the font rises above the baseline, in pixels at its size.
     */
    public function ascent(): float
    {
        return $this->ascent;
    }

    /**
     * How far the font drops below the baseline, in pixels at its size.
     */
    public function descent(): float
    {
        return $this->descent;
    }

    /**
     * The glyph buffer the run's addresses point into.
     */
    public function buffer(): BLGlyphBufferCore
    {
        return $this->buffer;
    }
}
