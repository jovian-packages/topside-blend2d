---
okf_version: "0.2"
---

# jovian/topside-blend2d

[Blend2DServiceProvider](../src/Providers/Blend2DServiceProvider.php) registers the painting and image bridges and extends Topside's font loading and text setting managers under `blend2d`.

- [Painting](../src/Painting/Blend2DPainter.php) wraps a caller's writable target or allocates one. A successful reprepare replaces the previous context and image. The bridge keeps Fonts and Blend2D available to routed painters.
- [Images](../src/Images/Blend2DDecodedImage.php) retains a native image for the lifetime of its pixel memory. The image API reads the file and converts it to PRGB32.
- [Text](../src/Fonts/Blend2DText.php) loads a face, shapes UTF-8 and measures the run. The glyph run keeps its native buffer alive.
- [Testing](runbooks/testing.md) covers the native dependencies, fonts, routing and CI.
- [Log](log.md) records changes across releases.

## Earlier architecture

The [engine](architecture/engine.md) and [decoder](architecture/decoder.md) notes describe the earlier implementation. Use the source links above for 0.12.
