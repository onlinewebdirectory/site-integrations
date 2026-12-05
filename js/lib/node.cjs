'use strict';

/**
 * The Node side: the local file `.owd-site.json` and the (req, res, next)
 * adapter for Node http, Express and Connect.
 */

const fs = require('node:fs');
const path = require('node:path');
const { randomUUID } = require('node:crypto');
const core = require('./core.cjs');

const FILE_NAME = '.owd-site.json';

/**
 * The local file. Holds the proof and secret while connecting, then the key.
 * Always written with mode 0600. Keep it out of git.
 *
 * @param {string} [file] Defaults to .owd-site.json in the working folder.
 */
function fileStore(file) {
  const target = path.resolve(file || path.join(process.cwd(), FILE_NAME));
  let cached = {};
  let checkedAt = -Infinity;
  let stamp = '';

  // Re-read only when the file has changed. A look at the file costs one stat.
  function read(maxAgeMs = 1000) {
    const at = Date.now();
    if (at - checkedAt < maxAgeMs) return cached;
    checkedAt = at;
    let seen = '';
    try {
      const info = fs.statSync(target, { throwIfNoEntry: false });
      if (info) seen = info.ino + ':' + info.size + ':' + info.mtimeMs;
    } catch {
      seen = '';
    }
    if (seen === stamp) return cached;
    stamp = seen;
    cached = {};
    if (seen) {
      try {
        const data = JSON.parse(fs.readFileSync(target, 'utf8'));
        if (data && typeof data === 'object' && !Array.isArray(data)) cached = data;
      } catch {
        stamp = '';
      }
    }
    return cached;
  }

  function write(patch) {
    const next = Object.assign({}, read(0));
    for (const [name, value] of Object.entries(patch || {})) {
      if (value === null || value === undefined || value === '') delete next[name];
      else next[name] = value;
    }
    const temp = target + '.' + process.pid + '.tmp';
    fs.writeFileSync(temp, JSON.stringify(next, null, 2) + '\n', { mode: 0o600 });
    fs.chmodSync(temp, 0o600);
    fs.renameSync(temp, target);
    cached = next;
    stamp = 'written';
    checkedAt = -Infinity;
    return next;
  }

  return { file: target, read, write };
}

function withStore(options = {}) {
  if (options.store || options.file === false) return options;
  return Object.assign({}, options, { store: fileStore(typeof options.file === 'string' ? options.file : undefined) });
}

/** The client, reading the key from OWD_SITE_KEY, else from .owd-site.json. */
function createClient(options) {
  return core.createClient(withStore(options));
}

/** The core, reading the key and proof from the environment, else from .owd-site.json. */
function createOwd(options) {
  const set = withStore(options);
  return core.createOwd(Object.assign({ uuid: randomUUID }, set, { client: set.client || core.createClient(set) }));
}

/** The Web-standard handler, with the local file as a fallback. */
function createWebHandler(options) {
  return core.createWebHandler(options, createOwd);
}

/**
 * For Node http, Express and Connect: (req, res, next).
 * Returns true when it answered the request itself.
 */
function createNodeMiddleware(options) {
  const owd = core._asOwd(options) || createOwd(options || {});
  const middleware = (req, res, next) => {
    let hit;
    try {
      hit = owd.handle({
        method: req.method,
        path: req.originalUrl || req.url,
        userAgent: req.headers && req.headers['user-agent'],
      });
    } catch {
      hit = undefined;
    }
    if (!hit) {
      if (typeof next === 'function') next();
      return false;
    }
    res.statusCode = hit.status;
    for (const [name, value] of Object.entries(hit.headers)) res.setHeader(name, value);
    res.end(hit.body);
    return true;
  };
  middleware.owd = owd;
  return middleware;
}

module.exports = Object.assign({}, core, {
  FILE_NAME,
  fileStore,
  createClient,
  createOwd,
  createWebHandler,
  createNodeMiddleware,
});
delete module.exports._asOwd;
