---
type: Runbook
title: Testing
description: Run the Blend2D suite with Topside 0.12 in a disposable checkout.
resource: tests/
tags: [blend2d, pest]
status: draft
generated: { by: codex, at: 2026-12-21T16:18:00+00:00 }
---

# Local suite

Load ext-blend2d and ext-posi 0.12.x in the CLI configuration. POSI supplies native buffers and the process route's shared memory. The standard PHP posix module alone cannot provide those functions. Child PHP processes must load the same extensions, so use scanned INI files when adding modules.

On Ubuntu install `fonts-dejavu-core` for DejaVu Sans. The macOS fixtures use the system Helvetica collection. From the checkout root run the following with the desired PHP first on PATH.

```bash
php --ri blend2d
php --ri posi
workbench="$(mktemp -d)"
cp -R composer.json phpunit.xml config src tests "$workbench/"
cd "$workbench"
composer update --prefer-stable --no-interaction --no-progress
php -d memory_limit=128M vendor/bin/pest --ci
```

The tests exercise shared painting scenes, target ownership, decoding and drawing images, font loading and shaped text. Both process tests should run on NTS. Only the two thread tests skip without ext-parallel. Run with ZTS and ext-parallel to exercise them. Discard the workbench after the run.

# CI

[tests.yml](../../.github/workflows/tests.yml) uses three Ubuntu 24.04 jobs, one each for PHP 8.4, 8.5 and 8.6. Each builds the 0.12.x extensions and verifies their versions before installing published Composer dependencies. A missing extension fails the job.

On a push to main each job checks the latest default-branch push for the same workflow and commit before checkout. Only a verified success skips the remaining steps. A different merge commit, failed lookup or unfinished run triggers fresh testing. Branch pushes, pull requests and manual dispatches have separate concurrency groups. Tags do not start tests.
