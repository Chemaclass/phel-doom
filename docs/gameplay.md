# Player guide

Controls, pickups, weapons and CLI flags. The README has a short overview; implementation details are in [combat.md](combat.md), [monsters.md](monsters.md), [level-system.md](level-system.md).

## The first checkpoint

Walk forward with `W`. At the end of the lane, turn left and walk through the arch into the yard. The exit is on the far wall. You can finish without stopping at the marked recess. Press `F` while facing it at close range to open the stash, even after the prompt disappears.

## Play a local map

Run `composer play -- --map=courtyard.map` from the project root or `php out/main.php play --map=courtyard.map` after building. You start facing east. Hold `W` to reach the exit in the sample. Press `R` on the results screen to play the same room again or `Q` to quit.

Custom play skips the title screen. You can choose a difficulty. Quick save, quick load and campaign records are disabled. Leave out `--level`, `--seed`, `--daily`, `--endless`, `--record` and `--demo`. See [the map format](map.md#local-map-files) to make your own room.

## Play a map pack

Run `composer play -- --pack=example/pack.json` to play both courtyards. The banner shows the pack name and room number. Each exit starts the next room with fresh health and equipment. The final exit completes the pack.

Press `R` on a result screen to retry that room or `Q` to leave. Packs have the same limits as single maps. Use only one of `--pack` and `--map`. See [how to share a pack](map.md#share-a-map-pack).

## Endless survival

Press `E` on the title screen or run `composer play -- --endless`. Start in the courtyard with a pistol and a chainsaw. The top line shows the wave and how many opponents remain. There is no exit. Each opponent stays down until the next wave.

After a clear you have three seconds to collect drops. Pause freezes this clock. When the next wave starts, uncollected drops disappear and the active weapon gets a full reserve. Health and inventory carry over. Waves grow to at most 20 opponents.

On death, compare completed waves with your best on this difficulty. Press `R` to retry from wave 1, Enter to return to the title, or `Q` to quit. Leaving from the pause menu returns to the title. Campaign saves and records stay separate. Quick save and load are disabled. God mode, the full armory and the revealed map disable new records.

## Controls

| Key | Action |
|---|---|
| `w` / `s` | Forward / back |
| `a` / `d` | Strafe left / right |
| `←` / `→` | Turn left / right |
| `↑` / `↓` | Look up / down (pitch) |
| mouse | Turn + look up/down; left-click fires (hold = auto-fire). On by default |
| `SHIFT` / `x` | Sprint (1.6x speed, drains stamina) |
| `e` | About-face (180 degrees) |
| `space` | Fire (hold to auto-fire) |
| `r` | Reload |
| `f` | Use: open a secret wall, flip a switch or read a marker directly ahead |
| `1`-`7` | Select weapon |
| `[` / `]` / wheel | Previous / next owned weapon |
| `m` | Minimap (off by default) |
| `n` | Sound |
| `p` | Pause menu: Resume / Settings / Restart / Quit |
| `h` / `ESC` | Open or close help. The game pauses while you read. |
| `→` / `←` in help | Show controls and the compass guide / return to run and player details |
| `F3` | Debug overlay |
| `M` on the title | See earned and remaining campaign milestones. Press M or Enter to return. |
| `D` on the title | Start the displayed Daily challenge on Normal. |
| `C` on the title | Continue slot 1 as practice. Enter starts fresh. |
| `F5` / `F9` | Quick-save / quick-load (slot 1) |
| `q` | Opens the pause menu on Quit; press again to quit |

`TAB` is not bound. Walk into the exit door to finish the level.

The compass puts brackets around the direction you face. For example, `[E]` means you face east. If you see `KEY RIGHT`, turn right until you see `KEY AHEAD`. The cue points straight at the goal, so you may need to go around walls.

On levels 4, 5 and 7, picking up the key changes `KEY` to `EXIT`. On level 10, follow `BOSS` until the boss falls, then follow `EXIT`.

Mouselook works alongside the keyboard controls. See the **Mouse** and **Sensitivity** settings in [settings.md](settings.md#fields) and [input.md](input.md#mouse-look-issue-246). Pitch drives aim: a shot must land on the drawn sprite, and the crosshair turns red while one would connect ([combat.md](combat.md#vertical-aim-gate-look-updown)). Terminal quirks (kitty, tmux): [input.md](input.md).

## Level 4 fortress clues

Look for the `S` sign at the fork and the `T` terminal in the west wing. Face either marker from nearby and press `F` to read it. Reading is optional and you can return to either marker.

## Level 5 supply alcove

Face the recessed panel at each end of the machine hall from the south and press `F`. Either order works. When both relays are on, collect the armour on the north side of the central machine. The middle switch moves the shutters independently. You can skip the panels and follow the outer walk to the red key.

## Pickups

Health is 10 HP, shown as 5 hearts. Hits cost 1-3 HP depending on the attacker ([monsters.md](monsters.md#stats-comparison)); one armor point absorbs one whole hit.

- **heart**: heals one heart (2 HP), capped at 10. Only spawns while you are hurt.
- **armor**: +1 armor, cap 5.
- **armor shard**: +1 armor past the cap, up to 10. Never decays.
- **soulsphere**: +10 HP up to 14 (7 hearts). The surplus decays 1 HP every 5s.
- **ammo box**: a level box refills the active weapon's reserve. A kill-loot box refills the weapon it is tagged with.
- **berserk**: full heal plus 18s of damage boost: chainsaw x6, guns x2. A second one refreshes the timer.
- **invuln**: 10s of damage immunity.
- **backpack**: +1 base reserve cap for every weapon. Stacks 3 times (4x). L2 and later.
- **keycard**: blue opens the L4 exit, red L5, yellow L7. The L10 exit opens when the boss dies.
- **weapon**: yours for the run; the first pickup switches to it.

A revealed secret drops an ammo box, an armor shard and a rotating trophy (soulsphere, berserk, invuln). Spawn odds: [level-system.md](level-system.md#build-world).

## Weapons

Each weapon has a distinct role, debuts on one level and is found on the map.

| Key | Weapon | Damage | Cooldown | Mag | Reserve cap | DPS | Debut | Niche |
|---|---|---|---|---|---|---|---|---|
| 1 | pistol | 1 | 0.12s | 10 | 50 | 8 | start | pierces every enemy in line (walls still stop it) |
| 2 | shotgun | 3 + 1 graze | 0.6s | 4 | 24 | 5 | L2 | cone: primary plus up to 2 grazed |
| 3 | chaingun | 1 | 0.05s | 30 | 90 | 20 | L3 | sustained single-target |
| 4 | chainsaw | 1 melee | 0.10s | - | - | 10 | L4 | 1.5-cell reach, no ammo, half speed while swinging |
| 5 | BFG | 10 direct, 6 splash, radius 3.0 | 1.2s | 1 | 20 | - | L7 | plasma, bypasses fire resist |
| 6 | incinerator | 1 fire | 0.06s | 40 | 120 | 16 | L6 | 4-cell reach; 0 damage to fire-resistant enemies |
| 7 | rocket | 4 direct, 3 splash, radius 2.0 | 0.9s | 1 | 30 | - | L5 | everyday area damage |

Pistol, chaingun, chainsaw and incinerator auto-fire while held; the rest fire once per press. Each weapon keeps its own mag and reserve. Starting reserve (`:reserve-start`): pistol 30, shotgun 8, BFG 5, rocket 5, chaingun and incinerator 0. `--armory` stamps every reserve to 9999. The info menu's BFG 10 and rocket 4 are the direct-hit damage ([combat.md](combat.md#splash-bfg-slot-5-rocket-slot-7)). Cacodemon, baron, archvile and mancubus take 0 from the incinerator.

## End screen (rank + summary)

The regular result shows **Campaign** or **Practice** and the difficulty. Start at level 1 without assists to set [campaign records](scores.md). Loading a save or retrying a later level makes the run practice. Old scores appear under **Legacy bests**.

At level and run boundaries, new [milestones](scores.md#campaign-milestones) appear once. They give no gameplay advantage.

Each campaign clear shows the level time and either `First clear` or the previous best and the difference. A negative difference means you were faster. The timer stops during pause, help and intermission. Level 10 appears on the victory screen.

Death and victory show kills, time, accuracy (connecting pulls / pulls), secrets, damage taken, kills per weapon, persisted bests, and a rank S-D from `0.7*accuracy + 0.3*secrets` ([scores.md](scores.md#run-summary--grade-end-screen)).

In a regular run, `r` restarts on a fresh map, `R` on the same map. After a death both re-enter that level with the weapons and backpack you entered it with, fresh ammo and full health. After a victory both start at L1.

## Offline daily challenge

Press `D` on the title screen, or launch with `--daily` and press Enter. The title shows the UTC date and seed. Everyone on the same game version plays the same maps from level 1 on Normal. Your saved difficulty stays unchanged.

Play as often as you like. Restarting from pause or pressing `r` or `R` after a result starts level 1 again with the same seed. The title updates at UTC midnight. Once you start, the run and its retries keep the original date. Relaunch for the next challenge. Loading a save turns the attempt into practice. [Daily records](scores.md) stay separate from campaign records.

## CLI flags

- `--daily` selects the daily challenge. It cannot be combined with `--seed`, `--difficulty`, `--level`, `--god`, `--armory`, `--full-map`, `--record` or `--demo`.
- `--difficulty=easy|normal|hard|nightmare` (`-d`): overrides the settings default. Harder raises enemy speed and HP and adds ammo and heals; nightmare respawns enemies in 1-2s. See [level-system.md](level-system.md#difficulty).
- `--level=N` (`-l`): start at level N (clamped to 1-10).
- `--god` (`-g`): dev mode, no damage, GOD badge.
- `--armory` (`-a`): dev mode, every weapon with infinite ammo.
- `--full-map` (`-f`): reveal the whole minimap.
- `--seed=4242` repeats a campaign layout. Press `H` to see the seed, difficulty and game version, even on a random run. Use the same version and difficulty. Seeds range from 1 to 2147483646. Add `--level=7` to start on that map with a fresh inventory.
- `--record=FILE` / `--demo=FILE`: record a run, or replay one deterministically. See [demo.md](demo.md).
- `--max-cols=N` / `--max-rows=N`: cap the render size; the surplus becomes a blank border. Unset fills the terminal with auto pixel detail (doubling only beyond 200x45 cells); `0` forces full detail.
