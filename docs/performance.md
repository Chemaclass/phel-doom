# Performance

The loop is `input -> step -> cast -> render`. Render dominates because it paints every pixel and sends every terminal cell each frame. Cast takes a small fraction; the step takes more than cast but less than render.

The largest gains came from replacing persistent, generic Phel operations in code that runs thousands of times per frame. Read [Rules for the hot path](#rules-for-the-hot-path) and [Tried and rejected](#tried-and-rejected-do-not-retry) before optimising.

## How to measure

Absolute timings vary by machine. The local PHP CLI runs without OPcache or JIT. Readings also drift: one commit measured 4.65 ms, 5.09 ms and 6.91 ms as the laptop warmed up. Compare runs in one sitting, interleaved, and use the relative change.

### The tracked harness

`tests/bench/frame-bench.phel` holds `defbench` rows (`phel.bench`) over one fixed scene: level 3, seed 1337, three enemies in view, shotgun held, minimap on. The courtyard in #566 changed this scene. Use the same level layout in both runs when comparing renderer costs across that change.

| row | what it times |
|---|---|
| `cast-120`, `cast-240` | `cast-frame` alone, one ray per column |
| `step-120` | `tick-world`, a quiet frame |
| `step-fire-120` | `tick-world` with `:fire true` |
| `frame-120x30`, `frame-180x45`, `frame-240x60` | the whole `frame->string`, one pixel per column, no texture filter |
| `shipped-120x30`, `shipped-240x60` | the same with the default video settings: 2x2 detail and the filter |

`tests/bench/phel-costs-bench.phel` tracks primitives used by the hot paths: map writes, `def` reads, equality and grid access. If a compiler upgrade makes a primitive free, its workaround can be removed.

```sh
composer bench                # every row, this machine
composer bench-store          # on main: write .phel/bench-baseline.json
composer bench-ref            # on the branch: delta per row, fail past +10%
composer bench -- --filter=cast --revs=1000   # one family, more revs
```

Each row reports mean and `rstdev`. Under 1% is normal on an idle machine; repeat a run with deviation above a few percent. `bench-ref` compares runs on the same machine in the same session, not in CI. The test suite also loads bench files, so the scene is a `delay` forced on the first warmup rev.

### A/B against another ref

Use `tools/bench-ab.sh` rather than two separate `composer bench` runs. Sequential runs have measured a 20% regression and a 10% improvement on unchanged code.

```sh
tools/bench-ab.sh v0.17.0          # 3 pairs, the frame-120 row
tools/bench-ab.sh main 5 frame-    # 5 pairs, every frame row
tools/bench-ab.sh HEAD~1 5 cast    # the cast rows
```

It alternates the refs back to back, so each pair shares a thermal state, and averages the per-pair deltas. **A consistent sign across every pair is the signal.** Mixed signs get flagged as noise. The tree must be clean: the script checks refs out in place and restores your branch, including on Ctrl-C.

Phel 0.53 also ships `phel bench --ab=<ref> --pairs=N`, which benches the ref in a temporary worktree and never touches your tree. It works: on an idle machine a 10-pair A/A (`--ab=HEAD`) read `step-120` -2.0% and `step-fire-120` -1.9%, both flagged as noise. An early 3-pair run under load read -7.7% with all three pairs agreeing, which looked like a bias and was not ([phel-lang#3347](https://github.com/phel-lang/phel-lang/issues/3347), closed). Whichever tool you use, run at least 5 pairs and check the load average first.

Under heavy load (load average 5-24) the means swung by up to 78%. The #526 and #527 passes used the minimum over 800-1000 calls instead, which held.

### Attribute render cost

`tools/bench-flags.sh` benchmarks the frame with each render feature switched off, interleaved:

```sh
tools/bench-flags.sh            # 2 passes, the shipped-120 row
tools/bench-flags.sh 3 shipped-240
```

Never set the flags by hand with `env $vars cmd`. zsh does not word-split an unquoted variable, so `env "A=1 B=1" cmd` sets ONE variable `A` to `"1 B=1"`. Every flag is checked with `=== "1"`, both read as off, and the run measures the default frame with a plausible number. That produced a phantom "disabling two features is 68% slower than disabling one". The script applies each config as a real assignment and refuses to run if its self-check shows the shell mangling it.

### Structural checks

Some wins are invisible in milliseconds and visible in the build. Run `composer build`, then:

- **Closure count.** `grep -c 'function() use(' out/phel_doom/io/render/<module>.php` must not grow against a same-environment main build. On phel 1.0 and PHP 8.6 (2026-12-22) it reads 3 for `main.php`, 2 for `scene.php`, 9 for `hud.php`, and 0 for `encode.php` and `core/engine.php`. The count varies by compiler version, so compare builds, not fixed numbers. None may sit inside a per-pixel, per-column or per-cell `while` loop.
- **Map lowering.** `grep -c '->find(' out/phel_doom/core/<module>.php` confirms `^map` tags took effect.
- **Byte identity.** A render change must keep the golden `test-frame-bytes-pinned` hashes. Their fixture has no on-screen enemy, so a change near sprites or overlays also needs an md5-per-frame sweep across modes, positions and angles.
- **Full suite for `^:pure`.** An inliner bug once crashed only on physics, AI and projectile paths. The render hashes stayed green.

### Bench caveats

- **Two step rows, on purpose.** Every rev starts from the same world, so `step-fire-120` re-resolves a shot every rev (the cooldown never advances). A row that never fires misses the most expensive thing the step does. Quoting either alone is how a 2x difference gets written down as fact.
- **Per-frame caches are invisible to the bench.** Each rev starts from a pristine world, so a cache across frames never warms. Measure those by threading a world through a few hundred frames, as the game does.
- **The camera never moves.** Every rev draws the same picture, so a cache keyed on picture content always hits. One such cache cut a still frame by 28% and then made play four times slower ([Tried and rejected](#tried-and-rejected-do-not-retry)). Confirm any cache with a few hundred moving frames.
- **Fixed-viewport rows never exercise resize or pitch changes.** A memo keyed on those needs its own sweep.
- **`phel profile` breaks painters that take the canvas by reference.** On phel 1.0.0 a helper that appends to a `^:by-ref` array leaves one item under `phel run` and none under `phel profile`. It wraps every fn in one that passes arguments by value, so their writes are lost and the frame fails. Time the stages one by one instead.
- **Live numbers:** press **F3** in game for the cast/render split, bytes emitted and PHP memory. The overlay costs nothing when off.

## Measured numbers

A scripted walk with enemies in view, CPU time per frame, median of 150 to 300 frames (60 at 400x100). Both versions ran at the same time on the same laptop (2026-12-22, PHP 8.6, no JIT). "Before" is the renderer that built escape strings cell by cell, on phel 1.0.0-rc3; "now" runs on phel 1.0.0.

| level, size | before | now, one pixel per column | now, default 2x2 detail |
|---|---|---|---|
| 3, 120x30 | 4.6 ms, 42.8 KB | 1.4 ms, 21.1 KB | 1.8 ms, 22.9 KB |
| 8, 120x30 | 4.6 ms, 43.8 KB | 1.5 ms, 22.3 KB | 1.9 ms, 24.3 KB |
| 3, 240x60 | 13.5 ms, 124.0 KB | 2.7 ms, 68.6 KB | 4.0 ms, 73.0 KB |
| 8, 240x60 | 12.8 ms, 122.0 KB | 2.8 ms, 69.3 KB | 4.0 ms, 73.6 KB |
| 3, 400x100 | 12.2 ms, 167.7 KB (at half resolution) | - | 8.8 ms, 127.0 KB |

At the same resolution, the default detail takes 29% to 41% of the time and sends 40% to 46% fewer bytes. The step adds about 0.45 ms at any size.

### Where the frame time goes

Best of 12 batches per stage, default settings, one still frame of the same scene (2026-12-22). A moving camera costs 15% to 35% more.

| stage | 120x30 | 240x60 |
|---|---|---|
| `cast-frame`, two rays per column | 0.11 ms | 0.18 ms |
| walls | 0.21 ms | 0.52 ms |
| floor | 0.17 ms | 0.66 ms |
| edges, sprites and weapon | 0.17 ms | 0.19 ms |
| encoding | 0.29 ms | 1.36 ms |
| minimap | 0.08 ms | 0.08 ms |
| options, projections, overlays, joining the string | 0.33 ms | 0.38 ms |
| whole frame | 1.37 ms | 3.37 ms |

Encoding is the biggest line on a big screen, and the floor comes next. Both are a handful of array reads per pixel or cell, so attack the number of reads.

### Inside the step

Stage by stage on the bench scene, quiet frame of 448 us (phel 0.51, 2026-09-22, before the write-skipping pass):

| stage | us | cost driver |
|---|---|---|
| tick-enemies | 100 | 3 enemies, ~33 us each: a LOS ray plus 6-8 map writes |
| damage-step | 69 | one 20-key variadic `assoc` rewriting 17 timers at 0.0 |
| pickups (10 rules) | 50 | ten `filterv` rebuilds to find the player standing on nothing |
| apply-physics | 50 | two `weapon-spec` lookups, two sprint checks, idle bob-phase write |
| mark-visible-cells | 31 | 5 us on the memo hit |
| tick-scare | 21 | 3-key variadic write every frame |
| refresh-from-keys | 18 | five regexes over an empty drain string |
| everything else | ~110 | toggles, six `get-in`, two closure `update`s, timers |

The cost was **writes to the world map that changed nothing**, not reads. The fixes are listed in [History](#history). `mark-visible-cells` (the fog-of-war line-of-sight scan within `visit-radius`) now skips when the player has not changed cell. Its cache has two inputs: `:visited-at` for the player's cell, and `state/rebuild-pgrid` clearing the stamp for the grid, so a secret opened next to a standing player still lights up. `tests/core/engine-test.phel` pins that hook.

A firing frame after #527 (minimum over 800 calls, 2026-09-23): `fire-shot` costs 191 us, of which `spread-shoot` is 54 and `enqueue-shot-sfx` 36. The wall hitscan is one DDA ray, 5.5 us. With no enemies in the world a firing step costs ~90 us more than a quiet one.

## Rules for the hot path

Resolve the compass target once per frame. The cardinal highlight and relative direction share one bearing. Only the exit needs a door lookup, and only the active boss lock needs an enemy lookup.

### No statement-forms in hot-loop binding values (the closure tax)

The biggest win in the project: 4-10x whole-frame. Phel compiles a `let` binding whose VALUE is a statement-form (`cond`, `and`, `or`, a `let`, a `when`, a `loop`) into an immediately-invoked PHP closure. Its `use(...)` list captures EVERY local in scope, and PHP copies each one in on every call. Measured in isolation: 7 such closures per cell at 200x45 cost ~168 ms/frame; the same work through a plain array register costs ~0.4 ms.

The per-pixel, per-column and per-cell loops follow a strict shape:

- Every binding value is a PURE expression: arithmetic, `aget`, a fn call, an `if` with expression branches. These compile inline.
- Branching work writes its result into a small pre-allocated php-array register (`hit-reg` in the cast) from conds in STATEMENT position, then reads it back with one `aget`.
- `and` / `or` in a binding value closure-compile too. Rewrite them as nested `if`s, or move them into a plain fn call.
- Row-constant work (floor distance, fog level, texture size) hoists into a per-row `let` outside the column loop.

Taking the closures out made the whole frame 3.8x faster at 80x24 and 10.4x at 240x60 (#192, 2026-06).

Check for regressions with the closure count in [Structural checks](#structural-checks).

### Writing into an array across functions

PHP arrays pass by value, and closures copy what they capture, so a write can land on a copy and vanish without an error. Two shapes work:

- **By reference.** A `^:by-ref` parameter compiles to `&$canvas`, and the painter writes in place. Pass a local variable, in statement position. Inside the function, a `foreach`, `cond` or `let` in tail position still compiles to a closure that copies the array: end such a function with `nil`. The billboard collectors in `sprites.phel` do.
- **Threaded.** The function returns the array and the caller uses what comes back. Pass it along with `->` so there is only ever one reference: a second name for the same array makes PHP copy all of it on the next write.

Keep binding values as reads, and put mutation in statement position before `recur`. `tests/io/sprites-test.phel` draws one of everything, which catches a painter whose writes are lost.

### Direct PHP ops and native arrays

Unspecialised Phel ops cost a type check. Hot loops use `php/+`, `php/<`, `php/aget`, `php/===`: `$a + $b`, `$arr[$k]`, no dispatch.

- **Casts and appends.** `php/\intval` compiles to an `(int)` cast, `php/intval` to a function call (7 ns against 14 ns). `php/apush` compiles to `$a[] = $v`, `php/array_push` to a call (7 ns against 19 ns).
- **Baked pixels are `#php[...]` literals.** Each texel read of a persistent vector is a method call.

- **`:pgrid`.** `new-world` builds a PHP-array twin of the grid, `(to-array (map to-array grid))`. The raycaster and minimap subscript it directly. `state/rebuild-pgrid` keeps `:grid` and `:pgrid` in sync. `:light-grid` is a sibling twin updated by the same hook. Room lighting adds one `php/aget` per COLUMN, never per texel.
- **Inline `?? 1` subscripts** replace `engine/cell-at` at every former call site (#354): the cast column loop, `cast-ray` and `los-clear?`.

#### Flat distance arrays from cast-frame

`cast-frame` returns PHP arrays (`:dists`, `:hits`, `:hxs`, `:hys`, `:sides`). The renderer walks them by column index: no lazy seqs, no Phel dispatch.

### Pre-bake, hoist and memoize

Anything that does not change per cell is computed once, at the coarsest level it can live at.

- **Colour tables.** `ink.phel` bakes the fog fade (level -> code -> pixel), both escape fragments of every pixel and its brightness at load. A shaded texel is two `php/aget`s.
- **Shrunk textures** are averaged at load, and turned into columns for the walls, so a wall loop walks one small array.
- **Linear stepping.** Along a wall column the texture row, and along a floor row the map position, change by a constant. Adding it costs less than working the position out again.
- **Per frame.** `backdrop` keeps the sky and plain ground until the size, view tilt or theme changes, and `wall-surfaces` the textures per grid code. The minimap keeps its floor plan until the player enters a new cell.
- **Per width.** `offset-tables-for` caches `[ray -> offset]` and `[ray -> cos(offset)]` per width and ray density, so `cast-frame` reads two `aget`s instead of trig per ray.
- **Globals captured once.** A reference to a module-level `def` is a registry lookup on every read. Bind hot globals once, outside the loop, so inner references become PHP locals.
- **Shared projections.** `collect-enemy-projs` runs once per frame. Sprites, HP digits and attack marks read the same list.

### `php/.` for hot string building, not `str` (phel 0.50)

`str` is a runtime `phel.core` call plus one `val-to-str` per argument. Since phel 0.50 it lowers to a native `.` chain, but ONLY when every non-literal argument is statically a `string`. One int argument keeps the whole call at runtime, and almost every cell builder concatenates a colour code.

- **Pre-bake the SGR fragment.** The ink's `:fg` and `:bg` tables hold the escape of every colour.
- **Write `php/.` where the fragments are already strings.**

Measured on 2026-08-16: whole frame -8.4% at 120x30, -5.7% at 240x60.

Do not replace `str` with `php/.` for a float, bool or nil. PHP renders them differently (`1.0` -> `"1"`, `true` -> `"1"`, nil -> `""`). Integers and strings are safe.

### What a Phel operation costs

Loop overhead subtracted for the 0.50 column (200k iterations, 2026-08-17). The 0.53 and 0.54 columns are the matching `composer bench` rows (PHP 8.5, loop overhead included; 0.53 on 2026-09-24, 0.54 on 2026-10-25 as the lowest of 5 runs at load average 5). Read rows against each other, not as absolutes.

| | phel 0.50 | 0.53 row | 0.54 row |
|---|---|---|---|
| `php/aget` on a nested php array | ~4 ns | - | - |
| `(get row x)` on a persistent vector | ~600 ns | - | - |
| reading a module-level `def` | ~320 ns | 199 ns (`read-module-def`) | 151 ns |
| `php/===` against a literal | free (folded) | - | - |
| `=` on ints | ~850 ns | 345 ns vs 203 ns for `php/===` | 155 ns vs 155 ns |
| `+` on ints | - | - | 165 ns vs 152 ns for `php/+` |
| `<` on ints | - | - | 164 ns vs 153 ns for `php/<` |
| `(cell grid x y)` | 1.6 us | 810 ns | 571 ns |
| `(wall? grid x y)` | 2.1 us (was 5.9) | 904 ns | 631 ns |

- **A module-level `def` is not a constant.** Every read is a registry lookup by two strings. Hoist constants into a `let` outside the loop. Inside a per-call predicate there is nowhere to hoist to, which is why `wall?` compares against literals, pinned by `test-wall-literals-match-the-constants`.
- **Generic math is close to native on 0.54.** Phel 0.54 answers `=`, `<`, `+`, `-`, `*`, `inc` and `dec` inline for native ints. `=` now costs the same as `php/===`; `+` and `<` cost about 8% more than the `php/` form. Keep `php/+`, `php/<` and `php/===` in the per-cell and per-column loops, where calls run in the thousands. Elsewhere write the plain operator.
- The persistent, generic version of an operation cost 100x to 1000x the native one on 0.50. The gap has narrowed on each release since and still favours native ops in the loops. None of this moves a frame on its own (the `wall?` swap is ~1.5% of a threaded frame). It matters where calls are counted in thousands.

### What a write costs on Phel 0.51

The step phase spends time on map writes. The 0.51 column is a microbenchmark on the real 90-key world map (2026-09-22, PHP 8.4, no JIT, 20k iterations). The 0.53 column measures the same shapes on a synthetic 90-key map (2026-09-24, PHP 8.5, no JIT, 20k iterations, scratch loop).

| | phel 0.51 | 0.53 |
|---|---|---|
| `(assoc m :k v)` | 1.25 us | 1.1 us |
| same, target tagged `^map` | 0.95 us | - |
| `(assoc m :k v)` when `v` is already stored | 1.38 us | 0.56 us |
| `(if (php/=== v (get m :k)) m (assoc m :k v))` | 1.12 us | 0.68 us |
| `(assoc m :a 1 :b 2 :c 3)` | 6.9 us | 3.2 us |
| three chained single-key `assoc` | 3.2 us | 3.2 us |
| three `assoc!` through a transient | 4.2 us | 3.7 us |
| `(assoc m :k1 1 ... :k20 20)` | 58.0 us | 10.1 us |
| twenty chained single-key `assoc` | 16.0 us | 10.0 us |
| `(update m :k (fn [v] ...))` | 3.5 us | 1.7 us |
| five `(:k m)` reads, untagged | 2.2 us | - |
| five `(:k m)` reads, `m` tagged `^map` | 0.95 us | - |
| `(get-in m [:a :b])` | 2.2 us | - |
| `(:b (:a m))` | 0.77 us | - |
| `(filterv p (map f coll))`, 4 items | 14.7 us | - |
| `(into [] (comp (map f) (filter p)) coll)` | 27.8 us | - |

The rules, as they stand on 0.53:

1. **Skip whole decays and rebuilds, not single writes.** `combat/decay-key` writes a timer only while it runs; a quiet frame writes a handful of keys instead of forty. A guard around one same-value write does not pay: a compare-first helper (`state/assoc-changed`, removed) measured 1-2 us slower than rewriting in `apply-heat` on 0.51, and on 0.53 a same-value `assoc` (0.56 us) is cheaper than the guarded form (0.68 us) because it returns the map itself.
2. **Variadic `assoc` no longer needs chaining.** On 0.51 a multi-key `assoc` was 2-4x the chained form and worsened per pair. On 0.53 the two cost the same at 3 and 20 keys, and the `assoc-2-keys-*` bench rows agree. The existing chains are harmless. Do not write new chains for speed. Transients still do not beat plain writes on a hash map.
3. **Tag map params on the per-frame path.** `^map world` makes every `(:k world)` in the body a `->find` call and `assoc` a `->put` (phel-lang #3319). Do not tag the one-expression `^:pure` helpers that still inline: a tagged param stops the inliner, and the inline is worth more. Verify with the `->find(` count, not a millisecond.
4. **Probe before you rebuild.** An indexed scan that exits on the first hit beats a `filterv` that allocates the answer to "was anything there".
5. **Prefer `assoc` of a computed value over a closure `update`.** On 0.51 a counter bump was 3.1 us as `update` and 2.2 us as `(assoc m :k (php/+ (or (:k m) 0) 1))`. On 0.53 they are within 5%.

### Compiler call inlining (`^:pure`)

`phel-config.php` builds at `withOptimizationLevel(2)`, which enables the compiler's `CallInliner`. `^:pure` on a `defn-` asserts the body is side-effect-free and lets the inliner splice a single-expression body into its call sites, dropping the `getDefinition(...)->__invoke(...)` dispatch. Examples: `map/cell`, `map/wall?`, `projection/wall-px`, `enemy/in-cone?`, the AI, physics and render-math helpers.

Inlining removes a PHP frame per call without changing the math. The time saved is small and lost in benchmark noise. Verify it by diffing `out/`, where the dispatch form disappears.

Two compiler facts shape this:

- **Typed callees do not inline** (since phel 0.50, #3126). Splicing dropped the parameter type and the native arithmetic it enables, and 0.50 also widened type inference. On 0.50, 38 of 54 `^:pure` helpers gained at least one dispatch site. It was a trade, not a regression: the same source ran faster end to end (120x30 8.8 -> 6.6 ms/frame, unit suite 25.9 s -> 10.7 s). Keep the tags. A dispatch site on a `^:pure` helper is not a bug. The closure count is the structural check that still means something.
- **Always full-suite a `^:pure` change.** The first let-body inliner build (phel-lang #2586) mis-renamed variables and crashed at runtime on physics, AI and projectile paths only (fixed in #2622, shipped in 0.46).

### Output

#### Send only what changes

The encoder remembers the terminal's current colours and sends an escape only for the half that differs, or none when the inverse glyph will do. See [rendering.md](rendering.md#how-a-frame-is-drawn).

#### Skip the minimap region

The minimap paints the top-right region through cursor moves. The encoder leaves those cells out.

#### Alt screen buffer + cursor-home redraw

Alt screen plus cursor home each frame, no clear. The terminal overwrites in place: no flicker, no scroll. `render!` writes through `print`, never a raw `fwrite`, which can write a partial frame.

### Float type tags

PHP deprecates implicit lossy float-to-int conversion. Hot-path numeric args carry explicit `^float` tags so Phel does not infer int, as in `ms-since`:

```phel
(defn ms-since [^float t-then ^float t-now]
  (php/round (php/* (php/- t-now t-then) 1000.0) 3))
```

### Rule for march changes

The DDA march runs for every column of every frame, crossing ~5-8 cells per ray rather than ~35 fixed steps (see [raycaster.md](raycaster.md)). Unconditional per-step costs affect every frame, so gate them or eliminate their cost.

## Runtime and scaling

### PHP runtime: OPcache + JIT

OPcache caches parsed bytecode, so startup does not re-parse `vendor/phel-lang/`. Enable it. The tracing JIT buys about 10% on the render (2026-12, both sizes). The loops are array reads and small integer math, which the interpreter already runs close to its limit, and the built artifact is no faster than `phel run`.

```ini
opcache.enable=1
opcache.enable_cli=1
opcache.memory_consumption=128
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0   ; set to 1 during development

opcache.jit_buffer_size=128M
opcache.jit=tracing
```

Verify with `php -r 'var_dump(opcache_get_status()["jit"] ?? "no jit");'`. If you bench with JIT on, measure at frame >= 60, after traces compile. The repo-root Dockerfile does NOT configure OPcache or JIT.

### Big screens

The loop aims for ~120 fps at every terminal size (`perf/frame-seconds`, see [game-loop.md](game-loop.md#frame-timing)). Render cost grows slower than the cell count.

Every terminal gets full detail. An older version measured the first frames and dropped huge terminals to half resolution. Full detail is now cheaper than that mode was (400x100: 8.8 ms against 12.2 ms), so the mode and its calibration are gone. On a slow machine or link, turn off Quad detail (a quarter to a third less CPU), turn on Low detail ([settings.md](settings.md#fields)), or cap the size with `--max-cols`.

### Resize sampling (issues #280, #459)

`term-size` forks and execs `stty size`, outside the measured frame budget. The game loop samples it only when SIGWINCH fires (`sample-size?`, #459) plus frame 0. The menu and end-screen loops, and any build without ext-pcntl, fall back to `poll-size?`: frame 0, then every `resize-poll-frames` (12) frames, reusing the last `[rows cols]` in between. See [game-loop.md](game-loop.md#resize-sigwinch-not-polling-issue-459).

### View tilt and the backdrop

Looking up or down and head bob move the horizon, which rebuilds the backdrop: 0.08 ms at 120x30 and 0.22 ms at 240x60 on each frame it moves.

### Memory

The renderer keeps single-slot memos (backdrop, wall surfaces, minimap plan) and per-width ray tables. A cache whose keys keep changing can grow every frame until a long session reaches the memory limit.

Peak memory over a few hundred moving frames (2026-12-22): 68 MB at 120x30 and 240x60, 74 MB at 400x100, about 4 MB more with Truecolor. A default 128M `memory_limit` has room. Those figures are for a game that is already compiled. The first start after an install compiles in the same process, and that session stays at about 740 MB (680 MB before the renderer rewrite). `tests/io/render-memory-test.phel` runs 400 moving frames after a 30-frame warmup with a 256 KB budget, which catches a leak of ~640 bytes per frame.

## Tried and rejected (do not retry)

Each entry includes its deciding measurement. Revisit it only if the stated condition changes.

- **`^vector` tags on the enemy loops (Phel 0.53).** On a `^vector` local, `(count v)` compiles to `->count()` and `(nth v i)` to `->get()`, skipping the generic dispatch. Tagging `target-index`, `closest-attacker`, `rear-attacker?`, `beam-impact`, `splash`, `pierce` and the spread pair: `step-120` +1.4%, `step-fire-120` +0.2%, mixed signs over 5 pairs. A level holds a dozen or so enemies, so the loop overhead is not a cost, and the tag adds a `TypeError` if a non-vector ever arrives. Revisit if enemy counts grow by an order of magnitude.

- **Caching encoded 2x2 blocks by their four pixels.** On a still frame it nearly halved the encoder. With the camera moving most blocks are new, and a 240x60 frame took four times as long as when each block is decided from its four brightness values.
- **Sprite occlusion z-buffer (#4).** 15 clustered enemies add ~0.8 ms at 80x24 and ~0.3 ms at 180x40 (2026-05). `:dists`, `:edists` and back-to-front sorting already do most of a z-buffer's work.
- **Differential rendering (#3).** A per-row diff saves 100% paused and 61% standing still, but costs +2% bytes while moving or turning, and needs invalidation for resize, reset, alt-screen re-entry, pause, minimap toggle and effects.
- **`:inline` metadata on a one-line helper.** 5.6 vs 6.1 us per 5 calls, 8%. Not worth the macro-hygiene surface.
- **`into` with a transducer.** 2x slower than `filterv` over a lazy `map` (phel-lang #3323).
- **Transients for batched world writes.** Slower than plain writes on a hash map on 0.51 and on 0.53 (see the write table).
- **A compare-first guard (`assoc-changed`) around a single same-value write.** Slower than the write it skips on 0.53; removed (see rule 1 above).
- **Shipping JIT flags.** About 10% on the render loop (see [PHP runtime](#php-runtime-opcache--jit)), for launch options every install path would have to carry.

## History

Rendering improvements, oldest first.

| when | change | result |
|---|---|---|
| 2026-05 | DDA raycaster (#2) replaces the fixed step-march | `cast-frame` -35% |
| 2026-05 | per-width FOV tables and the DDA inlined into `cast-frame` | `cast-frame` -61%, -75% total vs step-march (120x30: 1.26 -> 0.32 ms) |
| 2026-06 | closure tax removed from both emitters (#192) | 3.8x to 10.4x whole frame |
| 2026-06 | half-block sub-pixels with the 2-colour cell cache | +2% CPU instead of ~+50% |
| 2026-06 | frame-level global capture (#262) | -4.2% at 80x24, -5.9% at 180x40 |
| 2026-06 | resize poll throttled (#280) | removes a ~1 ms fork from most frames |
| 2026-06 | let-body `^:pure` inlining (phel 0.46, #2586) | ~45 hot helpers stop dispatching |
| 2026-07 | `frame-gradients` covers sub-row sky and floor-cast tables; `:wall-h` column buffer; one shared enemy projection | within noise on fixed viewports, kept for resize, pitch and combat frames |
| 2026-08 | phel 0.50 plus `php/.` and pre-baked SGR fragments (#452) | 0.50: 120x30 8.8 -> 6.6 ms; `php/.`: a further -8.4% |
| 2026-08 | minimap scans flattened to one loop | `sample-cell` -43% |
| 2026-08 | `wall?` compares literals; per-frame writes chained (#519) | ~1.5% of a frame each |
| 2026-08 | `mark-visible-cells` skips when the player keeps its cell | step 1.11 -> 0.97 ms walking |
| 2026-09 | step write-skipping on phel 0.51 (#524) | `step-120` -29%, `step-fire-120` -32% |
| 2026-09 | column-major wall band in `emit-scene-px1` (#526) | 120x30 -6%, 180x45 -12.5% |
| 2026-09 | firing frame writes and grid reads (#527) | firing step -7.2% |
| 2026-12 | the scene is painted as pixels and encoded once, with twice the horizontal detail | 120x30 4.6 -> 1.8 ms, 240x60 13.5 -> 4.0 ms, 40% to 46% fewer bytes |

Notes on the entries that still shape the code:

- **#524, step writes.** Per commit, `tools/bench-ab.sh HEAD~1 3 step` on `step-120`: pickups probe before rebuilding -10.2%, timers decay only when running -5.6%, physics and play hoists -13.0%, `^map` tags on combat, physics and play params -14.0%. Whole branch, five pairs, one sign: `step-120` 435.5 -> 308.4 us, `step-fire-120` 713.5 -> 480.7 us.
- **#527, the firing frame.** `damage-enemy` 26 -> 13.5 us (two variadic `assoc`s and a `get-in` resist lookup), `noise-wake` 32 -> 16 us (its BFS moved from `map/cell` to `:pgrid`), `fire-shot` 251 -> 191 us. Before #531 the death-cry lookup walked ~90 world keys for an enemy that was never there, so no kill played its cry.
