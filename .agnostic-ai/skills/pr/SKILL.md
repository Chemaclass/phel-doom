---
description: "Use to push the branch and open a PR with a concise body, assignee and label"
allowed-tools: "read, edit, shell(git *), shell(gh *)"
x-claude:
  argument-hint: "[issue-number]"
---

# Create Pull Request

## Context

::target claude
!`git branch --show-current`
!`git log main..HEAD --oneline`
!`git diff main..HEAD --stat`
::end
::target codex
Run first: `git branch --show-current`, `git log main..HEAD --oneline`, `git diff main..HEAD --stat`.
::end

## Instructions

1. **CHANGELOG check** - if branch contains user-facing changes (`feat:`, `fix:`, `perf:`) and `CHANGELOG.md` is unchanged, update it first via `/changelog` and commit:
   ```bash
   git add CHANGELOG.md && git commit -m "docs: update changelog"
   ```

2. **Push branch**:
   ```bash
   git push -u origin HEAD
   ```

3. **PR title** - Conventional Commit style, under 70 chars. Derive type from branch prefix (`feat/` → `feat`, `fix/` → `fix`, `docs/` → `docs`, `perf/` → `perf`, `ref/` → `ref`).
   If the argument is an issue number, pull issue title for inspiration:
   ```bash
   gh issue view <number> --json title -q '.title'
   ```

4. **PR body** - read `.github/PULL_REQUEST_TEMPLATE.md` for the exact headers (emoji included) and fill them in. Keep total body under 15 lines. No "Generated with" footer or other AI attribution.

5. **Create PR**:
   ```bash
   gh pr create \
     --title "<title>" \
     --assignee Chemaclass \
     --label "<label>" \
     --body "$(cat <<'EOF'
   ## 📚 Description

   <one-paragraph what + why>

   ## 🔖 Changes

   - <bullet>
   - <bullet>

   Closes #<issue-number>
   EOF
   )"
   ```

   **Label** (pick one):
   - `bug` - branch `fix/`
   - `enhancement` - branch `feat/`
   - `documentation` - branch `docs/`
   - `performance` - branch `perf/`
   - `refactoring` - branch `ref/`
   - `pure testing` - only test changes

   Drop `Closes #N` if not tied to an issue.

6. **Report PR URL** to the user.
