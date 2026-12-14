// Magic Hint: bounded A* with Manhattan distance on small boards (<= 4x4); a labelled greedy
// suggestion is used on larger boards or when the search budget runs out. No external service.
import { applyMove, isSolved } from './game.js';

function manhattan(board, n) {
  let d = 0;
  for (let i = 0; i < board.length; i++) {
    const v = board[i];
    if (v === 0) continue;
    const g = v - 1;
    d += Math.abs(Math.floor(i / n) - Math.floor(g / n)) + Math.abs((i % n) - (g % n));
  }
  return d;
}

function neighbours(board, n) {
  const b = board.indexOf(0);
  const r = Math.floor(b / n), c = b % n;
  const out = [];
  if (r > 0) out.push(b - n);
  if (r < n - 1) out.push(b + n);
  if (c > 0) out.push(b - 1);
  if (c < n - 1) out.push(b + 1);
  return out;
}

// Returns { tap, method: 'a-star' | 'greedy', expanded }
export function findHint(board, n, lastBlank = -1, budget = 25000) {
  if (isSolved(board)) return null;
  if (n <= 4) {
    const start = board.join(',');
    const open = [{ b: board, g: 0, f: manhattan(board, n), first: -1 }];
    const best = new Map([[start, 0]]);
    let expanded = 0;
    while (open.length && expanded < budget) {
      let bi = 0;
      for (let i = 1; i < open.length; i++) if (open[i].f < open[bi].f) bi = i;
      const cur = open.splice(bi, 1)[0];
      if (isSolved(cur.b)) return { tap: cur.first, method: 'a-star', expanded };
      expanded++;
      for (const t of neighbours(cur.b, n)) {
        const nb = applyMove(cur.b, n, t).board;
        const key = nb.join(',');
        const g = cur.g + 1;
        if (best.has(key) && best.get(key) <= g) continue;
        best.set(key, g);
        open.push({ b: nb, g, f: g + manhattan(nb, n), first: cur.first === -1 ? t : cur.first });
      }
    }
  }
  // Greedy fallback: single-tile slide that lowers Manhattan distance most, never undoing the last step.
  let bestTap = null, bestD = Infinity;
  for (const t of neighbours(board, n)) {
    if (t === lastBlank) continue;
    const d = manhattan(applyMove(board, n, t).board, n);
    if (d < bestD) { bestD = d; bestTap = t; }
  }
  if (bestTap === null) bestTap = neighbours(board, n)[0];
  return { tap: bestTap, method: 'greedy', expanded: 0 };
}
