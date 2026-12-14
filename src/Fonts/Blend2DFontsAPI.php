<?php

namespace Jovian\Graphics\Blend2D\Fonts;

use BLFontCore;
use BLGlyphRun;
use BLFontMetrics;
use BLTextMetrics;
use BLFontDataCore;
use BLFontFaceCore;
use BLGlyphBufferCore;
use Surface\Fonts\FontsAPI;

/**
 * Holds every ext-blend2d call this package's font work makes: opening a face, and setting text in it.
 */
class Blend2DFontsAPI extends FontsAPI
{
    public function available(): bool
    {
        return extension_loaded('blend2d');
    }

    /**
     * The face at $face_index in the file, read by Blend2D; null when it refuses the file or the
     * index. The face keeps its own reference to the file's data.
     */
    public function createFace(string $file, int $face_index): ?BLFontFaceCore
    {
        $results = null;
        $data = new BLFontDataCore();
        bl_font_data_init($data);

        if (bl_font_data_create_from_file($data, $file, 0) === BL_SUCCESS) {
            $face = new BLFontFaceCore();
            bl_font_face_init($face);

            if (bl_font_face_create_from_data($face, $data, $face_index) === BL_SUCCESS) {
                $results = $face;
            } else {
                bl_font_face_destroy($face);
            }
        }

        bl_font_data_destroy($data);

        return $results;
    }

    public function destroyFace(BLFontFaceCore $face): void
    {
        bl_font_face_destroy($face);
    }

    /**
     * The face at $size; null when Blend2D refuses the size. The font keeps its own reference to the
     * face.
     */
    public function createFont(BLFontFaceCore $face, float $size): ?BLFontCore
    {
        $results = null;
        $font = new BLFontCore();
        bl_font_init($font);

        if (bl_font_create_from_face($font, $face, $size) === BL_SUCCESS) {
            $results = $font;
        }

        return $results;
    }

    /**
     * The UTF-8 $text mapped to the font's glyphs and placed by its tables, each glyph's placement an
     * offset and an advance in the face's design units; null when Blend2D refuses the text.
     */
    public function shape(BLFontCore $font, string $text): ?BLGlyphBufferCore
    {
        $results = null;
        $buffer = new BLGlyphBufferCore();
        bl_glyph_buffer_init($buffer);

        if (
            bl_glyph_buffer_set_text($buffer, $text, strlen($text), BL_TEXT_ENCODING_UTF8) === BL_SUCCESS
            && bl_font_shape($font, $buffer) === BL_SUCCESS
        ) {
            $results = $buffer;
        }

        return $results;
    }

    /**
     * The buffer's glyph run: its glyph_data and placement_data are addresses into the buffer, good
     * while the buffer is not changed.
     */
    public function glyphRun(BLGlyphBufferCore $buffer): BLGlyphRun
    {
        return bl_glyph_buffer_get_glyph_run($buffer);
    }

    /**
     * How far the shaped text advances and the box its glyphs cover, in pixels at the font's size;
     * null when Blend2D refuses.
     */
    public function textMetrics(BLFontCore $font, BLGlyphBufferCore $buffer): ?BLTextMetrics
    {
        $out = null;

        return bl_font_get_text_metrics($font, $buffer, $out) === BL_SUCCESS ? $out : null;
    }

    /**
     * The font's ascent, descent and line gap, in pixels at its size; null when Blend2D refuses.
     */
    public function fontMetrics(BLFontCore $font): ?BLFontMetrics
    {
        $out = null;

        return bl_font_get_metrics($font, $out) === BL_SUCCESS ? $out : null;
    }
}
