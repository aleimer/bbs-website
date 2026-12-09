import { reactive, watch } from 'vue';

/** Login state. user === null shows the login screen (over the current view). */
export const auth = reactive({ user: null, csrf: '', checked: false });

/**
 * Calls the PHP API. Throws an Error with .status and .fields (per-field
 * messages) on failure. A 401 shows the login screen; the open form stays.
 */
export async function api(method, path, body) {
  const opts = { method, headers: {}, credentials: 'same-origin' };
  if (auth.csrf) opts.headers['X-CSRF-Token'] = auth.csrf;
  if (body instanceof FormData) {
    opts.body = body;
  } else if (body !== undefined) {
    opts.headers['Content-Type'] = 'application/json';
    opts.body = JSON.stringify(body);
  }
  let res;
  try {
    res = await fetch('/admin/api' + path, opts);
  } catch {
    throw Object.assign(new Error('Keine Verbindung zum Server.'), { status: 0, fields: {} });
  }
  let data = null;
  try { data = await res.json(); } catch { /* empty or HTML error page */ }
  if (!res.ok) {
    if (res.status === 401 && path !== '/login') auth.user = null;
    throw Object.assign(new Error(data?.error || `Fehler ${res.status}`), { status: res.status, fields: data?.fields || {} });
  }
  return data;
}

export const get = (path) => api('GET', path);
export const post = (path, body) => api('POST', path, body ?? {});
export const put = (path, body) => api('PUT', path, body ?? {});
export const del = (path) => api('DELETE', path);

export async function checkSession() {
  try {
    const me = await get('/me');
    auth.user = me.user;
    auth.csrf = me.csrf;
  } catch {
    auth.user = null;
  } finally {
    auth.checked = true;
  }
}

/** Runs fn after a new login (e.g. to reload data that failed while the session had expired). */
export function onLogin(fn) {
  watch(() => auth.user, (user, before) => { if (user && !before) fn(); });
}

/* ----------------------------------------------------------- notifications */

export const toasts = reactive([]);
let toastId = 0;

/** Short message at the bottom right. type: 'ok' | 'error' */
export function notify(text, type = 'ok') {
  if (type === 'error' && !auth.user) return; // the login screen already explains it
  const id = ++toastId;
  toasts.push({ id, text, type });
  setTimeout(() => {
    const i = toasts.findIndex((t) => t.id === id);
    if (i >= 0) toasts.splice(i, 1);
  }, type === 'error' ? 8000 : 3500);
}

/** Message after a successful save: the change is online. */
export function notifySaved(res, what = 'Gespeichert') {
  const ms = res?.rebuild?.ms;
  notify(`${what} – jetzt online${ms ? ` (${(ms / 1000).toFixed(1)} s)` : ''}.`);
}

/* ---------------------------------------------------------------- helpers */

export const formatDate = (iso) => (iso ? iso.slice(0, 10).split('-').reverse().join('.') : '');
export const today = () => new Date().toISOString().slice(0, 10);
export function formatSize(bytes) {
  if (bytes < 1024) return bytes + ' B';
  if (bytes < 1024 * 1024) return Math.round(bytes / 1024) + ' KB';
  return (bytes / 1024 / 1024).toFixed(1) + ' MB';
}
/** Same rules as the PHP Text::slug(). */
export function slugify(text) {
  return text.toLowerCase().trim()
    .replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
    .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
}
