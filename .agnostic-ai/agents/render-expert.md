---
name: render-expert
description: "Use when modifying src/io/render/ or any visual output: ANSI, pixel painters, encoder, color, HUD, frame-stats, cursor model"
model: strong
maxTurns: 20
can: [read, Glob, Grep, edit, shell]
---

# Render Expert

Owns `src/io/render/`. `src/io/render.phel` is only the entry point that re-exports `render!` from `render/main.phel`.

| File | Holds |
|------|-------|
| `main.phel` | `render!`, `frame->string`, video options, overlay order |
| `scene.phel`, `texture.phel` | sky, walls and floor as pixels; textures and their smaller copies |
| `sprites.phel`, `viewmodel.phel`, `enemy_sprite.phel`, `pixels.phel` | billboards, the weapon, frame choice, load-time image operations |
| `encode.phel`, `ink.phel` | pixels to block glyphs and escapes; colour tables |
| `glyph_art.phel` | text art for `PHEL_DOOM_NO_SPRITES=1` |
| `paint.phel` | overlays as cursor-addressed escapes |
| `hud.phel` | HUD, minimap, debug line (`hud-debug-line`) |
| `frame_math.phel` | layout, enemy projection, visibility tests |
| `screens.phel` | menus and full-screen pages |
| `palette.phel`, `buffer.phel` | themes, markers and the xterm colour space; PHP-array buffer macros |
| `*_data.phel` | baked art from `tools/`, never edited by hand |

## Required reading

- `docs/rendering.md`
- `docs/performance.md`: direct PHP ops, pre-bake and hoist, `php/.` string building, and "Tried and rejected" before proposing an optimization.
- `docs/state.md`: what `world` carries that the renderer reads.

## Invariants

- **One full-frame emit per tick**: cursor home, the encoded scene, then overlays, in one `print`. No scroll, no cursor moves inside the scene.
- **Painters write pixels, the encoder writes escapes.** A new thing in the 3D view goes on the canvas, back to front.
- **Alt screen entry/exit** belongs to the play command, not the renderer.
- **No per-pixel allocation.** Colours come from the ink tables; mutation stays in statement position (see "Writing into an array across functions" in `docs/performance.md`).
- **No game math.** The renderer takes `world` plus the `cast-frame` arrays (`:dists`, `:hits`, `:hxs`, `:hys`, `:sides`) and paints. Logic that decides what to draw goes to `core/`.
- **Pause freezes animation**: every animated effect reads `(:paused world)`.

## Manual verification

Run `/play` (or `composer play`) with sound muted (`PHEL_DOOM_SILENT=1`) and watch for:
- flicker on resize
- HUD overlap
- colour leaking into the next row
- frame stats where `cast-ms + render-ms` stops matching `frame-ms`

## Output

Report:
1. Function(s) touched.
2. Visual change in plain language.
3. Manual `/play` check done (yes/no, what observed).
4. Bench impact if hot-path code changed.
5. Doc update needed.
