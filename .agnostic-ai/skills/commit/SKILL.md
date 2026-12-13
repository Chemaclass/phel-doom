---
description: "Use to auto-fix, run the CI gates and commit with a conventional message"
disable-model-invocation: true
allowed-tools: "read, edit, shell(composer *), shell(vendor/bin/phel *), shell(git *)"
x-claude:
  argument-hint: "[optional commit message]"
---

# Commit

## Context

::target claude
!`git diff --stat`
!`git diff --cached --stat`
!`git status --short`
::end
::target codex
Run first: `git diff --stat`, `git diff --cached --stat`, `git status --short`.
::end

## Instructions

### Phase 1: Auto-fix

1. Auto-format every changed `.phel`:
   ```bash
   composer format
   ```

2. If format modified files, review and stage.

### Phase 2: Quality gates

Stop and fix issues before continuing.

3. **Lint**:
   ```bash
   composer lint
   ```

4. **Tests**:
   ```bash
   composer test
   ```

5. **Build smoke** (only if changed files touch `src/`):
   ```bash
   composer build
   ```

If any step fails, fix it and re-run from that step. Do NOT commit with failures.

> One-shot alternative: `composer ci` (also runs the layer, cycle, unused, docs, deprecation and agent-hook checks).

### Phase 3: Commit

6. **Stage files** - add specific files by name. NEVER `git add -A` (would pick up generated `out/main.php`, `.phel/cache/*`).

7. **Draft commit message** in Conventional Commits format:
   - If a message was passed as the argument, use it.
   - Otherwise analyze the staged diff and generate one.
   - Prefixes: `feat:`, `fix:`, `ref:`, `chore:`, `docs:`, `test:`, `perf:`.
   - **Use `ref:` not `refactor:`**.
   - Add `(<scope>)` for single-module change. Scope ≈ filename root (`engine`, `render`, `controls`, …).
   - **NEVER mention AI tooling** in subject or body.
   - **No Co-Authored-By trailer** and no "Generated with" line.
   - No emoji.

8. **Commit**:
   ```bash
   git commit -m "<message>"
   ```

9. **CHANGELOG check** - if prefix is `feat:` / `fix:` / `perf:`, ensure `CHANGELOG.md` has been updated under `## [Unreleased]`. If not, warn user before pushing.

10. Report: commit hash, message, files included.
