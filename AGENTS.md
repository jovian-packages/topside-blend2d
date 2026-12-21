# Agent guidance — jovian/topside-blend2d

1. Read [the package notes](.okf/index.md) and the relevant Topside contracts before changing behaviour. Keep painting, image decoding, font loading and text setting independently selectable through the provider.
2. Keep native calls in the corresponding Painting, Images or Fonts API class. Check the ext-blend2d stubs for signatures. Keep sibling Jovian packages out of Composer, fixtures and CI.
3. Preserve ownership across target replacement, release and failed preparation. A borrowed buffer belongs to its caller. Keep the glyph buffer alive while its run is in use. Preserve the painting-side providers used by routed workers.
4. Follow [the test runbook](.okf/runbooks/testing.md) in a disposable copy. Keep generated dependencies and locks out of this checkout. Use shared scenes and real assets. Avoid performance thresholds and expectations specific to a developer machine.
5. Keep CI to three Ubuntu jobs for PHP 8.4, 8.5 and 8.6. Verify Blend2D and POSI before Composer. Preserve inherited PHP configuration for child processes, the main-branch reuse check, tag exclusion and cancellation of superseded runs.
6. Keep the README, security model and knowledge notes aligned with changes to the public API, configuration and native resource handling.
