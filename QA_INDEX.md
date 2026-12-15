# Q&A answer index (speaker, level, question, contribution, source, timestamp)

Team: Solo Santa. Speaker for every row: Ibrahim Mackey, Undergraduate. Written answers: `docs/QA_ANSWERS.md`. Script: `docs/VIDEO_SCRIPT.md`.

| ID / topic | Question used (opening words) | My implemented contribution / decision | Source / evidence | Timestamp |
|---|---|---|---|---|
| Q1 Puzzle logic | CQ1-U "Given a recorded board, which moves are legal..." | row/column chain rule, solvable seeded shuffle | `js/game.js` canMove/applyMove, `api/lib/engine.php`, `tests/js`, `tests/php` | 10:32 |
| Q2 Data flow | CQ2-U "Trace one real user action..." | click -> `run_complete.php` -> UI | `js/main.js` finish, `js/api.js`, `api/run_complete.php` | 12:56 |
| Q3 Persistence | CQ3-U "Which state belongs in memory..." | memory vs MySQL, visit-only fallback | `sql/schema.sql`, `api/lib/db.php`, `sql/example_queries.sql` | 12:56 |
| Q4 Validation | CQ4-U "Which client checks improve usability..." | strict API validation, replay, unchanged record | `api/run_complete.php`, `svc_complete`, PHP tests | 16:54 |
| Q5 Accessibility | CQ5-U "How can a keyboard user operate..." | button tiles, roving tabindex, live region | `index.html`, `js/main.js` updateBoard/onTap | 7:06 |
| Q6 Responsive | CQ6-U "How do your CSS layout and image tiles..." | grid board, light-dark themes, reduced motion | `css/style.css`, Chrome overflow check | 8:52 |
| Q7 Planning | CQ7-U "Which requirement became your first sprint goal..." | engine + completion boundary first | proposal PDF, `JOURNAL.md` | 1:03 |
| Q8 Git | CQ8-U "Which commit or pull request..." | bug-reproduction commit then fix commit; regression test | GitHub, `tests/php/run.php:85` | 19:43 |
| Q9 Collaboration | CQ9-U "What did you personally implement..." | solo; JS/PHP twins; AI attribution | `JOURNAL.md`, `js/game.js` / `engine.php` | 2:30 |
| Q10 Architecture | CQ10-U, Santa focus | server owns the completion record | `svc_complete`, `tests/anchor_scenario.php` | 3:33 |
| Q11 Release | CQ11-U "How would another developer reproduce..." | README + Codd deploy guide + journal limits | `README.md`, `docs/DEPLOY_CODD.md` | 23:54 |
| D1 Full feature trace | Q12 D1 | finish-run trace with write/read on Codd | Q2/Q3 row | 12:56 |
| D2 Bug and fix | Q12 D2 | adaptation rounding bug, regression test | `api/lib/adaptation.php`, `tests/php/run.php:85` | 19:43 |
| D3 Trade-off | Q12 D3 | server replay vs trusting the client | `svc_complete`, tests | 21:36 |
| D4 Data integrity | Q12 D4 | 422/409, unchanged row, rollback | PHP tests, console demo | 16:54 |
| D5 Fragile area | Q12 D5 | split `main.js` and `svc_complete` | `js/main.js`, `services.php` | 22:45 |
