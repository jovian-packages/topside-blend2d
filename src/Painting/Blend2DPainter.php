<?php

namespace Jovian\Graphics\Blend2D\Painting;

use BLMatrix2D;
use BLGlyphRun;
use BLPathCore;
use BLImageCore;
use BLContextCore;
use Surface\Fonts\FontLoading;
use Surface\Painting\Painter;
use Surface\Contracts\Painting\DashSupport;
use Surface\Painting\Concerns\PaintsThroughSecondTarget;
use Surface\Contracts\Drawing\PixelFormat;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Image;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Source;
use Surface\Contracts\Drawing\Commands\Spread;
use Surface\Contracts\Drawing\Commands\Stroke;
use Surface\Contracts\Drawing\Commands\FillRule;
use Surface\Contracts\Drawing\Commands\GlyphRun;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Drawing\Commands\ImageFilter;
use Surface\Contracts\Drawing\Commands\ImagePattern;
use Surface\Contracts\Drawing\Commands\LinearGradient;
use Surface\Contracts\Drawing\Commands\RadialGradient;

class Blend2DPainter extends Painter
{
    use PaintsThroughSecondTarget;

    private ?BLImageCore $target_image = null;

    private ?BLContextCore $target_ctx = null;

    private ?BLImageCore $previous_image = null;

    private ?BLContextCore $previous_ctx = null;

    private int $thread_count;

    public function __construct(
        string $name,
        Blend2DPaintingBridge $bridge,
        int $thread_count = 0,
    ) {
        $this->thread_count = $thread_count;
        parent::__construct($name, $bridge);
    }

    private function api(): Blend2DPaintingAPI
    {
        /** @var Blend2DPaintingAPI $api */
        $api = $this->bridge->api();

        return $api;
    }

    private function activeContext(): BLContextCore
    {
        $second = $this->activeSecondTarget();

        if (!is_null($second)) {
            return $second['ctx'];
        }

        return $this->target_ctx;
    }

    protected function allocateTarget(SurfaceGeometry $geometry, ?PixelMemory $into): ?PixelMemory
    {
        $api = $this->api();

        if (!is_null($into)) {
            $image = $api->createImageFromData(
                $geometry->width,
                $geometry->height,
                BL_FORMAT_PRGB32,
                $into->address,
                $into->pitch,
                BL_DATA_ACCESS_MODE_RW,
            );
        } else {
            $image = $api->createImage($geometry->width, $geometry->height, BL_FORMAT_PRGB32);
        }

        if (is_null($image)) {
            return null;
        }

        $ctx = $api->createContext($image, $this->thread_count);

        if (is_null($ctx)) {
            $api->destroyImage($image);

            return null;
        }

        $data = $api->imageData($image);

        if (is_null($data)) {
            $api->endAndDestroyContext($ctx);
            $api->destroyImage($image);

            return null;
        }

        $this->previous_image = $this->target_image;
        $this->previous_ctx = $this->target_ctx;
        $this->target_image = $image;
        $this->target_ctx = $ctx;

        return new PixelMemory($data->pixel_data, $data->stride);
    }

    protected function releasePreviousTarget(): void
    {
        $api = $this->api();

        if (!is_null($this->previous_ctx)) {
            $api->endAndDestroyContext($this->previous_ctx);
            $this->previous_ctx = null;
        }

        if (!is_null($this->previous_image)) {
            $api->destroyImage($this->previous_image);
            $this->previous_image = null;
        }
    }

    protected function freeTarget(): void
    {
        $this->resetSecondTargets();
        $api = $this->api();

        if (!is_null($this->target_ctx)) {
            $api->endAndDestroyContext($this->target_ctx);
            $this->target_ctx = null;
        }

        if (!is_null($this->target_image)) {
            $api->destroyImage($this->target_image);
            $this->target_image = null;
        }
    }

    protected function beginFrame(Matrix $base, array $changed_points, array $changed_pixels): bool
    {
        $this->resetSecondTargets();
        $api = $this->api();
        $ctx = $this->target_ctx;

        $api->restoreClipping($ctx);
        $api->resetTransform($ctx);
        $api->setGlobalAlpha($ctx, 1.0);
        $api->setCompOp($ctx, BlendMode::NORMAL);

        if (empty($changed_points)) {
            $api->clearAll($ctx);
        } else {
            $bbox = $this->boundingBox($changed_pixels);

            if (!is_null($bbox)) {
                $api->clearRectI($ctx, (int) $bbox->x, (int) $bbox->y, (int) $bbox->width, (int) $bbox->height);
                $api->clipToRectI($ctx, (int) $bbox->x, (int) $bbox->y, (int) $bbox->width, (int) $bbox->height);
            }
        }

        $api->assignTransform($ctx, $base);

        return true;
    }

    protected function endFrame(): bool
    {
        $this->finishSecondTargets();

        return $this->api()->flush($this->target_ctx);
    }

    protected function resolveRepainted(SurfaceGeometry $geometry, array $changed_pixels): array
    {
        $bbox = $this->boundingBox($changed_pixels);

        return is_null($bbox) ? [] : [$bbox];
    }

    protected function pathBegin(): mixed
    {
        return $this->api()->createPath();
    }

    protected function pathMoveTo(mixed $builder, float $x, float $y): void
    {
        $this->api()->pathMoveTo($builder, $x, $y);
    }

    protected function pathLineTo(mixed $builder, float $x, float $y): void
    {
        $this->api()->pathLineTo($builder, $x, $y);
    }

    protected function pathCubicTo(
        mixed $builder,
        float $x1,
        float $y1,
        float $x2,
        float $y2,
        float $x,
        float $y,
    ): void {
        $this->api()->pathCubicTo($builder, $x1, $y1, $x2, $y2, $x, $y);
    }

    protected function pathClose(mixed $builder): void
    {
        $this->api()->pathClose($builder);
    }

    protected function pathFinish(mixed $builder): mixed
    {
        return $builder;
    }

    protected function buildSource(Source $source): mixed
    {
        $api = $this->api();

        if ($source instanceof LinearGradient) {
            $stops = array_map(fn($s) => ['offset' => $s->offset, 'color' => $s->color], $source->stops);

            return $api->createLinearGradient(
                $source->x0,
                $source->y0,
                $source->x1,
                $source->y1,
                $source->spread,
                $stops,
            );
        }

        if ($source instanceof RadialGradient) {
            $stops = array_map(fn($s) => ['offset' => $s->offset, 'color' => $s->color], $source->stops);

            return $api->createRadialGradient(
                $source->cx,
                $source->cy,
                $source->radius,
                $source->fx,
                $source->fy,
                $source->focal_radius,
                $source->spread,
                $stops,
            );
        }

        if ($source instanceof ImagePattern) {
            $native_image = $this->resolveImage($source->image);

            if (is_null($native_image)) {
                return 0x00000000;
            }

            return $api->createPattern($native_image, $source->spread, $source->matrix);
        }

        return 0x00000000;
    }

    protected function buildStroke(Stroke $stroke): mixed
    {
        return [
            'width' => $stroke->width,
            'cap' => $stroke->cap,
            'join' => $stroke->join,
            'miter_limit' => $stroke->miter_limit,
            'dashes' => $this->api()->createDashArray($stroke->dashes),
            'dash_offset' => $stroke->dash_offset,
        ];
    }

    protected function buildImage(Image $image): mixed
    {
        $format = $image->format() === PixelFormat::R8 ? BL_FORMAT_A8 : BL_FORMAT_PRGB32;
        $memory = $image->memory();

        return $this->api()->createImageFromData(
            $image->width(),
            $image->height(),
            $format,
            $memory->address,
            $memory->pitch,
            BL_DATA_ACCESS_MODE_RO,
        );
    }

    protected function glyphLibrary(): string
    {
        return 'blend2d';
    }

    /**
     * A run Blend2D set is drawn by glyph id, in a font made from the face Blend2D's font loading
     * driver holds open, with its placements as Blend2D laid them out. A run given as an outline is
     * filled as a path.
     */
    protected function buildGlyphRun(GlyphRun $run): mixed
    {
        if (is_null($run->library())) {
            return ['kind' => 'outline', 'path' => $this->resolvePath($run->outline())];
        }

        $results = ['kind' => 'none'];

        if ($run->count() > 0) {
            $face = FontLoading::driver('blend2d')?->load($run->font());
            $font = is_null($face) ? null : $this->api()->createFont($face->native(), $run->size());

            if (is_null($font)) {
                $this->bridge->logFailure(
                    "Painter [{$this->name}] did not draw a glyph run: its font [{$run->font()->file}] did not open in Blend2D.",
                );
            } else {
                $results = [
                    'kind' => 'glyphs',
                    'font' => $font,
                    'run' => new BLGlyphRun(
                        glyph_data: $run->glyphs(),
                        placement_data: $run->positions(),
                        size: $run->count(),
                        placement_type: $run->placement(),
                        glyph_advance: $run->glyphStride(),
                        placement_advance: $run->positionStride(),
                    ),
                ];
            }
        }

        return $results;
    }

    protected function drawPaint(mixed $source, BlendMode $blend): void
    {
        $api = $this->api();
        $ctx = $this->activeContext();
        $api->setCompOp($ctx, $blend);
        $api->fillAll($ctx, $source);
    }

    protected function drawFillRect(
        float $x,
        float $y,
        float $width,
        float $height,
        mixed $source,
        BlendMode $blend,
    ): void {
        $api = $this->api();
        $ctx = $this->activeContext();
        $api->setCompOp($ctx, $blend);
        $api->fillRect($ctx, $x, $y, $width, $height, $source);
    }

    protected function drawFill(mixed $path, mixed $source, FillRule $rule, BlendMode $blend): void
    {
        $api = $this->api();
        $ctx = $this->activeContext();
        $api->setCompOp($ctx, $blend);
        $api->setFillRule($ctx, $rule);
        $api->fillPath($ctx, $path, $source);
    }

    protected function drawStroke(mixed $path, mixed $stroke, mixed $source, BlendMode $blend): void
    {
        $api = $this->api();
        $ctx = $this->activeContext();
        $api->setCompOp($ctx, $blend);
        $api->setStrokeOptions(
            $ctx,
            $stroke['width'],
            $stroke['cap'],
            $stroke['join'],
            $stroke['miter_limit'],
            $stroke['dashes'],
            $stroke['dash_offset'],
        );
        $api->strokePath($ctx, $path, $source);
    }

    protected function drawGlyphs(mixed $run, float $x, float $y, mixed $source, BlendMode $blend): void
    {
        $api = $this->api();
        $ctx = $this->activeContext();
        $api->setCompOp($ctx, $blend);

        if ($run['kind'] === 'glyphs') {
            $api->fillGlyphRun($ctx, $x, $y, $run['font'], $run['run'], $source);
        } elseif ($run['kind'] === 'outline') {
            $api->setFillRule($ctx, FillRule::NON_ZERO);
            $api->fillPath($ctx, $run['path'], $source, $x, $y);
        }
    }

    protected function drawImageNative(
        mixed $image,
        Rect $from,
        Rect $onto,
        float $opacity,
        ImageFilter $filter,
        BlendMode $blend,
    ): void {
        $api = $this->api();
        $ctx = $this->activeContext();

        $api->save($ctx);
        $api->setCompOp($ctx, $blend);
        $api->setGlobalAlpha($ctx, $opacity);
        $api->setPatternQuality($ctx, $filter);
        $api->blitScaledImage(
            $ctx,
            $onto->x,
            $onto->y,
            $onto->width,
            $onto->height,
            $image,
            (int) $from->x,
            (int) $from->y,
            (int) $from->width,
            (int) $from->height,
        );
        $api->restore($ctx);
    }

    /**
     * Blend2D fills a mask only under a translation that lands on whole pixels; under any other
     * transform `fill_unclipped_mask_d` answers `BL_ERROR_NOT_IMPLEMENTED` (`rastercontext.cpp`).
     * There the mask's rectangle is filled with the source in a second target under the current
     * transform, kept where the mask is with `BL_COMP_OP_DST_IN`, and composited with the blend mode.
     */
    protected function drawMask(mixed $mask, float $x, float $y, mixed $source, BlendMode $blend): void
    {
        $api = $this->api();
        $t = $this->trackedTransform();
        $whole_pixels = $t->xx == 1.0 && $t->yy == 1.0 && $t->xy == 0.0 && $t->yx == 0.0
            && floor($t->x0 + $x) == $t->x0 + $x && floor($t->y0 + $y) == $t->y0 + $y;

        if ($whole_pixels) {
            $ctx = $this->activeContext();
            $api->setCompOp($ctx, $blend);
            $api->fillMask($ctx, $x, $y, $mask, $source);

            return;
        }

        $size = $api->imageData($mask)?->size;

        if (is_null($size)) {
            return;
        }

        $this->pushLayerTarget($this->frameRect(), 1.0, $blend);
        $ctx = $this->activeContext();
        $api->fillRect($ctx, $x, $y, (float) $size->w, (float) $size->h, $source);
        $api->keepWhereMask($ctx, $x, $y, $mask, $size->w, $size->h);
        $this->popLayerTarget();
    }

    private function frameRect(): Rect
    {
        $geometry = $this->geometry();

        return new Rect(0.0, 0.0, (float) $geometry->width, (float) $geometry->height);
    }

    protected function drawSave(): void
    {
        $this->api()->save($this->activeContext());
        $this->recordSecondTargetSave();
    }

    protected function drawRestore(): void
    {
        $this->restoreSecondTargetsForSave();
        $this->api()->restore($this->activeContext());
    }

    protected function drawTransform(Matrix $matrix): void
    {
        $this->api()->concatTransform($this->activeContext(), $matrix);
    }

    /**
     * Blend2D keeps a dash array on its stroke options but never draws it (`pathstroke.cpp` has no
     * dashing), so dashes reach this painter already cut into the path.
     */
    protected function dashes(): DashSupport
    {
        return DashSupport::NONE;
    }

    protected function drawClipRect(float $x, float $y, float $width, float $height): void
    {
        $this->api()->clipToRectD($this->activeContext(), $x, $y, $width, $height);
    }

    protected function drawClipPath(mixed $path, FillRule $rule): void
    {
        $geometry = $this->geometry();
        $bounds = new Rect(0.0, 0.0, (float) $geometry->width, (float) $geometry->height);
        $transform = $this->api()->userTransform($this->activeContext());

        $this->pushPathClipTarget($bounds, ['path' => $path, 'transform' => $transform], $rule);
    }

    protected function drawBeginLayer(float $opacity, BlendMode $blend): void
    {
        $geometry = $this->geometry();
        $bounds = new Rect(0.0, 0.0, (float) $geometry->width, (float) $geometry->height);

        $this->pushLayerTarget($bounds, $opacity, $blend);
    }

    protected function drawEndLayer(): void
    {
        $this->popLayerTarget();
    }

    protected function openSecondTarget(Rect $bounds): mixed
    {
        $api = $this->api();
        $parent_ctx = $this->activeContext();
        $parent_transform = $api->userTransform($parent_ctx);

        $w = max(1, (int) ceil($bounds->width));
        $h = max(1, (int) ceil($bounds->height));

        $image = $api->createImage($w, $h, BL_FORMAT_PRGB32);
        $ctx = $api->createContext($image, 0);
        $api->clearAll($ctx);
        $api->assignBLMatrix($ctx, $parent_transform);

        return ['image' => $image, 'ctx' => $ctx];
    }

    protected function compositeSecondTarget(
        mixed $target,
        Rect $bounds,
        float $opacity,
        BlendMode $blend,
        mixed $clip_path,
        ?FillRule $clip_rule,
    ): void {
        $api = $this->api();
        $api->flush($target['ctx']);

        $parent_ctx = $this->activeContext();
        $api->save($parent_ctx);
        $api->resetTransform($parent_ctx);
        $api->setCompOp($parent_ctx, $blend);
        $api->setGlobalAlpha($parent_ctx, $opacity);

        if (!is_null($clip_path)) {
            /** @var BLPathCore $raw_path */
            $raw_path = $clip_path['path'];
            /** @var BLMatrix2D $clip_transform */
            $clip_transform = $clip_path['transform'];

            $transformed = $api->createTransformedPath($raw_path, $clip_transform);
            $pattern = $api->createPattern($target['image'], Spread::PAD);
            $api->setFillRule($parent_ctx, $clip_rule ?? FillRule::NON_ZERO);
            $api->fillPath($parent_ctx, $transformed, $pattern);
            $api->destroyPattern($pattern);
            $api->destroyPath($transformed);
        } else {
            $api->blitImageAt($parent_ctx, (int) $bounds->x, (int) $bounds->y, $target['image']);
        }

        $api->restore($parent_ctx);
    }

    protected function closeSecondTarget(mixed $target): void
    {
        $api = $this->api();
        $api->endAndDestroyContext($target['ctx']);
        $api->destroyImage($target['image']);
    }

    /**
     * @param list<Rect> $rects
     */
    private function boundingBox(array $rects): ?Rect
    {
        if (empty($rects)) {
            return null;
        }

        $x0 = $rects[0]->x;
        $y0 = $rects[0]->y;
        $x1 = $rects[0]->x + $rects[0]->width;
        $y1 = $rects[0]->y + $rects[0]->height;

        foreach ($rects as $rect) {
            $x0 = min($x0, $rect->x);
            $y0 = min($y0, $rect->y);
            $x1 = max($x1, $rect->x + $rect->width);
            $y1 = max($y1, $rect->y + $rect->height);
        }

        return new Rect($x0, $y0, $x1 - $x0, $y1 - $y0);
    }
}
