# Demo record / replay

`src/io/demo.phel` and `src/core/rng.phel` provide deterministic recording and replay for bug reproduction (issue #64). For the `demo` command, see the [tech-talk showcase](demo-showcase.md).

## Seeded RNG

Every gameplay draw (level gen, enemy spawn and wander, loot, blood, angles) goes through one seeded Park-Miller LCG in `core/rng`. `php/random_int` cannot be seeded, so it cannot support replay or `R` (restart the same map). The seed and input stream determine the world frame by frame.

A campaign seed fixes each map independently. `--seed=4242 --level=7` uses the same level 7 as a run from level 1 at the same difficulty. Health and gear can still change optional pickups. A fresh restart draws a new campaign seed. `R` keeps the seed.

## Format

A demo is the seed plus a per-frame `[key-bytes, dt-ms, [rows, cols]]` stream:

```json
{"version": 2, "game-version": "0.21.0", "seed": 4242, "level": 1, "difficulty": "normal", "mouse": true, "sensitivity": 50, "restarts": [], "god": false, "armory": false, "fullMap": false, "frames": [["w", 16, [24, 80]], ["wa", 17, [24, 80]]]}
```

`frames->json` and `json->demo` are pure and unit-tested. A version mismatch, malformed JSON, or a malformed frame parses to `nil`.

Gameplay frames include the original viewport for mouse motion and hit checks. Menu frames only need the keys and elapsed time.

Format 1 used gameplay draws to choose the next map. The game rejects those files and recordings from another game version before changing terminal mode.

## Record / replay

- `--record=FILE` accepts `--seed` or chooses a fresh seed. Each frame appends the live `[keys, ms]` and passes it through. The file is written on exit.
- `--demo=FILE` skips the menu and uses the recorded seed, level, difficulty, developer flags, mouse preferences, restart seeds and frames. Combining playback with `--record` or `--seed` is an error.

`resolve-frame!` runs once per frame from the play loop. Modes: `:off` (live), `:record` (tap live), `:replay` (substitute recorded). File IO stays in the loop, never in the pure `tick-world`. When a replay runs out of frames, `resolve-frame!` returns `{:end? true}` and the loop quits.
