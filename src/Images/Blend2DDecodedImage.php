<?php

namespace Jovian\Graphics\Blend2D\Images;

use BLImageCore;
use Surface\Images\DecodedImage;
use Surface\Contracts\Drawing\PixelMemory;
use Surface\Contracts\Images\StateMachines\ImageLoaded;

/**
 * An image file read by Blend2D. Its BLImageCore owns the pixels.
 */
class Blend2DDecodedImage extends DecodedImage
{
    protected ?BLImageCore $native = null;

    protected function decode(): ?ImageLoaded
    {
        $results = null;
        /** @var Blend2DImagesAPI $api */
        $api = $this->bridge->api();
        $image = $api->readFile($this->path);
        $data = is_null($image) ? null : $api->imageData($image);

        if (!is_null($data)) {
            $this->native = $image;
            $results = new ImageLoaded($data->size->w, $data->size->h, new PixelMemory($data->pixel_data, $data->stride));
        } elseif (!is_null($image)) {
            $api->destroyImage($image);
        }

        return $results;
    }

    protected function free(): void
    {
        if (!is_null($this->native)) {
            /** @var Blend2DImagesAPI $api */
            $api = $this->bridge->api();
            $api->destroyImage($this->native);
            $this->native = null;
        }
    }
}
