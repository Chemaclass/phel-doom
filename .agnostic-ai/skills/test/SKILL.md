---
description: "Use to run tests with smart scope filtering"
disable-model-invocation: true
allowed-tools: "shell(composer *), shell(vendor/bin/phel *), shell(PHEL_DOOM_SILENT=1 vendor/bin/phel *)"
x-claude:
  argument-hint: "[scope-or-file]"
---

# Quick Test Runner

## Scope mapping

Run the **minimum** scope for the changed files.

| Changed | Command |
|---------|---------|
| `src/core/**` or `src/glue/**` | `composer test` |
| `src/io/**` (no test) | `PHEL_DOOM_SILENT=1 composer play` for manual smoke (use `/play`) |
| One file, one module | `PHEL_DOOM_SILENT=1 vendor/bin/phel test tests/<layer>/<name>-test.phel` |
| Format/lint only | `composer format-check && composer lint` |
| Everything (pre-commit) | `composer ci` |

## Composer scripts

```bash
composer test          # phel tests (PHEL_DOOM_SILENT=1 set)
composer format        # auto-format
composer format-check  # dry-run format check
composer lint          # static analysis on src tests
composer ci            # full gate: format, lint, checks, tests, build
composer build         # build out/main.php
PHEL_DOOM_SILENT=1 composer play  # launch game (interactive)
composer repl          # phel repl
composer doctor        # env check
```

## Instructions

1. No argument, or `all`:
   ```bash
   composer test
   ```

2. Known scope:
   - `ci` → `composer ci`
   - `lint` → `composer lint`
   - `format` → `composer format-check`
   - `quick` → `composer test`
   - `build` → `composer build`

3. Looks like file path:
   ```bash
   PHEL_DOOM_SILENT=1 vendor/bin/phel test <file>
   ```

4. Looks like module name (e.g. `engine`):
   ```bash
   PHEL_DOOM_SILENT=1 vendor/bin/phel test tests/core/<module>-test.phel 2>/dev/null \
   || PHEL_DOOM_SILENT=1 vendor/bin/phel test tests/glue/<module>-test.phel 2>/dev/null \
   || PHEL_DOOM_SILENT=1 vendor/bin/phel test tests/commands/<module>-test.phel
   ```

5. Report pass/fail count clearly.
