<?php

namespace OnlineWebDirectory\Site;

/**
 * Talks to Online Web Directory. Nothing is sent until the owner connects the site.
 */
class Client
{
    const VERSION = '1.0.0';
    const DEFAULT_API = 'https://onlinewebdirectory.net';
    const UNREACHABLE = 'Online Web Directory could not be reached. Try again in a moment.';
    const NO_ANSWER = 'Online Web Directory gave no answer. Try again in a moment.';
    const NOT_CONNECTED = 'This site is not connected yet. Run connect, then verify.';

    /** @var string */
    public $api;
    /** @var int */
    public $timeout = 20;
    /** @var string */
    public $platform = 'php';
    /** @var string|null "curl", "stream" or null to choose by what PHP has */
    public $transport;
    /** @var Store */
    public $store;
    /** @var callable|null called with the dead key after a 401 */
    public $onForget;

    /** @var string|null */
    private $given;
    /** @var string|null */
    private $key;
    /** @var string|null */
    private $dead;
    /** @var bool */
    private $looked = false;

    public function __construct(?Store $store = null, ?string $api = null, ?string $key = null)
    {
        $this->store = $store ?: new Store();
        $api = $api !== null && $api !== '' ? $api : Env::get('OWD_API');
        $this->api = rtrim($api !== '' ? $api : self::DEFAULT_API, '/');
        $this->given = $key !== null && $key !== '' ? $key : null;
    }

    /**
     * The host as the directory names it: lower case, no scheme, no path, no www.
     */
    public static function cleanHost(string $raw): string
    {
        $host = strtolower(trim($raw));
        if (strpos($host, '://') !== false) {
            $host = explode('://', $host, 2)[1];
        }
        $host = preg_split('~[/?#]~', $host, 2)[0];
        return strncmp($host, 'www.', 4) === 0 ? substr($host, 4) : $host;
    }

    // --- the key ---------------------------------------------------------

    /**
     * The site key: the one given, else OWD_SITE_KEY, else the local file. null when there is none.
     */
    public function key(): ?string
    {
        if ($this->key === null && !$this->looked) {
            $this->reload();
        }
        return $this->key;
    }

    /**
     * Looks for the key again now.
     */
    public function reload(): ?string
    {
        $this->looked = true;
        $this->key = null;
        foreach (array($this->given, Env::get('OWD_SITE_KEY'), $this->store->get('key')) as $found) {
            if (is_string($found) && $found !== '' && $found !== $this->dead) {
                $this->key = $found;
                break;
            }
        }
        return $this->key;
    }

    /**
     * After a 401: the key is no longer valid, so it is dropped everywhere this package keeps it.
     */
    public function forgetKey(): void
    {
        $dead = $this->key;
        $this->dead = $dead !== null ? $dead : $this->dead;
        $this->key = null;
        if ($dead === null) {
            return;
        }
        try {
            if ($this->store->get('key') === $dead) {
                $this->store->update(array('key' => null));
            }
        } catch (\Throwable $e) {
            // The file could not be changed. The key is still forgotten for this run.
        }
        if ($this->onForget) {
            call_user_func($this->onForget, $dead);
        }
    }

    // --- one call --------------------------------------------------------

    /**
     * One call. Returns the decoded body or throws OwdException carrying the service's own words.
     */
    public function call(string $method, string $path, ?array $body = null, bool $keyed = true): array
    {
        $headers = array(
            'Accept: application/json',
            'Content-Type: application/json',
            'User-Agent: onlinewebdirectory-site-php/' . self::VERSION,
        );
        if ($keyed) {
            $key = $this->key();
            if ($key === null) {
                throw new OwdException(self::NOT_CONNECTED, 0);
            }
            $headers[] = 'Authorization: Bearer ' . $key;
        }
        $payload = $body === null ? null : json_encode($body ?: new \stdClass(), JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        list($status, $raw) = $this->send(strtoupper($method), $this->api . '/v1/' . ltrim($path, '/'), $headers, $payload);
        if ($status === 0) {
            throw new OwdException(self::UNREACHABLE, 0);
        }
        $answer = json_decode((string) $raw, true);
        if ($status >= 200 && $status < 300 && is_array($answer)) {
            return $answer;
        }
        if ($status === 401 && $keyed) {
            $this->forgetKey();
        }
        $words = is_array($answer) && !empty($answer['error']) && is_string($answer['error']) ? $answer['error'] : self::NO_ANSWER;
        throw new OwdException($words, $status);
    }

    /**
     * @return array{0:int,1:string} status (0 when the service could not be reached) and body
     */
    private function send(string $method, string $url, array $headers, ?string $payload): array
    {
        $transport = $this->transport ?: (function_exists('curl_init') ? 'curl' : 'stream');
        if ($transport === 'curl') {
            $handle = curl_init($url);
            $options = array(
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => $this->timeout,
                CURLOPT_TIMEOUT => $this->timeout,
            );
            if ($payload !== null) {
                $options[CURLOPT_POSTFIELDS] = $payload;
            }
            curl_setopt_array($handle, $options);
            $raw = curl_exec($handle);
            $status = $raw === false ? 0 : (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            return array($status, is_string($raw) ? $raw : '');
        }

        $context = stream_context_create(array('http' => array(
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $payload === null ? '' : $payload,
            'timeout' => $this->timeout,
            'ignore_errors' => true,
            'follow_location' => 0,
        )));
        $stream = @fopen($url, 'r', false, $context);
        if ($stream === false) {
            return array(0, '');
        }
        $meta = stream_get_meta_data($stream);
        $raw = stream_get_contents($stream);
        fclose($stream);
        $lines = isset($meta['wrapper_data']) && is_array($meta['wrapper_data']) ? $meta['wrapper_data'] : array();
        $status = 0;
        foreach ($lines as $line) {
            if (is_string($line) && preg_match('~^HTTP/\S+\s+(\d{3})~', $line, $found)) {
                $status = (int) $found[1];
            }
        }
        return array($raw === false ? 0 : $status, is_string($raw) ? $raw : '');
    }

    // --- joining ---------------------------------------------------------

    /**
     * Step one: asks for a proof to serve and a secret to keep.
     */
    public function connect(string $host): array
    {
        return $this->call('POST', 'site/connect', array('host' => self::cleanHost($host)), false);
    }

    /**
     * Step two: the service reads the proof file once and hands back the key.
     */
    public function verify(string $host, string $proof, string $secret, ?string $platform = null, string $version = self::VERSION): array
    {
        $answer = $this->call('POST', 'site/verify', array(
            'host' => self::cleanHost($host),
            'proof' => $proof,
            'secret' => $secret,
            'platform' => $platform ?: $this->platform,
            'version' => $version,
        ), false);
        if (empty($answer['key']) || !is_string($answer['key'])) {
            throw new OwdException(self::NO_ANSWER, 0);
        }
        $this->dead = null;
        $this->key = $answer['key'];
        return $answer;
    }

    // --- the site --------------------------------------------------------

    public function site(): array
    {
        return $this->call('GET', 'site');
    }

    /**
     * Saves the free listing. Returns the site. Pass only the fields to send.
     */
    public function listing(array $fields): array
    {
        $body = array();
        foreach (array('email', 'name', 'about', 'kind', 'contact') as $name) {
            if (isset($fields[$name])) {
                $body[$name] = (string) $fields[$name];
            }
        }
        return $this->call('POST', 'site/listing', $body);
    }

    /**
     * Hands over counts. Returns how many rows were counted.
     */
    public function sendVisits(string $day, string $batch, array $rows): int
    {
        $answer = $this->call('POST', 'site/visits', array('day' => $day, 'batch' => $batch, 'rows' => array_values($rows)));
        return isset($answer['counted']) ? (int) $answer['counted'] : 0;
    }

    public function visits(): array
    {
        return $this->call('GET', 'site/visits');
    }

    /**
     * Opens a payment. Returns the page to pay on.
     */
    public function order(string $kind, string $email): string
    {
        $answer = $this->call('POST', 'site/orders', array('kind' => $kind, 'email' => $email));
        return isset($answer['url']) ? (string) $answer['url'] : '';
    }

    public function report(): array
    {
        return $this->call('GET', 'site/report');
    }

    public function recheck(): array
    {
        return $this->call('POST', 'site/recheck');
    }

    /**
     * Asks the service to look for the badge on the home page.
     * Returns ['badge' => 'found', 'missing' or 'wait', 'site' => ...].
     */
    public function badgeCheck(): array
    {
        return $this->call('POST', 'site/badge');
    }
}
