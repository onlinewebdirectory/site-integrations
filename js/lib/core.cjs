'use strict';

/**
 * Online Web Directory for JavaScript sites: the parts that run anywhere
 * (Node, edge and worker runtimes). Nothing here reads the disk.
 *
 * The package decides nothing by itself. It draws what the service returns.
 */

const VERSION = '1.0.2';
const DEFAULT_API = 'https://onlinewebdirectory.net';
const PROOF_PATH = '/.well-known/owd-site.txt';
const LLMS_PATH = '/llms.txt';
const OTHER = '(other pages)';
const MAX_ROWS = 500;
const MAX_BATCH = 200;
const MAX_PATH = 191;
const STATE_MS = 10 * 60 * 1000;
const UNREACHABLE = 'Online Web Directory could not be reached. Try again in a moment.';
const NO_ANSWER = 'Online Web Directory gave no answer. Try again in a moment.';
const NOT_CONNECTED = 'This site is not connected yet. Run: npx onlinewebdirectory-site connect <host>';

/** An error carrying the service's own words and the HTTP status. */
class OwdError extends Error {
  constructor(message, status, code) {
    super(message);
    this.name = 'OwdError';
    this.status = status || 0;
    if (code) this.code = code;
  }
}

/** Reads the three settings from the environment. Written out one by one so bundlers can see them. */
function fromEnv() {
  if (typeof process === 'undefined' || !process.env) return {};
  return {
    api: process.env.OWD_API || '',
    key: process.env.OWD_SITE_KEY || '',
    proof: process.env.OWD_SITE_PROOF || '',
  };
}

function uuid() {
  const c = globalThis.crypto;
  if (c && typeof c.randomUUID === 'function') return c.randomUUID();
  let out = '';
  for (let i = 0; i < 32; i++) out += Math.floor(Math.random() * 16).toString(16);
  return out + '-' + Date.now().toString(16);
}

/** A host as the directory names it: lower case, no scheme, no path, no www. */
function cleanHost(input) {
  let host = String(input || '').trim().toLowerCase();
  host = host.replace(/^[a-z][a-z0-9+.-]*:\/\//, '').replace(/[/?#].*$/, '').replace(/^www\./, '');
  return host;
}

/* ------------------------------------------------------------------ */
/* The service client                                                  */
/* ------------------------------------------------------------------ */

/**
 * @param {object} [options] api, key, store, fetch, timeoutMs, platform
 */
function createClient(options = {}) {
  const store = options.store || null;
  let deadKey = '';
  let cached = null;
  let cachedAt = 0;
  let cachedFor = '';
  const listeners = [];

  function base() {
    return String(options.api || fromEnv().api || DEFAULT_API).replace(/\/+$/, '');
  }

  function readStore(maxAgeMs) {
    if (!store) return {};
    try {
      return store.read(maxAgeMs) || {};
    } catch {
      return {};
    }
  }

  function key() {
    const found = String(options.key || fromEnv().key || readStore().key || '');
    return found && found !== deadKey ? found : '';
  }

  function forget(key_) {
    deadKey = key_;
    cached = null;
    if (store) {
      try {
        if (readStore(0).key === key_) store.write({ key: null });
      } catch {
        // A read-only disk cannot forget; the key is still unused from now on.
      }
    }
  }

  function remember(site) {
    if (!site || typeof site !== 'object') return site;
    cached = site;
    cachedAt = Date.now();
    cachedFor = key();
    for (const fn of listeners) {
      try {
        fn(site);
      } catch {
        // A listener never breaks a call.
      }
    }
    return site;
  }

  async function call(method, path, body, keyed = true) {
    const doFetch = options.fetch || globalThis.fetch;
    const headers = { Accept: 'application/json', 'Content-Type': 'application/json' };
    let used = '';
    if (keyed) {
      used = key();
      if (!used) throw new OwdError(NOT_CONNECTED, 0, 'not_connected');
      headers.Authorization = 'Bearer ' + used;
    }
    const init = { method, headers, cache: 'no-store' };
    if (body !== undefined && body !== null) init.body = JSON.stringify(body);

    const timeoutMs = options.timeoutMs || 20000;
    let timer = null;
    if (typeof AbortController === 'function') {
      const stop = new AbortController();
      init.signal = stop.signal;
      timer = setTimeout(() => stop.abort(), timeoutMs);
    }

    let response;
    let data = null;
    try {
      response = await doFetch(base() + '/v1/' + String(path).replace(/^\/+/, ''), init);
      const text = await response.text();
      try {
        data = JSON.parse(text);
      } catch {
        data = null;
      }
    } catch {
      throw new OwdError(UNREACHABLE, 0, 'unreachable');
    } finally {
      if (timer) clearTimeout(timer);
    }

    const status = response.status;
    if (status >= 200 && status < 300 && data && typeof data === 'object') return data;
    if (status === 401 && keyed) forget(used);
    const words = data && typeof data === 'object' && data.error ? String(data.error) : NO_ANSWER;
    throw new OwdError(words, status);
  }

  return {
    /** The base address in use. */
    get api() {
      return base();
    },
    /** Whether a key is set. The key itself is never handed out. */
    connected() {
      return key() !== '';
    },
    /** Called with the site every time the service returns it. */
    onSite(fn) {
      listeners.push(fn);
    },
    call,

    /** Step one of joining. Returns { host, path, proof, secret, expires_at }. */
    connect(host) {
      return call('POST', 'site/connect', { host: cleanHost(host) }, false);
    },

    /** Step two of joining. Returns { key, site }. The key is shown once. Do not retry in a loop. */
    async verify(input) {
      const joined = await call(
        'POST',
        'site/verify',
        {
          host: cleanHost(input.host),
          proof: String(input.proof || ''),
          secret: String(input.secret || ''),
          platform: String(input.platform || options.platform || 'node').toLowerCase(),
          version: String(input.version || VERSION),
        },
        false
      );
      if (!joined.key) throw new OwdError(NO_ANSWER, 0);
      return joined;
    },

    /** The site as the service sees it, kept for ten minutes. */
    async site(opts = {}) {
      if (!opts.fresh && cached && cachedFor === key() && Date.now() - cachedAt < STATE_MS) return cached;
      return remember(await call('GET', 'site'));
    },

    /** Saves the free listing. Returns the site. */
    async saveListing(fields) {
      const body = {};
      for (const name of ['email', 'name', 'about', 'kind', 'contact']) {
        if (fields && fields[name] !== undefined && fields[name] !== null) body[name] = String(fields[name]);
      }
      return remember(await call('POST', 'site/listing', body));
    },

    /** Hands over one batch of counts: { day, batch, rows: [{ agent, path, hits }] }. Returns { counted }. */
    sendVisits(batch) {
      return call('POST', 'site/visits', { day: batch.day, batch: batch.batch, rows: batch.rows });
    },

    /** The counts: { week, month, since, detail } and, with the monitor, agents, pages and days. */
    visits() {
      return call('GET', 'site/visits');
    },

    /** Opens a payment for "monitor" or "report". Returns { url } for the owner's browser. */
    order(kind, email) {
      return call('POST', 'site/orders', { kind: String(kind), email: String(email || '') });
    },

    /** The fix report. 402 until it is bought. */
    report() {
      return call('GET', 'site/report');
    },

    /** Asks for a fresh look. 402 without the monitor or the report, 429 inside ten minutes. */
    async recheck() {
      const result = await call('POST', 'site/recheck');
      if (result.site) remember(result.site);
      return result;
    },

    /** Asks the service to look for the badge on the home page. Returns { badge: "found" | "missing" | "wait", site }. */
    async badgeCheck() {
      const result = await call('POST', 'site/badge');
      if (result.site) remember(result.site);
      return result;
    },
  };
}

/* ------------------------------------------------------------------ */
/* Text helpers: llms.txt and robots.txt                               */
/* ------------------------------------------------------------------ */

function plain(value) {
  return String(value == null ? '' : value)
    .replace(/<[^>]*>/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
}

function pageUrl(url, base) {
  let out = String(url == null ? '' : url).trim();
  if (out.startsWith('/') && base) out = String(base).replace(/\/+$/, '') + out;
  if (!/^https?:\/\//i.test(out)) return '';
  return out.replace(/\s/g, '%20').replace(/\(/g, '%28').replace(/\)/g, '%29');
}

/**
 * An llms.txt made from a list of pages (see https://llmstxt.org).
 *
 * @param {{ title?: string, about?: string, url?: string, heading?: string, pages?: Array<{ title?: string, url: string, about?: string }> }} input
 */
function llmsText(input = {}) {
  const out = ['# ' + (plain(input.title) || 'Site'), ''];
  const about = plain(input.about);
  if (about) out.push('> ' + about, '');
  out.push('## ' + (plain(input.heading) || 'Main pages'), '');
  for (const page of Array.isArray(input.pages) ? input.pages : []) {
    const url = pageUrl(typeof page === 'string' ? page : page && page.url, input.url);
    if (!url) continue;
    const title = plain(page && page.title).replace(/[[\]]/g, ' ').replace(/\s+/g, ' ').trim();
    let note = plain(page && page.about);
    if (note.length > 160) note = note.slice(0, 160).trimEnd() + '...';
    out.push('- [' + (title || url) + '](' + url + ')' + (note ? ': ' + note : ''));
  }
  return out.join('\n') + '\n';
}

/** What a paid report says the integration may put right: { robotsAllow: [bots], llmsTxt: boolean }. */
function reportFixes(report) {
  const fixes = { robotsAllow: [], llmsTxt: false };
  for (const line of (report && Array.isArray(report.lines) ? report.lines : [])) {
    const apply = line && line.apply;
    if (!apply || typeof apply !== 'object') continue;
    if (apply.do === 'robots_allow' && Array.isArray(apply.bots)) {
      for (const bot of apply.bots) if (!fixes.robotsAllow.includes(String(bot))) fixes.robotsAllow.push(String(bot));
    } else if (apply.do === 'llms_txt') {
      fixes.llmsTxt = true;
    }
  }
  return fixes;
}

/**
 * The robots.txt lines that let each named bot in. Takes a list of bot names
 * or the paid report itself. Returns '' when there is nothing to add.
 */
function robotsAllow(input) {
  const bots = Array.isArray(input) ? input : reportFixes(input).robotsAllow;
  const out = [];
  const seen = new Set();
  for (const raw of bots) {
    const bot = String(raw).replace(/[^A-Za-z0-9._-]/g, '');
    if (bot && !seen.has(bot)) {
      seen.add(bot);
      out.push('User-agent: ' + bot + '\nAllow: /');
    }
  }
  return out.length ? out.join('\n\n') + '\n' : '';
}

/* ------------------------------------------------------------------ */
/* The badge                                                           */
/* ------------------------------------------------------------------ */

const TAG_BODY = '((?:[^>"\']|"[^"]*"|\'[^\']*\')*)';

function decode(value) {
  return String(value)
    .replace(/&#x([0-9a-f]+);?/gi, (m, hex) => safeChar(parseInt(hex, 16)))
    .replace(/&#(\d+);?/g, (m, dec) => safeChar(parseInt(dec, 10)))
    .replace(/&quot;/gi, '"')
    .replace(/&apos;/gi, "'")
    .replace(/&lt;/gi, '<')
    .replace(/&gt;/gi, '>')
    .replace(/&amp;/gi, '&');
}

function safeChar(code) {
  try {
    return code > 0 && code <= 0x10ffff ? String.fromCodePoint(code) : '';
  } catch {
    return '';
  }
}

function escapeAttr(value) {
  return String(value).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function attributes(inside) {
  const found = {};
  const pattern = /([^\s"'<>/=]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'=<>`]+)))?/g;
  let m;
  while ((m = pattern.exec(inside))) {
    const name = m[1].toLowerCase();
    if (!(name in found)) found[name] = decode(m[2] !== undefined ? m[2] : m[3] !== undefined ? m[3] : m[4] || '');
  }
  return found;
}

function httpsOnly(value) {
  // eslint-disable-next-line no-control-regex
  const url = String(value || '').replace(/[\u0000- \u007f]/g, '');
  if (!/^https:\/\//i.test(url)) return '';
  try {
    const parsed = new URL(url);
    return parsed.protocol === 'https:' && parsed.hostname ? parsed.href : '';
  } catch {
    return '';
  }
}

/**
 * The directory badge, cut down to exactly one link holding one picture,
 * https only. Anything else is dropped. Returns '' when there is no safe
 * badge. It is never shown automatically: put the result where you choose.
 *
 * @param {object|string|null} input The site from the service, or the badge HTML itself.
 */
function badgeHtml(input) {
  const html = typeof input === 'string' ? input : input && input.badge && typeof input.badge.html === 'string' ? input.badge.html : '';
  if (!html) return '';
  const link = new RegExp('<a\\b' + TAG_BODY + '>([\\s\\S]*?)</a\\s*>', 'i').exec(html);
  if (!link) return '';
  const image = new RegExp('<img\\b' + TAG_BODY + '>', 'i').exec(link[2]);
  if (!image) return '';
  const a = attributes(link[1]);
  const img = attributes(image[1]);
  const href = httpsOnly(a.href);
  const src = httpsOnly(img.src);
  if (!href || !src) return '';
  let out = '<a href="' + escapeAttr(href) + '"><img src="' + escapeAttr(src) + '" alt="' + escapeAttr(img.alt || '') + '"';
  if (/^\d{1,4}$/.test(img.width || '')) out += ' width="' + img.width + '"';
  if (/^\d{1,4}$/.test(img.height || '')) out += ' height="' + img.height + '"';
  return out + '></a>';
}

/* ------------------------------------------------------------------ */
/* The middleware core                                                 */
/* ------------------------------------------------------------------ */

const ASSET = /\.(?:js|mjs|cjs|css|map|png|jpe?g|gif|webp|avif|svg|ico|bmp|woff2?|ttf|otf|eot|mp4|webm|mp3|ogg|wav|wasm)$/i;
const BUILD_DIR = /^\/(?:_next|_nuxt|_astro|_app|__vite|@vite|@fs|node_modules)\//;

function cleanPath(input) {
  let path = String(input == null ? '' : input);
  if (/^[a-z][a-z0-9+.-]*:\/\//i.test(path)) path = path.replace(/^[a-z][a-z0-9+.-]*:\/\/[^/?#]*/i, '');
  const cut = path.search(/[?#]/);
  if (cut !== -1) path = path.slice(0, cut);
  if (!path.startsWith('/')) path = '/' + path;
  return path.length > MAX_PATH ? path.slice(0, MAX_PATH) : path;
}

function utcDay(ms) {
  return new Date(ms).toISOString().slice(0, 10);
}

/**
 * The core: give it (method, path, userAgent), get back a response to send
 * or nothing. Counting never blocks and never throws.
 *
 * @param {object} [options] See the README for the full list.
 */
function createOwd(options = {}) {
  const client = options.client || createClient(options);
  const store = options.store || null;
  const now = typeof options.now === 'function' ? options.now : Date.now;
  const flushMs = Math.max(1000, Number(options.flushMs) || 60 * 60 * 1000);
  const flushRows = Math.max(1, Number(options.flushRows) || MAX_BATCH);
  const retryMs = options.retryMs === undefined ? 60 * 1000 : Math.max(0, Number(options.retryMs) || 0);
  const skip = typeof options.skip === 'function' ? options.skip : null;
  const llms = options.llms && typeof options.llms === 'object' ? options.llms : null;
  const makeId = typeof options.uuid === 'function' ? options.uuid : uuid;

  const rows = new Map();
  let pending = null;
  let agents = null;
  let agentsAt = 0;
  let agentsTried = -Infinity;
  let loading = null;
  let flushing = null;
  let lastFlush = null;
  let lastKick = -Infinity;
  let timer = null;

  client.onSite((site) => {
    if (site && site.agents && typeof site.agents === 'object') {
      agents = Object.entries(site.agents)
        .map(([name, word]) => [String(name), String(word || '').toLowerCase()])
        .filter(([name, word]) => name && word);
      agentsAt = now();
    }
  });

  function proof() {
    const set = String(options.proof || fromEnv().proof || '');
    if (set) return set;
    if (!store) return '';
    let saved;
    try {
      saved = store.read(0) || {};
    } catch {
      return '';
    }
    if (!saved.proof) return '';
    if (saved.expires_at) {
      const until = Date.parse(saved.expires_at);
      if (!Number.isNaN(until) && until < now()) return '';
    }
    return String(saved.proof);
  }

  function text(body, method) {
    return {
      status: 200,
      headers: {
        'Content-Type': 'text/plain; charset=utf-8',
        'Cache-Control': 'no-store, max-age=0',
        'X-Robots-Tag': 'noindex',
      },
      body: method === 'HEAD' ? '' : body,
    };
  }

  function llmsBody() {
    if (!llms) return '';
    if (typeof llms.text === 'string' && llms.text.trim() !== '') return llms.text;
    if (Array.isArray(llms.pages) && llms.pages.length) return llmsText(llms);
    return '';
  }

  function loadAgents() {
    if (loading) return loading;
    agentsTried = now();
    loading = client
      .site({ fresh: agents !== null })
      .then(() => undefined, () => undefined)
      .finally(() => {
        loading = null;
      });
    return loading;
  }

  function agentFor(userAgent) {
    if (!agents || !userAgent) return '';
    const ua = String(userAgent).toLowerCase();
    for (const [name, word] of agents) if (ua.includes(word)) return name;
    return '';
  }

  function count(path, userAgent) {
    if (!client.connected()) {
      if (rows.size) rows.clear();
      pending = null;
      return;
    }
    const at = now();
    if ((!agents || at - agentsAt > STATE_MS) && at - agentsTried > 60 * 1000) loadAgents();
    const agent = agentFor(userAgent);
    if (!agent) return;
    if (ASSET.test(path) || BUILD_DIR.test(path)) return;
    if (skip && skip(path)) return;

    const day = utcDay(at);
    let id = day + '\n' + agent + '\n' + path;
    let row = rows.get(id);
    if (!row) {
      // The table is kept small: past the cap, new pages are counted together,
      // so nobody can grow it by asking for made-up addresses.
      if (rows.size >= MAX_ROWS) {
        path = OTHER;
        id = day + '\n' + agent + '\n' + path;
        row = rows.get(id);
      }
      if (!row) {
        row = { day, agent, path, hits: 0 };
        rows.set(id, row);
      }
    }
    row.hits += 1;

    if (lastFlush === null) lastFlush = at;
    if (!timer && typeof setInterval === 'function') {
      timer = setInterval(kick, flushMs);
      if (timer && typeof timer.unref === 'function') timer.unref();
    }
    if (rows.size >= flushRows || at - lastFlush >= flushMs) kick();
  }

  function kick() {
    const at = now();
    if (flushing || at - lastKick < retryMs) return;
    lastKick = at;
    flush();
  }

  function take() {
    const oldest = utcDay(now() - 2 * 24 * 60 * 60 * 1000);
    let day = '';
    for (const [id, row] of rows) {
      if (row.day < oldest) rows.delete(id);
      else if (!day || row.day < day) day = row.day;
    }
    if (!day) return null;
    const picked = [];
    for (const [id, row] of rows) if (row.day === day) picked.push([id, row]);
    picked.sort((a, b) => b[1].hits - a[1].hits);
    const batch = { batch: makeId(), day, rows: [] };
    for (const [id, row] of picked.slice(0, MAX_BATCH)) {
      rows.delete(id);
      batch.rows.push({ agent: row.agent, path: row.path, hits: row.hits });
    }
    return batch;
  }

  async function send() {
    let counted = 0;
    lastFlush = now();
    for (let round = 0; round < 5; round++) {
      if (!client.connected()) {
        rows.clear();
        pending = null;
        break;
      }
      // A batch that did not arrive is sent again under the same id, so it is never counted twice.
      if (!pending) pending = take();
      if (!pending) break;
      try {
        const answer = await client.sendVisits(pending);
        counted += Number(answer && answer.counted) || 0;
        pending = null;
      } catch (error) {
        // The service refused the batch itself (too old, malformed): drop it. Anything else waits.
        if (error && error.status === 422) {
          pending = null;
          continue;
        }
        break;
      }
    }
    return { counted, waiting: rows.size + (pending ? pending.rows.length : 0) };
  }

  /** Sends what has been counted. Never rejects. */
  function flush() {
    if (!flushing) {
      flushing = send()
        .catch(() => ({ counted: 0, waiting: rows.size + (pending ? pending.rows.length : 0) }))
        .finally(() => {
          flushing = null;
        });
    }
    return flushing;
  }

  /**
   * @param {{ method?: string, path: string, userAgent?: string|null }} input
   * @returns {{ status: number, headers: Record<string, string>, body: string } | undefined}
   */
  function handle(input) {
    let answer;
    try {
      const method = String((input && input.method) || 'GET').toUpperCase();
      const path = cleanPath(input && input.path);
      if (method === 'GET' || method === 'HEAD') {
        if (path === PROOF_PATH) {
          const body = proof();
          return body ? text(body, method) : undefined;
        }
        if (path === LLMS_PATH) {
          const body = llmsBody();
          if (body) answer = text(body, method);
        }
      }
      try {
        count(path, input && input.userAgent);
      } catch {
        // Counting never breaks a request.
      }
    } catch {
      return answer;
    }
    return answer;
  }

  return {
    client,
    handle,
    flush,
    /** Loads the list of agents to count now, instead of on the first request. Never rejects. */
    ready() {
      return client.connected() ? loadAgents() : Promise.resolve();
    },
    /** Work in flight (a send, or loading the agents), for hosts with waitUntil. */
    background() {
      return flushing || loading || null;
    },
    /** The agent name a user agent belongs to, or ''. */
    agentFor,
    /** How many rows are waiting to be sent. Numbers only. */
    waiting() {
      return rows.size + (pending ? pending.rows.length : 0);
    },
    /** The badge from the last site read, cut down. '' until the site has been read. */
    async badge() {
      try {
        return badgeHtml(await client.site());
      } catch {
        return '';
      }
    },
    /** Stops the hourly timer. Call flush() first if you want the counts sent. */
    stop() {
      if (timer) clearInterval(timer);
      timer = null;
    },
  };
}

function asOwd(options) {
  return options && typeof options.handle === 'function' && typeof options.flush === 'function' ? options : null;
}

/**
 * A Web-standard handler: (Request, ctx?) => Response | undefined.
 * Pass the platform's context (anything with waitUntil) as the second argument when there is one.
 */
function createWebHandler(options, make = createOwd) {
  const owd = asOwd(options) || make(options || {});
  const handler = (request, ctx) => {
    try {
      const hit = owd.handle({
        method: request.method,
        path: new URL(request.url).pathname,
        userAgent: request.headers.get('user-agent') || '',
      });
      const work = owd.background();
      if (work && ctx && typeof ctx.waitUntil === 'function') ctx.waitUntil(work);
      if (hit) return new Response(hit.body === '' ? null : hit.body, { status: hit.status, headers: hit.headers });
    } catch {
      // Never in the way of the site.
    }
    return undefined;
  };
  handler.owd = owd;
  return handler;
}

module.exports = {
  VERSION,
  DEFAULT_API,
  PROOF_PATH,
  OTHER,
  OwdError,
  cleanHost,
  createClient,
  createOwd,
  createWebHandler,
  badgeHtml,
  llmsText,
  robotsAllow,
  reportFixes,
  _asOwd: asOwd,
};
