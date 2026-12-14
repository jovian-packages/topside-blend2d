<?php

namespace Jovian\Graphics\Blend2D\Images;

use BLImageCore;
use BLImageData;
use Surface\Images\ImagesAPI;

/**
 * Holds every ext-blend2d call the image decoder makes.
 */
class Blend2DImagesAPI extends ImagesAPI
{
    public function available(): bool
    {
        return extension_loaded('blend2d');
    }

    /**
     * The file read with Blend2D's built-in codecs and converted to premultiplied ARGB32; null when
     * Blend2D refuses either.
     */
    public function readFile(string $path): ?BLImageCore
    {
        $results = null;
        $image = new BLImageCore();
        bl_image_init($image);

        if (bl_image_read_from_file($image, $path, null) === BL_SUCCESS
            && bl_image_convert($image, BL_FORMAT_PRGB32) === BL_SUCCESS) {
            $results = $image;
        } else {
            bl_image_destroy($image);
        }

        return $results;
    }

    public function imageData(BLImageCore $image): ?BLImageData
    {
        $data = null;

        if (bl_image_get_data($image, $data) !== BL_SUCCESS) {
            $data = null;
        }

        return $data;
    }

    public function destroyImage(BLImageCore $image): void
    {
        bl_image_destroy($image);
    }
}
