# Security Policy

## Supported versions

Venusian is pre-1.0. No 0.x release receives security fixes or advisories. Fixes land in the
next release line. Security support starts with 1.0.

| Version | Security fixes |
|---------|----------------|
| < 1.0   | No             |

## Reporting a vulnerability

Please don't open a public issue for a security problem.

Use **Report a vulnerability** on this repository's **Security** tab to report it privately. If that isn't available, email **info@projectsaturnstudios.com**.

Include what you found, the affected version, and steps to reproduce. Reports are read and
weighed for the release line in development. Before 1.0 there is no response-time commitment.

## Security model

- **Images and fonts.** Blend2D opens files in the PHP process. Limit file selection to assets the caller is allowed to read. Apply size and resource limits before processing untrusted uploads.
- **Native memory.** Only pass pixel addresses from trusted code. Check dimensions, row pitch and available capacity. Keep borrowed buffers alive until the target is released. Release decoded images and fonts after their last use.
- **Routed painting.** A pointer is local to the process that owns it. Use Topside's process route to transfer shared buffers. Wait for the frame to complete before reusing its storage.
- **Reports.** Include the PHP version and thread mode, OS, extension versions, painting route and a minimal reproducer. Replace confidential fonts, images and pixel data with shareable samples.
