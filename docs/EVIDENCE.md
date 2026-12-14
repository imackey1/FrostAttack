# Evidence map (feature -> trigger -> state owner and readback -> failure case -> test -> source)

Implementer for every row: Ibrahim Mackey (solo). Code was AI-assisted; see JOURNAL.md.

| # | Feature | Trigger | State owner (where truth lives) and readback | Failure case | Test / proof | Source |
|---|---|---|---|---|---|---|
| E1 | Legal move + invalid-move rejection | tap tile | `js/game.js` `applyMove`; board and counter on screen; server replays at completion | tap off the blank's row/column: nothing changes, counter stays | `tests/js` legality tests; E2E "invalid move rejected (moves stayed 0)" | `js/game.js`, `api/lib/engine.php` |
| E2 | Solvable seeded shuffle | New puzzle | `puzzles.start_board`, `puzzles.solution_path` (MySQL); `SELECT ... FROM puzzles` | unsolvable board would be unfair | solvability sweep all sizes; JS/PHP fixture equality | `engine.php`, `game.js` |
| E3 | Completion boundary | solved board | `game_sessions` (status, moves, elapsed_ms, run_score) via `svc_complete` in one transaction | forged moves, duplicate submit, bad time | PHP tests: 422 illegal_move/not_solved/implausible_time, 409 duplicate, rollback after injected fault | `services.php` |
| E4 | Adaptive difficulty (anchor) | 3 completed unassisted runs | `skill_history` + `users.skill_level`; Santa's skill tracker and `sql/example_queries.sql` q2 | abandoned/assisted run must not count | `tests/anchor_scenario.php`, PHP anchor test | `adaptation.php`, `services.php` |
| E5 | Allowance, hints, previews | Hint / Preview button | `game_sessions.hints_used/previews_used/assisted`, `powerups` | allowance exhausted -> 409 `assist_exhausted`, nothing consumed | PHP assist test; E2E 4th hint | `run_assist.php`, `hints.js` |
| E6 | Leaderboard | open Leaderboard / finish run | ranked query over `game_sessions` using `idx_sessions_rank` | assisted runs excluded; visit-only never listed | PHP grouping test; `EXPLAIN` in example_queries q8 | `scores_list.php` |
| E7 | Accounts + session | register / login | `users`, PHP session; CSRF token | wrong password, lockout after 8 failures, missing CSRF | PHP login lockout test | `auth.php` |
| E8 | Theme system (UG 1) | finish run / settings | rule in `theme.php`; `preferences.theme_*` | override vs auto | PHP theme tests (golden/deepfreeze/daybreak/midnight) | `theme.php` |
| E9 | Gifts (UG 2) | completion qualifying | `user_gifts` UNIQUE(user_id, gift_id) | duplicate award blocked | PHP gift de-dup test; example_queries q9 | `rewards.php` |
| E10 | Magic power-ups (UG 3) | completion / assist | `powerups` + `powerup_ledger` | spending below 0 -> blocked | PHP assist magic test | `services.php` |
| E11 | Story mode (UG 4) | story panel / completion | `story_progress` (unlocked, last_read) | locked chapter -> 403, progress unchanged | PHP + E2E 403 | `story.php` |
| E12 | Failure handling | DB unreachable | banner; visit-only list in memory only | results not saved, not synced later | Chrome outage drill (win -> banner -> row stays `active` -> recovery) | `db.php`, `main.js` |
| E13 | Audio | Start music | `audio.js` WebAudio; Stop button | never autoplays | manual check in video | `audio.js` |
| E14 | Accessibility / responsive | keyboard, mobile | roving tabindex, aria-live | reduced-motion skips confetti | E2E 390 px, 0 px overflow | `css/style.css`, `main.js` |
