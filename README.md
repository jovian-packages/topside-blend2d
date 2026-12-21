# jovian/topside-blend2d

Render [Venusian Topside](https://github.com/VenusianPHP/topside) command buffers into pixel memory with Blend2D. The same package can decode images, open font faces and shape UTF-8 text, even when another library paints the final frame.

## Requirements

- Linux or macOS with PHP `~8.4.27 || ^8.5.12`, including PHP 8.6.
- [ext-blend2d](https://github.com/php-io-extensions/blend2d) `^0.12.0`. The extension includes the native rendering library.
- Topside 0.12. No other Jovian package is required.

## Install

Choose the native package for your PHP version and thread mode. These examples use PHP 8.4 NTS.

| Platform | Command |
|---|---|
| macOS with [Homebrew](https://github.com/php-io-extensions/homebrew-tap) | `brew install php-io-extensions/tap/php8.4-blend2d` |
| Debian or Ubuntu with the [APT repository](https://github.com/php-io-extensions/apt) configured | `sudo apt install php8.4-blend2d` |

Check the extension in the PHP that runs your application. Once the Composer release is available, install the driver in your Topside project.

```bash
php --ri blend2d
composer require jovian/topside-blend2d:^0.12.0
```

## Config

Venusian discovers [Blend2DServiceProvider](src/Providers/Blend2DServiceProvider.php) through Composer. Select the services you need in the application's environment.

| Setting | Effect |
|---|---|
| `DEFAULT_PAINTING_ENGINE=blend2d` | Paint with Blend2D and use its own font and text drivers. |
| `DEFAULT_IMAGES_ENGINE=blend2d` | Decode images to premultiplied 32-bit pixels. |
| `PAINTING_TEXT_LIBRARY=blend2d` | Shape text and paint glyph masks for a painter that delegates text. |
| `BLEND2D_THREADS=0` | Use the default native context. A positive value requests a Blend2D thread count, independent of Topside's routing. |

## Use

For an offscreen frame in the current process, use the registered bridge. This example assumes a bootstrapped application in `$app` and a dedicated bridge lifecycle.

```php
use Surface\Contracts\Drawing\SurfaceGeometry;
use Surface\Drawing\CommandBuffer;

$bridge = $app['painting-bridge:blend2d'];
if (!$bridge->bringOnline()) {
    throw new RuntimeException('Blend2D is unavailable.');
}

$painter = $bridge->painter('preview');
try {
    if (!$painter?->prepare(new SurfaceGeometry(320, 180))) {
        throw new RuntimeException('Could not prepare the preview.');
    }

    $frame = new CommandBuffer();
    $frame->paint(0xFF112233);
    $frame->fillRect(16.0, 16.0, 96.0, 48.0, 0xFFFFCC00);
    $frame->finish();

    if (!$painter->render($frame)) {
        throw new RuntimeException('Could not render the preview.');
    }

    $pixels = $painter->memory();
    // Read or copy the pixels here, using $pixels->pitch for the row stride.
} finally {
    $painter?->release();
    $bridge->takeOffline();
}
```

The painter owns this target until release or replacement. If you pass your own `PixelMemory` to `prepare()`, keep it writable and alive for the full lifetime of the target. A bridge refuses to go offline while a painter still holds a target.

For routed painting, use Topside's `Painting::painter()` and await the submitted frame before reading pixels. The process route uses [ext-posi](https://github.com/php-io-extensions/posi) for shared memory. The thread route needs ZTS PHP with `ext-parallel`.

## Testing

The [test suite](tests/Unit) checks shared scenes, image decoding, font loading, text layout and routed rendering. Load `ext-posi` 0.12 alongside Blend2D. On Ubuntu install `fonts-dejavu-core`. In a disposable checkout run

```bash
composer install
php -d memory_limit=128M vendor/bin/pest --ci
```

See [SECURITY.md](SECURITY.md) for private reporting and [LICENSE](LICENSE) for the MIT license.
