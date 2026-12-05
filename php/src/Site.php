<?php

namespace OnlineWebDirectory\Site;

/**
 * One site: the client, the counter and the few files this package answers for.
 * Framework-neutral: give `handle` the method, path and user agent of a request
 * and it returns a response array to send, or null to carry on as usual.
 *
 * Options, all optional:
 *   key         the site key (default: OWD_SITE_KEY, else the local file)
 *   proof       the proof to serve while connecting (default: OWD_SITE_PROOF, else the local file)
 *   api         the service address (default: OWD_API, else https://onlinewebdirectory.net)
 *   file        where .owd-site.json is kept (default: OWD_SITE_FILE, else the working folder)
 *   dir         a writable folder for the counts (default: OWD_SITE_DIR, else sys_get_temp_dir())
 *   background  hand counts over at the end of a web request when they are due (default true).
 *               Set false to do it only from cron with the `flush` command.
 *   llms_text   the whole llms.txt, in the owner's own words
 *   llms_pages  a list of pages (['title' => , 'url' => , 'about' => ]) to make an llms.txt from
 *   site_name   the heading of a made llms.txt
 *   site_about  one line under the heading
 *   skip        path beginnings that are never counted, such as ['/admin/']
 */
class Site
{
    const PROOF_PATH = '/.well-known/owd-site.txt';
    const LLMS_PATH = '/llms.txt';
    const STATE_FOR = 600;

    /** @var Store */
    public $store;
    /** @var Client */
    public $client;

    /** @var array */
    private $options;
    /** @var string */
    private $dir;
    /** @var bool */
    private $scheduled = false;

    public function __construct(array $options = array())
    {
        $this->options = $options + array(
            'key' => null, 'proof' => null, 'api' => null, 'file' => null, 'dir' => null, 'background' => true,
            'llms_text' => null, 'llms_pages' => null, 'site_name' => '', 'site_about' => '', 'skip' => array(),
        );
        $this->store = new Store($this->options['file']);
        $this->client = new Client($this->store, $this->options['api'], $this->options['key']);
        $dir = $this->options['dir'] ?: Env::get('OWD_SITE_DIR');
        $this->dir = rtrim($dir !== '' ? $dir : sys_get_temp_dir(), '/\\');
        $this->client->onForget = function ($dead) {
            $this->writeCache(array('dead' => true), $dead);
        };
    }

    // --- the key and what the service said -------------------------------

    /**
     * The key in use, or null when there is none or the service has refused it.
     */
    public function key(): ?string
    {
        $key = $this->client->key();
        if ($key !== null && !empty($this->cache($key)['dead'])) {
            return null;
        }
        return $key;
    }

    /**
     * The site as the service sees it, kept for ten minutes.
     */
    public function state(bool $fresh = false): array
    {
        $cache = $this->cache();
        if (!$fresh && isset($cache['site'], $cache['at']) && is_array($cache['site']) && time() - (int) $cache['at'] < self::STATE_FOR) {
            return $cache['site'];
        }
        return $this->remember($this->client->site());
    }

    /**
     * Keeps what the service said: the agents to count and the badge.
     */
    public function remember(array $site): array
    {
        $this->writeCache(array('site' => $site, 'at' => time(), 'tried' => time()));
        return $site;
    }

    /**
     * The badge for a template, from what the service last said. '' when there is none.
     * It never calls the service, so it cannot slow a page down.
     */
    public function badgeHtml(): string
    {
        $cache = $this->cache();
        return Badge::html(isset($cache['site']) && is_array($cache['site']) ? $cache['site'] : null);
    }

    // --- files -----------------------------------------------------------

    /**
     * The proof to serve while connecting.
     */
    public function proof(): string
    {
        foreach (array($this->options['proof'], Env::get('OWD_SITE_PROOF'), $this->store->get('proof')) as $proof) {
            if (is_string($proof) && trim($proof) !== '') {
                return trim($proof);
            }
        }
        return '';
    }

    /**
     * The llms.txt text, or '' when the owner has not switched it on.
     */
    public function llms(): string
    {
        if (is_string($this->options['llms_text']) && trim($this->options['llms_text']) !== '') {
            return $this->options['llms_text'];
        }
        if (is_array($this->options['llms_pages']) && $this->options['llms_pages']) {
            return Files::llmsText((string) $this->options['site_name'], (string) $this->options['site_about'], $this->options['llms_pages']);
        }
        return '';
    }

    public function robotsLines(array $bots): string
    {
        return Files::robotsLines($bots);
    }

    // --- one request -----------------------------------------------------

    /**
     * Returns ['status' => 200, 'headers' => [...], 'body' => '...'] when this
     * package answers the request, else null.
     *
     * A request that is not answered here is counted if an AI agent made it.
     * Counting can never break the request: every failure is swallowed.
     */
    public function handle(string $method, string $path, ?string $userAgent): ?array
    {
        try {
            $path = Visits::cleanPath($path);
            // The private file is never handed out, wherever it was put.
            if (strpos(basename($path), '.owd-site') === 0 && $path !== self::PROOF_PATH) {
                return array('status' => 404, 'headers' => array('Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store'), 'body' => "Not found\n");
            }
            if (in_array(strtoupper($method), array('GET', 'HEAD'), true)) {
                if ($path === self::PROOF_PATH) {
                    $proof = $this->proof();
                    return $proof !== '' ? self::text($proof) : null;
                }
                if ($path === self::LLMS_PATH) {
                    $text = $this->llms();
                    if ($text !== '') {
                        return self::text($text);
                    }
                }
            }
            $this->count($path, (string) $userAgent);
        } catch (\Throwable $e) {
            // Counting never breaks a request.
        }
        return null;
    }

    /**
     * For plain PHP: answers the current request and stops when it is one of ours, else returns.
     */
    public function run(): void
    {
        $method = isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : 'GET';
        $answer = $this->handle(
            $method,
            isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/',
            isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : ''
        );
        if ($answer === null || headers_sent()) {
            return;
        }
        http_response_code($answer['status']);
        foreach ($answer['headers'] as $name => $value) {
            header($name . ': ' . $value);
        }
        if (strtoupper($method) !== 'HEAD') {
            echo $answer['body'];
        }
        exit;
    }

    private static function text(string $body): array
    {
        return array(
            'status' => 200,
            'headers' => array(
                'Content-Type' => 'text/plain; charset=utf-8',
                'Content-Length' => (string) strlen($body),
                'Cache-Control' => 'no-store',
                'X-Robots-Tag' => 'noindex',
            ),
            'body' => $body,
        );
    }

    private function count(string $path, string $userAgent): void
    {
        $key = $this->key();
        if ($key === null) {
            return;
        }
        $cache = $this->cache($key);
        $agents = isset($cache['site']['agents']) && is_array($cache['site']['agents']) ? $cache['site']['agents'] : array();
        $now = time();
        $at = isset($cache['at']) ? (int) $cache['at'] : 0;
        $tried = isset($cache['tried']) ? (int) $cache['tried'] : 0;
        $stale = $agents ? $now - $at >= Visits::EVERY && $now - $tried >= 600 : $now - $tried >= 60;
        $due = false;
        foreach ((array) $this->options['skip'] as $start) {
            if ($start !== '' && strncmp($path, (string) $start, strlen((string) $start)) === 0) {
                $agents = array();
            }
        }
        $agent = Visits::agent($agents, $userAgent);
        if ($agent !== '') {
            $due = $this->visits($key)->count($agent, $path);
        }
        if (($stale || $due) && $this->options['background'] && !$this->scheduled) {
            $this->scheduled = true;
            if ($stale) {
                $this->writeCache(array('tried' => $now), $key);
            }
            register_shutdown_function(function () use ($stale, $due) {
                $this->later($stale, $due);
            });
        }
    }

    /**
     * Runs after the response has gone, where the server allows that.
     */
    private function later(bool $stale, bool $due): void
    {
        try {
            ignore_user_abort(true);
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            }
            $this->client->timeout = min($this->client->timeout, 5);
            if ($stale) {
                $this->state(true);
            }
            if ($due) {
                $this->flush();
            }
        } catch (\Throwable $e) {
            // Nothing here may reach the visitor.
        }
    }

    /**
     * Hands the counts over now. Called by the `flush` command from cron.
     *
     * @return array{sent:int,dropped:int,kept:int}
     */
    public function flush(): array
    {
        $key = $this->key();
        if ($key === null) {
            return array('sent' => 0, 'dropped' => 0, 'kept' => 0);
        }
        return $this->visits($key)->flush($this->client);
    }

    /**
     * The counter for the key in use, or null when there is no key.
     */
    public function counter(): ?Visits
    {
        $key = $this->key();
        return $key === null ? null : $this->visits($key);
    }

    // --- the small files in the writable folder --------------------------

    private function visits(string $key): Visits
    {
        return new Visits($this->path('visits', $key));
    }

    private function path(string $what, string $key): string
    {
        return $this->dir . DIRECTORY_SEPARATOR . 'owd-site-' . substr(hash('sha256', $key), 0, 16) . '-' . $what . '.json';
    }

    private function cache(?string $key = null): array
    {
        $key = $key !== null ? $key : $this->client->key();
        return $key === null ? array() : Store::readJson($this->path('state', $key));
    }

    private function writeCache(array $changes, ?string $key = null): void
    {
        $key = $key !== null ? $key : $this->client->key();
        if ($key === null) {
            return;
        }
        try {
            Store::writeJson($this->path('state', $key), $changes + $this->cache($key));
        } catch (\Throwable $e) {
            // The folder is not writable. Nothing is kept, and nothing breaks.
        }
    }
}
