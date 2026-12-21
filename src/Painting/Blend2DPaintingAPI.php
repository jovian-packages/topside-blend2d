<?php

namespace Jovian\Graphics\Blend2D\Painting;

use BLRect;
use BLRectI;
use BLPoint;
use BLPointI;
use BLMatrix2D;
use BLGlyphRun;
use BLPathCore;
use BLFontCore;
use BLImageCore;
use BLImageData;
use BLArrayCore;
use BLContextCore;
use BLPatternCore;
use BLGradientCore;
use BLFontFaceCore;
use BLContextCreateInfo;
use BLLinearGradientValues;
use BLRadialGradientValues;
use Surface\Painting\PaintingAPI;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Drawing\Commands\StrokeCap;
use Surface\Contracts\Drawing\Commands\StrokeJoin;
use Surface\Contracts\Drawing\Commands\ImageFilter;

/**
 * Holds every ext-blend2d call and reuses value structs across calls so drawing hot paths do not
 * allocate new BLRect / BLPoint / BLMatrix2D objects per command.
 */
class Blend2DPaintingAPI extends PaintingAPI
{
    private ?BLRect $rect = null;

    private ?BLRectI $rect_i = null;

    private ?BLPoint $point = null;

    private ?BLPoint $origin = null;

    private ?BLPointI $point_i = null;

    private ?BLMatrix2D $matrix = null;

    /** @var array<int, list<\BLContextCookie>> */
    private array $cookies = [];

    public function available(): bool
    {
        return extension_loaded('blend2d');
    }

    private function initStructs(): void
    {
        if (is_null($this->rect)) {
            $this->rect = new BLRect();
            $this->rect_i = new BLRectI();
            $this->point = new BLPoint();
            $this->origin = new BLPoint(0.0, 0.0);
            $this->point_i = new BLPointI();
            $this->matrix = new BLMatrix2D();
        }
    }

    public function createImage(int $width, int $height, int $format): ?BLImageCore
    {
        $image = new BLImageCore();

        if (bl_image_init_as($image, $width, $height, $format) !== BL_SUCCESS) {
            return null;
        }

        return $image;
    }

    public function createImageFromData(
        int $width,
        int $height,
        int $format,
        int $address,
        int $stride,
        int $access_flags,
    ): ?BLImageCore {
        $image = new BLImageCore();
        $ptr = $address;

        if (bl_image_init_as_from_data($image, $width, $height, $format, $ptr, $stride, $access_flags) !== BL_SUCCESS) {
            return null;
        }

        return $image;
    }

    public function imageData(BLImageCore $image): ?BLImageData
    {
        $data = null;

        if (bl_image_get_data($image, $data) !== BL_SUCCESS) {
            return null;
        }

        return $data;
    }

    public function destroyImage(BLImageCore $image): void
    {
        bl_image_destroy($image);
    }

    public function createContext(BLImageCore $image, int $thread_count = 0): ?BLContextCore
    {
        $this->initStructs();
        $ctx = new BLContextCore();
        $cci = $thread_count > 0 ? new BLContextCreateInfo(thread_count: $thread_count) : null;

        if (bl_context_init_as($ctx, $image, $cci) !== BL_SUCCESS) {
            return null;
        }

        return $ctx;
    }

    public function endAndDestroyContext(BLContextCore $ctx): void
    {
        unset($this->cookies[spl_object_id($ctx)]);
        bl_context_end($ctx);
        bl_context_destroy($ctx);
    }

    public function flush(BLContextCore $ctx): bool
    {
        return bl_context_flush($ctx, BL_CONTEXT_FLUSH_SYNC) === BL_SUCCESS;
    }

    public function clearAll(BLContextCore $ctx): void
    {
        bl_context_clear_all($ctx);
    }

    public function clearRectI(BLContextCore $ctx, int $x, int $y, int $w, int $h): void
    {
        $this->initStructs();
        $this->rect_i->x = $x;
        $this->rect_i->y = $y;
        $this->rect_i->w = $w;
        $this->rect_i->h = $h;
        bl_context_clear_rect_i($ctx, $this->rect_i);
    }

    public function clipToRectI(BLContextCore $ctx, int $x, int $y, int $w, int $h): void
    {
        $this->initStructs();
        $this->rect_i->x = $x;
        $this->rect_i->y = $y;
        $this->rect_i->w = $w;
        $this->rect_i->h = $h;
        bl_context_clip_to_rect_i($ctx, $this->rect_i);
    }

    public function clipToRectD(BLContextCore $ctx, float $x, float $y, float $w, float $h): void
    {
        $this->initStructs();
        $this->rect->x = $x;
        $this->rect->y = $y;
        $this->rect->w = $w;
        $this->rect->h = $h;
        bl_context_clip_to_rect_d($ctx, $this->rect);
    }

    public function restoreClipping(BLContextCore $ctx): void
    {
        bl_context_restore_clipping($ctx);
    }

    public function save(BLContextCore $ctx): void
    {
        $cookie = null;
        bl_context_save($ctx, $cookie);
        $this->cookies[spl_object_id($ctx)][] = $cookie;
    }

    public function restore(BLContextCore $ctx): void
    {
        $id = spl_object_id($ctx);
        $cookie = !empty($this->cookies[$id]) ? array_pop($this->cookies[$id]) : null;
        bl_context_restore($ctx, $cookie);
    }

    public function resetTransform(BLContextCore $ctx): void
    {
        bl_context_apply_transform_op($ctx, BL_TRANSFORM_OP_RESET, null);
    }

    public function assignTransform(BLContextCore $ctx, Matrix $matrix): void
    {
        $this->initStructs();
        $this->fillMatrix($matrix);
        bl_context_apply_transform_op($ctx, BL_TRANSFORM_OP_ASSIGN, $this->matrix);
    }

    public function concatTransform(BLContextCore $ctx, Matrix $matrix): void
    {
        $this->initStructs();
        $this->fillMatrix($matrix);
        bl_context_apply_transform_op($ctx, BL_TRANSFORM_OP_TRANSFORM, $this->matrix);
    }

    public function assignBLMatrix(BLContextCore $ctx, BLMatrix2D $matrix): void
    {
        bl_context_apply_transform_op($ctx, BL_TRANSFORM_OP_ASSIGN, $matrix);
    }

    public function userTransform(BLContextCore $ctx): BLMatrix2D
    {
        $out = null;
        bl_context_get_user_transform($ctx, $out);

        return $out ?? new BLMatrix2D(1.0, 0.0, 0.0, 1.0, 0.0, 0.0);
    }

    public function setCompOp(BLContextCore $ctx, BlendMode $blend): void
    {
        bl_context_set_comp_op($ctx, $this->compOp($blend));
    }

    public function setFillRule(BLContextCore $ctx, FillRule $rule): void
    {
        bl_context_set_fill_rule(
            $ctx,
            $rule === FillRule::EVEN_ODD ? BL_FILL_RULE_EVEN_ODD : BL_FILL_RULE_NON_ZERO,
        );
    }

    public function setGlobalAlpha(BLContextCore $ctx, float $alpha): void
    {
        bl_context_set_global_alpha($ctx, $alpha);
    }

    public function setPatternQuality(BLContextCore $ctx, ImageFilter $filter): void
    {
        bl_context_set_hint(
            $ctx,
            BL_CONTEXT_HINT_PATTERN_QUALITY,
            $filter === ImageFilter::NEAREST ? BL_PATTERN_QUALITY_NEAREST : BL_PATTERN_QUALITY_BILINEAR,
        );
    }

    public function fillAll(BLContextCore $ctx, mixed $source): void
    {
        if (is_int($source)) {
            bl_context_fill_all_rgba32($ctx, $source);
        } else {
            bl_context_fill_all_ext($ctx, $source);
        }
    }

    public function fillRect(BLContextCore $ctx, float $x, float $y, float $w, float $h, mixed $source): void
    {
        $this->initStructs();
        $this->rect->x = $x;
        $this->rect->y = $y;
        $this->rect->w = $w;
        $this->rect->h = $h;

        if (is_int($source)) {
            bl_context_fill_rect_d_rgba32($ctx, $this->rect, $source);
        } else {
            bl_context_fill_rect_d_ext($ctx, $this->rect, $source);
        }
    }

    public function fillPath(BLContextCore $ctx, BLPathCore $path, mixed $source, float $ox = 0.0, float $oy = 0.0): void
    {
        $this->initStructs();
        $this->point->x = $ox;
        $this->point->y = $oy;

        if (is_int($source)) {
            bl_context_fill_path_d_rgba32($ctx, $this->point, $path, $source);
        } else {
            bl_context_fill_path_d_ext($ctx, $this->point, $path, $source);
        }
    }

    public function setStrokeOptions(
        BLContextCore $ctx,
        float $width,
        StrokeCap $cap,
        StrokeJoin $join,
        float $miter_limit,
        ?BLArrayCore $dashes,
        float $dash_offset,
    ): void {
        bl_context_set_stroke_width($ctx, $width);
        bl_context_set_stroke_caps($ctx, match ($cap) {
            StrokeCap::BUTT => BL_STROKE_CAP_BUTT,
            StrokeCap::ROUND => BL_STROKE_CAP_ROUND,
            StrokeCap::SQUARE => BL_STROKE_CAP_SQUARE,
        });
        bl_context_set_stroke_join($ctx, match ($join) {
            StrokeJoin::MITER => BL_STROKE_JOIN_MITER_CLIP,
            StrokeJoin::ROUND => BL_STROKE_JOIN_ROUND,
            StrokeJoin::BEVEL => BL_STROKE_JOIN_BEVEL,
        });
        bl_context_set_stroke_miter_limit($ctx, $miter_limit);
        bl_context_set_stroke_dash_offset($ctx, $dash_offset);

        if (!is_null($dashes)) {
            bl_context_set_stroke_dash_array_object($ctx, $dashes);
        }
    }

    /**
     * @param list<float> $dashes
     */
    public function createDashArray(array $dashes): BLArrayCore
    {
        $array = new BLArrayCore();
        bl_array_init($array, BL_OBJECT_TYPE_ARRAY_FLOAT64);

        if (!empty($dashes)) {
            $packed = pack('d*', ...$dashes);
            bl_array_assign_data($array, $packed, count($dashes));
        }

        return $array;
    }

    public function strokePath(BLContextCore $ctx, BLPathCore $path, mixed $source): void
    {
        $this->initStructs();

        if (is_int($source)) {
            bl_context_stroke_path_d_rgba32($ctx, $this->origin, $path, $source);
        } else {
            bl_context_stroke_path_d_ext($ctx, $this->origin, $path, $source);
        }
    }

    public function blitImageAt(BLContextCore $ctx, int $x, int $y, BLImageCore $image): void
    {
        $this->initStructs();
        $this->point_i->x = $x;
        $this->point_i->y = $y;
        bl_context_blit_image_i($ctx, $this->point_i, $image, null);
    }

    public function blitScaledImage(
        BLContextCore $ctx,
        float $dx,
        float $dy,
        float $dw,
        float $dh,
        BLImageCore $image,
        int $sx,
        int $sy,
        int $sw,
        int $sh,
    ): void {
        $this->initStructs();
        $this->rect->x = $dx;
        $this->rect->y = $dy;
        $this->rect->w = $dw;
        $this->rect->h = $dh;

        $this->rect_i->x = $sx;
        $this->rect_i->y = $sy;
        $this->rect_i->w = $sw;
        $this->rect_i->h = $sh;

        bl_context_blit_scaled_image_d($ctx, $this->rect, $image, $this->rect_i);
    }

    /**
     * Keeps what the context holds only where the mask is: the mask image blitted over its rectangle
     * at (x, y) under the context's transform with `BL_COMP_OP_DST_IN`.
     */
    public function keepWhereMask(BLContextCore $ctx, float $x, float $y, BLImageCore $mask, int $width, int $height): void
    {
        bl_context_set_comp_op($ctx, BL_COMP_OP_DST_IN);
        $this->blitScaledImage($ctx, $x, $y, (float) $width, (float) $height, $mask, 0, 0, $width, $height);
    }

    public function fillMask(BLContextCore $ctx, float $x, float $y, BLImageCore $mask, mixed $source): void
    {
        $this->initStructs();
        $this->point->x = $x;
        $this->point->y = $y;

        if (is_int($source)) {
            bl_context_fill_mask_d_rgba32($ctx, $this->point, $mask, null, $source);
        } else {
            bl_context_fill_mask_d_ext($ctx, $this->point, $mask, null, $source);
        }
    }

    public function fillGlyphRun(
        BLContextCore $ctx,
        float $x,
        float $y,
        BLFontCore $font,
        BLGlyphRun $run,
        mixed $source,
    ): void {
        $this->initStructs();
        $this->point->x = $x;
        $this->point->y = $y;

        if (is_int($source)) {
            bl_context_fill_glyph_run_d_rgba32($ctx, $this->point, $font, $run, $source);
        } else {
            bl_context_fill_glyph_run_d_ext($ctx, $this->point, $font, $run, $source);
        }
    }

    public function createPath(): BLPathCore
    {
        $path = new BLPathCore();
        bl_path_init($path);

        return $path;
    }

    public function pathMoveTo(BLPathCore $path, float $x, float $y): void
    {
        bl_path_move_to($path, $x, $y);
    }

    public function pathLineTo(BLPathCore $path, float $x, float $y): void
    {
        bl_path_line_to($path, $x, $y);
    }

    public function pathCubicTo(
        BLPathCore $path,
        float $x1,
        float $y1,
        float $x2,
        float $y2,
        float $x,
        float $y,
    ): void {
        bl_path_cubic_to($path, $x1, $y1, $x2, $y2, $x, $y);
    }

    public function pathClose(BLPathCore $path): void
    {
        bl_path_close($path);
    }

    public function createTransformedPath(BLPathCore $source, BLMatrix2D $matrix): BLPathCore
    {
        $out = new BLPathCore();
        bl_path_init($out);
        bl_path_add_transformed_path($out, $source, $matrix);

        return $out;
    }

    public function destroyPath(BLPathCore $path): void
    {
        bl_path_destroy($path);
    }

    /**
     * @param list<array{offset: float, color: int}> $stops
     */
    public function createLinearGradient(
        float $x0,
        float $y0,
        float $x1,
        float $y1,
        Spread $spread,
        array $stops,
    ): BLGradientCore {
        $gradient = new BLGradientCore();
        bl_gradient_init($gradient);
        bl_gradient_create(
            $gradient,
            BL_GRADIENT_TYPE_LINEAR,
            new BLLinearGradientValues($x0, $y0, $x1, $y1),
            $this->extendMode($spread),
            [],
            0,
            null,
        );

        foreach ($stops as $stop) {
            bl_gradient_add_stop_rgba32($gradient, $stop['offset'], $stop['color']);
        }

        return $gradient;
    }

    /**
     * @param list<array{offset: float, color: int}> $stops
     */
    public function createRadialGradient(
        float $cx,
        float $cy,
        float $radius,
        float $fx,
        float $fy,
        float $focal_radius,
        Spread $spread,
        array $stops,
    ): BLGradientCore {
        $gradient = new BLGradientCore();
        bl_gradient_init($gradient);
        bl_gradient_create(
            $gradient,
            BL_GRADIENT_TYPE_RADIAL,
            new BLRadialGradientValues($cx, $cy, $fx, $fy, $radius, $focal_radius),
            $this->extendMode($spread),
            [],
            0,
            null,
        );

        foreach ($stops as $stop) {
            bl_gradient_add_stop_rgba32($gradient, $stop['offset'], $stop['color']);
        }

        return $gradient;
    }

    public function createPattern(BLImageCore $image, Spread $spread, ?Matrix $matrix = null): BLPatternCore
    {
        $this->initStructs();
        $pattern = new BLPatternCore();
        bl_pattern_init($pattern);

        $bl_matrix = null;

        if (!is_null($matrix)) {
            $this->fillMatrix($matrix);
            $bl_matrix = $this->matrix;
        }

        bl_pattern_create($pattern, $image, null, $this->extendMode($spread), $bl_matrix);

        return $pattern;
    }

    /**
     * The face at $size, for drawing glyph runs; null when Blend2D refuses the size. The font keeps
     * its own reference to the face.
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

    public function destroyPattern(BLPatternCore $pattern): void
    {
        bl_pattern_destroy($pattern);
    }

    private function fillMatrix(Matrix $matrix): void
    {
        $this->matrix->m00 = $matrix->xx;
        $this->matrix->m01 = $matrix->yx;
        $this->matrix->m10 = $matrix->xy;
        $this->matrix->m11 = $matrix->yy;
        $this->matrix->m20 = $matrix->x0;
        $this->matrix->m21 = $matrix->y0;
    }

    private function extendMode(Spread $spread): int
    {
        return match ($spread) {
            Spread::PAD => BL_EXTEND_MODE_PAD,
            Spread::REPEAT => BL_EXTEND_MODE_REPEAT,
            Spread::REFLECT => BL_EXTEND_MODE_REFLECT,
        };
    }

    private function compOp(BlendMode $blend): int
    {
        return match ($blend) {
            BlendMode::NORMAL => BL_COMP_OP_SRC_OVER,
            BlendMode::MULTIPLY => BL_COMP_OP_MULTIPLY,
            BlendMode::SCREEN => BL_COMP_OP_SCREEN,
            BlendMode::OVERLAY => BL_COMP_OP_OVERLAY,
            BlendMode::DARKEN => BL_COMP_OP_DARKEN,
            BlendMode::LIGHTEN => BL_COMP_OP_LIGHTEN,
            BlendMode::COLOR_DODGE => BL_COMP_OP_COLOR_DODGE,
            BlendMode::COLOR_BURN => BL_COMP_OP_COLOR_BURN,
            BlendMode::HARD_LIGHT => BL_COMP_OP_HARD_LIGHT,
            BlendMode::SOFT_LIGHT => BL_COMP_OP_SOFT_LIGHT,
            BlendMode::DIFFERENCE => BL_COMP_OP_DIFFERENCE,
            BlendMode::EXCLUSION => BL_COMP_OP_EXCLUSION,
            BlendMode::ADD => BL_COMP_OP_PLUS,
        };
    }
}
