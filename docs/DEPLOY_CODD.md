# Deploying FrostAttack to Codd (CLI only)

Rules this follows: Codd's installed MySQL only; hand-written SQL through the `mysql` CLI or PHP prepared statements; no Workbench/phpMyAdmin/schema generators/hosted databases; no `CREATE DATABASE`, no `USE final_puzzle`; **no credentials in source, Git, screenshots or the video**; never stop or reconfigure shared Codd services.

## 1. Get the files onto Codd
Target path: `web/PW/FrostAttack` (public URL ends `/~imackey1/web/PW/FrostAttack/`).
```bash
cd ~/web/PW
git clone https://github.com/imackey1/FrostAttack.git     # or scp/rsync the folder
chmod -R o+rX FrostAttack                                  # web server must be able to read it
```

## 2. Database login (from Prof. Henry's email)
- MySQL **username** = your Codd username (`imackey1`).
- **Password** = the value the professor's email says (the same string as the username unless you have since changed it). No extra spaces, no capitals.
- **Database name** = your Codd username, unless the assignment names another.
- If you still get `Access denied`: set a new password, wait for it to sync, retry; if it still fails, email the professor with your Codd username.
Do not paste the password into any file that is committed, into the terminal in a recording, or into slides.

Test the login (type the password at the prompt):
```bash
mysql -u imackey1 -p imackey1 -e "SELECT CURRENT_USER(), DATABASE();"
```

## 3. Create the tables (hand-written SQL, CLI)
```bash
cd ~/web/PW/FrostAttack
mysql -u imackey1 -p imackey1 < sql/schema.sql
mysql -u imackey1 -p imackey1 < sql/seed.sql
mysql -u imackey1 -p imackey1 -e "SHOW TABLES;"
```
`schema.sql` uses `CREATE TABLE IF NOT EXISTS` and no `CREATE DATABASE`/`USE`, so it is safe to re-run. If the assignment gives a different database name, replace the second `imackey1` (the database) in each command.

## 4. Give PHP the credentials (git-ignored file)
```bash
cp api/config.sample.php api/config.local.php
nano api/config.local.php        # fill host/name/user/pass; never commit this file
chmod 600 api/config.local.php
```
`config.local.php` is in `.gitignore`, blocked by `api/.htaccess`, and never echoed in any API response. (Alternative: set `PUZZLE_DB_HOST/PORT/NAME/USER/PASS` as environment variables if Codd's PHP setup allows it.)

## 5. Smoke test
```bash
curl -s https://codd.cs.gsu.edu/~imackey1/web/PW/FrostAttack/api/health.php     # {"ok":true,...}
php tests/anchor_scenario.php --cleanup                                          # real MySQL write+read anchor proof
mysql -u imackey1 -p imackey1 < sql/example_queries.sql                          # evidence queries
```
Then open the site, register, solve a 3x3, and confirm in `mysql` that the `game_sessions` / `skill_history` rows exist. Check the case you cannot see in the browser: a run abandoned by pressing New puzzle must **not** appear in `skill_history`.

## 6. If something fails
| Symptom | Likely cause / fix |
|---|---|
| `health.php` returns 503 `db_unavailable` | wrong user/password/db name in `config.local.php` (see section 2), or MySQL unreachable. `ls api/.simulate_db_failure` must not exist. |
| `Access denied for user` | follow the professor's steps in section 2 |
| 500 `Call to undefined function mysqli_...` | run `php -m | grep -i mysqli`; ask the professor if the extension is missing |
| Blank page / 403 on `api/` | permissions: `chmod -R o+rX` on the project; `.htaccess` needs `AllowOverride` (if it is ignored, the endpoints still work but the config file would not be blocked, so keep `config.local.php` mode 600) |
| `Table ... doesn't exist` | step 3 was not run in the right database |
| Login works but session is lost | cookies blocked, or the site is opened on `http` instead of `https` while the cookie flag expects https |

## 7. Recording safety checklist
Do not show `config.local.php`, a terminal where you typed the password, or the `mysql -p` prompt contents. Show `SELECT` results only. For the outage drill use `touch api/.simulate_db_failure` (app-scoped); do **not** stop or restart any Codd service.
