# Level system

`src/core/level.phel` defines the 10-level catalog and `build-world` factory. `src/core/difficulty.phel` scales difficulty. See [map.md](map.md) for grid generation and [monsters.md](monsters.md) for monster types.

## Levels at a glance

| # | Name | Room | Lock | Enemies | Chase | `:walls` | Theme | Weapon debut |
|---|---|---|---|---|---|---|---|---|
| 1 | imps | checkpoint 22x16 | - | 4 imps | 0.8 | 12 | base | - |
| 2 | demons | depot 24x18 | - | 5 demons, 2 imps | 1.0 | - | steel | shotgun |
| 3 | cacodemons | courtyard 28x24 | - | 3 cacos, 2 demons, 2 imps | 1.2 | - | steel | chaingun |
| 4 | barons | fortress 44x28 | blue | 3 barons, 4 demons, 2 imps | 1.4 | - | moss | chainsaw |
| 5 | cyberdemons | machine hall 30x26 | red | 2 cybers, 4 imps | 1.6 | - | clay | rocket |
| 6 | spectres | labyrinth 42x26 | - | 6 spectres, 3 imps, 1 caco | 1.7 | - | moss | incinerator |
| 7 | revenants | ruins 42x26 | yellow | 5 revenants, 2 demons, 1 baron | 1.8 | - | rust | BFG |
| 8 | archvile court | cathedral 50x30 | - | 2 archviles, 3 cacos, 3 mancubi | 1.9 | - | clay | - |
| 9 | the brood | escape hall, procgen 54x32 | - | 6 pinkies, 4 barons, 2 mancubi | 2.0 | 78 | rust | - |
| 10 | the final | hand-authored arena | boss | 1 cyber (50 HP), 2 imps (max 1 alive) | 1.6 | - | hell | - |

- **Checkpoint** (L1) keeps the entrance clear and scatters obstacles in the yard.
- **Procgen** (L9): `random-grid` builds the room from `:size` and `:walls`.
- **Depot** (L2) has two banks of storage bays and a return loop.
- **Courtyard** (L3) has four pillars around an open centre.
- **Machine hall** (L5) has a switch north of the entrance. Press F to open one bay before the other closes. The outer walkway always leads to the red key in the northwest and the gate on the north wall.
  The [optional supply alcove](gameplay.md#level-5-supply-alcove) opens at `[14 10]` when both relay cells are on. The grid stores progress, so a save needs no separate counter.
- **Labyrinth** (L6) starts in the east. Take either bend around the first loop to the split pillar. Choose north or south again to reach the recessed arch. The exit lies on the west wall beyond the arch. Room light highlights both junctions.
- **Ruins** (L7) have a broken wall through the hall. Both west passages lead to the yellow card. The two eastern chambers connect behind the wall, and the gate is at the north end of the hall.
- **Cathedral** (L8) has a central aisle between paired columns. Both side halls rejoin it near the entrance, at the wide crossing and near the three northern recesses. One recess leads out.
- **Fortress** (L4) has two wings, a blue gate, a secret alcove and a switch that opens a shortcut.
- **Hand-authored arena** (L10): the layout pins walls, 2 secrets and 2 switches. No random walls: switch targets are fixed cells.

Set `:lamps` to a vector of fixed `[x y]` cells to light landmarks when Room light is on. The final arena lights the west pillar and both switches. With no anchors or an empty list, the game places lamps automatically.

Each level starts its own random sequence from the campaign seed and level number. The builder places the key before optional pickups so carrying more health or equipment never moves a required key.

Every level gets a random exit (`map/place-exit`), followed by its lock.

Chase speed rises through L9, then drops to 1.6 for the L10 dodging arena. L1 has only imps; later levels include a melee secondary. L6 and L7 each have one caster. L5 has two cybers because five out-gunned the L10 boss.

### Opening view

Level 1 starts at `[2.5 13.5]` facing east. The lane turns north at column 7 between two gateposts. The optional secret is at `[8 13]`. Enemies start in the yard, which occupies the first nine rows. Its obstacles and the exit on the north wall vary by seed.

The opening check keeps this heading when at least two tiles are clear. A nearby exit stays in view.

If the view is blocked, `opening-angle` tries the other seven directions in clockwise 45-degree steps. It picks the first with four clear tiles. If none qualifies, it keeps the longest view, breaking ties in favour of the first direction checked. This uses no extra random numbers, so the same seed keeps the same map, enemies and pickups.

### Level 2 storage depot

The player starts at `[11.5 15.5]` facing north along the loading aisle. Narrow aisles on either side connect across row 8 and at both ends of the shelves. The seed varies the pickups and selects an exit on the far wall of the north bay at column 6, 11 or 16.

### Level 3 courtyard

The south approach leads north into a seven-by-seven clearing. Four two-by-two pillars provide cover. You can cross the centre from either side or circle all four pillars on the outer walk. The exit moves between columns 5, 13 and 21 on the north wall. Pickup and enemy placement varies by seed.

### Level 4 fortress

The player faces north from `[22.5 20.5]`. The blue gate occupies one of three walls at x = 21 to 23 on row 14. Enemies start at least six tiles away so the gate stays in view.

An `S` sign at `[21 19]` names the wings. A `T` terminal at `[4 16]` gives an optional clue about the fortress. Face either marker from the next cell and press `F` to read it. Both markers are fixed floor cells and do not change collision.

Either wing leads to the blue key in the north court at `[22.5 6.5]`. Press F at the switch at `[24 12]` to open a passage beside the gate. The secret at `[12 19]` holds a reward. Both are optional. The gate always needs the key.

### Final arena

The final arena starts in phase one. Its exit varies between three north wall cells so it cannot block a moving wall. When the living cyberdemon reaches half its difficulty-scaled starting health, the game opens two side passages through the central cover and shows a steady phase-two cue. The two switches and secrets remain independent of those passages. Killing the boss still opens the exit, and a killing blow that skips the threshold ends the encounter without starting phase two.

### Secrets

Level 9 starts facing north. Crossing the posts starts two 2.5 second warnings. The west passage closes first, then the east. Backtracking or blocking a passage delays it. The centre aisle leads to one of three north exits.

Levels 1 through 7 each have one secret. The cathedral has a mirrored pair and the final arena has two. Level 9 generates one or two, depending on its walls. Every exit and key is reachable without revealing a secret.

An authored `S` occupies a solid cell until the player presses F. Opening it creates the alcove or joins two passages. This keeps initial enemies and items out of the stash. See [secret walls](map.md#secret-walls).

## Config fields

Required:

| Field | Meaning |
|---|---|
| `:enemy`   | Headline type: the render fallback for sprites. The splash and HUD show `:name` |
| `:enemies` | Int (count of `:enemy`) or a vector of mixed specs |
| `:chase`   | Chase speed (units/sec) |
| `:name`    | HUD and intro-splash label |
| `:size`    | `[width height]` in cells. Procgen levels only |
| `:walls`   | Random wall-blob count. Used by the checkpoint and procedural levels; ignored when `:switches` is set |

Optional:

| Field | Meaning |
|---|---|
| `:story` | One line of up to 42 printable ASCII characters for the [opening banner](rendering.md#opening-banner). Each campaign room continues the story of a distant bell. |
| `:layout`      | Hand-authored ASCII grid (vector of strings); bypasses `random-grid` |
| `:phase-openings` | Wall cells opened at half the living final boss's starting health. |
| `:lamps` | Fixed light sources at `[x y]` cells. The labyrinth and final arena use them. |
| `:spawn-angle` | Initial direction in radians. Defaults to a random heading before the L1 opening check |
| `:enemy-min-dist` | Minimum enemy spawn distance from the player in tiles. Defaults to 3 |
| `:exit-candidates` | Preferred `[x y]` wall cells for the exit. See [map.md](map.md) |
| `:key-spawn` | Fixed `[x y]` keycard position in world units. Defaults to a random floor cell |
| `:door-lock`   | `:blue` / `:red` / `:yellow` (spawns a matching keycard) or `:boss` (opens on the cyber kill) |
| `:switches`    | `[{:at [x y] :targets [[x y] ...]}]`, see [map.md](map.md#switches) |
| `:theme`       | [Wall pattern and floor tint](rendering.md#textured-walls). Missing and unknown themes use `:base`. |
| `:enemy-lives` | HP override for single-type (int `:enemies`) levels |

### Mixed-monster rooms

A vector of specs, each with its own count and HP:

```phel
{:size [54 32] :walls 78 :enemy :pinky :chase 2.0 :name "the brood" :theme :rust
 :enemies [{:type :pinky    :count 6}
           {:type :baron    :count 4}
           {:type :mancubus :count 2}]}   ; :lives omitted -> catalog default
```

Specs may add `:lives N` and `:max-concurrent K` ([monsters.md](monsters.md#spawning)).

### Layouts (`:layout`)

`map/parse-layout` reads one character per cell:

| Char | Cell |
|---|---|
| `#` | wall |
| `.` | floor |
| `@` | player spawn (required, else `build-world` throws) |
| `S` | secret wall (F reveals) |
| `T` | switch (F operates the shutters or relays on level 5 and toggles `:switches` targets elsewhere) |

Unknown characters read as floor. The layout does not contain the exit: `build-grid` scatters `:walls` unless `:switches` is set, then `place-exit` adds the door and `lock-the-door` locks it.

### Adding a level

Append one map literal to `levels`; `num-levels` follows. New enemy types: [monsters.md](monsters.md#catalog-enemy-types).

## Difficulty

`difficulty/scale-cfg` applies the multipliers before the build. `--difficulty` overrides the settings default; an unrecognised value falls back to it (`resolve-difficulty`).

| | easy | normal | hard | nightmare |
|---|---|---|---|---|
| Chase speed | x0.7 | x1.0 | x1.3 | x1.8 |
| Enemy HP (rounded up) | x1.0 | x1.0 | x1.3 | x1.5 |
| Enemy count (L1 only) | x0.7 | x1.0 | x1.3 | x1.5 |
| Ammo boxes | x1.0 | x1.0 | x1.2 | x1.5 |
| Hearts / armor shards | 1 / 3 | 1 / 3 | 1 / 4 | 2 / 5 |

Count scales only int `:enemies` (L1); mixed specs are author-tuned. Powerup odds never scale. Nightmare also gives 1-2s respawns and no `:max-concurrent` cap ([monsters.md](monsters.md#respawn)).

## `build-world`

`(build-world level-num lives backpack-level diff owned)` returns a fresh world (shorter arities default to 0, `:normal`, `#{:pistol}`). `config-for` reads level N, clamped. Per build: grid, secrets, enemies ([monsters.md](monsters.md#spawning)), then pickups:

| Pickup | Rule |
|---|---|
| Hearts | 1 (2 on nightmare), only when `lives < max-lives` |
| Armor | 1 in 2 levels |
| Berserk / invuln / soulsphere | 1 in 8 / 1 in 12 / 1 in 10 |
| Backpack | 1 in 5, from L2, while below the 3-stack cap |
| Armor shards | 3 (4 hard, 5 nightmare) |
| Keycard | one, when the lock is a colour |
| Weapons | every weapon whose debut level has passed and the player lacks, most recent first, capped at 2 |
| Ammo boxes | `max(2, ceil(ammo-mul * total_hp / 8))`, `total_hp = sum(count * lives)` |

The weapon rule (#453) arms a player who arrives with an empty rack (`--level=8`); the level's own debut is always the most recent, so the cap never drops it. The world also gets `:intro-secs` (1.5s splash) and, on L1, `:hint-secs` (first-run key hints).

Every roll draws from one seeded stream in a fixed order. A guard that skips a roll must short-circuit before drawing; otherwise later spawns shift and same-seed replay breaks.

## Run flow

`run-levels` (`commands/play.phel`) seeds `core/rng` and calls `build-world` per level, then overlays the dev flags, toggles, settings and the weapon stash.

- **Next level**: seed from the stream (`rng/next-raw!`). Lives, kills, time, weapons, ammo, backpack and toggles carry; stamina refills.
- **Death retry**: the same level with the weapons and backpack you entered it with, fresh ammo, full health, kills and time reset. `r` = fresh seed, `R` = same seed. Entry values keep `R` identical: a weapon grabbed during the fatal attempt would shift every later spawn.
- **Victory or pause-menu Restart**: L1 with a fresh rack (victory `R` reuses the seed).

A seed plus the input stream fully determines a run ([demo.md](demo.md)).
