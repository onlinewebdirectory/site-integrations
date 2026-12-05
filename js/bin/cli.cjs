#!/usr/bin/env node
'use strict';

/**
 * npx onlinewebdirectory-site <command>
 *
 * Draws what the service returns. The key is printed once, by `verify`, and never again.
 */

const fs = require('node:fs');
const path = require('node:path');
const lib = require('../lib/node.cjs');

const CLI = 'npx onlinewebdirectory-site';

const HELP = `Online Web Directory for JavaScript sites

Usage: npx onlinewebdirectory-site <command>

  connect <host>      Ask to join. Saves the proof in .owd-site.json and prints the line to deploy.
  verify              Finish joining once your site serves the proof. Prints your site key once.
  status              Pass or fail, score, date checked, what to do next, your listing, what is paid, prices.
  listing             Show your listing. Save it with:
                        --email <you@your-domain> --name "<site name>" --about "<what it is>"
                        --kind <kind> [--contact <email or https page on your site>]
  visits              Requests from AI agents in the last 7 and 30 days.
  buy monitor --email <you@your-domain>   Print the payment page for the monitor.
  buy report  --email <you@your-domain>   Print the payment page for the fix report.
  report              The fix report, line by line, and which fixes this package can apply.
  recheck             Ask for a fresh look at your site (paid sites, after a deploy).
  badge               Ask the service to look for the badge on your home page.

Settings: OWD_SITE_KEY (your site key), OWD_SITE_PROOF (the proof, while joining),
OWD_API (the service address). Without OWD_SITE_KEY the key is read from .owd-site.json
in this folder. Keep that file out of git.
`;

function parse(argv) {
  const words = [];
  const flags = {};
  for (let i = 0; i < argv.length; i++) {
    const arg = argv[i];
    if (arg.startsWith('--')) {
      const eq = arg.indexOf('=');
      if (eq !== -1) flags[arg.slice(2, eq)] = arg.slice(eq + 1);
      else if (i + 1 < argv.length && !argv[i + 1].startsWith('--')) flags[arg.slice(2)] = argv[++i];
      else flags[arg.slice(2)] = true;
    } else {
      words.push(arg);
    }
  }
  return { words, flags };
}

function say(line = '') {
  process.stdout.write(line + '\n');
}

function money(cents) {
  const n = Number(cents) || 0;
  return '$' + (n % 100 === 0 ? String(n / 100) : (n / 100).toFixed(2));
}

function day(iso) {
  if (!iso) return '';
  const time = Date.parse(String(iso));
  return Number.isNaN(time) ? String(iso) : new Date(time).toISOString().slice(0, 10);
}

/** The integration's name, from the site's own package.json. */
function platform(flag) {
  if (typeof flag === 'string' && flag) return flag.toLowerCase().replace(/[^a-z0-9._-]/g, '');
  let deps = {};
  try {
    const pkg = JSON.parse(fs.readFileSync(path.join(process.cwd(), 'package.json'), 'utf8'));
    deps = Object.assign({}, pkg.dependencies, pkg.devDependencies);
  } catch {
    deps = {};
  }
  if (deps.next) return 'nextjs';
  if (deps.nuxt) return 'nuxt';
  if (deps.astro) return 'astro';
  if (deps['@sveltejs/kit']) return 'sveltekit';
  if (deps['@remix-run/node'] || deps['@remix-run/react'] || deps['@remix-run/serve']) return 'remix';
  if (deps.express) return 'express';
  return 'node';
}

function table(head, rows, field) {
  if (!Array.isArray(rows) || !rows.length) return;
  say('');
  say(head.padEnd(48) + 'Requests');
  for (const row of rows) say(String(row[field] == null ? '' : row[field]).padEnd(48) + String(Number(row.hits) || 0));
}

function listingLines(site) {
  const listing = site.listing;
  if (listing && listing.live) {
    say('Listing: confirmed and live.' + (listing.founding_number ? ' Founding listing number ' + Number(listing.founding_number) + '.' : ''));
  } else {
    say('Listing: not confirmed yet. It is free. Save it with: npx onlinewebdirectory-site listing --email ... --name ... --about ... --kind ...');
  }
  if (listing) {
    if (listing.name) say('  Site name: ' + listing.name);
    if (listing.about) say('  What it is: ' + listing.about);
    if (listing.kind) say('  Kind of site: ' + listing.kind);
    if (listing.contact) say('  Contact for agents: ' + listing.contact);
  }
}

/** What to do next: the service's own words, in the order given, and how to act on each from here. */
function adviceLines(site) {
  const advice = Array.isArray(site.advice) ? site.advice : [];
  if (!advice.length) return;
  say('');
  say('What to do next');
  for (const item of advice) {
    if (!item || typeof item !== 'object') continue;
    const action = String(item.action || '');
    let how = '';
    if (action === 'report' || action === 'monitor') how = CLI + ' buy ' + action + ' --email <you@your-domain>';
    else if (action === 'claim') how = item.url ? String(item.url) : '';
    else if (action === 'listing') how = CLI + ' listing --email <you@your-domain> --name "<site name>" --about "<what it is>" --kind <kind>';
    else if (action === 'badge') how = 'place the HTML from badgeHtml(site) on your home page, then run: ' + CLI + ' badge';
    say('');
    say(String(item.title || ''));
    if (item.body) say('  ' + item.body);
    if (how) say('  ' + (item.label ? item.label + ': ' : '') + how);
  }
}

const BADGE_WORDS = {
  found: 'We found the badge on your home page. The link from your directory page to your site is now a normal followed link.',
  wait: 'We looked a moment ago. Try again in ten minutes.',
  missing: 'We could not find the badge on your home page yet. If your site uses a page cache, clear it, then run this command again.',
};

const commands = {
  async connect({ words }, store, client) {
    const host = lib.cleanHost(words[1]);
    if (!host) throw new Error('Give your site address: npx onlinewebdirectory-site connect <host>');
    const offer = await client.connect(host);
    if (!offer.proof || !offer.secret) throw new Error('Online Web Directory gave no answer. Try again in a moment.');
    store.write({ host: offer.host || host, proof: offer.proof, secret: offer.secret, expires_at: offer.expires_at || null });
    const at = offer.path || lib.PROOF_PATH;
    say('The proof for ' + (offer.host || host) + ' is saved in ' + lib.FILE_NAME + '. Keep that file out of git.');
    say('');
    say('Your site must now answer https://' + (offer.host || host) + at + ' with the proof as plain text.');
    say('The middleware does that when it can read ' + lib.FILE_NAME + ' or this setting. On a host, set it and deploy:');
    say('');
    say('OWD_SITE_PROOF=' + offer.proof);
    say('');
    say('The proof works for one hour' + (offer.expires_at ? ' (until ' + offer.expires_at + ')' : '') + '. Then run: npx onlinewebdirectory-site verify');
  },

  async verify({ flags }, store, client) {
    const saved = store.read(0);
    if (!saved.host || !saved.proof || !saved.secret) {
      throw new Error('There is no proof in ' + lib.FILE_NAME + '. Run first: npx onlinewebdirectory-site connect <host>');
    }
    const joined = await client.verify({
      host: saved.host,
      proof: saved.proof,
      secret: saved.secret,
      platform: platform(flags.platform),
      version: lib.VERSION,
    });
    store.write({ key: joined.key, proof: null, secret: null, expires_at: null });
    say('Your site is connected.');
    say('');
    say('This is your site key. It is shown once. Set it in your host\'s settings and deploy:');
    say('');
    say('OWD_SITE_KEY=' + joined.key);
    say('');
    say('It is also saved in ' + lib.FILE_NAME + ' (keep that file out of git). You can remove OWD_SITE_PROOF now.');
  },

  async status(args, store, client) {
    const site = await client.site({ fresh: true });
    say('Site: ' + site.host);
    if (site.pass === null || site.pass === undefined) {
      say('Can AI agents get in? We are looking at your site for the first time. This takes a minute or two.');
    } else {
      say('Can AI agents get in? ' + (site.pass ? 'Pass' : 'Fail'));
      if (site.score !== null && site.score !== undefined) say('Score: ' + Number(site.score) + ' out of 100');
      if (site.checked_at) say('Last checked ' + day(site.checked_at) + ' with a plain web client.');
    }
    if (site.page) say('Your page in the directory: ' + site.page);
    adviceLines(site);
    say('');
    listingLines(site);
    say('');
    const paid = site.paid || {};
    const prices = site.prices || {};
    say('Paid');
    if (paid.monitor) say('  Monitor: running' + (paid.monitor_until ? ' until ' + day(paid.monitor_until) : '') + '.');
    else say('  Monitor: not running.' + (prices.monitor_cents != null ? ' ' + money(prices.monitor_cents) + ' every ' + Number(prices.monitor_days || 0) + ' days.' : ''));
    if (paid.report) say('  Fix report: bought.');
    else say('  Fix report: not bought.' + (prices.report_cents != null ? ' ' + money(prices.report_cents) + ' once.' : ''));
    if (paid.verified) say('  Verified claim: your site is verified in the directory.');
    else say('  Verified claim: no.' + (prices.claim ? ' ' + (Number(prices.claim_cents) > 0 ? 'Verify ' + site.host + ' for ' + money(prices.claim_cents) : 'Verify this site') + ': ' + prices.claim : ''));
  },

  async listing({ flags }, store, client) {
    const fields = {};
    for (const name of ['email', 'name', 'about', 'kind', 'contact']) {
      if (typeof flags[name] === 'string') fields[name] = flags[name];
    }
    if (!Object.keys(fields).length) {
      const site = await client.site({ fresh: true });
      listingLines(site);
      if (Array.isArray(site.kinds) && site.kinds.length) say('Kinds of site: ' + site.kinds.join(', '));
      return;
    }
    const site = await client.saveListing(fields);
    say('Your listing is saved and live in the directory.');
    listingLines(site);
  },

  async visits(args, store, client) {
    const visits = await client.visits();
    say('AI agents and crawlers requested your pages ' + (Number(visits.week) || 0) + ' times in the last 7 days, and ' + (Number(visits.month) || 0) + ' times in the last 30.');
    say('Counted on your own server and sent to the directory about once an hour. No visitor and no address is recorded.');
    if (visits.detail) {
      table('Agent', visits.agents, 'agent');
      table('Page', visits.pages, 'path');
      table('Day', Array.isArray(visits.days) ? visits.days.slice().reverse() : [], 'day');
      return;
    }
    let prices = {};
    try {
      prices = (await client.site()).prices || {};
    } catch {
      prices = {};
    }
    say('');
    say('The monitor shows which agents came, which pages they asked for and the count for each day.' + (prices.monitor_cents != null ? ' ' + money(prices.monitor_cents) + ' every ' + Number(prices.monitor_days || 0) + ' days.' : ''));
    say('To start it: npx onlinewebdirectory-site buy monitor --email <you@your-domain>');
  },

  async buy({ words, flags }, store, client) {
    const kind = words[1];
    if (kind !== 'monitor' && kind !== 'report') throw new Error('Say what to buy: npx onlinewebdirectory-site buy monitor|report --email <you@your-domain>');
    if (typeof flags.email !== 'string') throw new Error('Give the email for the receipt: --email <you@your-domain>');
    const order = await client.order(kind, flags.email);
    if (!order.url) throw new Error('The payment page could not be opened.');
    say('Open this page in your browser to pay by card on a secure payment page:');
    say('');
    say(order.url);
  },

  async report(args, store, client) {
    const report = await client.report();
    say('Your score is ' + (Number(report.score) || 0) + '. With every ordinary point fixed it would be ' + (Number(report.within_reach) || 0) + '.');
    if (report.checked_at) say('Last checked ' + day(report.checked_at) + '.');
    for (const line of Array.isArray(report.lines) ? report.lines : []) {
      say('');
      say((line.ok ? '[ok]  ' : '[fix] ') + (line.title || '') + '  ' + (Number(line.points) || 0) + ' / ' + (Number(line.max) || 0) + (line.optional ? '  (optional)' : ''));
      for (const part of ['found', 'why', 'fix']) if (line[part]) say('  ' + line[part]);
      const apply = line.apply && typeof line.apply === 'object' ? line.apply : null;
      if (apply && apply.do === 'robots_allow') {
        say('  This package can apply it. Add these lines to your robots.txt (robotsAllow(report) returns them):');
        for (const row of lib.robotsAllow(apply.bots || []).trimEnd().split('\n')) say('    ' + row);
        say('  To undo, take the lines out again.');
      } else if (apply && apply.do === 'llms_txt') {
        say('  This package can apply it. Switch on the llms option of the middleware with your text or your list of pages.');
        say('  To undo, take the option out again.');
      } else if (!line.ok && line.sample) {
        for (const row of String(line.sample).split('\n')) say('    ' + row);
      }
    }
    const fixes = lib.reportFixes(report);
    say('');
    if (fixes.robotsAllow.length || fixes.llmsTxt) {
      say('Fixes this package can apply: ' + [fixes.robotsAllow.length ? 'robots.txt lines for ' + fixes.robotsAllow.length + ' bots' : '', fixes.llmsTxt ? 'an llms.txt' : ''].filter(Boolean).join(', ') + '.');
      say('After you deploy a fix, run: npx onlinewebdirectory-site recheck');
    } else {
      say('There is no fix here that this package can apply for you.');
    }
  },

  async badge(args, store, client) {
    const result = await client.badgeCheck();
    say(BADGE_WORDS[result.badge === 'found' || result.badge === 'wait' ? result.badge : 'missing']);
  },

  async recheck(args, store, client) {
    const result = await client.recheck();
    say('Your site was checked again.');
    if (result.score !== null && result.score !== undefined) say('Score: ' + Number(result.score) + ' out of 100');
    if (result.checked_at) say('Last checked ' + day(result.checked_at) + '.');
    const site = result.site;
    if (site && site.pass !== null && site.pass !== undefined) say('Can AI agents get in? ' + (site.pass ? 'Pass' : 'Fail'));
  },
};

async function main() {
  const args = parse(process.argv.slice(2));
  const name = args.words[0];
  if (!name || name === 'help' || args.flags.help) {
    say(HELP);
    return 0;
  }
  if (name === 'version' || args.flags.version) {
    say(lib.VERSION);
    return 0;
  }
  if (!Object.prototype.hasOwnProperty.call(commands, name)) {
    process.stderr.write('Unknown command: ' + name + '\n\n' + HELP);
    return 1;
  }
  const store = lib.fileStore(typeof args.flags.file === 'string' ? args.flags.file : undefined);
  const client = lib.createClient({ store });
  try {
    await commands[name](args, store, client);
    return 0;
  } catch (error) {
    const words = error && error.message ? error.message : 'Something went wrong.';
    process.stderr.write(words + '\n');
    return 1;
  }
}

main().then((code) => {
  process.exitCode = code;
});
