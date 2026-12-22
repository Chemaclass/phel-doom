# Settings

Player options for audio, gameplay, input, accessibility and rendering are saved as JSON in `$HOME/.phel-doom-settings.json`. The file can be edited by hand.

## Architecture

- `src/core/settings.phel` (pure): the model. `page-fields` is the single table of fields; defaults, coercion, navigation and the page layout all derive from it. Also `coerce-settings`, `navigate` / `move-cursor` / `adjust`, and the value mappings (`music-volume`, `sfx-scalar`, `mouse-sensitivity`, `view-bob-intensity`).
- `src/io/settings.phel` (io): `load-settings` / `save-settings!`. Both iterate `page-fields`, so a new field persists without extra code (a hand-written key list once dropped `:view-bob` and `:light`). The JSON key is the field name; enum fields are stored as the bare name (`"normal"`).
- `src/commands/play.phel`: shows the page from the start menu and the pause menu, and applies volumes to `io/sound` and `io/music`.

Loading never blocks startup. A missing or malformed file yields defaults. `coerce-settings` clamps percentages to 0-100, converts booleans and resets unknown enum values to the default. A failed save does not interrupt play: `settings-write-failed?` records it and the game reports it on exit.

The page groups fields under Audio, Video, Play, Controls and Access, and shows a one-line hint for the selected field (#468). A test checks that every field has a section and hint. The list scrolls around the cursor when the terminal cannot show all eighteen fields.

### Terminal-derived defaults

Two fields use a terminal-derived default when the player has not saved a choice. A saved choice takes precedence.

A terminal-derived default is not written to the file while the field still holds it, so closing the page on one terminal does not turn its fallback into a saved choice on another (#545). Changing the field makes it a saved choice.

- **Sub-pixel** starts off on macOS Terminal.app (`$TERM_PROGRAM` = `Apple_Terminal`), which draws `▀` with row seams (#332), and on the Linux console (`$TERM` = `linux`), whose 16-colour palette folds `▀` foreground and background differently (#545). `PHEL_DOOM_SUBPIXEL=1` forces it on.
- **HUD glyphs** starts as `ascii` when `LC_ALL` / `LC_CTYPE` / `LANG` is not UTF-8 (#471), or on the Linux console, whose font lacks the symbols (#545).

### Changed defaults

The file lists every field, so a default that was never touched looks the same as a choice. The file therefore carries a `version`. Files without one predate Quad detail and Texture filter being on by default: `load-settings` ignores those two values once, and the next save stamps the version. After that the player's choice holds.

## Fields

| Field | Key | Type (default) | Effect |
|-------|-----|----------------|--------|
| Music | `:music` | pct (60) | OST volume. `music-volume` maps it to a 0-0.5 playback level (60% = 0.30), so a maxed bed never masks footsteps. 0% stops the soundtrack. |
| SFX | `:sfx` | pct (90) | Multiplier on every `play-sfx!` event. 0% mutes without touching the `N` toggle. |
| Minimap | `:minimap` | bool (off) | Default `:show-map`. A live edit applies at once; restarts honour it. |
| Difficulty | `:difficulty` | enum (normal) | easy / normal / hard / nightmare. Default for the next run; CLI `--difficulty` overrides. Baked in at level build. |
| Crosshair | `:crosshair` | enum (cross) | `+` / `·` / `○` / off. With the mouse on, `off` still draws `·`. The hit marker always flashes. |
| Run timer | `:timer` | bool (off) | Appends elapsed run time (`M:SS`) to the row-2 HUD strip. |
| Mouse | `:mouse` | bool (on) | Mouselook: move to turn and look, click to fire (#246). Off sends no mouse escapes, so the terminal never captures the pointer. See [input.md](input.md#mouse-look-issue-246). |
| Sensitivity | `:sensitivity` | pct (50) | Mouselook multiplier `3 ^ ((pct - 50) / 50)` (#275): 0% = 1/3x, 50% = 1.0x, 100% = 3x. Geometric, so each end is the same ratio from neutral. |
| High contrast | `:high-contrast` | bool (off) | Renders dim HUD elements (compass off-letters, empty heart pips, a healthy reserve count) bold white for washed-out terminals. |
| Colorblind | `:colorblind` | enum (none) | none / deuteran / protan / tritan. Remaps the minimap keycard and door colours, the only glyphs told apart by colour alone. See [rendering.md](rendering.md#minimap-panel). |
| Low detail | `:fast-walls` | bool (off) | One colour per cell inside walls and floor, and no Quad detail. Sends a fifth to a third fewer bytes than the default and takes about as long as with Quad detail off. For slow links and slow machines. The key keeps its old name for save compatibility. |
| Sub-pixel | `:subpixel` | bool (on) | `▀` half-block cells with two colours each. Off: one colour per cell, less vertical detail, no Quad detail. Turn it off where `▀` shows seams ([rendering.md](rendering.md#macos-terminalapp-compatibility)). |
| Truecolor | `:truecolor` | bool (off) | 24-bit colour with a finer fog fade instead of the xterm-256 palette. Needs a truecolor terminal and sends about 60% more bytes. |
| Quad detail | `:quad` | bool (on) | Two pixels per column: smoother wall edges, sharper monsters and textures. Needs Sub-pixel on and Low detail off. |
| View bob | `:view-bob` | pct (0) | Walk-cycle head bob (#411), off at 0. Distance-driven: `:bob-phase` advances with ground covered and returns to 0 at rest. `view-bob-intensity` maps the percent to [0, 1] and `projection/bob-rows` scales that to a 1-2 row nod. Aim is unaffected: the hit gate uses true pitch. |
| Room light | `:light` | bool (off) | Folds a per-cell room-light bias (#418) into the wall shade, so levels read as dark rooms with lit pools. Looked up once per column ([rendering.md](rendering.md#per-column-shade-composition)). |
| HUD glyphs | `:glyphs` | enum (unicode) | unicode / ascii (#471). ascii swaps the keycard, heart, info and bullet glyphs for single-column stand-ins, for fonts that draw them as double-width tofu. |
| Texture filter | `:texmip` | bool (on) | Uses shrunk textures at a distance (#462), so far walls and floor do not flicker as you move. Also sends 15% to 20% less data. |

All rendering options but Room light and View bob have a `PHEL_DOOM_*` override for one run without changing the saved file. See [rendering.md](rendering.md#optional-render-modes).

## Access

**Start menu.** `Enter` or `Space` plays, `s` opens settings, `q` quits. On that settings screen `Esc` goes back and saves.

**Pause menu** (`P`, #203): `Resume` / `Settings` / `Restart` / `Quit`. Up/down or `w`/`s` move the cursor; `Enter` or `Space` selects.

- `Resume` unpauses.
- `Settings` opens the options sub-page.
- `Restart` restarts the run from level 1 with a fresh seed. It asks twice: the row reads `Restart?  enter again`, and moving the cursor disarms it.
- `Quit` exits. `q` in a live run opens this menu with the cursor on Quit, so a second `q` quits (#454).

**Settings sub-page.** Up/down or `w`/`s` move the cursor; left/right or `a`/`d` change the value. WASD is the fallback when arrow codes misfire. Holding a key ramps a slider. `Enter` or `Space` returns to the pause menu; `P` resumes the game directly. Leaving the pause overlay (resume or quit) saves the settings.

Internals: `glue/controls.nav-deltas` turns the drained keys into `{:cursor :value}` steps and `core/settings.navigate` applies them. Settings ride on the world as `:settings` / `:settings-cursor`, so `frame-stats` can render them and edits survive level changes. A quick-load keeps the live settings, not the ones in the save (#279).

## Platform note

Volume reaches `afplay -v 0..1`, `paplay --volume=0..65536` and `play -v`. `aplay` has no volume flag: there the sliders persist and `N` works, but the level does not change.
