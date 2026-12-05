# Online Web Directory: site integrations

[Online Web Directory](https://onlinewebdirectory.net) is where AI agents look a website up before they fetch it. These packages connect your own site to the directory.

| Your site runs on | Package | Folder |
| --- | --- | --- |
| Node: Express, Next.js, Nuxt, Astro, SvelteKit, Remix | `onlinewebdirectory-site` (npm) | [js](js) |
| Python: Django, Flask, FastAPI | `onlinewebdirectory-site` (PyPI) | [python](python) |
| Ruby: Rails, Sinatra | `onlinewebdirectory-site` (gem) | [ruby](ruby) |
| PHP: Laravel, plain PHP | `onlinewebdirectory/site` (Composer) | [php](php) |

Each folder has its own README with install steps.

## What you get

Free:

- Pass or fail: can an AI agent with a plain web client get into your site? Plus a readiness score out of 100 and the date it was checked.
- Confirm your free listing from your own site, and tell agents what the site is in your own words.
- A count of requests from AI agents and crawlers, counted on your own server.
- A directory badge you can place where you choose. It is never shown automatically.

Paid, bought from the command line tool:

- Monitor: which agents came, which pages they asked for and the count for each day, a daily check, and an email when the result changes.
- Fix report: every point behind your score, what was found, why it matters and how to fix it.

Prices are shown before you pay.

## How it works

1. `connect` asks the directory for a proof.
2. Your site serves that proof at `/.well-known/owd-site.txt`.
3. `verify` asks the directory to read it, and your site is given a key.

Only whoever runs a site can serve that file, which is how the directory knows the request came from the site itself. The full contract is in [API.md](API.md).

## What is sent

Nothing is sent until you connect. After that: your site address, the listing details you enter, and counts of requests from AI agents (the agent's name, the page path and the day). No IP address and nothing about people is collected or sent. See each package's README for the full list.

Terms: https://onlinewebdirectory.net/terms
Privacy: https://onlinewebdirectory.net/privacy

## Licence

MIT.
