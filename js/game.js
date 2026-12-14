// Pure puzzle logic (no DOM, no network). Twin of api/lib/engine.php.
// Board: flat array of n*n numbers, 0 = blank, solved = [1..n*n-1, 0].
// A move is a "tap" on a cell index: legal when the cell shares a row or column with
// the blank; every cell between the tap and the blank shifts one step toward the blank.
// That is a chain of ordinary single-tile slides, so solvability is always preserved.

export const SIZES = [3, 4, 6, 8, 10];

export function solvedBoard(n) {
  const b = [];
  for (let i = 1; i < n * n; i++) b.push(i);
  b.push(0);
  return b;
}

export function isSolved(b) {
  for (let i = 0; i < b.length - 1; i++) if (b[i] !== i + 1) return false;
  return b[b.length - 1] === 0;
}

export function canMove(board, n, idx) {
  if (!Number.isInteger(idx) || idx < 0 || idx >= n * n) return false;
  const blank = board.indexOf(0);
  if (idx === blank) return false;
  return Math.floor(idx / n) === Math.floor(blank / n) || idx % n === blank % n;
}

// Returns { board, blank, prev } or null when the move is illegal. Never mutates input.
export function applyMove(board, n, idx) {
  if (!canMove(board, n, idx)) return null;
  const next = board.slice();
  const blank = board.indexOf(0);
  const sameRow = Math.floor(idx / n) === Math.floor(blank / n);
  const step = sameRow ? (idx > blank ? 1 : -1) : idx > blank ? n : -n;
  let cur = blank;
  while (cur !== idx) {
    next[cur] = next[cur + step];
    cur += step;
  }
  next[idx] = 0;
  return { board: next, blank: idx, prev: blank };
}

export function inversions(board) {
  const t = board.filter((v) => v !== 0);
  let inv = 0;
  for (let i = 0; i < t.length; i++) for (let j = i + 1; j < t.length; j++) if (t[i] > t[j]) inv++;
  return inv;
}

// Parity test for the goal [1..n*n-1, 0].
export function isSolvable(board, n) {
  const inv = inversions(board);
  if (n % 2 === 1) return inv % 2 === 0;
  const rowFromBottom = n - Math.floor(board.indexOf(0) / n);
  return (inv + rowFromBottom) % 2 === 1;
}

// mulberry32 - identical output to FaRng in api/lib/engine.php
export function makeRng(seed) {
  let a = seed | 0;
  return function () {
    a = (a + 0x6d2b79f5) | 0;
    let t = Math.imul(a ^ (a >>> 15), 1 | a);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

export function stepsFor(n, difficulty) {
  const f = { 1: 0.8, 2: 1.5, 3: 2.5, 4: 4.0 }[difficulty] ?? 1.5;
  return Math.max(6, Math.floor(n * n * f + 0.5));
}

export function allowance(difficulty) {
  const [hints, previews] = { 1: [3, 2], 2: [2, 2], 3: [1, 1], 4: [0, 1] }[difficulty] ?? [2, 2];
  return { hints, previews };
}

// Strategic row/column slide shuffle (see engine.php for the same algorithm).
export function scramble(n, difficulty, seed) {
  const rng = makeRng(seed);
  let board = solvedBoard(n);
  let blank = n * n - 1;
  let last = -1;
  const total = stepsFor(n, difficulty);
  const taps = [];
  const sol = [];
  let i = 0;
  while (i < total || (isSolved(board) && i < total + 100)) {
    const br = Math.floor(blank / n);
    const bc = blank % n;
    const preferRow = i % 2 === 0;
    const useRow = rng() < 0.7 ? preferRow : !preferRow;
    const cands = [];
    for (let k = 0; k < n; k++) {
      const idx = useRow ? br * n + k : k * n + bc;
      const same = useRow ? k === bc : k === br;
      if (!same && idx !== last) cands.push(idx);
    }
    const pick = cands[Math.floor(rng() * cands.length)];
    board = applyMove(board, n, pick).board;
    taps.push(pick);
    sol.push(blank);
    last = blank;
    blank = pick;
    i++;
  }
  return { board, taps, solution: sol.reverse() };
}

export function replay(board, n, moves) {
  let b = board;
  for (let i = 0; i < moves.length; i++) {
    const r = applyMove(b, n, moves[i]);
    if (!r) return { ok: false, index: i, board: b };
    b = r.board;
  }
  return { ok: true, index: -1, board: b };
}

export function correctCount(board) {
  let c = 0;
  for (let i = 0; i < board.length - 1; i++) if (board[i] === i + 1) c++;
  return c;
}
