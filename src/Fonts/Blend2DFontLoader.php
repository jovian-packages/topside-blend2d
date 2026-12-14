<?php

namespace Jovian\Graphics\Blend2D\Fonts;

use Surface\Fonts\FontLoader;
use Surface\Fonts\LoadedFont;
use Surface\Contracts\Drawing\Commands\FontSource;

class Blend2DFontLoader extends FontLoader
{
    public function bringOnline(): bool
    {
        $results = $this->online();

        if (!$results) {
            /** @var Blend2DFontsAPI $api */
            $api = $this->api;

            if ($api->available()) {
                $results = $this->occupy(true);
            } else {
                $this->logFailure('Blend2D font library is not available: ext-blend2d is not loaded.');
            }
        }

        return $results;
    }

    public function takeOffline(): bool
    {
        $results = !$this->fontsLoaded();

        if ($results) {
            $this->occupy(false);
        } else {
            $this->logFailure('Blend2D font library refused to go offline: a font is still open.');
        }

        return $results;
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new Blend2DFontsAPI();
    }

    protected function factoryFont(FontSource $source): ?LoadedFont
    {
        return new Blend2DLoadedFont($source, $this);
    }
}
