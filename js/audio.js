// WebAudio festive music + effects, synthesised in code (no audio files, no autoplay).
// Nothing is created until the player presses "Start music" (a user gesture); Stop silences everything.
// Intensity (0..1) raises tempo and adds layers: bells -> sparkle -> hi-hat -> bass.
const SCALE = [523.25, 587.33, 659.25, 783.99, 880.0, 1046.5]; // C major pentatonic (+octave)
const MELODY = [0, 2, 4, 2, 3, 2, 1, -1, 0, 2, 4, 5, 4, 3, 2, -1];
const CHORDS = [[130.81, 164.81, 196.0], [110.0, 130.81, 164.81], [87.31, 110.0, 130.81], [98.0, 123.47, 146.83]];

export class FestiveAudio {
  constructor() { this.ctx = null; this.master = null; this.timer = null; this.running = false; this.intensity = 0; this.volume = 0.6; this.step = 0; this.next = 0; }

  get active() { return this.running; }

  start() {
    if (this.running) return;
    if (!this.ctx) {
      const AC = window.AudioContext || window.webkitAudioContext;
      if (!AC) return false;
      this.ctx = new AC();
      this.master = this.ctx.createGain();
      this.master.connect(this.ctx.destination);
      this.noise = this._noiseBuffer();
    }
    this.ctx.resume();
    this.master.gain.value = this.volume * 0.5;
    this.running = true;
    this.next = this.ctx.currentTime + 0.08;
    this.timer = setInterval(() => this._schedule(), 70);
    return true;
  }

  stop() {
    this.running = false;
    clearInterval(this.timer); this.timer = null;
    if (this.master) this.master.gain.value = 0;
    if (this.ctx) this.ctx.suspend();
  }

  setVolume(v01) { this.volume = Math.max(0, Math.min(1, v01)); if (this.master && this.running) this.master.gain.value = this.volume * 0.5; }
  setIntensity(x) { this.intensity = Math.max(0, Math.min(1, x)); }

  _noiseBuffer() {
    const len = this.ctx.sampleRate * 0.1;
    const buf = this.ctx.createBuffer(1, len, this.ctx.sampleRate);
    const d = buf.getChannelData(0);
    for (let i = 0; i < len; i++) d[i] = Math.random() * 2 - 1;
    return buf;
  }

  _tone(freq, t, dur, type, gain, dest) {
    const o = this.ctx.createOscillator(), g = this.ctx.createGain();
    o.type = type; o.frequency.value = freq;
    g.gain.setValueAtTime(0.0001, t);
    g.gain.exponentialRampToValueAtTime(gain, t + 0.01);
    g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
    o.connect(g); g.connect(dest || this.master);
    o.start(t); o.stop(t + dur + 0.05);
  }

  _schedule() {
    if (!this.running) return;
    while (this.next < this.ctx.currentTime + 0.25) {
      this._playStep(this.step, this.next);
      const bpm = 84 + this.intensity * 60;
      this.next += 60 / bpm / 2;
      this.step++;
    }
  }

  _playStep(s, t) {
    const i = s % 16, bar = Math.floor(s / 16) % 4;
    const note = MELODY[i];
    if (note >= 0) this._tone(SCALE[note], t, 0.5, 'sine', 0.22);
    if (i === 0) for (const f of CHORDS[bar]) this._tone(f, t, 1.6, 'triangle', 0.12);
    if (this.intensity > 0.3 && i % 2 === 1) this._tone(SCALE[(note < 0 ? 2 : note) % 6] * 2, t, 0.18, 'triangle', 0.07);
    if (this.intensity > 0.5) this._hat(t, 0.05 + this.intensity * 0.04);
    if (this.intensity > 0.75 && i % 4 === 0) this._tone(CHORDS[bar][0] / 2, t, 0.35, 'square', 0.1);
  }

  _hat(t, gain) {
    const src = this.ctx.createBufferSource(), g = this.ctx.createGain(), f = this.ctx.createBiquadFilter();
    src.buffer = this.noise; f.type = 'highpass'; f.frequency.value = 7000;
    g.gain.setValueAtTime(gain, t); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.05);
    src.connect(f); f.connect(g); g.connect(this.master); src.start(t); src.stop(t + 0.06);
  }

  // Sound effects play only while audio is on.
  sfx(kind) {
    if (!this.running || !this.ctx) return;
    const t = this.ctx.currentTime + 0.01;
    if (kind === 'move') this._tone(660, t, 0.08, 'triangle', 0.18);
    else if (kind === 'bad') { this._tone(160, t, 0.18, 'sawtooth', 0.12); }
    else if (kind === 'hint') { this._tone(988, t, 0.2, 'sine', 0.2); this._tone(1318, t + 0.12, 0.3, 'sine', 0.2); }
    else if (kind === 'win') [523.25, 659.25, 783.99, 1046.5, 1318.5].forEach((f, k) => { this._tone(f, t + k * 0.13, 0.5, 'triangle', 0.22); this._tone(f / 2, t + k * 0.13, 0.5, 'sine', 0.12); });
  }
}
