# Development Journal: FrostAttack (Solo Santa)

Student: Ibrahim Mackey, CSC 4370 Section 002, CRN 82835. Version 01 Santa's Workshop, undergraduate track. Update this file as you work; the entries below are what the build records show. **Edit them to match what you actually did and saw.**

## Sprint plan
| Sprint | Goal | Evidence |
|---|---|---|
| 1 Foundations (Nov 23) | Proposal, theme, three modes, repo | `Project3_Proposal_SoloSanta.pdf` |
| 2 Engine | Rules, solvable seeded shuffle, JS/PHP twins | `tests/js`, `tests/php` |
| 3 API + DB | Schema, services, completion boundary | `sql/`, `api/lib/services.php` |
| 4 UI + features | Board, modes, audio, themes, gifts, magic, story | `js/`, `css/` |
| 5 Verify + docs | Browser E2E, anchor script, Codd deploy | `tests/anchor_scenario.php`, `docs/` |

## Decisions
1. **Row/column chain = one move.** Keeps every move solvable (chain of ordinary slides) and matches the Santa mechanic. Cost: move counts are not comparable to classic 15-puzzle counts.
2. **Server replays every run.** `svc_complete()` re-applies the submitted moves to the stored start board; the client cannot claim a win. Cost: more server code; benefit: a trustworthy leaderboard and adaptation.
3. **Adaptation on completed, unassisted runs only.** Abandoned and assisted runs have no code path into `skill_history`. Decision made on the unrounded mean (a test caught a rounding boundary bug).
4. **Same seeded RNG (mulberry32) in JS and PHP.** Lets the client show instantly and the server verify; a fixture test proves identical boards.
5. **Visit-only fallback keeps results in memory only.** Matches the rule that offline results must not be saved or synced later.
6. **Original SVG art.** The mode name "Olaf Footsolider" was flagged as resembling a Disney character; the art is original. Consider a clearly different display name if you want zero ambiguity.
7. **Failure drill in `db()`**: `api/.simulate_db_failure` makes the app return 503; the shared Codd server is never touched.

## Problems found and fixed
- Adaptation boundary: mean was rounded before comparison, so 0.4999 could read as 0.50 -> decide on the exact value (PHP test added).
- Two wrong test expectations (an actually-legal move, directory arg to `node --test`).
- PHP 8.0 compatibility: removed `never` and `array_is_list`.
- Win dialog showed lowercase level; leaderboard defaulted to the wrong group -> fixed, re-verified in Chrome.
- Failure drill was placed in a function that a running connection skips; moved to `db()` so it affects every call, then verified in the browser (win -> banner -> not saved -> recover).

## Test log (fill in dates/times for the ones you rerun)
| Check | Result in build environment |
|---|---|
| `node --test tests/js/game.test.js` | 11 passed |
| `php tests/php/run.php` (SQLite test double) | 41 passed |
| Cross-language shuffle sweep, all sizes x difficulties | all solvable, solution path restores goal |
| Chrome E2E desktop 1440 + mobile 390 (PHP + SQLite) | register, invalid move rejected, full solve, gifts/magic/story, 403 locked chapter, hints/preview, no horizontal overflow |
| App-scoped outage drill (Chrome) | win shown as not saved, banner, DB row stayed `active`, recovery after retry |
| `tests/anchor_scenario.php --sqlite` | 3 completed -> level 2 to 3; abandoned 4th changes nothing (PASS) |
| **Real Codd MySQL** | **NOT RUN here. You must run section 5 of docs/DEPLOY_CODD.md and record the results.** |

## AI assistance disclosure
Claude generated the initial code, tests and documents. You must read, run and be able to explain every file during the Q&A. List below what you changed yourself:
- (add here)

## Final checklist
- [ ] Schema + seed run on Codd via CLI
- [ ] `health.php` OK on Codd; anchor script PASS on Codd
- [ ] Pushed to GitHub, no `config.local.php` in history (`git log --all -- api/config.local.php` is empty)
- [ ] Video 20-25 min, 1080p, title `Project3_SoloSanta_CSC4370`
- [ ] `.txt` with Codd URL, GitHub URL, video URL submitted on iCollege before 11:59 PM ET
