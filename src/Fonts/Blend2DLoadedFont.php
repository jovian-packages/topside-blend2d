<?php

namespace Jovian\Graphics\Blend2D\Fonts;

use BLFontFaceCore;
use Surface\Fonts\LoadedFont;

/**
 * A font face opened by Blend2D. Its handle is the BLFontFaceCore a Blend2D font is made from.
 */
class Blend2DLoadedFont extends LoadedFont
{
    protected function open(): ?BLFontFaceCore
    {
        /** @var Blend2DFontsAPI $api */
        $api = $this->loader->api();

        // Blend2D makes a face from a file and a face index and has no call that takes a variable
        // font's named instance, so a source that names one is refused before Blend2D is asked.
        return $this->source->instance === 0
            ? $api->createFace($this->source->file, $this->source->face_index)
            : null;
    }

    protected function close(): void
    {
        /** @var Blend2DFontsAPI $api */
        $api = $this->loader->api();
        $api->destroyFace($this->native);
    }
}
