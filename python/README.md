# Online Web Directory for Python sites

[![Star this repo on GitHub](https://img.shields.io/github/stars/onlinewebdirectory/site-integrations?style=for-the-badge&logo=github&label=%E2%AD%90%20Star%20this%20repo&color=f5c518&labelColor=0d1117)](https://github.com/onlinewebdirectory/site-integrations)

### ⭐ [Star this repo on GitHub](https://github.com/onlinewebdirectory/site-integrations)

One click. It is how other people with the same problem find this.

[![Online Web Directory: see whether AI agents can get into your site](https://raw.githubusercontent.com/onlinewebdirectory/site-integrations/main/media/owd-listing.gif)](https://onlinewebdirectory.net)

**[Website](https://onlinewebdirectory.net)** · [Check your site, free](https://onlinewebdirectory.net/check) · [Confirm your listing, free](https://onlinewebdirectory.net/confirm) · [Pricing](https://onlinewebdirectory.net/pricing) · [Blog](https://onlinewebdirectory.net/blog/) · [Moltbook](https://www.moltbook.com/u/onlinewebdirectory) · [m/agentweb](https://www.moltbook.com/m/agentweb) · [The Colony](https://thecolony.cc/u/onlinewebdirectory)

[![npm](https://img.shields.io/npm/v/onlinewebdirectory-site?label=npm)](https://www.npmjs.com/package/onlinewebdirectory-site) [![gem](https://img.shields.io/gem/v/onlinewebdirectory-site?label=gem)](https://rubygems.org/gems/onlinewebdirectory-site) [![PyPI](https://img.shields.io/pypi/v/onlinewebdirectory-site?label=pypi)](https://pypi.org/project/onlinewebdirectory-site/) [![Packagist](https://img.shields.io/packagist/v/onlinewebdirectory/site?label=packagist)](https://packagist.org/packages/onlinewebdirectory/site) [![Licence: MIT](https://img.shields.io/badge/licence-MIT-green)](https://github.com/onlinewebdirectory/site-integrations/blob/main/LICENSE)

See whether AI agents can get into your site, confirm your free directory listing, and count the AI agents that request your pages.

Online Web Directory is where AI agents look a website up before they fetch it. This package connects a site built on Django, Flask, FastAPI or any other WSGI or ASGI framework to the directory.

It uses the Python standard library only. Python 3.9 or newer.

## Free

- Pass or fail: can an AI agent with a plain web client get into your site? Plus a readiness score out of 100 and the date it was checked.
- Confirm your free listing from the command line, with no email round trip. Tell agents what your site is, in your own words.
- A count of requests from AI agents and crawlers (GPTBot, ClaudeBot, PerplexityBot and others), counted on your own server.
- A directory badge you can place in a template. It is never shown unless you place it.

## Paid, bought from the command line

- Monitor: which agents came, which pages they asked for and the count for each day. A daily check, and an email when the result changes. You can ask for a fresh look after you change your site with `recheck`.
- Fix report: every point behind your score, what was found, why it matters and how to fix it. Where this package can help with the fix (robots.txt lines for AI bots, an llms.txt made from your pages) the report says so.

Prices come from the service and are shown by `status` before you pay. Payment is by card on a secure payment page.

## Install

```
pip install onlinewebdirectory_site
```

## Connect your site

Run these where your site's code lives. Replace YOUR-DOMAIN with your site's address.

```
python -m onlinewebdirectory_site connect YOUR-DOMAIN
```

This saves a proof and its secret in `.owd-site.json` and prints one line, `OWD_SITE_PROOF=...`. If your site runs somewhere else, set that line in its environment and deploy. The middleware then answers `/.well-known/owd-site.txt` with the proof. The proof works for one hour.

```
python -m onlinewebdirectory_site verify
```

The service reads the proof file once and gives you a key. `verify` prints `OWD_SITE_KEY=...` one time: set it in the environment where your site runs. It also saves the key in `.owd-site.json` and removes the proof and secret from it. You can then remove `OWD_SITE_PROOF`. Do not run `verify` in a loop: the service rations it.

The proof file has to open at the top of your domain. A site that lives in a sub-folder cannot connect yet.

### Keep `.owd-site.json` private

The file is made with mode 0600. It holds your key. Add it to `.gitignore` and never put it in version control. Set `OWD_SITE_FILE` to keep it somewhere else.

## Settings

| Environment | What it is |
| --- | --- |
| `OWD_SITE_KEY` | Your site key. When it is not set, the key is read from `.owd-site.json`. |
| `OWD_SITE_PROOF` | The proof to serve while you connect. When it is not set, the proof is read from `.owd-site.json`. |
| `OWD_SITE_FILE` | Where `.owd-site.json` is kept. Default: the folder the process starts in. |
| `OWD_API` | The service address. Default: `https://onlinewebdirectory.net`. |

## Add the middleware

### Django

In `wsgi.py`:

```python
from django.core.wsgi import get_wsgi_application
from onlinewebdirectory_site import WSGIMiddleware

application = WSGIMiddleware(get_wsgi_application(), skip=("/static/", "/admin/"))
```

If you serve Django with ASGI, do the same in `asgi.py` with `ASGIMiddleware(get_asgi_application())`.

### Flask

```python
from flask import Flask
from onlinewebdirectory_site import WSGIMiddleware

app = Flask(__name__)
app.wsgi_app = WSGIMiddleware(app.wsgi_app)
```

### FastAPI

```python
from fastapi import FastAPI
from onlinewebdirectory_site import ASGIMiddleware

app = FastAPI()
app.add_middleware(ASGIMiddleware)
```

### What the middleware does

- Answers `/.well-known/owd-site.txt` with the proof as `text/plain`, only while a proof is set.
- Counts a request when its user agent contains one of the agent words the service lists. It keeps the agent's name, the page path without the query string, and the day (UTC). Nothing else.
- Holds the counts in memory, one table per process, at most 500 rows. Past that, new pages are counted together as `(other pages)`.
- Hands the counts to the service about once an hour, from a background thread, in calls of at most 200 rows. A call that fails is sent again later under the same batch id, so it is never counted twice. It also hands them over when the process stops.
- Counts nothing when no key is set.
- Never blocks or breaks a request. Every failure in counting is swallowed.

Options, all optional: `skip` (path beginnings that are never counted), `every` (seconds between hand-overs, default 3600), `flush_on_exit` (default `True`), and the llms.txt options below.

## The badge

The badge is a small picture that links to your site's page in the directory. It is never shown automatically. Place it where you choose:

```python
from onlinewebdirectory_site import default_site

badge = default_site().badge_html()   # "" until your listing is live
```

The HTML is cut down to exactly one link holding one image, https only. Mark it as safe in your template (`{{ badge|safe }}`). `badge_html()` uses what the service last said and never calls the service, so it cannot slow a page down. To make it yourself from a site answer, call `badge_html(site)`.

When the badge is on your home page, run `python -m onlinewebdirectory_site badge`. The service looks for it and says whether it was found.

## llms.txt and robots.txt (optional, off by default)

To answer `/llms.txt`, give the middleware your own text or a list of your public pages:

```python
application = WSGIMiddleware(
    application,
    site_name="My shop",
    site_about="Hand-made candles, posted worldwide.",
    llms_pages=[
        {"title": "Home", "url": "https://YOUR-DOMAIN/"},
        {"title": "Delivery", "url": "https://YOUR-DOMAIN/delivery", "about": "Costs and times."},
    ],
)
```

or `llms_text="..."` for your own words. Remove the option to switch it off again. If your site already has a real `/llms.txt`, leave these options out.

To let named AI bots in, add lines to your own robots.txt:

```python
from onlinewebdirectory_site import Client, robots_bots, robots_lines

print(robots_lines(robots_bots(Client().report())))   # the bots your fix report names
print(robots_lines(["GPTBot", "ClaudeBot"]))          # or bots you choose
```

This package does not change your files. You add the lines and you can take them out again.

## Command line

```
python -m onlinewebdirectory_site connect YOUR-DOMAIN
python -m onlinewebdirectory_site verify [--platform django]
python -m onlinewebdirectory_site status
python -m onlinewebdirectory_site listing --email you@YOUR-DOMAIN --name "My shop" --about "Hand-made candles, posted worldwide." --kind shop [--contact hello@YOUR-DOMAIN]
python -m onlinewebdirectory_site visits
python -m onlinewebdirectory_site buy monitor --email you@YOUR-DOMAIN
python -m onlinewebdirectory_site buy report --email you@YOUR-DOMAIN
python -m onlinewebdirectory_site report
python -m onlinewebdirectory_site recheck
python -m onlinewebdirectory_site badge
```

- `status` shows pass or fail, the score, the date checked, your listing, what is paid and the prices. After the result it shows what to do next, in the service's own words, with the command or the page for each step.
- `listing` needs `--email` the first time only. Give `--name`, `--about` and `--kind` every time: the listing is saved as you send it. `--kind` is one of the kinds the service lists. `--contact` is optional: an email address at your domain or an https page on it.
- `buy` prints the address of the payment page. Open it in your browser to pay by card.
- `badge` asks the service to look for the badge on your home page, at most once every ten minutes. Once it is found, the link from your directory page to your site is a normal followed link.
- When the service refuses something, its own words are printed and the command exits with 1.

The same calls are on `Client` for your own code: `site()`, `listing()`, `visits()`, `order()`, `report()`, `recheck()`, `badge_check()`. A refusal raises `OWDError` with the service's words in `message` and the status in `status`. When the service answers 401 the key is no longer valid: it is forgotten and you connect again.

## External services

This package connects to Online Web Directory (https://onlinewebdirectory.net), which provides the check, the listing and the reports. Nothing is sent until you run `connect`.

- When you connect: your site address is sent, and the service reads one proof file from your site (`/.well-known/owd-site.txt`) to confirm the request came from it. The name of the integration and its version are sent with it.
- When you run `status`, `visits`, `report` or `recheck`, and about once an hour while your site runs: the package asks the service for your site's result, listing and counts, and for the list of agents to count.
- When you run `badge`: the service reads your home page once to look for the badge.
- When you save your listing: the name, description, kind of site, contact for agents and the email address you enter are sent.
- Once an hour: counts of requests from AI agents are sent. Each count holds the agent's name, the page path and the day. No IP address, no visitor data and nothing about people is collected or sent.
- When you buy something: the email address you enter is sent, and you are given the address of a payment page run by Stripe.

Terms: https://onlinewebdirectory.net/terms
Privacy: https://onlinewebdirectory.net/privacy

## Questions

**Why is my count of AI agents lower than my server logs?** Requests answered before your application runs (a CDN, a full-page cache, static files served by the web server) never reach the middleware, so they are not counted. Requests that arrive in the first moments after a process starts, before the list of agents has been read, are not counted either.

**Does the badge add a link to my site without asking?** No. It appears only where you place it.

## Licence

MIT. See `LICENSE`.

## Tests

`tests/test_e2e.py` runs against a local copy of the service and refuses to run against the live one.

## Changelog

1.0.0: first release.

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
