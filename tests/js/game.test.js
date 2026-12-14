// node --test tests/js/
import test from 'node:test';
import assert from 'node:assert/strict';
import { SIZES, solvedBoard, isSolved, canMove, applyMove, isSolvable, scramble, replay, stepsFor, allowance, correctCount } from '../../js/game.js';

test('solved boards: one blank, valid tile counts, solvable, for every size', () => {
  for (const n of SIZES) {
    const b = solvedBoard(n);
    assert.equal(b.length, n * n);
    assert.equal(b.filter((v) => v === 0).length, 1);
    assert.ok(isSolved(b) && isSolvable(b, n));
  }
});

test('legal move: chain slide along the blank row (B1)', () => {
  const r = applyMove(solvedBoard(4), 4, 12);
  assert.deepEqual(r.board, [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 0, 13, 14, 15]);
  assert.equal(r.blank, 12);
});

test('invalid move leaves the board untouched and returns null (B1)', () => {
  const b = solvedBoard(4);
  const copy = b.slice();
  for (const idx of [10, 15, -1, 16, 2.5, NaN]) assert.equal(applyMove(b, 4, idx), null, `idx ${idx}`);
  assert.deepEqual(b, copy);
  assert.equal(canMove(b, 4, 11), true);
  assert.equal(canMove(b, 4, 10), false);
});

test('applyMove never mutates its input', () => {
  const b = solvedBoard(3);
  const frozen = Object.freeze(b.slice());
  assert.doesNotThrow(() => applyMove(frozen, 3, 6));
});

test('parity: a single swap is unsolvable (odd and even sizes)', () => {
  for (const n of [3, 4]) {
    const b = solvedBoard(n);
    [b[0], b[1]] = [b[1], b[0]];
    assert.equal(isSolvable(b, n), false);
  }
});

test('known board fixture matches the PHP engine (cross-language determinism)', () => {
  assert.deepEqual(scramble(4, 2, 20261214).board, [5, 1, 3, 0, 2, 10, 12, 7, 9, 6, 11, 4, 13, 14, 15, 8]);
  assert.deepEqual(scramble(4, 2, 4000000000).board, [2, 7, 3, 4, 1, 9, 8, 12, 5, 6, 14, 15, 0, 13, 11, 10]);
  assert.equal(scramble(4, 2, 20261214).solution.length, 24);
});

test('scramble: every size and difficulty is solvable, unsolved, and reversible (B2/B3/B5)', () => {
  for (const n of SIZES) for (const d of [1, 2, 3, 4]) {
    const s = scramble(n, d, 500 + n * 10 + d);
    assert.ok(isSolvable(s.board, n), `solvable ${n}/${d}`);
    assert.ok(!isSolved(s.board), `unsolved ${n}/${d}`);
    assert.equal(s.board.filter((v) => v === 0).length, 1);
    const rp = replay(s.board, n, s.solution);
    assert.ok(rp.ok && isSolved(rp.board), `solution path ${n}/${d}`);
    assert.ok(s.taps.length >= stepsFor(n, d));
  }
});

test('replay reports the first illegal move', () => {
  const rp = replay(solvedBoard(4), 4, [12, 5]);
  assert.equal(rp.ok, false);
  assert.equal(rp.index, 1);
});

test('invariant regression pair: a legal chain keeps parity; a hand-swapped board fails it', () => {
  let b = solvedBoard(6);
  for (const idx of [30, 24, 0, 5, 35]) { const r = applyMove(b, 6, idx); if (r) b = r.board; }
  assert.ok(isSolvable(b, 6), 'PASS: legal moves keep the board solvable');
  const bad = b.slice();
  const i = bad.findIndex((v) => v === 1), j = bad.findIndex((v) => v === 2);
  [bad[i], bad[j]] = [bad[j], bad[i]];
  assert.equal(isSolvable(bad, 6), false, 'FAIL case: an illegal swap breaks solvability and must be caught');
});

test('allowances shrink as difficulty rises', () => {
  assert.deepEqual(allowance(1), { hints: 3, previews: 2 });
  assert.deepEqual(allowance(4), { hints: 0, previews: 1 });
});

test('correctCount ignores the blank', () => {
  assert.equal(correctCount(solvedBoard(4)), 15);
});
