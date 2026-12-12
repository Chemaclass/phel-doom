# High scores

Each difficulty has its own campaign records. Start at level 1 without assists to qualify. A death can update best kills and deepest level. Only a victory can set the fastest full-run time.

A late start, a retry on a later level, a successful quick-load, `--god`, `--armory` or `--full-map` makes the run practice. Practice, demo playback and the showcase leave the score file untouched. A failed load preserves eligibility. A new attempt at level 1 with the starting loadout can qualify again under the same options.

The result uses the difficulty of the level you finished. If a quick-load changes difficulty, the practice screen shows the loaded level's records.

`src/io/scores.phel` reads and writes `$HOME/.phel-doom-scores.json`. An old file has no difficulty, so its values stay separate under `legacy` when the next campaign saves.

```json
{
  "campaigns": {
    "normal": {"best-kills": 42, "best-level": 10, "fastest-victory-s": 300}
  },
  "legacy": {"best-kills": 19, "best-level": 10, "fastest-victory-s": 180}
}
```

- `best-kills`: most kills in one run.
- `best-level`: deepest level reached.
- `fastest-victory-s`: shortest run, in seconds, that cleared the last level (L10); 0 until the first victory.

`update-scores! difficulty kills level survived-s victory?` reads all records. A nil difficulty skips the write. Otherwise `merge-run` updates just the selected difficulty. The end screen shows that difficulty's bests and labels older scores as legacy.

A missing or malformed file starts with no records. Games sharing the score file take turns updating it using an adjacent `.lock` file. A failed write leaves the old file intact. The game checks `scores-write-failed?` on exit and reports the failure.

## Level times

Each eligible door crossing compares the active level clock with the previous best before saving. `level-times` stores integer milliseconds by difficulty and completed level. Zero is a valid time. Missing entries mean there is no previous clear. The comparison uses the same eligibility rules as campaign records and remains visible on the final victory screen.

## Campaign milestones

Press `M` on the title screen to check all three rules and your progress. Eligible campaigns share one list across difficulties. Practice, daily challenges, assists, loaded saves and replays cannot earn milestones.

| Milestone | Rule |
|---|---|
| First Secret | Find a secret. It still counts if you die on that level. |
| Untouched | Clear a level without losing health. Armour can absorb a hit. Healing does not undo a loss. |
| Victory | Complete a campaign. |

The score file stores the identifiers `first-secret`, `untouched` and `victory` in `milestones`. Each appears as a new award only when first saved at a level clear, death or victory.

## Daily records

`daily-results` stores a local best for each game version and UTC date. The record keeps the deepest level reached. A victory beats an incomplete attempt at level 10. Between victories the smaller `victory-ms` wins, using the sum of active level times. A daily never updates campaign records or level times.

The challenge needs no network. The seed is one plus the value of the first seven hexadecimal digits of SHA-256 over `YYYY-MM-DD|version`. For example, `2026-12-12|0.21.0` gives `47203525`.

## Endless wave records

Each difficulty keeps its own best number of completed endless waves in `endless`. A first-wave defeat leaves no record. Assisted games can read the best but cannot change it. Endless results leave campaign records, level times, daily records and milestones unchanged.

## Run summary + grade (end screen)

The death and victory screens show a run summary that is not saved. `merge-run-stats` sums the counters across levels.

- **accuracy**: `accuracy-pct fired hit` (`core/format`), connecting trigger pulls over total pulls, as a rounded integer percent. `fire-shot` bumps `:shots-fired`; `stamp-hit-fx` bumps `:shots-hit`. One pull counts once, so a pistol shot piercing three enemies or a shotgun cone grazing several is one fired, one hit. A BFG or rocket blast counts as a hit only when it kills, because splash has no wound-only signal.
- **secrets**: `found/total` across every level played. Hidden when the run had no secrets.
- **damage**: total HP lost. `apply-hit` adds the HP lost after clamping to the pool, so armor-absorbed hits and overkill do not count.
- **by**: kills per weapon (`chaingun 29  shotgun 8  pistol 5`), most-used first, so a narrow box clips the least-used weapon. Bumped at each kill by `bump-weapon-kills`, keyed by the active weapon.
- **rank**: `run-grade accuracy found total` (`core/format`). `score = 0.7 * accuracy + 0.3 * secrets-ratio`, where a run with no secrets counts the ratio as 1.0. `S >= 0.9`, `A >= 0.75`, `B >= 0.6`, `C >= 0.4`, else `D`. Pure, so a recorded demo always grades the same. Colours: gold S, green A, cyan B, white C, dim D.
