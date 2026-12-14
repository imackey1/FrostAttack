# FrostAttack: Jack Frost's Takeover

**CSC 4370 Web Programming, Winter 2026, Project 3 (Fifteen Puzzle final)**
**Team:** Solo Santa (1 member, undergraduate track) | **Student:** Ibrahim Mackey, Section 002, CRN 82835
**Version:** 01, Santa's Workshop (adaptive play) | **Theme:** Jack Frost has taken over Santa's workshop; every solved puzzle wins a piece of it back.

| | |
|---|---|
| Codd application | `https://codd.cs.gsu.edu/~imackey1/web/PW/FrostAttack/` *(confirm the exact URL after deploying)* |
| GitHub | https://github.com/imackey1/FrostAttack |
| Demo video | *(add the unlisted YouTube / Drive link)* |

## What it is

A sliding-tile (Fifteen) puzzle cut from themed pictures, with a PHP API and a MySQL database on Codd.

- **Three image modes** (each a different scene and identity): *Olaf Footsolider* (standard), *Ice Giant Guard*, *Jack Frost* (boss, bigger victory). The art is original SVG; swap in stock photos in `js/modes.js`.
- **Board sizes** 3x3, 4x4 (default), 6x6, 8x8, 10x10. One blank, tile counts n*n-1.
- **Move rule.** Tap a tile in the blank's row or column and every tile between it and the blank shifts one step toward the blank (a *chain* of ordinary slides, counted as one move). Because each chain is just consecutive classic slides, **solvability is always preserved**. An invalid tap changes nothing (board, counter and timer stay put).
- **Strategic row/column slide shuffle** (Santa's mechanic): the scrambler alternates row and column chains, never immediately undoing the previous one. The start board is therefore reachable from the solved board, and the stored `solution_path` is the exact reverse.
- **Adaptive difficulty** (the Santa anchor): see below.
- **Strategic assistance:** limited magic hints (bounded A* with Manhattan distance on boards up to 4x4, otherwise a clearly labelled greedy suggestion) and 3-second previews, with allowances that shrink as difficulty rises.
- **Audio:** festive music synthesised with WebAudio that gets faster and layers up as you play; starts only when you press *Start music*, has a stop button, never autoplays. Victory fanfare + confetti (confetti is skipped when the OS asks for reduced motion).
- **Undergraduate features (4):** festive theme system, gift and reward system, holiday magic power-ups, Christmas story mode.
- **Accessibility:** semantic landmarks and headings, keyboard play (Tab/Enter, arrow keys), visible focus, polite live-region announcements, day/night colours via `light-dark()`, reduced-motion support, responsive 390 px to 1440 px layouts, a labelled scrollable leaderboard region.

## The architecture anchor

> **State:** `{size, board[], blankIndex, moves, startedAt, status: active|completed|abandoned, assisted, difficulty}`
> **Invariant:** only **completed, unassisted** runs feed the skill estimate; an abandoned run adds no adaptation input.
> **Enforcing function:** `svc_complete()` in `api/lib/services.php` (the completion boundary) with `fa_adapt()` in `api/lib/adaptation.php`.

Rule: `run_score = 0.6 * efficiency + 0.4 * speed` where `efficiency = min(1, par/moves)` and `speed = min(1, 3s*par / seconds)`; `par` is the length of the stored solution path. A player's *window* is their newest completed unassisted runs at the **current** level. With 3 or more in the window: mean >= 0.50 moves up, mean < 0.20 moves down, otherwise hold (level 1 to 4). A level change closes the window.

Why a completion boundary rather than a timer or screen event? A timer or `beforeunload` can fire for runs that were never won (tab closed, reset, size change). The only fact the rule is allowed to trust is a server-replayed, solved board, and that fact exists in exactly one place: `svc_complete()`, inside one transaction, after the server has replayed the moves from the stored start board. `run_abandon` and `run_start` only ever set `status='abandoned'`; they have no code path to `skill_history`.

Reproduce it: `php tests/anchor_scenario.php --sqlite` (offline) or on Codd `php tests/anchor_scenario.php` (add `--cleanup` to remove the synthetic user afterwards). It records 3 completed runs, prints the prediction, abandons a 4th run and shows level, history rows and window unchanged.

## Data flow (one action, end to end)

`click tile` -> `js/main.js onTap()` -> `js/game.js applyMove()` (legal? else rejected, state unchanged) -> `updateBoard()` renders -> on solve `api.runComplete()` -> `POST api/run_complete.php` (validates JSON/CSRF/types) -> `svc_complete()` replays moves from the stored start board in `api/lib/engine.php`, writes `game_sessions`, `skill_history`, `user_gifts`, `powerups`, `story_progress` in one transaction -> JSON -> win dialog -> `GET api/scores_list.php` -> leaderboard table.

## Repository layout

```
index.html            single page, semantic sections
css/style.css         light-dark() colours, festive theme variables, responsive board
js/game.js            pure puzzle logic (legal moves, solvability, seeded scramble)
js/main.js            controller: DOM, run lifecycle, panels, fallback
js/api.js             fetch client; never throws; offline detection
js/audio.js hints.js confetti.js modes.js
api/*.php             thin endpoints (validate -> service -> JSON)
api/lib/              engine.php (server twin of game.js), adaptation.php, rewards.php, theme.php,
                      story.php, services.php (business logic + transactions), db.php, http.php, auth.php
sql/schema.sql seed.sql example_queries.sql      hand-written MySQL
tests/js, tests/php, tests/anchor_scenario.php   automated checks
docs/                 EVIDENCE.md, QA_INDEX.md, DEPLOY_CODD.md
JOURNAL.md            development journal
```

## API (all responses JSON: `{"ok":true,"data":{}}` or `{"ok":false,"error":{"code","message"}}`)

| Endpoint | Method | Purpose | Notable errors |
|---|---|---|---|
| `me.php` | GET | session bootstrap, CSRF token, user, prefs | 503 `db_unavailable` |
| `health.php` | GET | proves PHP -> MySQL | 503 |
| `auth_register.php` / `auth_login.php` / `auth_logout.php` | POST | accounts (bcrypt via `password_hash`, login lockout) | 409 `username_taken`, 401, 422, 429 |
| `preferences.php` | GET/POST | colour mode, theme, volume, last mode/size | 422 |
| `run_start.php` | POST | server picks difficulty, stores puzzle + run, returns board; `puzzle_id` = Reset | 422, 404 |
| `run_assist.php` | POST | authorise a hint/preview (free allowance, then magic) | 409 `assist_exhausted` |
| `run_complete.php` | POST | server **replays moves**, records completion, adaptation, gifts, magic, story | 409 `run_not_active`, 422 `illegal_move`/`not_solved`/`implausible_time` |
| `run_abandon.php` | POST | mark a run abandoned (also via `sendBeacon`) | 404 |
| `scores_list.php` | GET | ranked group by size/difficulty/assisted/mode | 422 |
| `skill.php` `analytics.php` `gifts.php` `magic.php` `theme.php` `story.php` | GET/POST | read-backs for each feature | 401, 403 `chapter_locked` |

Security: prepared statements everywhere; passwords hashed; session cookie `HttpOnly` + `SameSite=Lax`; CSRF token on every POST; strict type/range validation with no silent coercion; generic error messages (no SQL, paths or secrets); transactions for multi-table writes; `UNIQUE` keys for duplicate protection; `.htaccess` blocks `config.local.php`.

## Database

Nine-plus tables, all hand-written in `sql/schema.sql`: `users`, `login_attempts`, `preferences`, `puzzles`, `game_sessions`, `skill_history`, `gifts`, `user_gifts`, `powerups`, `powerup_ledger`, `story_chapters`, `story_progress`, `analytics_events`. Indexes: `idx_sessions_rank (status,size,difficulty,assisted,moves,elapsed_ms)` serves the leaderboard; `idx_sessions_user_status`, `idx_skill_user`, `idx_puzzles_size_diff`, `idx_events_type_time` serve the other common queries. See `docs/DEPLOY_CODD.md` for how to run it on Codd with the MySQL CLI only (no GUI tools).

## Setup / reproduce

Environment variable names (no secrets in the repo): `PUZZLE_DB_HOST`, `PUZZLE_DB_PORT`, `PUZZLE_DB_NAME`, `PUZZLE_DB_USER`, `PUZZLE_DB_PASS`, or copy `api/config.sample.php` to the git-ignored `api/config.local.php`.

```bash
# on Codd, in your project directory
mysql -u <codd-username> -p <assigned-db> < sql/schema.sql
mysql -u <codd-username> -p <assigned-db> < sql/seed.sql
php tests/anchor_scenario.php --cleanup          # real MySQL write/read proof + anchor
curl https://codd.cs.gsu.edu/~imackey1/web/PW/FrostAttack/api/health.php
```

Automated tests (no MySQL needed): `node --test tests/js/game.test.js` (11 tests) and `php tests/php/run.php` (41 tests, in-memory SQLite test double). `npm test` runs both. These **do not prove Codd persistence**; use `anchor_scenario.php` and `sql/example_queries.sql` against Codd for that.

Failure drill (app-scoped, never touches shared Codd): `touch api/.simulate_db_failure` makes every database call return a 503 `db_unavailable`; the UI shows the visit-only banner and results are **not** saved. Delete the file to recover. Visit-only results live in page memory only (not in the browser's storage) and vanish on reload.

Requires PHP 8.0+ with `mysqli` and `mbstring`.

## Known limitations (honest list)

- Real-time/multiplayer is out of scope (this is the Santa version).
- Hints and previews are shown by the client; the server counts and limits them, but a modified client could look at the solution anyway. Using an assist always marks the run assisted when the client asks the server for it; skipping that request is not detectable.
- Time is reported by the client and only sanity-bounded by the server (not less than 35 ms per move and not more than the wall-clock time since `run_start` plus 3 s).
- The row/column chain counts as one move, which makes counts lower than classic single-slide counts; compare only within this app.
- 10x10 boards are very long to solve by hand, so the Frostbreaker/Big Board gifts are hard to earn.
- Local SQLite tests exercise the same SQL, but a few MySQL specifics (`FOR UPDATE` locking, `ON UPDATE CURRENT_TIMESTAMP`) are only verified on Codd.
- Music is simple synthesised audio, not recorded.

## Assistance disclosure

This project was built with substantial help from an AI assistant (Claude). The generated code, tests and documents were reviewed, run and verified by the student; see `JOURNAL.md` for what was generated, what was changed, and what still has to be verified on Codd.
