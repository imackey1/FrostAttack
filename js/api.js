// Thin fetch client. Every call resolves to {ok, status, data|error}; it never throws, so the UI can
// always show an honest message. A network failure, timeout or non-JSON reply becomes
// {ok:false, offline:true} and the app switches to visit-only mode.
const BASE = 'api/';
let csrf = '';

export function setCsrf(t) { csrf = t || ''; }
export function getCsrf() { return csrf; }

async function call(path, { method = 'GET', body, timeout = 8000 } = {}) {
  const ctl = new AbortController();
  const timer = setTimeout(() => ctl.abort(), timeout);
  try {
    const res = await fetch(BASE + path, {
      method,
      credentials: 'same-origin',
      headers: { Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf } : {}) },
      body: body ? JSON.stringify(body) : undefined,
      signal: ctl.signal,
    });
    let json;
    try { json = await res.json(); } catch { return { ok: false, status: res.status, offline: true, error: { code: 'bad_response', message: 'The server sent a reply the app could not read.' } }; }
    if (json && json.ok) return { ok: true, status: res.status, data: json.data };
    const err = (json && json.error) || { code: 'unknown', message: 'Unknown error.' };
    return { ok: false, status: res.status, offline: res.status === 503 || err.code === 'db_unavailable', error: err };
  } catch (e) {
    const message = e.name === 'AbortError' ? 'The server took too long to answer.' : 'Could not reach the server.';
    return { ok: false, status: 0, offline: true, error: { code: e.name === 'AbortError' ? 'timeout' : 'network', message } };
  } finally {
    clearTimeout(timer);
  }
}

export const api = {
  me: () => call('me.php'),
  health: () => call('health.php'),
  register: (b) => call('auth_register.php', { method: 'POST', body: b }),
  login: (b) => call('auth_login.php', { method: 'POST', body: b }),
  logout: () => call('auth_logout.php', { method: 'POST', body: {} }),
  prefs: (b) => call('preferences.php', b ? { method: 'POST', body: b } : {}),
  runStart: (b) => call('run_start.php', { method: 'POST', body: b }),
  runAssist: (b) => call('run_assist.php', { method: 'POST', body: b }),
  runComplete: (b) => call('run_complete.php', { method: 'POST', body: b, timeout: 15000 }),
  runAbandon: (b) => call('run_abandon.php', { method: 'POST', body: b }),
  scores: (q) => call('scores_list.php?' + new URLSearchParams(q).toString()),
  skill: () => call('skill.php'),
  analytics: () => call('analytics.php'),
  gifts: () => call('gifts.php'),
  magic: () => call('magic.php'),
  story: (chapter) => call('story.php' + (chapter ? '?chapter=' + chapter : '')),
  storyRead: (chapter) => call('story.php', { method: 'POST', body: { chapter } }),
  theme: (hour) => call('theme.php?hour=' + hour),
};

// Fire-and-forget abandon when the page is closed mid-run (headers cannot be set, so csrf rides in the body).
export function beaconAbandon(runId) {
  try {
    const blob = new Blob([JSON.stringify({ run_id: runId, csrf })], { type: 'application/json' });
    navigator.sendBeacon(BASE + 'run_abandon.php', blob);
  } catch { /* nothing else to do */ }
}
