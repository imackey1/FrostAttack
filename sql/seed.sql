-- Seed data (idempotent). Run after schema.sql:  mysql -u <user> -p <db> < sql/seed.sql

INSERT IGNORE INTO gifts (code, name, description) VALUES
  ('first_thaw', 'First Thaw', 'Finish your first puzzle and take back the first corner of the workshop.'),
  ('sharp_scout', 'Sharp Scout', 'Solve a puzzle unassisted with at least 60% move efficiency.'),
  ('speed_sleigh', 'Speed Sleigh', 'Solve a puzzle unassisted at or under the par pace of 3 seconds per par move.'),
  ('frostbreaker', 'Frostbreaker', 'Solve a 6x6 or larger board unassisted.'),
  ('big_board_hero', 'Big Board Hero', 'Solve an 8x8 or 10x10 board unassisted.'),
  ('three_fronts', 'Three Fronts', 'Solve unassisted in all three modes: Olaf Footsolider, Ice Giant Guard and Jack Frost.'),
  ('frost_kings_bane', 'Frost King''s Bane', 'Beat Jack Frost mode on hard or expert difficulty without assistance.');

INSERT IGNORE INTO story_chapters (id, title, body, req_mode, req_min_size, req_min_difficulty, req_text) VALUES
  (1, 'The Thaw Fails', 'The workshop bells stopped ringing at midnight. Jack Frost walked in through the front gate, and every furnace went cold behind him. Santa stands in the doorway of his own workshop with a lantern, a scarf, and a list that suddenly feels very short.

The toy lines are frozen solid. Every piece of the workshop has been scattered across the ice, and the only way to win it back is to slide it home one piece at a time.', NULL, NULL, NULL, 'Unlocked from the start.'),
  (2, 'Footsoldiers at the Gate', 'Jack Frost''s footsoldiers hold the gate: blank-eyed soldiers made of packed snow and winter spite. Santa cannot out-fight them, but he can out-think them. Every soldier he sends back to the drifts opens a gap in the line.

Beyond the gate, the first warm light in the workshop flickers back on.', 'olaf', NULL, NULL, 'Complete any puzzle in Olaf Footsolider mode.'),
  (3, 'The Ice Giant''s Wall', 'A wall of glacier ice fills the toy hall, and standing in front of it is the Ice Giant Guard, slow, enormous and patient. It does not chase. It waits for Santa to make a mistake.

Santa takes the long way: one careful slide at a time, until the wall finally cracks along a seam nobody knew was there.', 'iceguard', NULL, NULL, 'Complete any puzzle in Ice Giant Guard mode.'),
  (4, 'Frost on the Workshop Floor', 'Jack Frost himself waits at the centre of the floor, spinning snowflakes into a spiral that swallows the lamps one by one. He is not angry. He is bored, and a bored winter is the most dangerous kind.

Santa lays the picture back together piece by piece, and the spiral stutters for the first time.', 'jackfrost', NULL, NULL, 'Complete any puzzle in Jack Frost mode.'),
  (5, 'The Long Night', 'The longest night of the year pushes against the windows. The big halls are the hardest to reclaim, so many pieces and so little light, but every row Santa restores lets a little more warmth back in.

Outside, the reindeer stamp and wait for a sign.', NULL, 6, NULL, 'Complete a puzzle on a 6x6 board or larger (any mode).'),
  (6, 'Sleigh Ride at Dawn', 'One last push. Jack Frost throws everything he has left at the workshop, and Santa answers with the only thing he has ever really had: patience, practice and a very good list.

The final piece slides home. The furnaces roar, the bells ring, and the first light of morning lands on a workshop that is warm, loud and entirely Santa''s again.', NULL, NULL, 3, 'Complete a puzzle on hard or expert difficulty (any mode).');
