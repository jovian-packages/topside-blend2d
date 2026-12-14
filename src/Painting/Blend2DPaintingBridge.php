<?php

namespace Jovian\Graphics\Blend2D\Painting;

use Surface\Fonts\FontsServiceProvider;
use Surface\Painting\PaintingLibraryConnectionBridge;
use Jovian\Graphics\Blend2D\Providers\Blend2DServiceProvider;
use Surface\Contracts\Painting\Painter as PainterContract;

class Blend2DPaintingBridge extends PaintingLibraryConnectionBridge
{
    public function bringOnline(): bool
    {
        /** @var Blend2DPaintingAPI $api */
        $api = $this->api;

        if (!$api->available()) {
            $this->logFailure('Blend2D painting library is not available: ext-blend2d is not loaded.');

            return false;
        }

        if ($this->occupied()) {
            return true;
        }

        return $this->occupy(true);
    }

    public function takeOffline(): bool
    {
        if (!$this->occupied()) {
            return true;
        }

        if ($this->paintersPrepared()) {
            $this->logFailure('Blend2D painting library refused to go offline: a painter still holds a target.');

            return false;
        }

        $this->occupy(false);

        return true;
    }

    /**
     * A Blend2D painter opens the font of each run it draws through Blend2D's font loading driver,
     * which this package's provider adds to the Fonts component's manager.
     */
    public static function paintingSideProviders(): array
    {
        return [FontsServiceProvider::class, Blend2DServiceProvider::class];
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new Blend2DPaintingAPI();
    }

    protected function factoryPainter(string $name): ?PainterContract
    {
        $threads = (int) ($this->app['config']['painting.libraries.blend2d.threads'] ?? 0);

        return new Blend2DPainter($name, $this, $threads);
    }
}
