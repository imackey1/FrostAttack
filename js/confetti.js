// Victory confetti. Skipped entirely when the player prefers reduced motion.
export function reducedMotion() { return window.matchMedia('(prefers-reduced-motion: reduce)').matches; }

export function confetti(canvas, big = false) {
  if (reducedMotion()) return;
  const ctx = canvas.getContext('2d');
  canvas.width = window.innerWidth; canvas.height = window.innerHeight;
  const colors = ['#d8232a', '#ffd166', '#7fe3ff', '#ffffff', '#3ddc97', '#ff7bd0'];
  const count = big ? 260 : 150;
  const parts = Array.from({ length: count }, () => ({
    x: Math.random() * canvas.width, y: -20 - Math.random() * canvas.height * 0.5,
    r: 4 + Math.random() * 6, vx: -1.5 + Math.random() * 3, vy: 2 + Math.random() * 4,
    c: colors[(Math.random() * colors.length) | 0], rot: Math.random() * 6, vr: -0.2 + Math.random() * 0.4,
  }));
  const end = performance.now() + (big ? 5200 : 3600);
  canvas.hidden = false;
  (function frame(t) {
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    for (const p of parts) {
      p.x += p.vx; p.y += p.vy; p.rot += p.vr;
      ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(p.rot); ctx.fillStyle = p.c;
      ctx.fillRect(-p.r, -p.r / 2, p.r * 2, p.r); ctx.restore();
    }
    if (t < end) requestAnimationFrame(frame);
    else { ctx.clearRect(0, 0, canvas.width, canvas.height); canvas.hidden = true; }
  })(performance.now());
}
