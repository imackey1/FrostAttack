// App controller: wires the DOM, the pure game logic (game.js), audio and the PHP API.
import { SIZES, solvedBoard, isSolved, canMove, applyMove, scramble, allowance, correctCount } from './game.js';
import { api, setCsrf, beaconAbandon } from './api.js';
import { FestiveAudio } from './audio.js';
import { confetti, reducedMotion } from './confetti.js';
import { findHint } from './hints.js';
import { MODES, THEME_NAMES, LEVEL_NAMES } from './modes.js';

const $ = (s, r = document) => r.querySelector(s);
const root = document.documentElement;
const audio = new FestiveAudio();

const S = {
  user: null, server: 'unknown', prefs: null, balances: { hint: 0, preview: 0 },
  run: null,                       // server run {run_id, puzzle_id} while a server-owned run is open
  mode: 'olaf', n: 4, board: solvedBoard(4), startBoard: [], moves: [], par: null,
  status: 'idle',                  // idle | ready | playing | solved
  difficulty: 2, freeLeft: { hint: 0, preview: 0 }, assisted: false,
  startedAt: 0, elapsed: 0, timerId: null, lastBlank: -1, busy: false, visit: [], localSeedMode: false,
};

const boardEl = $('#board');
const tiles = new Map();
let lastTile = null;

/* ----------------------------------------------------------------- helpers */
function el(tag, props = {}, ...kids) {
  const e = document.createElement(tag);
  for (const [k, v] of Object.entries(props)) {
    if (k === 'class') e.className = v; else if (k === 'text') e.textContent = v; else e.setAttribute(k, v);
  }
  for (const k of kids) if (k != null) e.append(k);
  return e;
}
function fmtTime(ms) {
  const s = Math.floor(ms / 1000);
  return s < 60 ? s + 's' : Math.floor(s / 60) + 'm ' + String(s % 60).padStart(2, '0') + 's';
}
function say(msg, kind = '') {
  const line = $('#statusLine');
  line.textContent = msg;
  line.className = 'status-line' + (kind ? ' ' + kind : '');
  const a = $('#announce');
  a.textContent = '';
  setTimeout(() => { a.textContent = msg; }, 30);
}
const playable = () => S.status === 'ready' || S.status === 'playing';
function clear(node) { node.textContent = ''; }

/* ------------------------------------------------------------------ board */
function buildBoard() {
  clear(boardEl); tiles.clear();
  const n = S.n;
  boardEl.style.setProperty('--n', n);
  const img = MODES[S.mode].img;
  for (let v = 1; v <= n * n; v++) {
    const g = v - 1, col = g % n, row = Math.floor(g / n);
    const b = el('button', { type: 'button', class: 'tile' + (v === n * n ? ' last' : '') });
    b.dataset.v = String(v);
    b.style.backgroundImage = `url(${img})`;
    b.style.backgroundSize = `${n * 100}% ${n * 100}%`;
    b.style.backgroundPosition = `${(col / (n - 1)) * 100}% ${(row / (n - 1)) * 100}%`;
    if (v === n * n) { b.tabIndex = -1; b.setAttribute('aria-hidden', 'true'); b.disabled = true; b.style.setProperty('--r', n - 1); b.style.setProperty('--c', n - 1); }
    else b.append(el('span', { class: 'num', 'aria-hidden': 'true', text: String(v) }));
    tiles.set(v, b);
    boardEl.append(b);
  }
}

function updateBoard() {
  const n = S.n, blank = S.board.indexOf(0), br = Math.floor(blank / n), bc = blank % n, ok = playable();
  boardEl.classList.toggle('idle', !ok);
  boardEl.classList.toggle('solved', S.status === 'solved');
  for (let v = 1; v < n * n; v++) {
    const t = tiles.get(v);
    const idx = S.board.indexOf(v), r = Math.floor(idx / n), c = idx % n;
    t.style.setProperty('--r', r); t.style.setProperty('--c', c);
    const inLine = r === br || c === bc;
    const adjacent = Math.abs(r - br) + Math.abs(c - bc) === 1;
    t.classList.toggle('movable', ok && inLine);
    t.disabled = !ok;
    t.tabIndex = ok && (adjacent || t === lastTile) ? 0 : -1;
    t.setAttribute('aria-label', `Tile ${v}, row ${r + 1}, column ${c + 1}` + (ok && inLine ? (adjacent ? ', can slide into the gap' : ', can slide with the gap line') : ''));
  }
}

function renderStats() {
  $('#movesVal').textContent = String(S.moves.length);
  $('#timeVal').textContent = fmtTime(S.elapsed);
  $('#diffVal').textContent = LEVEL_NAMES[S.difficulty] || 'Normal';
  $('#parVal').textContent = S.par ? String(S.par) : '-';
  const fl = S.freeLeft, b = S.balances;
  $('#assistLine').textContent = S.status === 'idle'
    ? 'Hints and previews: start a puzzle to see your allowance.'
    : `Free left: ${fl.hint} hint${fl.hint === 1 ? '' : 's'}, ${fl.preview} preview${fl.preview === 1 ? '' : 's'}.` + (S.user ? ` Magic: ${b.hint} hint, ${b.preview} preview.` : '') + (S.assisted ? ' This run is assisted.' : '');
  const on = playable();
  $('#btnHint').disabled = !on || S.busy;
  $('#btnPreview').disabled = !on || S.busy;
  $('#btnReset').disabled = !(on || S.status === 'solved') || S.busy;
  $('#btnShuffle').disabled = S.busy;
}

function tick() {
  if (S.status !== 'playing') return;
  S.elapsed = performance.now() - S.startedAt;
  $('#timeVal').textContent = fmtTime(S.elapsed);
  const total = S.n * S.n - 1;
  audio.setIntensity(0.5 * Math.min(1, S.elapsed / 120000) + 0.5 * (correctCount(S.board) / total));
}
function stopTimer() { clearInterval(S.timerId); S.timerId = null; }

/* ------------------------------------------------------------ run lifecycle */
function resetCounters() {
  S.moves = []; S.elapsed = 0; S.assisted = false; S.lastBlank = -1; lastTile = null; stopTimer();
}

function showIdleBoard() {
  S.board = solvedBoard(S.n); S.status = 'idle'; S.run = null; S.par = null; resetCounters();
  buildBoard(); updateBoard(); renderStats();
}

function abandonOpenRun() {
  if (S.run && (S.status === 'ready' || S.status === 'playing')) {
    api.runAbandon({ run_id: S.run.run_id });
  }
  S.run = null;
}

function beginRun({ board, difficulty, par, allow, run }) {
  S.run = run; S.board = board.slice(); S.startBoard = board.slice(); S.difficulty = difficulty; S.par = par;
  S.freeLeft = { hint: allow.hints, preview: allow.previews };
  resetCounters(); S.status = 'ready';
  buildBoard(); updateBoard(); renderStats();
  const how = S.run ? 'saved to the server' : 'visit-only, nothing is saved';
  say(`New ${S.n} by ${S.n} puzzle, ${LEVEL_NAMES[difficulty]} difficulty (${how}). Slide a highlighted tile toward the gap. Timer starts on your first move.`);
}

async function newPuzzle(opts = {}) {
  if (S.busy) return;
  S.busy = true; renderStats();
  try {
    if (opts.keepBoardLocal && !S.run) { beginRun({ board: S.startBoard, difficulty: S.difficulty, par: S.par, allow: allowance(S.difficulty), run: null }); return; }
    if (S.user && S.server !== 'down') {
      const res = await api.runStart({ mode: S.mode, size: S.n, ...(opts.puzzleId ? { puzzle_id: opts.puzzleId } : {}) });
      if (res.ok) {
        const d = res.data;
        S.mode = d.mode; S.n = d.size; S.balances = d.balances;
        syncControls();
        beginRun({ board: d.board, difficulty: d.difficulty, par: d.par_moves, allow: d.allowance, run: { run_id: d.run_id, puzzle_id: d.puzzle_id } });
        return;
      }
      if (res.offline) markServerDown(res.error.message);
      else { say(res.error.message, 'err'); return; }
    }
    const seed = 1 + Math.floor(Math.random() * 2147483646);
    const sc = scramble(S.n, 2, seed);
    beginRun({ board: sc.board, difficulty: 2, par: sc.solution.length, allow: allowance(2), run: null });
  } finally {
    S.busy = false; renderStats();
  }
}

function resetPuzzle() {
  if (S.busy || !(playable() || S.status === 'solved')) return;
  if (S.run) newPuzzle({ puzzleId: S.run.puzzle_id });
  else if (S.status === 'solved') say('Press New puzzle to play again.');
  else newPuzzle({ keepBoardLocal: true });
}

function onTap(idx) {
  if (!playable() || S.busy) { if (S.status === 'idle') say('Press New puzzle to begin.'); return; }
  const v = S.board[idx];
  const r = applyMove(S.board, S.n, idx);
  if (!r) {
    audio.sfx('bad');
    if (!reducedMotion()) { boardEl.classList.remove('shake'); void boardEl.offsetWidth; boardEl.classList.add('shake'); }
    say(`Tile ${v || 'gap'} can't move. Only tiles in the gap's row or column slide. Moves stay at ${S.moves.length}.`, 'err');
    return;
  }
  if (S.status === 'ready') { S.status = 'playing'; S.startedAt = performance.now(); S.timerId = setInterval(tick, 250); }
  S.board = r.board; S.moves.push(idx); S.lastBlank = r.prev;
  lastTile = tiles.get(v);
  audio.sfx('move');
  document.querySelectorAll('.tile.hint').forEach((t) => t.classList.remove('hint'));
  updateBoard(); renderStats(); tick();
  if (document.activeElement === boardEl || boardEl.contains(document.activeElement)) lastTile.focus({ preventScroll: true });
  if (isSolved(S.board)) finish();
  else say(`Moved tile ${v}. Moves: ${S.moves.length}.`);
}

async function finish() {
  stopTimer();
  S.elapsed = performance.now() - S.startedAt;
  S.status = 'solved'; S.busy = true;
  audio.setIntensity(1);
  updateBoard(); renderStats();
  const elapsed = Math.round(S.elapsed);
  const summary = { mode: S.mode, n: S.n, moves: S.moves.length, elapsed, assisted: S.assisted };
  let result = null, note = '';
  if (S.run) {
    const res = await api.runComplete({ run_id: S.run.run_id, moves: S.moves, elapsed_ms: elapsed });
    if (res.ok) result = res.data;
    else if (res.offline) { markServerDown(res.error.message); note = 'The server could not be reached, so this result was NOT saved. It is shown here for this visit only.'; S.visit.push({ ...summary }); }
    else note = 'The server did not accept this result: ' + res.error.message;
    S.run = null;
  } else {
    S.visit.push({ ...summary });
    note = S.user ? 'This was a visit-only game, so nothing was saved.' : 'You are playing as a guest, so this result is visit-only and nothing is saved. Log in to save runs.';
  }
  S.busy = false;
  celebrate(summary, result, note);
  renderVisit(); renderStats();
  if (result) { S.balances = result.balances; renderStats(); refreshAfterRun(result); }
}

/* ------------------------------------------------------------ celebration */
function celebrate(sum, result, note) {
  const body = $('#winBody');
  clear(body);
  body.append(el('p', { text: `${MODES[sum.mode].name} - ${sum.n}x${sum.n}: ${sum.moves} moves in ${fmtTime(sum.elapsed)}${sum.assisted ? ' (assisted)' : ''}.` }));
  if (result) {
    body.append(el('p', { text: `Par was ${result.par_moves} moves. Efficiency ${result.score.efficiency}, speed ${result.score.speed}, run score ${result.score.score}.` }));
    if (!result.counted_for_skill) body.append(el('p', { text: 'Assisted runs are saved but do not change your skill level.' }));
    else if (result.adaptation) {
      const a = result.adaptation;
      const msg = a.action === 'up' ? `Level up! Your next puzzle is ${LEVEL_NAMES[result.next_difficulty]}.`
        : a.action === 'down' ? `Santa eases off: your next puzzle is ${LEVEL_NAMES[result.next_difficulty]}.`
        : a.window_count < 3 ? `Skill check: ${a.window_count} of 3 runs at ${LEVEL_NAMES[a.level]}. Your next puzzle stays ${LEVEL_NAMES[result.next_difficulty]}.`
        : `Steady: your next puzzle stays ${LEVEL_NAMES[result.next_difficulty]}.`;
      body.append(el('p', { text: msg }));
    }
    if (result.new_gifts.length) {
      body.append(el('p', { text: 'New gifts:' }), el('ul', {}, ...result.new_gifts.map((g) => el('li', { text: `${g.name}: ${g.description}` }))));
    }
    const mg = Object.entries(result.magic_earned).map(([k, v]) => `+${v} ${k}`).join(', ');
    if (mg) body.append(el('p', { text: `Holiday magic earned: ${mg}.` }));
    if (result.new_chapter) body.append(el('p', { text: `Story unlocked: Chapter ${result.new_chapter.id}, "${result.new_chapter.title}".` }));
  }
  if (note) body.append(el('p', { class: 'form-msg', text: note }));
  $('#winTitle').textContent = sum.mode === 'jackfrost' ? 'Jack Frost is beaten back!' : 'Workshop piece recovered!';
  const dlg = $('#winDialog');
  if (!dlg.open) dlg.showModal();
  confetti($('#confetti'), sum.mode === 'jackfrost');
  audio.sfx('win');
  say(`Puzzle solved in ${sum.moves} moves and ${fmtTime(sum.elapsed)}. ${note}`, note ? 'err' : 'good');
}

/* -------------------------------------------------------------- assistance */
async function grantAssist(kind) {
  if (!playable()) { say('Start a puzzle first.'); return false; }
  if (S.run) {
    S.busy = true; renderStats();
    const r = await api.runAssist({ run_id: S.run.run_id, kind });
    S.busy = false;
    if (r.ok) { S.freeLeft[kind] = r.data.free_remaining; S.balances = r.data.balances; S.assisted = true; renderStats(); return true; }
    if (r.offline) markServerDown(r.error.message);
    say(r.error.message, 'err'); renderStats();
    return false;
  }
  if (S.freeLeft[kind] > 0) { S.freeLeft[kind]--; S.assisted = true; renderStats(); return true; }
  say(`No free ${kind}s left on this puzzle.`, 'err');
  return false;
}

async function doHint() {
  if (!(await grantAssist('hint'))) return;
  const h = findHint(S.board, S.n, S.lastBlank);
  if (!h) return;
  const v = S.board[h.tap];
  const t = tiles.get(v);
  t.classList.add('hint');
  setTimeout(() => t.classList.remove('hint'), 4000);
  audio.sfx('hint');
  say(`Hint: slide tile ${v} into the gap. (${h.method === 'a-star' ? 'Bounded A* search' : 'Greedy suggestion, not a full search'}.)`);
}

async function doPreview() {
  if (!(await grantAssist('preview'))) return;
  const p = $('#preview');
  $('#previewImg').src = MODES[S.mode].img;
  $('#previewImg').alt = 'Preview of the finished picture: ' + MODES[S.mode].alt;
  p.hidden = false;
  say('Preview of the finished picture for 3 seconds.');
  setTimeout(() => { p.hidden = true; }, 3000);
}

/* ---------------------------------------------------- server state / banner */
function markServerDown(msg) {
  S.server = 'down';
  const b = $('#serverBanner');
  clear(b);
  b.append(`Server unavailable (${msg || 'no connection'}). You are in visit-only mode: results are shown but nothing is saved. `);
  const retry = el('button', { type: 'button', class: 'btn small', text: 'Retry connection' });
  retry.addEventListener('click', () => boot(true));
  b.append(retry);
  b.hidden = false;
}
function markServerUp() { S.server = 'up'; $('#serverBanner').hidden = true; }

/* --------------------------------------------------------------- panels */
function renderVisit() {
  const box = $('#visitOnly'), list = $('#visitList');
  clear(list);
  box.hidden = S.visit.length === 0;
  S.visit.forEach((v, i) => list.append(el('li', { text: `#${i + 1} ${MODES[v.mode].name}, ${v.n}x${v.n}: ${v.moves} moves, ${fmtTime(v.elapsed)}${v.assisted ? ', assisted' : ''}` })));
}

function needLogin(box, what) { clear(box); box.append(el('p', { class: 'muted', text: `Log in to see ${what}.` })); }

async function loadSkill() {
  const box = $('#skillBox');
  if (!S.user) return needLogin(box, 'how your completed runs set the next difficulty');
  const r = await api.skill();
  clear(box);
  if (!r.ok) { box.append(el('p', { class: 'form-msg', text: r.error.message })); return; }
  const d = r.data;
  box.append(
    el('p', {}, el('strong', { text: `Level ${d.level} of 4: ${d.level_name}.` }), ` Your next puzzle uses this difficulty.`),
    el('p', { text: `Skill window: ${d.window_scores.length} of ${d.window_needed} completed, unassisted runs at this level` + (d.window_scores.length ? ` (scores, newest first: ${d.window_scores.join(', ')})` : '') + '.' }),
  );
  if (d.mean !== null) box.append(el('p', { text: `Window mean ${d.mean}: the rule will ${d.if_window_full.action === 'hold' ? 'hold the level' : 'move you ' + d.if_window_full.action} (${d.if_window_full.reason}).` }));
  if (d.last_adaptation) box.append(el('p', { text: `Last recorded adaptation: level ${d.last_adaptation.level_before} to ${d.last_adaptation.level_after} (run score ${d.last_adaptation.run_score}).` }));
  box.append(el('p', { class: 'muted small-text', text: `Rule: run score = 0.6 x efficiency + 0.4 x speed. After ${d.rule.window} completed unassisted runs at a level, a mean of ${d.rule.up_at_or_above} or more moves you up; below ${d.rule.down_below} moves you down. Abandoned and assisted runs are ignored. Skill history rows stored: ${d.history_rows}.` }));
}

async function loadAnalytics() {
  const box = $('#analyticsBox');
  if (!S.user) return needLogin(box, 'statistics from your recorded runs');
  const r = await api.analytics();
  clear(box);
  if (!r.ok) { box.append(el('p', { class: 'form-msg', text: r.error.message })); return; }
  const p = r.data.player;
  const st = p.sessions_by_status;
  box.append(el('p', { text: `Runs recorded: ${st.completed || 0} completed, ${st.abandoned || 0} abandoned.` }));
  if (p.completed_by_group.length) {
    box.append(el('ul', {}, ...p.completed_by_group.map((g) => el('li', { text: `${g.size}x${g.size}, ${LEVEL_NAMES[g.difficulty]}, ${g.assisted ? 'assisted' : 'unassisted'} (n=${g.sample_size}): avg ${g.avg_moves} moves, avg ${g.avg_seconds}s, best ${g.best_moves} moves / ${g.best_seconds}s` }))));
  } else box.append(el('p', { class: 'muted', text: 'No completed runs yet.' }));
  const modes = Object.entries(p.completed_by_mode).map(([m, n]) => `${MODES[m]?.name || m}: ${n}`).join(', ');
  if (modes) box.append(el('p', { text: `Completed by mode: ${modes}.` }));
  if (r.data.puzzle_popularity.length) box.append(el('p', { class: 'muted small-text', text: 'Most played (all players): ' + r.data.puzzle_popularity.slice(0, 4).map((x) => `${MODES[x.mode]?.name || x.mode} ${x.size}x${x.size} (${x.runs})`).join(', ') + '.' }));
  if (r.data.system_performance.length) box.append(el('p', { class: 'muted small-text', text: 'API timing (ms, avg/max): ' + r.data.system_performance.map((x) => `${x.endpoint} ${x.avg_ms}/${x.max_ms} (n=${x.calls})`).join('; ') }));
}

async function loadGifts() {
  const gbox = $('#giftBox'), mbox = $('#magicBox');
  if (!S.user) { needLogin(gbox, 'your gifts'); needLogin(mbox, 'your holiday magic'); return; }
  const [g, m] = await Promise.all([api.gifts(), api.magic()]);
  clear(gbox); clear(mbox);
  if (g.ok) {
    gbox.append(el('p', { text: `${g.data.earned.length} of ${g.data.total} gifts earned.` }));
    const ul = el('ul', { class: 'gift-grid' });
    g.data.earned.forEach((x) => ul.append(el('li', {}, el('strong', { text: x.name }), el('div', { class: 'small-text', text: x.description }))));
    g.data.locked.forEach((x) => ul.append(el('li', { class: 'locked' }, el('strong', { text: x.name + ' (locked)' }), el('div', { class: 'small-text', text: x.description }))));
    gbox.append(ul);
  } else gbox.append(el('p', { class: 'form-msg', text: g.error.message }));
  if (m.ok) {
    S.balances = m.data.balances; renderStats();
    mbox.append(el('p', {}, el('strong', { text: `Hint charges: ${m.data.balances.hint}` }), `, `, el('strong', { text: `Preview charges: ${m.data.balances.preview}` }), ` (max ${m.data.cap} each).`),
      el('p', { class: 'muted small-text', text: 'Unassisted completions earn a hint charge (and a preview charge for a run score of 0.80 or more). Charges are spent only after the free allowance for the puzzle is used up.' }));
    if (m.data.ledger.length) mbox.append(el('ul', {}, ...m.data.ledger.slice(0, 5).map((x) => el('li', { text: `${x.delta > 0 ? '+' : ''}${x.delta} ${x.kind}: ${x.reason.replaceAll('_', ' ')}` }))));
  } else mbox.append(el('p', { class: 'form-msg', text: m.error.message }));
}

async function loadStory() {
  const list = $('#storyList');
  if (!S.user) { clear(list); list.append(el('li', { class: 'muted', text: 'Log in to read the story.' })); $('#btnContinue').disabled = true; return; }
  const r = await api.story();
  clear(list);
  if (!r.ok) { list.append(el('li', { class: 'form-msg', text: r.error.message })); return; }
  $('#btnContinue').disabled = false;
  S.storyLast = r.data.last_read_chapter;
  r.data.chapters.forEach((c) => {
    const b = el('button', { type: 'button', text: c.title + (c.unlocked ? '' : ' (locked)') });
    b.addEventListener('click', () => openChapter(c.id));
    list.append(el('li', { class: c.unlocked ? '' : 'locked' }, b, c.requirement ? el('small', { text: 'To unlock: ' + c.requirement }) : null));
  });
}

async function openChapter(id) {
  const r = await api.storyRead(id);
  const title = $('#storyTitle'), text = $('#storyText');
  clear(text);
  if (r.ok) {
    title.textContent = `Chapter ${r.data.id}: ${r.data.title}`;
    r.data.body.split('\n\n').forEach((p) => text.append(el('p', { text: p })));
    S.storyLast = id;
  } else {
    title.textContent = 'Chapter locked';
    text.append(el('p', { class: 'form-msg', text: r.error.message }), el('p', { class: 'muted', text: 'Your story progress is unchanged.' }));
  }
  text.focus();
}

async function loadScores() {
  const f = new FormData($('#lbForm'));
  const q = Object.fromEntries(f.entries());
  const r = await api.scores(q);
  const body = $('#lbBody'), meta = $('#lbMeta');
  clear(body);
  if (!r.ok) { meta.textContent = 'Leaderboard unavailable: ' + r.error.message + ' Showing visit-only results below, if any.'; if (r.offline && S.server !== 'down') markServerDown(r.error.message); return; }
  const d = r.data;
  meta.textContent = `${d.sample_size} completed run${d.sample_size === 1 ? '' : 's'} in this group (${d.group.size}x${d.group.size}, ${d.group.difficulty_name}, ${d.group.assisted ? 'assisted' : 'unassisted'}, ${d.group.mode === 'any' ? 'any mode' : MODES[d.group.mode].name}); showing ${d.shown}, ranked by ${d.group.rank_by === 'time' ? 'fastest time' : 'fewest moves'}. Time in seconds.`;
  if (!d.scores.length) { const tr = el('tr'); const td = el('td', { colspan: '6', text: 'No scores yet. Finish a puzzle to deliver the first gift.' }); tr.append(td); body.append(tr); }
  d.scores.forEach((s) => body.append(el('tr', {}, el('td', { text: String(s.rank) }), el('td', { text: s.player }), el('td', { text: MODES[s.mode]?.name || s.mode }), el('td', { text: String(s.moves) }), el('td', { text: (s.elapsed_ms / 1000).toFixed(1) }), el('td', { text: String(s.completed_at || '').slice(0, 10) }))));
}

async function refreshTheme() {
  const hour = new Date().getHours();
  let name, info;
  if (S.user && S.server !== 'down') {
    const r = await api.theme(hour);
    if (r.ok) { name = r.data.theme; info = `Current theme: ${THEME_NAMES[name]} (rule: ${r.data.rule.replaceAll('_', ' ')}; last run score ${r.data.inputs.last_score ?? 'none yet'}; local hour ${hour}).`; }
  }
  if (!name) { name = hour >= 6 && hour < 18 ? 'daybreak' : 'midnight'; info = `Current theme: ${THEME_NAMES[name]} (guest: by local time, hour ${hour}).`; }
  root.dataset.theme = name;
  $('#themeInfo').textContent = info + ' Rule: last run score 0.70 or more gives Golden Glow, 0.25 or less gives Deep Freeze, otherwise time of day (06:00 to 17:59 Daybreak Frost, else Midnight Aurora).';
}

function refreshAfterRun(result) {
  const f = $('#lbForm');
  f.elements.size.value = String(S.n); f.elements.difficulty.value = String(S.difficulty);
  f.elements.assisted.value = result.assisted ? '1' : '0'; f.elements.mode.value = 'any';
  loadSkill(); loadAnalytics(); loadGifts(); loadStory(); loadScores(); refreshTheme();
}
async function loadAll() { await Promise.all([loadSkill(), loadAnalytics(), loadGifts(), loadStory(), loadScores(), refreshTheme()]); }

/* ----------------------------------------------------------- prefs / auth */
const COLOR_LABEL = { system: 'system', light: 'day', dark: 'night' };
function applyColor(mode) {
  if (mode === 'light' || mode === 'dark') root.dataset.mode = mode; else delete root.dataset.mode;
  const b = $('#btnColor');
  b.textContent = 'Mode: ' + COLOR_LABEL[mode];
  b.setAttribute('aria-label', 'Color mode: ' + COLOR_LABEL[mode] + '. Activate to change.');
  $('#prefColor').value = mode;
}
let colorMode = 'system';
async function savePrefs(patch) {
  if (!S.user || S.server === 'down') return;
  const r = await api.prefs(patch);
  $('#prefMsg').textContent = r.ok ? 'Preferences saved.' : 'Could not save preferences: ' + r.error.message;
  if (r.ok) S.prefs = r.data.preferences;
}
function applyPrefs(p) {
  if (!p) return;
  S.prefs = p; colorMode = p.color_mode; applyColor(colorMode);
  $('#prefAuto').checked = p.theme_auto; $('#prefTheme').disabled = p.theme_auto;
  if (p.theme_override) $('#prefTheme').value = p.theme_override;
  $('#volume').value = String(p.volume); audio.setVolume(p.volume / 100);
  S.mode = p.last_mode; S.n = p.last_size; syncControls();
}
function syncControls() {
  document.querySelectorAll('input[name="mode"]').forEach((r) => { r.checked = r.value === S.mode; });
  $('#size').value = String(S.n);
}
function renderAuth() {
  $('#authSummary').textContent = S.user ? `${S.user.display_name} (level ${S.user.skill_level})` : (S.server === 'down' ? 'Offline (visit-only)' : 'Guest (visit-only)');
  $('#btnAuth').textContent = S.user ? 'Log out' : 'Log in';
  ['#btnSkill', '#btnAnalytics'].forEach((s) => { $(s).disabled = !S.user; });
}

async function boot(retry = false) {
  const me = await api.me();
  if (me.ok) {
    setCsrf(me.data.csrf);
    S.user = me.data.user; S.balances = me.data.balances || S.balances;
    const h = await api.health();
    if (h.ok) { markServerUp(); if (retry) say('Reconnected. New puzzles will be saved again.', 'good'); }
    else markServerDown(h.error.message);
    if (S.user) applyPrefs(me.data.preferences);
  } else {
    markServerDown(me.error.message);
  }
  renderAuth();
  if (S.server !== 'down') await loadAll(); else { await refreshTheme(); }
  if (S.status === 'idle') showIdleBoard();
}

async function doAuth(ev) {
  ev.preventDefault();
  const kind = document.querySelector('input[name="authKind"]:checked').value;
  const msg = $('#authMsg');
  msg.textContent = '';
  const body = { username: $('#authUser').value.trim(), password: $('#authPass').value };
  if (kind === 'register' && $('#authDisplay').value.trim()) body.display_name = $('#authDisplay').value.trim();
  $('#authSubmit').disabled = true;
  const r = await (kind === 'register' ? api.register(body) : api.login(body));
  $('#authSubmit').disabled = false;
  if (!r.ok) { msg.textContent = r.error.message; if (r.offline) markServerDown(r.error.message); return; }
  setCsrf(r.data.csrf);
  S.user = r.data.user; S.balances = r.data.balances; markServerUp();
  $('#authPass').value = '';
  $('#authDialog').close();
  applyPrefs(r.data.preferences);
  renderAuth(); showIdleBoard(); await loadAll();
  say(`Welcome, ${S.user.display_name}. Press New puzzle to start a saved run.`, 'good');
}

async function doLogout() {
  abandonOpenRun();
  const r = await api.logout();
  if (r.ok) setCsrf(r.data.csrf);
  S.user = null; S.balances = { hint: 0, preview: 0 }; S.prefs = null;
  renderAuth(); showIdleBoard(); await loadAll();
  say('Logged out. You are playing as a guest (visit-only).');
}

/* ----------------------------------------------------------------- events */
function wire() {
  $('#btnShuffle').addEventListener('click', () => { abandonOpenRunIfNeeded(); newPuzzle(); });
  $('#btnReset').addEventListener('click', resetPuzzle);
  $('#btnHint').addEventListener('click', doHint);
  $('#btnPreview').addEventListener('click', doPreview);
  $('#btnSkill').addEventListener('click', loadSkill);
  $('#btnAnalytics').addEventListener('click', loadAnalytics);
  $('#btnContinue').addEventListener('click', () => openChapter(S.storyLast || 1));
  $('#lbForm').addEventListener('submit', (e) => { e.preventDefault(); loadScores(); });
  $('#lbForm').addEventListener('change', loadScores);
  $('#btnMusic').addEventListener('click', () => {
    const b = $('#btnMusic');
    if (audio.active) { audio.stop(); b.setAttribute('aria-pressed', 'false'); b.textContent = 'Start music'; say('Music stopped.'); }
    else if (audio.start() !== false) { b.setAttribute('aria-pressed', 'true'); b.textContent = 'Stop music'; say('Music started. It builds as you play.'); }
    else say('This browser cannot play the music.', 'err');
  });
  $('#volume').addEventListener('input', (e) => audio.setVolume(Number(e.target.value) / 100));
  $('#volume').addEventListener('change', (e) => savePrefs({ volume: Number(e.target.value) }));

  document.querySelectorAll('input[name="mode"]').forEach((r) => r.addEventListener('change', () => { abandonOpenRun(); S.mode = r.value; showIdleBoard(); say(`${MODES[S.mode].name} selected. Press New puzzle.`); }));
  $('#size').addEventListener('change', (e) => { const n = Number(e.target.value); if (!SIZES.includes(n)) return; abandonOpenRun(); S.n = n; showIdleBoard(); say(`${n} by ${n} board selected. Press New puzzle.`); });

  boardEl.addEventListener('click', (e) => {
    if (swiped) { swiped = false; return; }
    const t = e.target.closest('.tile'); if (!t || t.classList.contains('last')) return;
    onTap(S.board.indexOf(Number(t.dataset.v)));
  });
  boardEl.addEventListener('keydown', (e) => {
    const dirs = { ArrowLeft: [0, 1], ArrowRight: [0, -1], ArrowUp: [1, 0], ArrowDown: [-1, 0] }; // [row offset, col offset] of the tile that slides
    if (!dirs[e.key] || !playable()) return;
    e.preventDefault();
    const n = S.n, b = S.board.indexOf(0), r = Math.floor(b / n) + dirs[e.key][0], c = (b % n) + dirs[e.key][1];
    if (r < 0 || r >= n || c < 0 || c >= n) { say(`Nothing to slide ${e.key.replace('Arrow', '').toLowerCase()}ward there. Moves stay at ${S.moves.length}.`, 'err'); return; }
    onTap(r * n + c);
  });
  // Swipe a tile toward the gap
  let down = null, swiped = false;
  boardEl.addEventListener('pointerdown', (e) => { const t = e.target.closest('.tile'); down = t ? { t, x: e.clientX, y: e.clientY } : null; });
  boardEl.addEventListener('pointerup', (e) => {
    if (!down || !playable()) { down = null; return; }
    const dx = e.clientX - down.x, dy = e.clientY - down.y; const t = down.t; down = null;
    if (Math.max(Math.abs(dx), Math.abs(dy)) < 24) return;
    const n = S.n, idx = S.board.indexOf(Number(t.dataset.v)), b = S.board.indexOf(0);
    const horiz = Math.abs(dx) > Math.abs(dy);
    const towardGap = horiz ? (Math.floor(idx / n) === Math.floor(b / n) && (dx > 0 ? b > idx : b < idx)) : ((idx % n) === (b % n) && (dy > 0 ? b > idx : b < idx));
    swiped = true; setTimeout(() => { swiped = false; }, 400);
    if (towardGap) onTap(idx); else say('That tile cannot slide that way.', 'err');
  });

  $('#btnAuth').addEventListener('click', () => { if (S.user) doLogout(); else { $('#authMsg').textContent = ''; $('#authDialog').showModal(); $('#authUser').focus(); } });
  $('#authCancel').addEventListener('click', () => $('#authDialog').close());
  document.querySelectorAll('input[name="authKind"]').forEach((r) => r.addEventListener('change', () => {
    const reg = r.value === 'register' && r.checked;
    if (r.checked) { $('#authTitle').textContent = reg ? 'Create account' : 'Log in'; $('#authSubmit').textContent = reg ? 'Create account' : 'Log in'; $('#authDisplayRow').hidden = !reg; $('#authPass').autocomplete = reg ? 'new-password' : 'current-password'; }
  }));
  $('#authForm').addEventListener('submit', doAuth);
  $('#winClose').addEventListener('click', () => $('#winDialog').close());
  $('#winAgain').addEventListener('click', () => { $('#winDialog').close(); newPuzzle(); });

  $('#btnColor').addEventListener('click', () => { colorMode = { system: 'light', light: 'dark', dark: 'system' }[colorMode]; applyColor(colorMode); savePrefs({ color_mode: colorMode }); });
  $('#prefColor').addEventListener('change', (e) => { colorMode = e.target.value; applyColor(colorMode); savePrefs({ color_mode: colorMode }); });
  $('#prefAuto').addEventListener('change', async (e) => { $('#prefTheme').disabled = e.target.checked; await savePrefs({ theme_auto: e.target.checked, theme_override: e.target.checked ? null : $('#prefTheme').value }); refreshTheme(); });
  $('#prefTheme').addEventListener('change', async (e) => { await savePrefs({ theme_override: e.target.value }); refreshTheme(); });

  window.addEventListener('pagehide', () => { if (S.run && (S.status === 'ready' || S.status === 'playing')) beaconAbandon(S.run.run_id); });
}
function abandonOpenRunIfNeeded() { /* run_start abandons any open run server-side; nothing to do here */ }

wire();
applyColor('system');
showIdleBoard();
boot();
