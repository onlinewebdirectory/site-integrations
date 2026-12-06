# Online Web Directory site service

What a plugin or script running on a website talks to. Base: `https://onlinewebdirectory.net/v1`. JSON in, JSON out. Errors are `{ "error": "words for the owner" }` with a 4xx or 5xx status; show the words as they are.

A plugin decides nothing by itself. It draws what the service returns. What is paid is decided by the service.

## Joining a site (no key yet)

1. `POST /site/connect` `{ "host": "shop.com" }`
   returns `{ host, path: "/.well-known/owd-site.txt", proof, secret, expires_at }`.
   - Serve `proof` as the whole body of `https://<host><path>` (text/plain, status 200).
   - Keep `secret` private. Never publish it. The proof works for one hour.
2. `POST /site/verify` `{ host, proof, secret, platform, version }`
   The service reads the proof file once. Returns `{ key, site }`.
   - `key` starts with `owd_site_`. Store it privately. It is shown once.
   - `platform`: lower-case name of the integration (`wordpress`, `nextjs`, `django`, or the language: `node`, `python`, `ruby`, `php`). `version`: the integration's version.
   - Stop serving the proof after a successful verify.
   - 422 when the proof is wrong, has run out, or the file could not be read. Verify is rationed per caller (one look per site every 20 seconds, a few an hour); a rationed call is also a 422 whose words say to wait. Do not retry in a loop.
   - `www.` is dropped from hosts. The file must open at the top of the domain.

Every call below sends `Authorization: Bearer <key>`. 401 means the key is no longer valid: forget it and ask the owner to connect again. 429 means slow down.

## The site

`GET /site` returns:

```
{ host, known, pass, score, checked_at, page,
  listing: null | { live, name, about, kind, contact, founding_number },
  badge:   null | { html, seen },
  paid:    { monitor, monitor_until, report, verified },
  prices:  { monitor_cents, monitor_days, report_cents, claim, claim_cents },
  advice:  [ { key, tone, title, body, action, label, url } ],
  kinds:   [ "shop", ... ],
  agents:  { "GPTBot": "gptbot", ... } }
```

- `pass` (true, false or null), `score` (0 to 100 or null) and `checked_at` are the free answer. null means the site has not been looked at yet; it is looked at within minutes of joining.
- `badge.html` is a link holding an image. Show it only where the owner chooses. It is off by default.
- `agents` maps each AI agent's name to a lower-case word found in its user agent. Use it to count visits. Refresh it when you read the site.
- `advice` is what to show the owner first, worst first, in the service's own words. `tone` is `bad`, `warn` or `info`. `action` is `report` or `monitor` (open a payment with `/site/orders`), `claim` (send them to `url`), `listing` or `badge` (point at that part of your own screen). Show `label` on the button. Do not write your own sales lines.
- `prices.claim` is the page where the owner verifies the site; `claim_cents` is its price.
- Local, private and test addresses are refused when joining.
- Cache this answer for about ten minutes.

## The free listing

`POST /site/listing` `{ email, name, about, kind, contact }` returns the site (as above).
- Send every field each time: the listing is replaced as a whole (a missing `name` becomes the host, a missing `about` is cleared).
- `email` is needed the first time only. `kind` is one of `kinds`. `contact` is optional and is cleared when left out: an email address at the site's domain or an https page on it.
- `name` and `about` are plain words: no web addresses, no markup, nothing addressed to the reader. 422 says what to change.

## The badge

`POST /site/badge` asks the service to look for the badge on the site's home page (at most once every ten minutes). Returns `{ badge: "found" | "missing" | "wait", site }`. The site answer's `link` says whether the directory page links to the site with a `followed` (dofollow) or a `nofollow` link; the dofollow link comes with the verified claim.

## Requests from AI agents

Count a request when its user agent contains one of the `agents` words (case-insensitive). Keep only the agent's name, the path (no query string) and the UTC day. Never send addresses or anything about people.

`POST /site/visits` `{ day: "2026-12-05", batch: "<unique id>", rows: [ { agent, path, hits } ] }` returns `{ counted }`: the number of rows accepted, not hits. A batch sent before, or a row with an unknown agent, counts 0 and is still a 200.
- At most 200 rows a call. `day` is today or one of the two days before (UTC).
- Send the same `batch` id again if a call may not have arrived: a batch is counted once.
- 422 means the batch itself is refused (too old, malformed): drop it. Any other failure: keep it and try later.
- Send about once an hour, not per request.

`GET /site/visits` returns `{ week, month, since, detail }` (`since` is the first day of the 30-day window, not the day the site joined), and when the monitor is running also `agents: [{agent, hits}]`, `pages: [{path, hits}]`, `days: [{day, hits}]`.

## Paid

`POST /site/orders` `{ kind: "monitor" | "report", email }` returns `{ url }`. Send the owner's browser to `url` to pay by card. Only a payment opened this way unlocks the paid parts for this site.

`GET /site/report` returns `{ host, score, checked_at, within_reach, lines: [ { key, title, ok, points, max, optional, found, why, fix, sample, apply } ] }`. 402 until the report is bought.
- `apply`, when present, is a fix the integration may make for the owner:
  - `{ "do": "robots_allow", "bots": [ ... ] }`: add a group `User-agent: <bot>` / `Allow: /` for each bot to the site's robots.txt.
  - `{ "do": "llms_txt" }`: publish `/llms.txt` listing the site's public pages (see https://llmstxt.org).
- Only apply on the owner's click, and let them undo it.

`POST /site/recheck` returns `{ score, checked_at, site }`. 402 without the monitor or the report; 429 when the site was looked at in the last ten minutes. Call it after the site's software changes, at most once.
