# Rendering

The render layer builds one ANSI string per frame from `world` and `stats` and prints it.

Callers require the facade `phel-doom.io.render` (`src/io/render.phel`), not a sub-namespace. It re-exports `render!`, `clear-screen`, `read-perf-snapshot`, the full-screen entry points and helpers used by tests (`direction-char`, `project-enemy`, `enemy-front-visible-at?`, `scene-rows`, `reload-reminder-visible?`, `build-blood-cols`, `help-menu-rows`).

| Namespace | File | Responsibility |
|-----------|------|----------------|
| `...render.main` | `main.phel` | `frame->string`, video options, overlay order, `render!`, perf snapshot. |
| `...render.scene` | `scene.phel` | Sky, walls and floor as pixels, wall edges, the damage wash. |
| `...render.sprites` | `sprites.phel` | Freedoom billboards: enemies, corpses, blood, pickups, shots. `sprites-enabled?`. |
| `...render.viewmodel` | `viewmodel.phel` | The weapon in hand: sprite or text art, recoil, reload, bob. |
| `...render.encode` | `encode.phel` | Pixels to block glyphs and colour escapes. |
| `...render.ink` | `ink.phel` | Colour tables: fog levels, escape fragments, brightness, darkening. |
| `...render.texture` | `texture.phel` | Wall, door, switch and floor textures with their smaller copies. |
| `...render.enemy-sprite` | `enemy_sprite.phel` | Which baked frame shows an enemy: type, pose and distance. |
| `...render.pixels` | `pixels.phel` | Load-time image operations on baked sprites and textures. |
| `...render.glyph-art` | `glyph_art.phel` | Text art for `PHEL_DOOM_NO_SPRITES=1`. |
| `...render.palette` | `palette.phel` | Minimap markers, level themes, the xterm-256 colour space. |
| `...render.frame-math` | `frame_math.phel` | Frame layout, enemy projection, visibility tests. |
| `...render.hud` | `hud.phel` | Minimap, F3 debug line, help, pause and settings menus. |
| `...render.paint` | `paint.phel` | Overlays: crosshair, vignettes, badges, messages, HUD strips. |
| `...render.screens` | `screens.phel` | Start menu, settings page, intermission, death and victory screens. |
| `...render.editor` | `editor.phel` | Scroll the room around the cursor and mark invalid cells. |
| `...render.buffer` | `buffer.phel` | php-array macros for the overlay painters (`buf-mk` / `buf-push`). |

`*_data.phel` files hold baked assets. Their pixels are native php arrays, because a persistent vector dispatches a method call per texel.

## How a frame is drawn

The scene is painted as pixels first and turned into text once, at the end. `frame->string` in order:

```
layout             -> viewport vw x vh, minimap placement
frame-options      -> video settings, with their PHEL_DOOM_* overrides
cast-frame         -> one wall hit per canvas column
backdrop           -> a canvas with sky above the horizon, plain ground below
paint-walls!       -> wall bands; records each column's first wall and floor row
paint-floor!       -> textured ground below the walls
paint-seams!       -> dark lines where walls meet floor and sky
paint-billboards!  -> sprites, far to near (or paint-text-art!)
wash-blood!        -> the red damage wash, dissolving away from the edge that was hit
paint-weapon!      -> the gun
encode-canvas!     -> canvas -> glyphs and colour escapes
overlays           -> minimap, HUD, crosshair, cues, menus
```

**The canvas** is one flat php-array, row by row. It has two pixel rows per terminal row and one or two pixel columns per terminal column (`:per-cell`). Painters take it by reference and write in place, back to front, so the last write wins and no painter has to ask what else is in a cell. A transparent sprite texel shows whatever is really behind it.

**A pixel** is an index into the active *ink* (`ink.phel`). With 256 colours it is the xterm code. With Truecolor it is `fog level * 256 + code`. The low byte is the code either way, so painters and encoder are the same code in both modes. The ink's tables map a pixel to its foreground escape, background escape and brightness.

**Encoding.** `encode-canvas!` gives each cell two colours and a block glyph:

- When the left and right halves match, the cell is `▀`: top pixel in the foreground, bottom in the background.
- With two pixels per column and a real step between left and right (`edge-contrast`), `quadrant-mask` splits the four pixels at their average brightness and picks one of the 16 block glyphs. Fainter steps are texture grain and stay `▀`: splitting those costs bytes and makes flat walls crawl.

The encoder tracks the terminal's current colours across cells and rows and sends only what changes. A cell whose two colours are the current ones swapped takes the inverse glyph instead of two escapes. A cell of one colour is always a space on that background, even when the text colour already matches: some terminals draw blocks from the font, a hair smaller than the cell, so a full block would let the leftover background show as a thin line.

**Overlays** follow as absolute cursor moves (`\e[r;cH`) over the finished scene. `paint-overlays` threads the `parts` array through every painter with `->`. PHP arrays pass by value, so a painter that is handed the only reference appends in place, while one named binding per step would copy the array each time.

`render! [world stats cols rows]` builds `pain-flash-frame` (one dark red frame while `:flash-secs > 0`, #465) or `frame->string` and prints it once, wrapped in synchronized update escapes (`\e[?2026h` and `\e[?2026l`). Supporting terminals present the completed frame together; others ignore the escapes. It re-asserts the hidden cursor (and mouse pointer while Mouse is on) and moves the cursor home. During `:shake-secs` the home anchor shifts up to 2 columns. With F3 on it also times the frame for the perf snapshot. It uses `print`, never `php/fwrite`: a partial write silently truncates the frame (PR #54).

The alternate screen is redrawn in place from cursor home without clearing, scrolling or flicker.

## Terminal compatibility

### macOS Terminal.app compatibility

iTerm2, kitty, WezTerm and Ghostty draw block glyphs pixel-tight. **Terminal.app anti-aliases them and leaves gaps between rows**, so the scene shows horizontal seams and HUD borders look gappy (#332). Colour is fine: the default path is 256-colour, which Terminal.app supports.

On startup `load-settings` reads `$TERM_PROGRAM`. On `Apple_Terminal`, a player with no saved `Sub-pixel` choice gets it **off** (`io/input.halfblock-seams?` -> `core/settings.resolve-subpixel`). Precedence: `PHEL_DOOM_NO_SUBPIXEL=1` (force off) > `PHEL_DOOM_SUBPIXEL=1` (force on) > saved choice > Terminal.app auto-off > default on.

For full fidelity there: set Preferences -> Profiles -> Text **line spacing to 1.0** with a tight monospace font (SF Mono, Menlo, Fira Code), then turn `Sub-pixel` back on (see [settings.md](settings.md)).

### Linux console compatibility

The Linux virtual console (`TERM=linux`, Ctrl+Alt+F3 with no X11 or Wayland) has **16 colours**. It accepts `38;5;n` and `48;5;n` but folds them to its palette, and folds foreground and background differently, so a `▀` cell shows one colour in its top half and an unrelated one in its bottom half. The sub-pixel scene breaks into mismatched bands (#545).

`load-settings` reads `$TERM` too. On `linux`, a player with no saved choice gets `Sub-pixel` **off** (`io/input.linux-console?` feeds the same `seams?` argument of `resolve-subpixel`, same precedence as Terminal.app) and `HUD glyphs` **ascii**, since console fonts lack the keycard, half-heart and info symbols. With that default, `wall-surfaces` gives each wall orientation, door and switch one solid colour from the 16-colour set, under a black sky and over a green floor. A dotted top edge marks a secret wall. Sprites and the viewmodel still use half blocks. Turning Sub-pixel on restores the textured scene.

The title shows mouse controls when [gpm](input.md) is connected. Otherwise it shows keyboard controls even at 80x24, where the full Linux console notice does not fit. Neither mode sends xterm pointer commands on the Linux console. The Controls page and level 1 hint also use the keyboard bindings when the player turns the mouse off in Settings.

## Walls

`paint-walls!` paints one band per canvas column. A one-unit wall spans `wall-scale / distance` pixel rows (70 at distance 1). The band keeps that exact height even when it is taller than the screen. A near wall is therefore cropped, not squeezed to fit, and its texture slides smoothly instead of jumping a row at a time.

The ray's hit fraction picks the texture column and the row's place inside the exact band picks the texel. Textures are stored as columns, because a wall is walked top to bottom.

### Per-column shade composition

```
lit   = 23 * (1 - min(1, distance / max-depth)) ^ 0.6   ; 0.6 lifts mid-range
        + (3 on vertical faces)
level = clamp(lit + room light - haze)                  ; the fog level
```

- **Room light (#418)** (`:light` setting): the hit cell's entry in the world's `:light-grid` (`core/light`, fixed lamp pools or an automatic lattice). Looked up once per column.
- **Haze** pulls walls into the fog as lives run out. Sky and floor are untouched.
- **Weapon-fire extralight (#413)** subtracts `combat/fire-extralight` from the haze for the first quarter of `fire-anim`. The net shift can go negative, so the level clamps at the top too.
- **Doors** (`lit-as-beacon`) ignore haze and room light, sit three steps brighter and never fade below level 11 of 23, so an exit reads from across a room. **Switches** and the sealed boss door (`lit-fully`) show their exact colours at any distance.

### Textures

The world's `:theme` picks the wall texture, so loading a save or changing levels switches it even when the terminal size stays the same. Steel has vented panels, moss has irregular joints, clay has staggered bricks, rust has streaks below metal seams and hell has bright cracks in dark rock. Each comes from a 16x16 design in `palette/wall-patterns`, expanded to 64x64 grey with fine grain at load. The `:base` theme, missing themes and unknown themes use the original Freedoom stone (WALL70_2 in `wall_texture_data.phel`).

Doors are a drawn amber panel with six planks and rivets. The sealed boss exit is blood red with yellow hazard bars. A switch shows a T, cyan before use and yellow after. They ignore the theme.

**Secret wall tell (#469).** A secret wall samples its texture half a tile out of step, so the pattern breaks against its neighbours: Doom's misaligned-texture cue. Cast and collision do not change. Secrets are worth 30% of the run rank, and before this finding one meant pressing F on every wall.

### Texture filter

A distant wall skips texels, and which ones it hits changes with every step, so it flickers. With the filter on, `mip-size` picks a shrunk copy (32, 16 or 8) from the number of texels one pixel covers: 1.5, 3 and 6. `half-mip` averages each copy from the previous one at load. A pure grey always lands on the grey ramp, never on the colour cube's own four greys, or the mix would cost a colour change per cell.

### Edges

`paint-seams!` traces where walls meet the floor and the sky: the last wall row 16 grey steps darker, the rows on either side 8, the top edge 5. A wall of 16 pixel rows or fewer gets softer lines (8 and 5): full ones would land on black and be half of the picture. Coloured surfaces scale toward black instead, because subtracting from a colour code jumps hue (amber 166 - 16 = green 150). Edges outside the screen are skipped.

## Floor

The ground along one screen row lies at one distance, so it crosses the map in a straight line at constant speed. `paint-floor!` works out a row's start and step once, and each pixel costs two additions and one texel read. The filter picks one copy per row from the texels a pixel covers across and down. Near rows magnify the texture and always use the native one.

The texture is the base stone with its contrast halved: at a grazing angle, full-contrast cracks read as black speckle. The floor sits four fog levels below a wall at the same distance, so the ground reads as shadowed. `PHEL_DOOM_FLAT_FLOOR=1` shows the backdrop's plain ground instead, a gradient in the level's theme tint (`palette/theme-floor-code`).

## Fog

Every surface fades toward a near-neutral grey haze, not black, along a normalised ACES-like filmic curve: the toe keeps shadow contrast, the shoulder rolls off highlights. Far surfaces converge on the haze, so depth reads "far" rather than "dark". Light works the other way: it cuts through the haze, so bright stone gets brighter and dark joints get darker.

`ink.phel` bakes the fades at load, as `:fade` (level -> code -> pixel). With 256 colours there are 24 levels, re-quantized with `nearest-256`, and the haze (112/112/120) stays neutral. The palette has no "barely cool" mid-grey: anything bluer jumps to cube 95/95/135, which read as a blue band through far openings. Truecolor has no such limit (#419). It has 64 levels and a cooler haze of the same brightness (104/110/130), and its tables are only built for a player who turns it on, before the level starts. `PHEL_DOOM_FLAT_FOG=1` restores the linear fade to black.

## Opening banner

`paint-intro-splash` centres the level name and the colour-coded objective. During the same 1.5 seconds, campaign levels show a quieter story line below the objective. All ten lines fit at 80x24.

In a map pack, the banner and status line show the pack name and room number. The status line keeps only the room number and total when the full name would crowd the equipment display.

The story needs ten scene rows and enough columns for its text, eight spaces and two border cells. Resizing below either limit hides the line. The renderer draws the banner over the weapon and other gameplay overlays so the objective stays visible on short screens. Pause and help menus still appear on top.

## Optional render modes

`main/frame-options` settles each setting against its override, once per frame.

| Setting | Default | Env override | Effect |
|---------|---------|--------------|--------|
| Sub-pixel (`:subpixel`) | on | `PHEL_DOOM_NO_SUBPIXEL=1` / `PHEL_DOOM_SUBPIXEL=1` | Two pixels per cell. Off: one colour per cell for sky, walls, floor and edge lines. Sprites and the weapon still use half blocks. |
| Quad detail (`:quad`) | on | `PHEL_DOOM_QUAD=1` / `PHEL_DOOM_NO_QUAD=1` | Two pixels and two rays per column, drawn with 2x2 glyphs. Needs Sub-pixel on and Low detail off. |
| Texture filter (`:texmip`) | on | `PHEL_DOOM_TEXMIP=1` / `PHEL_DOOM_NO_TEXMIP=1` | Shrunk textures at a distance. |
| Low detail (`:fast-walls`) | off | `PHEL_DOOM_FLAT_WALLTEX=1` | One sample per cell inside walls and floor. Edges and sprites keep two pixels per cell. |
| Truecolor (`:truecolor`) | off | `PHEL_DOOM_TRUECOLOR=1` / `PHEL_DOOM_NO_TRUECOLOR=1` | 24-bit fog in 64 steps, on everything. About 60% more bytes per frame. |
| Room light (`:light`) | off | none | Per-cell light in the wall shade. |

Flags for comparing costs: `PHEL_DOOM_FLAT_WALLS`, `PHEL_DOOM_FLAT_FLOOR`, `PHEL_DOOM_FLAT_FOG`, `PHEL_DOOM_NO_SPRITES`. Measure any flag with `tools/bench-flags.sh`. `tests/io/render-flags-test.phel` pins the frames these paths draw.

## Look up/down, head bob, weapon bob

**Pitch (#243)** shears the horizon instead of re-projecting, so it casts no extra rays. `new-view` takes the shift in pixel rows, half a terminal row each, and every painter hangs off its `:horizon`. Overlays use the same shift in whole rows. The crosshair stays fixed. Math: [raycaster.md](raycaster.md#look-updown-pitch-horizon-shear).

**Head bob (#411)** adds `projection/bob-rows` to the same shift: `round(intensity * 0.05 * rows * sin(phase))`. `:bob-phase` is distance-driven in `core/physics.phel`. The bob stays out of the hit gate (`combat/aim-pr`), so a nod never moves where a shot lands.

**Weapon bob (#412)** moves the viewmodel on the same phase: `weapon-bob-rows` (`abs(sin)`, so the gun dips and never rises) and `weapon-bob-cols` (sway, cropped at the screen edge). The muzzle flash follows.

Every term is exactly 0 at `pitch = 0`, `intensity = 0` or `phase = 0`, so a level, resting or bob-off frame is byte-identical.

## Sprites

`paint-sprite!` scales one baked `{:w :h :px}` bitmap onto the canvas. Texels are xterm codes, -1 is transparent. A column whose wall is nearer than the sprite is skipped, so hiding costs one comparison per column.

`paint-billboards!` collects everything that stands, lies or flies in the scene, sorts it far to near and paints it in that order. Positions stay fractional, so slow movement glides instead of stepping a cell at a time.

- **Enemies** stand on the floor at their distance (#297), one wall tall, two for the cyberdemon.
- **Corpses** (`death-sprites`) collapse on the spot where the enemy stood, at the scale it was drawn at, and lie on the floor. A blood spurt covers the first 0.45 s. The revenant has no death frames and leaves the spurt only.
- **Wounds** blit a small spurt at chest height.
- **Pickups** (17 kinds) stand on the floor at 45% of a wall's height, larger than life so they read across a room, up to 16 terminal rows.
- **Fireballs** and **shot tracers** fly at eye height.

**Which frame.** `enemy-sprite/sprite-type-map` maps `:type` to a sprite; pinky and spectre reuse `:demon`. `sprite-for-type-lod` picks a smaller copy with distance: a half when the source is at least 1.5x the height on screen, a quarter at 3x, else the baked one. With two pixels per column it takes a copy that is only shorter, with twice the columns, or 2x2 detail would not show on monsters. Averaging twice hurts small billboards, so the smallest copies get three passes: `min-opaque=1` (keeps horns and limbs), `contrast-stretch` (restores the compressed brightness range) and `silhouette-darken` (a 1-pixel dark outline). One pose takes 4 to 9 ms to build, so `prepare!` builds the copies a level needs (`types-ahead`) before its first frame.

**Fog.** Sprites fade half as much as walls: `body-fade = min(0.65, (d/max-depth)² + damage * 0.35)`, at half strength. Dark sprites keep their shading, a monster at full range stays readable, and a wounded one looks darker.

**Attack poses (#463).** A type with a baked attack frame shows it while `:state` is `:attacking`. Freedoom breaks Doom's frame letters for some actors (revenant and archvile walk on A/B/C; archvile attack frames are rotation 0), so the bake tool checks each name against the WAD and reports gaps.

**Baked palette.** `tools/bake-enemy-sprites.phel` maps Freedoom PLAYPAL through `rgb->256` (nearest against the real cube levels and the grey ramp). Enemies use `rgb->256-lifted`: `tone-lift` (gamma 0.50, lifts dark-brown shadows), `warm-bias-code` (a grey result from a warm source, r-b >= 12, moves to the nearest warm cube code, taking warm coverage from ~31% to ~80% of opaque pixels), then `gray-shift` (+3 steps for neutral stone). Pickups use `rgb->256-pickup`, gamma lift only.

### Weapon viewmodel

`paint-weapon!` draws the baked Freedoom weapon through the same `paint-sprite!`, one texel per terminal column and half row, anchored to the bottom, with reload dip, recoil and bob. BFG, incinerator and rocket add a muzzle-flash sprite while firing. The hitscan guns do not, because a flash hid their recoil. `tools/bake-weapon-sprites.phel` writes `weapon_sprites_data.phel` (no super shotgun).

Without sprites, or on a terminal narrower than the weapon, `paint-text-gun` draws a six-row silhouette per weapon as an overlay, on the background of the scene behind it.

### Text art

`PHEL_DOOM_NO_SPRITES=1` swaps every Freedoom bitmap for text art (`glyph_art.phel`). The probe is memoised. `paint-text-art!` fills a sparse layer of ready-made cells, and `emit-layer!` prints it over the encoded scene, one cursor move per run.

Enemies are three colour zones: head, a body textured with the type's glyph, and legs. The cyberdemon gets a helmet, arms and two legs. The face alternates between `:face` and `:face-alt` on a 3 rad/s sine, or shows `:face-attack` within striking range (1.8 cells), where the head also turns full bright. A dark row under the feet grounds the body. Items are a pulsing coloured square with their own glyph, so they differ by shape as well as colour. `enemy-front-visible-at?` keeps everything behind nearer walls and enemies.

## Overlays

### Attack telegraph (issue #457)

A steady `!` one row above the head of any enemy in `:attacking`, in warning amber (`telegraph-sgr`, the low-ammo colour) on a dark BG. Casters freeze 0.6-0.8 s before the bolt, melee monsters 0.3-0.8 s before the swing, and dodging depends on reading that. One amber serves every type: the first version used each type's head colour, which has nothing to do with its sprite (the cacodemon's is cyan, its sprite red).

`paint-attack-telegraphs` filters the frame's enemy projections by `:state`. Marks persist through the windup, follow the view up and down, and sit above the boss's 2x head (`frame-math/head-row`). `enemy-front-visible-at?` applies the depth gate because `collect-enemy-projs` does not test occlusion; without it, marks would show through walls.

The telegraph paints after a wounded attacker's HP digit, so it takes precedence during windup. A point-blank mark may appear on HUD row 1 or 2.

### Crosshair

Style comes from the Crosshair setting; position is the mouse aim cell, or the screen centre with the mouse off. It takes the background of the canvas pixel under it, so it never sits in a box of its own colour. Colour precedence: kill (red `✗`), wound (yellow `×`), firing (yellow, one row up), hostile, idle. Hostile (#458) is steady red while `combat/target-in-sights?` holds (see [combat.md](combat.md#hostile-reticle-issue-458)).

### Compass and objective

On row 1, `paint-compass` brackets the nearest cardinal heading and tints the letter nearest the goal. The brackets stay visible when both share a letter. The label names the target (`KEY`, `BOSS` or `EXIT`) and shows `AHEAD`, `RIGHT`, `BEHIND` or `LEFT`. With no target, only the compass remains.

The direction comes from the angle to the target minus the player's angle, rounded to the nearest quarter turn. The level 10 boss lock points to the live cyber until the player holds `:boss`. A colour lock points to the matching card until collection. An unlocked exit points to the centre of its door cell.

At 80 columns, the compass and cue use columns 40 to 63. This leaves room for full health, armour and the low ammo warning. On smaller screens the direction drops first, then the goal name, then the compass.

### Message line and first-run hints

**Message line (#456).** Row 3, left-aligned: `Picked up the BLUE keycard.`, `You got the SHOTGUN!`, a slot switch. World fields `:msg-text` / `:msg-secs` (`state/push-msg`, 2.0 s), decayed in `combat/decay-timers`. `message-visible?` needs text, time left and `vh >= 8`. It clips at the minimap's left margin, since the panel also starts on row 3. Before it, every pickup was the same tink.

A striped lintel spans the gateposts on the approach to the yard. Nearer walls and enemies hide it.

The checkpoint replaces the first hints with movement and turn instructions. Facing the marked recess within reach shows `F` for up to five seconds on the game clock. Turning away or opening the recess hides the prompt.

**Hint strip (#467).** A dim line at the bottom of level 1 shows how to move, look, fire, use and open help. It includes the mouse only when `:mouse` is on. The hint disappears after 15 seconds or once the player has moved, turned and fired (`note-hint-progress`). It stays hidden below `vh` 12.

Quick-saves omit the message and hint strip.

### Minimap panel

The encoder leaves out the rectangle the panel covers, so the scene costs nothing there. `minimap-frame` draws a dim box with a cyan `MAP` title: row 1 margin, row 2 border, content from row 3, flush right. `layout` (`frame_math.phel`) sizes the map at a third of the terminal width, capped at 40 columns and floored at 8, and picks how many grid cells one map cell covers (`step`).

The floor plan (walls, doors, switches, unseen cells) only changes when the player enters a new cell or the grid is edited, so `hud/floor-plan` keeps it between frames. Enemies, items and the player are marked on top each frame. Runs of equal cells are sent once.

**Fog-of-war (#67).** `engine/mark-visible-cells` stamps `:visited` (keyed `y * width + x`) for cells within `visit-radius` 8 that pass a Bresenham `los-clear?`. `minimap-rows` hides the rest, pickups included. `--full-map` / `-f` reveals all.

### Accessibility: colorblind palettes

Keycard `k` and door `▌` markers are the only minimap glyphs distinguished by colour alone. `palette/colorblind-markers` maps `:deuteran` / `:protan` to 39 / 208 / 231 and `:tritan` to 33 / 196 / 231. Each set also differs in brightness, and a key shares a code with its door. The set is selected once per frame.

### Responsive menus

Death and victory screens reserve space for the result, difficulty and replay keys. Remaining rows go to the run totals, campaign bests, legacy bests and the detailed summary, in that order.

The help menu has a 36 to 44 column interior. Both pages keep navigation and close hints in the header. Info adds whole sections in order, starting with RUN and PLAYER. Controls puts the bindings and compass guide first so both fit at 80x24. The title and both pages share `weapon-slot-range`, derived from `weapon-order`.

Below 38 columns help uses a shorter header and clips long rows to keep the navigation and close keys on screen. Help drops spacer rows below 30 rows. The pause menu drops them below 14 rows.

`centred-box-string` is the backstop: it truncates a box taller than the viewport and keeps the closing row. A terminal clamps writes past its last line onto that line, so overflow rows stack (the old 28-row minimum did this on 80x24). `tests/io/screen-golden-test.phel` pins each screen's bytes, its row count, and monotonic shedding.

### Overlay coverage

`tests/io/render-cache-test.phel` pins a quiet frame. `tests/io/overlay-golden-test.phel` pins every overlay at once, one assertion each, so a broken hash names the one that moved; it catches paint-order and shared-cell interactions. Disabling the telegraph, message line or hint strip each fails it. Its scene mirrors `tools/shots/showcase.phel`, so you can look at a moved hash:

```bash
tools/frame-shot.sh tools/shots/showcase.phel /tmp/showcase.png
```

## Calm 3D view (no decorative blinks)

The 3D view has no decorative blinks or strobes, for everyone. Cues without information are removed; cues with information hold steady. `tests/io/calm-view-test.phel` pins the steady cues.

- **Removed:** the lights-flicker scanlines, the blinking SGR-5 door-eye, and the jump-scare skull in the face overlay, with their drivers and state. `enemy/tick-scare` stays for its audio half (`:silence-tick?`).
- **Held steady:** doors, the boss door and the minimap door glyph; the aggro head colour; the heartbeat edge (dim red at 4 HP or less); the berserk border; the low-ammo, rear-warning and reload labels (`reload-reminder-visible?` has no blink cadence); the berserk and invuln badges; the `JAMMED` chip; the hearts strip.
- **Kept:** single-shot feedback (hit vignette, kill flash, CLICK, crosshair hit-marker, see [combat.md](combat.md)) and, in text art, the gentle two-shade pickup glow.

There is no `\e[5` hardware-blink SGR under `src/io/render/`. None of this touches the per-pixel loops.

## Lessons

- Quantize against the real xterm cube levels. Even spacing turned brown sprites into grey-green confetti.
- Keep 256-colour fog neutral. Near-neutral snaps to grey and anything bluer becomes a blue band.
- Do not gray-shift bright art. The +3 shift washed every pickup into a pale rectangle.
- Offset a secret wall by half the size of the copy in use. A fixed 32 is a whole tile on the 32-pixel copy.
- Do not filter the near floor. Those rows magnify the texture, and a smaller copy only blurs them.
- Never clamp a wall's height to the screen before mapping its texture. It squeezes near walls and makes them swim.
- Do not bake a walk cycle. Two frames at terminal resolution read as silhouette flicker, the shimmer the smaller copies exist to kill.
- Draw a 2x2 glyph only on a real edge. Splitting every cell turns texture grain into letter-like marks.
- Test a renderer change with the camera moving. A still frame hides flicker, and it hides caches that only work when nothing changes.

See [performance.md](performance.md) for costs and guards.

## Asset attribution

Weapon sprites, weapon-fire sounds, and enemy, item and effect sprites derive from [Freedoom](https://freedoom.github.io/) (`freedoom1.wad` + `freedoom2.wad`), 3-clause BSD. `tools/bake-weapon-sprites.phel`, `tools/bake-weapon-sounds.phel` and `tools/bake-enemy-sprites.phel` bake them into `src/` data files. Re-bake from a WAD instead of hand-editing the data.
