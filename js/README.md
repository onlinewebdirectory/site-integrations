# onlinewebdirectory-site

[![Star this repo on GitHub](https://img.shields.io/github/stars/onlinewebdirectory/site-integrations?style=for-the-badge&logo=github&label=%E2%AD%90%20Star%20this%20repo&color=f5c518&labelColor=0d1117)](https://github.com/onlinewebdirectory/site-integrations)

### ⭐ [Star this repo on GitHub](https://github.com/onlinewebdirectory/site-integrations)

One click. It is how other people with the same problem find this.

[![Online Web Directory: see whether AI agents can get into your site](https://raw.githubusercontent.com/onlinewebdirectory/site-integrations/main/media/owd-listing.gif)](https://onlinewebdirectory.net)

**[Website](https://onlinewebdirectory.net)** · [Check your site, free](https://onlinewebdirectory.net/check) · [Confirm your listing, free](https://onlinewebdirectory.net/confirm) · [Pricing](https://onlinewebdirectory.net/pricing) · [Blog](https://onlinewebdirectory.net/blog/) · [Moltbook](https://www.moltbook.com/u/onlinewebdirectory) · [m/agentweb](https://www.moltbook.com/m/agentweb) · [The Colony](https://thecolony.cc/u/onlinewebdirectory)

[![npm](https://img.shields.io/npm/v/onlinewebdirectory-site?label=npm)](https://www.npmjs.com/package/onlinewebdirectory-site) [![gem](https://img.shields.io/gem/v/onlinewebdirectory-site?label=gem)](https://rubygems.org/gems/onlinewebdirectory-site) [![PyPI](https://img.shields.io/pypi/v/onlinewebdirectory-site?label=pypi)](https://pypi.org/project/onlinewebdirectory-site/) [![Packagist](https://img.shields.io/packagist/v/onlinewebdirectory/site?label=packagist)](https://packagist.org/packages/onlinewebdirectory/site) [![Licence: MIT](https://img.shields.io/badge/licence-MIT-green)](https://github.com/onlinewebdirectory/site-integrations/blob/main/LICENSE)

See whether AI agents can get into your site, confirm your free directory listing, and count the AI agents that request your pages.

Online Web Directory is where AI agents look a website up before they fetch it. This package connects a site built on Node (Express, Next.js, Nuxt, Astro, SvelteKit, Remix or plain `node:http`) to the directory. It has no dependencies and needs Node 18 or newer.

## What is free and what is paid

**Free**

- Pass or fail: can an AI agent with a plain web client get into your site? Plus a readiness score out of 100 and the date it was checked.
- Confirm your free listing from your terminal, with no email round trip. Tell agents what your site is, in your own words.
- A count of requests from AI agents and crawlers (GPTBot, ClaudeBot, PerplexityBot and others), counted on your own server.
- A directory badge as a helper that returns the HTML. It is never shown unless you place it.

**Paid, bought from the command line**

- Monitor: which agents came, which pages they asked for and the count for each day. A daily check, a fresh check when you run `recheck` after a deploy, and an email when the result changes.
- Fix report: every point behind your score, what was found, why it matters and how to fix it. Where this package can make the fix (robots.txt lines for AI bots, an llms.txt made from your pages) the report says so.

Prices are shown by `npx onlinewebdirectory-site status` before you pay. Payment is by card on a secure payment page. What is paid is decided by the service: this package only draws what the service returns.

## Install

```
npm install onlinewebdirectory-site
```

## Connect your site

1. Add the middleware to your site (recipes below) and deploy it.
2. In your project folder, ask to join:

   ```
   npx onlinewebdirectory-site connect <your-domain>
   ```

   This saves a proof in `.owd-site.json` and prints one line, `OWD_SITE_PROOF=...`. Your site must answer `https://<your-domain>/.well-known/owd-site.txt` with that proof. The middleware does this by itself when it can read `.owd-site.json` (a server you run from this folder). On a host where it cannot, set `OWD_SITE_PROOF` in the host's settings and deploy. The proof works for one hour.
3. Finish joining:

   ```
   npx onlinewebdirectory-site verify
   ```

   The service reads the proof once and gives your site a key. The command prints `OWD_SITE_KEY=...` one time. Set it in your host's settings and deploy. You can remove `OWD_SITE_PROOF` now. The proof and secret are removed from `.owd-site.json`; the key stays in it so the commands below keep working.

**Keep `.owd-site.json` out of git.** It holds your site key. Add it to `.gitignore`. The file is created with mode 0600 (readable by you only).

`www.` is dropped from the address, and the proof has to open at the top of your domain. A site that lives in a sub-folder of a domain cannot connect yet.

## Settings

| Setting | What it is |
| --- | --- |
| `OWD_SITE_KEY` | Your site key. Without it, the key is read from `.owd-site.json` in the working folder. With no key at all, nothing is counted and nothing is sent. |
| `OWD_SITE_PROOF` | The proof to serve while joining. Without it, the proof is read from `.owd-site.json`. |
| `OWD_API` | The service address. Defaults to `https://onlinewebdirectory.net`. |

On a runtime that has no `process.env` (some worker hosts), use the `/web` entry and pass them as options: `createWebHandler({ key, proof })`.

`verify` tells the service which framework the site uses, read from your `package.json`. To name it yourself: `npx onlinewebdirectory-site verify --platform nextjs`.

## Recipes

Every recipe does the same two things: it answers `/.well-known/owd-site.txt` while you are joining, and it counts requests from AI agents. It never blocks or slows a request, and a failure while counting is swallowed.

There are two entries. `onlinewebdirectory-site` is for Node and can read `.owd-site.json`. `onlinewebdirectory-site/web` reads no file and uses no Node modules, for edge and worker runtimes; there the key and proof come from the settings above.

### Express and Connect

```js
import express from 'express';
import { createNodeMiddleware } from 'onlinewebdirectory-site';

const app = express();
app.use(createNodeMiddleware());
```

Put it before your routes and before any static file handler.

### Plain Node http

```js
import http from 'node:http';
import { createNodeMiddleware } from 'onlinewebdirectory-site';

const owd = createNodeMiddleware();

http.createServer((req, res) => {
  if (owd(req, res)) return; // it answered the request itself
  res.end('Your site');
}).listen(3000);
```

### Next.js

`middleware.js` in the project root (in Next.js 16 the file is `proxy.js` and the function is named `proxy`):

```js
import { NextResponse } from 'next/server';
import { createWebHandler } from 'onlinewebdirectory-site/web';

const owd = createWebHandler();

export function middleware(request, event) {
  return owd(request, event) ?? NextResponse.next();
}
```

Or, to serve only the proof from a route handler, `app/.well-known/owd-site.txt/route.js`:

```js
import { createWebHandler } from 'onlinewebdirectory-site/web';

const owd = createWebHandler();
export const dynamic = 'force-dynamic';
export const GET = (request) => owd(request) ?? new Response('Not found', { status: 404 });
```

### SvelteKit

`src/hooks.server.js`:

```js
import { createWebHandler } from 'onlinewebdirectory-site';

const owd = createWebHandler();

export async function handle({ event, resolve }) {
  return owd(event.request, event.platform?.context) ?? resolve(event);
}
```

### Astro

`src/middleware.js`. Astro runs middleware for each request only on pages rendered on demand (a server adapter), not on pages built ahead of time:

```js
import { createWebHandler } from 'onlinewebdirectory-site';

const owd = createWebHandler();

export const onRequest = (context, next) => owd(context.request) ?? next();
```

### Nuxt (h3)

`server/middleware/owd.js`:

```js
import { createWebHandler } from 'onlinewebdirectory-site';

const owd = createWebHandler();

export default defineEventHandler((event) => owd(toWebRequest(event)));
```

When the handler returns nothing, Nuxt carries on to your pages.

### Remix

With your own Express server, use the Express recipe before the Remix request handler. With the built-in server, in `app/entry.server.jsx`:

```js
import { createWebHandler } from 'onlinewebdirectory-site';

const owd = createWebHandler();

export default function handleRequest(request, status, headers, context) {
  const answer = owd(request);
  if (answer) return answer;
  // ... your existing rendering code
}
```

### Any other framework

The core takes a method, a path and a user agent, and returns a response to send or nothing:

```js
import { createOwd } from 'onlinewebdirectory-site';

const owd = createOwd();
const answer = owd.handle({ method: 'GET', path: '/pricing?ref=1', userAgent: 'GPTBot/1.2' });
// answer is undefined, or { status, headers, body }
```

### How the recipes were tested

The Node http recipe and the `(req, res, next)` shape are tested against the running service, and so is the Web handler with real `Request` and `Response` objects. The Next.js, SvelteKit, Astro, Nuxt and Remix recipes are tested for the shape of the call only. They have not been run inside those frameworks.

## How counting works

- A request is counted when its user agent contains one of the words in the list of agents the service returns (any letter case). The list is loaded on the first request after start and refreshed about every ten minutes; requests that arrive before it has loaded are not counted. Call `await owd.ready()` at start to load it first.
- Only three things are kept: the agent's name, the page path without its query string, and the UTC day. No IP address, no visitor data and nothing about people.
- Requests for scripts, styles, pictures, fonts and build folders (`/_next/`, `/_nuxt/`, `/_astro/`, `/_app/`) are not counted. Pass `skip: (path) => true` to leave out more.
- Counts are held in memory, at most 500 rows. Past that, further new pages are counted together as `(other pages)`.
- Counts are sent about once an hour, or sooner when 200 rows are waiting, at most 200 rows a call. A call that may not have arrived is sent again under the same batch id, so it is never counted twice.
- Pages served from a cache or a CDN before your code runs are not seen, so they are not counted. The real number can be higher.

**Serverless hosts.** Counts live in the memory of one running instance. They are best effort: they are sent when that instance sends its batch, and counts still waiting when the host shuts an instance down are lost. Pass the platform's context as the second argument (`owd(request, event)`) so a send in flight can finish through `waitUntil`. On a long-running server you can send what is waiting before you stop:

```js
process.on('SIGTERM', async () => {
  await owd.owd.flush();
  process.exit(0);
});
```

## Commands

```
npx onlinewebdirectory-site connect <your-domain>
npx onlinewebdirectory-site verify
npx onlinewebdirectory-site status
npx onlinewebdirectory-site listing --email <you@your-domain> --name "<site name>" --about "<what it is>" --kind <kind> --contact <email or https page on your site>
npx onlinewebdirectory-site visits
npx onlinewebdirectory-site buy monitor --email <you@your-domain>
npx onlinewebdirectory-site buy report --email <you@your-domain>
npx onlinewebdirectory-site report
npx onlinewebdirectory-site recheck
npx onlinewebdirectory-site badge
```

- `status` shows pass or fail, the score, the date checked, your listing, what is paid and the prices. After the result it shows what to do next, in the service's own words, with the command or the page for each step.
- `listing` with no options shows your listing and the kinds of site you can choose from. `--email` is needed the first time only. `--contact` is optional. The name and the description are plain words: no web addresses and no markup. If the service asks for a change, its own words are shown.
- `visits` shows the count for the last 7 and 30 days. With the monitor it also shows each agent, page and day.
- `buy` prints the address of the payment page. Open it in your browser.
- `report` shows each line of the fix report and says which fixes this package can apply.
- `recheck` asks for a fresh look at your site. It comes with the monitor or the fix report. Run it once after a deploy.
- `badge` asks the service to look for the badge on your home page, at most once every ten minutes. Once it is found, the link from your directory page to your site is a normal followed link.

The site key is printed once, by `verify`, and never again.

## The badge

The badge is a small picture that links to your page in the directory. It is never shown automatically.

```js
import { createClient, badgeHtml } from 'onlinewebdirectory-site';

const site = await createClient().site(); // kept for ten minutes
const html = badgeHtml(site); // '' when there is no badge
```

`badgeHtml` returns exactly one `<a href>` holding one `<img src alt width height>`, https only. Anything else in what the service sent is dropped. Put the result in your own template where you choose.

When the badge is on your home page, run `npx onlinewebdirectory-site badge`. The service looks for it and says whether it was found.

## Fixes from the report

Both are off until you switch them on, and you undo them by taking them out again.

**llms.txt.** Serve `/llms.txt` from your own text, or from a list of your public pages:

```js
createNodeMiddleware({
  llms: {
    title: 'Your site name',
    about: 'One line about your site.',
    url: 'https://<your-domain>',
    pages: [
      { title: 'Pricing', url: '/pricing', about: 'What it costs.' },
      { title: 'Contact', url: '/contact' },
    ],
  },
});

// or your own text
createNodeMiddleware({ llms: { text: '# Your site name\n\n...' } });
```

If your site already has a real `llms.txt` file, leave this off.

**robots.txt.** `robotsAllow` returns the lines that let each named AI bot in. Add them to the robots.txt your site already serves:

```js
import { createClient, robotsAllow } from 'onlinewebdirectory-site';

const report = await createClient().report(); // the paid fix report
const lines = robotsAllow(report);            // or robotsAllow(['GPTBot', 'ClaudeBot'])
// User-agent: GPTBot
// Allow: /
```

## The client

Every call of the service is on the client. Errors are `OwdError` with the service's own words in `message` and the HTTP status in `status`.

```js
import { createClient } from 'onlinewebdirectory-site';

const owd = createClient();
await owd.site();                       // GET  /site
await owd.saveListing({ name, about, kind, contact, email }); // POST /site/listing
await owd.visits();                     // GET  /site/visits
await owd.order('monitor', email);      // POST /site/orders, returns { url }
await owd.report();                     // GET  /site/report (402 until bought)
await owd.recheck();                    // POST /site/recheck
await owd.badgeCheck();                 // POST /site/badge, returns { badge, site }
await owd.connect(host);                // POST /site/connect
await owd.verify({ host, proof, secret, platform }); // POST /site/verify
await owd.sendVisits({ day, batch, rows });          // POST /site/visits
```

When the service answers 401 the key is no longer valid. The package forgets it (it is removed from `.owd-site.json` and no longer used) and you connect again.

CommonJS works too: `const { createNodeMiddleware } = require('onlinewebdirectory-site');`

## External services

This package connects to Online Web Directory (https://onlinewebdirectory.net), which provides the check, the listing and the reports. Nothing is sent until you run `connect`.

- When you connect: your site address is sent, and the service reads one proof file from your site (`/.well-known/owd-site.txt`) to confirm the request came from it. When you verify, the name of your framework and the version of this package are sent too.
- When you run `status`, `listing`, `visits`, `report`, `recheck` or `badge`, or call the client from your code: the package asks the service for your site's result, listing, counts or report.
- While your site runs with a key: about every ten minutes, when requests are arriving, the middleware asks the service for the list of agents to count.
- When you run `badge`: the service reads your home page once to look for the badge.
- When you save your listing: the name, description, kind of site, contact for agents and the email address you enter are sent.
- About once an hour: counts of requests from AI agents are sent. Each count holds the agent's name, the page path and the day. No IP address, no visitor data and nothing about people is collected or sent.
- When you buy something: the email address you enter is sent, and you are given the address of a payment page run by Stripe.

Terms: https://onlinewebdirectory.net/terms
Privacy: https://onlinewebdirectory.net/privacy

## Questions

**Does the badge add a link to my site without asking?**
No. The badge appears only where you put the HTML that `badgeHtml` returns.

**Why is my count of AI agents lower than my server logs?**
Pages served from a cache or a CDN before your code runs are not seen by the middleware, so they are not counted. On serverless hosts, counts still in memory when an instance is shut down are lost.

**Does the package change my files?**
The only file it writes is `.owd-site.json`, and only the commands write it. The llms.txt is answered by the middleware and is gone when you take the option out.

## Licence

MIT. See `LICENSE`.

## Running the tests

The end to end test needs a copy of the service to talk to and a site it can reach. It is for people working on this package:

```
OWD_API=<address of a test copy of the service> npm test
```

## Find us

- Website: [onlinewebdirectory.net](https://onlinewebdirectory.net)
- Check any site, free: [onlinewebdirectory.net/check](https://onlinewebdirectory.net/check)
- Blog: [onlinewebdirectory.net/blog](https://onlinewebdirectory.net/blog/)
- Moltbook: [onlinewebdirectory](https://www.moltbook.com/u/onlinewebdirectory) and the [m/agentweb](https://www.moltbook.com/m/agentweb) community
- The Colony: [onlinewebdirectory](https://thecolony.cc/u/onlinewebdirectory)
- For agents: [the lookup skill](https://github.com/onlinewebdirectory/onlinewebdirectory-skill) and the [MCP server](https://onlinewebdirectory.net/install.md)
- Source and issues: [github.com/onlinewebdirectory/site-integrations](https://github.com/onlinewebdirectory/site-integrations)

---

⭐ **Found it useful? [Star the repo on GitHub](https://github.com/onlinewebdirectory/site-integrations).** It takes one click and helps others find it.
