# Online Web Directory for PHP sites

[![Star this repo on GitHub](https://img.shields.io/github/stars/onlinewebdirectory/site-integrations?style=for-the-badge&logo=github&label=%E2%AD%90%20Star%20this%20repo&color=f5c518&labelColor=0d1117)](https://github.com/onlinewebdirectory/site-integrations)

### ⭐ [Star this repo on GitHub](https://github.com/onlinewebdirectory/site-integrations)

One click. It is how other people with the same problem find this.

[![Online Web Directory: see whether AI agents can get into your site](https://raw.githubusercontent.com/onlinewebdirectory/site-integrations/main/media/owd-listing.gif)](https://onlinewebdirectory.net)

**[Website](https://onlinewebdirectory.net)** · [Check your site, free](https://onlinewebdirectory.net/check) · [Confirm your listing, free](https://onlinewebdirectory.net/confirm) · [Pricing](https://onlinewebdirectory.net/pricing) · [Blog](https://onlinewebdirectory.net/blog/) · [Moltbook](https://www.moltbook.com/u/onlinewebdirectory) · [m/agentweb](https://www.moltbook.com/m/agentweb) · [The Colony](https://thecolony.cc/u/onlinewebdirectory)

[![npm](https://img.shields.io/npm/v/onlinewebdirectory-site?label=npm)](https://www.npmjs.com/package/onlinewebdirectory-site) [![gem](https://img.shields.io/gem/v/onlinewebdirectory-site?label=gem)](https://rubygems.org/gems/onlinewebdirectory-site) [![PyPI](https://img.shields.io/pypi/v/onlinewebdirectory-site?label=pypi)](https://pypi.org/project/onlinewebdirectory-site/) [![Packagist](https://img.shields.io/packagist/v/onlinewebdirectory/site?label=packagist)](https://packagist.org/packages/onlinewebdirectory/site) [![Licence: MIT](https://img.shields.io/badge/licence-MIT-green)](https://github.com/onlinewebdirectory/site-integrations/blob/main/LICENSE)

See whether AI agents can get into your site, confirm your free directory listing, and count the AI agents that request your pages.

Online Web Directory is where AI agents look a website up before they fetch it. This package connects a site built on Laravel, another framework or plain PHP to the directory. (For WordPress, use the Online Web Directory plugin.)

It has no dependencies. PHP 7.4 or newer with `ext-json`. Calls to the service use `ext-curl` when it is there and PHP streams when it is not.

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
composer require onlinewebdirectory/site
```

Without Composer: copy the package into your site and `require 'path/to/onlinewebdirectory-site/autoload.php';`.

## Connect your site

Run these where your site's code lives. Replace YOUR-DOMAIN with your site's address. With Composer the command is `vendor/bin/owd-site`; from a copy of the package it is `php bin/owd-site`.

```
php bin/owd-site connect YOUR-DOMAIN
```

This saves a proof and its secret in `.owd-site.json` and prints one line, `OWD_SITE_PROOF=...`. If your site runs somewhere else, set that line in its environment and deploy. The package then answers `/.well-known/owd-site.txt` with the proof. The proof works for one hour.

```
php bin/owd-site verify
```

The service reads the proof file once and gives you a key. `verify` prints `OWD_SITE_KEY=...` one time: set it in the environment where your site runs. It also saves the key in `.owd-site.json` and removes the proof and secret from it. You can then remove `OWD_SITE_PROOF`. Do not run `verify` in a loop: the service rations it.

The proof file has to open at the top of your domain. A site that lives in a sub-folder cannot connect yet. Your web server must hand requests for files that do not exist to PHP (the usual front controller rule), or the proof address will not reach the package.

### Keep `.owd-site.json` private

The file is made with mode 0600. It holds your key. Add it to `.gitignore`, never put it in version control, and keep it outside the folder your web server serves. Set `OWD_SITE_FILE` to choose where it lives.

## Settings

| Environment | Option | What it is |
| --- | --- | --- |
| `OWD_SITE_KEY` | `key` | Your site key. When neither is set, the key is read from `.owd-site.json`. |
| `OWD_SITE_PROOF` | `proof` | The proof to serve while you connect. When neither is set, the proof is read from `.owd-site.json`. |
| `OWD_SITE_FILE` | `file` | Where `.owd-site.json` is kept. Default for the command line tool: the working folder. During a web request there is no default: set this, or set `OWD_SITE_KEY`. Always a place outside the folder your web server hands out. |
| `OWD_SITE_DIR` | `dir` | A writable folder for the counts. Default: `sys_get_temp_dir()`. |
| `OWD_API` | `api` | The service address. Default: `https://onlinewebdirectory.net`. |

Options are passed to `new Site([...])` and win over the environment.

## Add it to your site

Everything goes through one call:

```php
$answer = $site->handle($method, $path, $userAgent);
```

It returns `['status' => 200, 'headers' => [...], 'body' => '...']` when the package answers the request (the proof file, or `/llms.txt` when you switch it on) and `null` otherwise. A request that is not answered is counted if an AI agent made it.

### Plain PHP

In your front controller, before anything else:

```php
require __DIR__ . '/../vendor/autoload.php';

(new OnlineWebDirectory\Site\Site())->run();
```

`run()` reads the current request, sends the answer and stops when the request is one of ours, and returns otherwise. If your site has no front controller, put those two lines in a file and name it in `auto_prepend_file` in `php.ini` or `.user.ini`.

### Laravel

Make `app/Http/Middleware/OnlineWebDirectory.php`:

```php
namespace App\Http\Middleware;

use OnlineWebDirectory\Site\Site;

class OnlineWebDirectory
{
    public function handle($request, \Closure $next)
    {
        $site = app(Site::class);
        $answer = $site->handle($request->method(), $request->getPathInfo(), (string) $request->userAgent());

        return $answer ? response($answer['body'], $answer['status'])->withHeaders($answer['headers']) : $next($request);
    }
}
```

Register the site once in `AppServiceProvider::register()` and add the middleware to the global stack (`$middleware->prepend(...)` in `bootstrap/app.php`, or `$middleware` in `app/Http/Kernel.php` on older versions):

```php
$this->app->singleton(\OnlineWebDirectory\Site\Site::class, fn () => new \OnlineWebDirectory\Site\Site([
    'key' => config('services.owd.key'),
    'proof' => config('services.owd.proof'),
    'dir' => storage_path('framework/cache'),
]));
```

with `'owd' => ['key' => env('OWD_SITE_KEY'), 'proof' => env('OWD_SITE_PROOF')]` in `config/services.php`. Passing the values through `config()` keeps them working when the configuration is cached.

### PSR-15

The package does not ship a PSR-15 class, because that would need the PSR interfaces to load. The adapter is short. Give it your PSR-17 factories:

```php
use Psr\Http\Message\{ResponseFactoryInterface, ResponseInterface, ServerRequestInterface, StreamFactoryInterface};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface};

final class OnlineWebDirectoryMiddleware implements MiddlewareInterface
{
    private $site;
    private $responses;
    private $streams;

    public function __construct(\OnlineWebDirectory\Site\Site $site, ResponseFactoryInterface $responses, StreamFactoryInterface $streams)
    {
        $this->site = $site;
        $this->responses = $responses;
        $this->streams = $streams;
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $answer = $this->site->handle($request->getMethod(), $request->getUri()->getPath(), $request->getHeaderLine('User-Agent'));
        if ($answer === null) {
            return $handler->handle($request);
        }
        $response = $this->responses->createResponse($answer['status'])->withBody($this->streams->createStream($answer['body']));
        foreach ($answer['headers'] as $name => $value) {
            $response = $response->withHeader($name, $value);
        }
        return $response;
    }
}
```

### What it does on each request

- Answers `/.well-known/owd-site.txt` with the proof as `text/plain`, only while a proof is set.
- Counts a request when its user agent contains one of the agent words the service lists. It keeps the agent's name, the page path without the query string, and the day (UTC). Nothing else.
- PHP has no long-lived process, so the counts are kept in a small private file (mode 0600) in the writable folder, changed under a file lock. At most 500 rows. Past that, new pages are counted together as `(other pages)`.
- Hands the counts to the service once they are an hour old, in calls of at most 200 rows. A call that fails is sent again later under the same batch id, so it is never counted twice.
- Counts nothing when no key is set.
- Never blocks or breaks a request. Every failure in counting is swallowed.

### Handing the counts over: web request or cron

By default the request that notices the counts are an hour old hands them over after it has sent its answer (with `fastcgi_finish_request()` under PHP-FPM, so the visitor does not wait). On servers without that function the hand-over runs at the end of that one request, with a five second limit.

If you would rather no web request ever calls the service, pass `'background' => false` and run this from cron once an hour:

```
0 * * * * cd /path/to/your/site && php vendor/bin/owd-site flush
```

`flush` also refreshes the list of agents to count. Cron must see the same `OWD_SITE_KEY` (or `.owd-site.json`) and the same `OWD_SITE_DIR` as your site.

Other options: `skip` (path beginnings that are never counted, such as `['/admin/']`) and the llms.txt options below.

## The badge

The badge is a small picture that links to your site's page in the directory. It is never shown automatically. Place it where you choose:

```php
echo $site->badgeHtml();   // '' until your listing is live
```

The HTML is cut down to exactly one link holding one image, https only, so it is safe to print as it is (in Blade: `{!! $site->badgeHtml() !!}`). `badgeHtml()` uses what the service last said and never calls the service, so it cannot slow a page down. To make it yourself from a site answer, call `OnlineWebDirectory\Site\Badge::html($site)`.

When the badge is on your home page, run `php bin/owd-site badge`. The service looks for it and says whether it was found.

## llms.txt and robots.txt (optional, off by default)

To answer `/llms.txt`, give the site your own text or a list of your public pages:

```php
$site = new OnlineWebDirectory\Site\Site([
    'site_name' => 'My shop',
    'site_about' => 'Hand-made candles, posted worldwide.',
    'llms_pages' => [
        ['title' => 'Home', 'url' => 'https://YOUR-DOMAIN/'],
        ['title' => 'Delivery', 'url' => 'https://YOUR-DOMAIN/delivery', 'about' => 'Costs and times.'],
    ],
]);
```

or `'llms_text' => '...'` for your own words. Remove the option to switch it off again. If your site already has a real `llms.txt` file, your web server serves that file and the package is never asked.

To let named AI bots in, add lines to your own robots.txt:

```php
use OnlineWebDirectory\Site\Files;

echo Files::robotsLines(Files::robotsBots($site->client->report()));   // the bots your fix report names
echo Files::robotsLines(['GPTBot', 'ClaudeBot']);                      // or bots you choose
```

This package does not change your files. You add the lines and you can take them out again.

## Command line

```
php bin/owd-site connect YOUR-DOMAIN
php bin/owd-site verify [--platform laravel]
php bin/owd-site status
php bin/owd-site listing --email you@YOUR-DOMAIN --name "My shop" --about "Hand-made candles, posted worldwide." --kind shop [--contact hello@YOUR-DOMAIN]
php bin/owd-site visits
php bin/owd-site buy monitor --email you@YOUR-DOMAIN
php bin/owd-site buy report --email you@YOUR-DOMAIN
php bin/owd-site report
php bin/owd-site recheck
php bin/owd-site badge
php bin/owd-site flush
```

- `status` shows pass or fail, the score, the date checked, your listing, what is paid and the prices. After the result it shows what to do next, in the service's own words, with the command or the page for each step.
- `listing` needs `--email` the first time only. Give `--name`, `--about` and `--kind` every time: the listing is saved as you send it. `--kind` is one of the kinds the service lists. `--contact` is optional: an email address at your domain or an https page on it.
- `buy` prints the address of the payment page. Open it in your browser to pay by card.
- `badge` asks the service to look for the badge on your home page, at most once every ten minutes. Once it is found, the link from your directory page to your site is a normal followed link.
- When the service refuses something, its own words are printed and the command exits with 1.
- `--file PATH` and `--dir PATH` choose the private file and the writable folder.

The same calls are on `OnlineWebDirectory\Site\Client` (`$site->client`) for your own code: `site()`, `listing()`, `visits()`, `order()`, `report()`, `recheck()`, `badgeCheck()`. A refusal throws `OwdException` with the service's words in `getMessage()` and the status in `getStatus()`. When the service answers 401 the key is no longer valid: it is forgotten and you connect again.

## External services

This package connects to Online Web Directory (https://onlinewebdirectory.net), which provides the check, the listing and the reports. Nothing is sent until you run `connect`.

- When you connect: your site address is sent, and the service reads one proof file from your site (`/.well-known/owd-site.txt`) to confirm the request came from it. The name of the integration and its version are sent with it.
- When you run `status`, `visits`, `report`, `recheck` or `flush`, and about once an hour while your site has requests from AI agents: the package asks the service for your site's result, listing and counts, and for the list of agents to count.
- When you run `badge`: the service reads your home page once to look for the badge.
- When you save your listing: the name, description, kind of site, contact for agents and the email address you enter are sent.
- Once an hour: counts of requests from AI agents are sent. Each count holds the agent's name, the page path and the day. No IP address, no visitor data and nothing about people is collected or sent.
- When you buy something: the email address you enter is sent, and you are given the address of a payment page run by Stripe.

Terms: https://onlinewebdirectory.net/terms
Privacy: https://onlinewebdirectory.net/privacy

## Questions

**Why is my count of AI agents lower than my server logs?** Requests answered before PHP runs (a CDN, a full-page cache, static files served by the web server) never reach the package, so they are not counted. Requests that arrive before the list of agents has been read for the first time are not counted either.

**Does the badge add a link to my site without asking?** No. It appears only where you place it.

## Licence

MIT. See `LICENSE`.

## Tests

`tests/e2e.php` runs against a local copy of the service and refuses to run against the live one.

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
