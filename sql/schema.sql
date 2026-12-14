-- FrostAttack schema - hand-written for MySQL 5.7+/8 (InnoDB, utf8mb4).
-- Run on Codd inside YOUR assigned database, e.g.:
--     mysql -u <codd-username> -p <assigned-db> < sql/schema.sql
-- There is intentionally no CREATE DATABASE / USE statement.

CREATE TABLE IF NOT EXISTS users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username      VARCHAR(24)  NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  display_name  VARCHAR(32)  NOT NULL,
  skill_level   TINYINT UNSIGNED NOT NULL DEFAULT 2,          -- 1 easy .. 4 expert (Santa's adaptive level)
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at TIMESTAMP    NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS login_attempts (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  username     VARCHAR(24) NOT NULL,
  ip           VARCHAR(45) NOT NULL DEFAULT '',
  success      TINYINT(1)  NOT NULL DEFAULT 0,
  attempted_ms BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  KEY idx_login_user_time (username, attempted_ms)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS preferences (
  user_id        INT UNSIGNED NOT NULL,
  color_mode     VARCHAR(8)   NOT NULL DEFAULT 'system',       -- system | light | dark
  theme_auto     TINYINT(1)   NOT NULL DEFAULT 1,              -- 1 = festive theme chosen by rule
  theme_override VARCHAR(16)  NULL DEFAULT NULL,               -- used when theme_auto = 0
  volume         TINYINT UNSIGNED NOT NULL DEFAULT 60,
  last_mode      VARCHAR(16)  NOT NULL DEFAULT 'olaf',
  last_size      TINYINT UNSIGNED NOT NULL DEFAULT 4,
  updated_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  CONSTRAINT fk_pref_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Stored puzzle configurations with difficulty rating and the solution path (reverse of the scramble taps).
CREATE TABLE IF NOT EXISTS puzzles (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  seed              INT UNSIGNED NOT NULL,
  mode              VARCHAR(16)  NOT NULL,
  size              TINYINT UNSIGNED NOT NULL,
  difficulty        TINYINT UNSIGNED NOT NULL,
  difficulty_rating DECIMAL(6,3) NOT NULL,                     -- scramble steps / cells
  scramble_steps    SMALLINT UNSIGNED NOT NULL,
  start_board       TEXT NOT NULL,                             -- JSON array, 0 = blank
  solution_path     TEXT NOT NULL,                             -- JSON array of taps that solve it
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_puzzles_size_diff (size, difficulty),
  KEY idx_puzzles_mode (mode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per run. status moves active -> completed | abandoned exactly once.
CREATE TABLE IF NOT EXISTS game_sessions (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  puzzle_id     INT UNSIGNED NOT NULL,
  mode          VARCHAR(16)  NOT NULL,
  size          TINYINT UNSIGNED NOT NULL,
  difficulty    TINYINT UNSIGNED NOT NULL,
  status        VARCHAR(10)  NOT NULL DEFAULT 'active',        -- active | completed | abandoned
  started_ms    BIGINT UNSIGNED NOT NULL,
  ended_ms      BIGINT UNSIGNED NULL DEFAULT NULL,
  started_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ended_at      TIMESTAMP    NULL DEFAULT NULL,
  moves         INT UNSIGNED NULL DEFAULT NULL,
  elapsed_ms    INT UNSIGNED NULL DEFAULT NULL,
  par_moves     SMALLINT UNSIGNED NOT NULL,
  hints_used    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  previews_used TINYINT UNSIGNED NOT NULL DEFAULT 0,
  assisted      TINYINT(1)   NOT NULL DEFAULT 0,
  run_score     DECIMAL(5,4) NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_sessions_user_status (user_id, status, ended_ms),
  KEY idx_sessions_rank (status, size, difficulty, assisted, moves, elapsed_ms),
  KEY idx_sessions_mode_size (mode, size),
  CONSTRAINT fk_sess_user   FOREIGN KEY (user_id)   REFERENCES users (id)   ON DELETE CASCADE,
  CONSTRAINT fk_sess_puzzle FOREIGN KEY (puzzle_id) REFERENCES puzzles (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Written ONLY by run_complete (completion boundary) for unassisted completed runs.
CREATE TABLE IF NOT EXISTS skill_history (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      INT UNSIGNED NOT NULL,
  run_id       BIGINT UNSIGNED NOT NULL,
  run_score    DECIMAL(5,4) NOT NULL,
  level_before TINYINT UNSIGNED NOT NULL,
  level_after  TINYINT UNSIGNED NOT NULL,
  window_count TINYINT UNSIGNED NOT NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_skill_run (run_id),
  KEY idx_skill_user (user_id, id),
  CONSTRAINT fk_skill_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_skill_run  FOREIGN KEY (run_id)  REFERENCES game_sessions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gifts (
  id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(32)  NOT NULL,
  name        VARCHAR(64)  NOT NULL,
  description VARCHAR(255) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_gifts_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- UNIQUE (user_id, gift_id) is what makes a repeated qualifying completion earn nothing twice.
CREATE TABLE IF NOT EXISTS user_gifts (
  id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id   INT UNSIGNED NOT NULL,
  gift_id   SMALLINT UNSIGNED NOT NULL,
  run_id    BIGINT UNSIGNED NULL DEFAULT NULL,
  earned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_gift (user_id, gift_id),
  CONSTRAINT fk_ug_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_ug_gift FOREIGN KEY (gift_id) REFERENCES gifts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Holiday magic: authoritative balance per kind (hint | preview).
CREATE TABLE IF NOT EXISTS powerups (
  user_id INT UNSIGNED NOT NULL,
  kind    VARCHAR(16)  NOT NULL,
  qty     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, kind),
  CONSTRAINT fk_pw_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS powerup_ledger (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  kind       VARCHAR(16) NOT NULL,
  delta      SMALLINT    NOT NULL,
  reason     VARCHAR(32) NOT NULL,
  run_id     BIGINT UNSIGNED NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ledger_user (user_id, id),
  CONSTRAINT fk_led_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS story_chapters (
  id                 TINYINT UNSIGNED NOT NULL,
  title              VARCHAR(80)  NOT NULL,
  body               TEXT         NOT NULL,
  req_mode           VARCHAR(16)  NULL DEFAULT NULL,           -- requirement to UNLOCK this chapter
  req_min_size       TINYINT UNSIGNED NULL DEFAULT NULL,
  req_min_difficulty TINYINT UNSIGNED NULL DEFAULT NULL,
  req_text           VARCHAR(160) NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS story_progress (
  user_id           INT UNSIGNED NOT NULL,
  unlocked_chapter  TINYINT UNSIGNED NOT NULL DEFAULT 1,
  last_read_chapter TINYINT UNSIGNED NOT NULL DEFAULT 1,
  updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  CONSTRAINT fk_story_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Player behaviour (run_started, run_abandoned, run_completed, assist_used) and system performance (api_timing).
CREATE TABLE IF NOT EXISTS analytics_events (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NULL DEFAULT NULL,
  event_type  VARCHAR(32) NOT NULL,
  mode        VARCHAR(16) NULL DEFAULT NULL,
  size        TINYINT UNSIGNED NULL DEFAULT NULL,
  detail      VARCHAR(255) NULL DEFAULT NULL,
  duration_ms INT UNSIGNED NULL DEFAULT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_events_type_time (event_type, created_at),
  KEY idx_events_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
