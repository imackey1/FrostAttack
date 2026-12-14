-- Hand-written read-back queries for the Codd CLI (evidence for E2/E3/E4, Q3, D1).
-- Run:  mysql -u <codd-username> -p <assigned-db> < sql/example_queries.sql     (or paste into the mysql prompt)
-- Replace @uid with the player's users.id (SELECT id, username FROM users;).

SET @uid = (SELECT MAX(id) FROM users);

-- 1. The run rows PHP wrote (moves/time come from the server-side replay, not from the client's claim)
SELECT id, mode, size, difficulty, status, moves, par_moves, elapsed_ms, assisted, run_score, started_at, ended_at
FROM game_sessions WHERE user_id = @uid ORDER BY id;

-- 2. Anchor proof: only completed, unassisted runs appear in skill_history
SELECT h.id, h.run_id, s.status, s.assisted, h.run_score, h.level_before, h.level_after, h.window_count
FROM skill_history h JOIN game_sessions s ON s.id = h.run_id WHERE h.user_id = @uid ORDER BY h.id;
SELECT skill_level FROM users WHERE id = @uid;

-- 3. Abandoned runs never reach skill_history (expect 0 rows)
SELECT s.id, s.status FROM game_sessions s JOIN skill_history h ON h.run_id = s.id WHERE s.user_id = @uid AND s.status <> 'completed';

-- 4. Stored puzzle with its difficulty rating and solution path
SELECT p.id, p.seed, p.size, p.difficulty, p.difficulty_rating, p.scramble_steps, p.start_board
FROM puzzles p JOIN game_sessions s ON s.puzzle_id = p.id WHERE s.user_id = @uid ORDER BY p.id;

-- 5. Gifts (UNIQUE(user_id, gift_id) means one row per gift) and magic ledger
SELECT g.code, ug.run_id, ug.earned_at FROM user_gifts ug JOIN gifts g ON g.id = ug.gift_id WHERE ug.user_id = @uid;
SELECT kind, qty FROM powerups WHERE user_id = @uid;
SELECT kind, delta, reason, run_id FROM powerup_ledger WHERE user_id = @uid ORDER BY id;

-- 6. Story progress
SELECT unlocked_chapter, last_read_chapter FROM story_progress WHERE user_id = @uid;

-- 7. Leaderboard query exactly as the API runs it (4x4, normal, unassisted, fewest moves)
SELECT u.display_name, s.mode, s.moves, s.elapsed_ms, s.ended_at
FROM game_sessions s JOIN users u ON u.id = s.user_id
WHERE s.status = 'completed' AND s.size = 4 AND s.difficulty = 2 AND s.assisted = 0
ORDER BY s.moves ASC, s.elapsed_ms ASC, s.ended_ms ASC, s.id ASC LIMIT 25;

-- 8. Index use on the ranking query (compare the "key" column / row estimate with and without the index)
EXPLAIN SELECT s.id FROM game_sessions s
WHERE s.status = 'completed' AND s.size = 4 AND s.difficulty = 2 AND s.assisted = 0
ORDER BY s.moves ASC, s.elapsed_ms ASC LIMIT 25;

-- 9. Duplicate protection: this INSERT must fail with ERROR 1062 (replace the ids with a real pair from query 5)
-- INSERT INTO user_gifts (user_id, gift_id, run_id) SELECT user_id, gift_id, run_id FROM user_gifts WHERE user_id = @uid LIMIT 1;

-- 10. Behaviour and system metrics
SELECT event_type, COUNT(*) AS n FROM analytics_events GROUP BY event_type;
SELECT detail AS endpoint, COUNT(*) AS calls, ROUND(AVG(duration_ms), 1) AS avg_ms, MAX(duration_ms) AS max_ms FROM analytics_events WHERE event_type = 'api_timing' GROUP BY detail;
