<?php

namespace Jovian\Graphics\Blend2D\Images;

use Surface\Images\DecodedImage;
use Surface\Images\ImagesLibraryConnectionBridge;

class Blend2DImageBridge extends ImagesLibraryConnectionBridge
{
    public function bringOnline(): bool
    {
        /** @var Blend2DImagesAPI $api */
        $api = $this->api;

        if (!$api->available()) {
            $this->logFailure('Blend2D image library is not available: ext-blend2d is not loaded.');

            return false;
        }

        return $this->occupy(true);
    }

    public function takeOffline(): bool
    {
        if (!$this->occupied()) {
            return true;
        }

        if ($this->imagesLoaded()) {
            $this->logFailure('Blend2D image library refused to go offline: an image still holds its pixels.');

            return false;
        }

        $this->occupy(false);

        return true;
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new Blend2DImagesAPI();
    }

    protected function factoryImage(string $path): ?DecodedImage
    {
        return new Blend2DDecodedImage($path, $this);
    }
}
