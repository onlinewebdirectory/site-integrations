<?php

namespace OnlineWebDirectory\Site;

/**
 * Counts requests from AI agents and crawlers. Only the agent's name, the page
 * path and the day are kept: no address, no visitor, nothing about people.
 *
 * PHP has no long-lived process, so the counts live in one small private file
 * in a writable folder, changed under a file lock.
 */
class Visits
{
    const MAX_ROWS = 500;
    const PER_CALL = 200;
    const OTHER = '(other pages)';
    const PATH_LENGTH = 191;
    const EVERY = 3600;

    /** @var string */
    private $file;

    public function __construct(string $file)
    {
        $this->file = $file;
    }

    public static function utcDay(?int $now = null): string
    {
        return gmdate('Y-m-d', $now === null ? time() : $now);
    }

    /**
     * The path only: no query string, so nothing a visitor typed is kept.
     */
    public static function cleanPath(string $raw): string
    {
        $path = preg_split('/[?#]/', $raw, 2)[0];
        $path = preg_replace('/[\x00-\x1f\x7f]/', '', $path);
        return substr(strncmp($path, '/', 1) === 0 ? $path : '/', 0, self::PATH_LENGTH);
    }

    /**
     * The agent a user agent belongs to, or '' when it is not one we count.
     *
     * @param array $agents name => lower-case word found in the user agent
     */
    public static function agent(array $agents, string $userAgent): string
    {
        if ($userAgent === '') {
            return '';
        }
        $text = strtolower($userAgent);
        foreach ($agents as $name => $word) {
            if (is_string($word) && $word !== '' && strpos($text, strtolower($word)) !== false) {
                return (string) $name;
            }
        }
        return '';
    }

    /**
     * Adds one request. Returns true when the counts are due to be handed over;
     * the caller that is told so is the one that hands them over.
     */
    public function count(string $agent, string $path, ?int $now = null): bool
    {
        $now = $now === null ? time() : $now;
        $due = false;
        $this->change(function (array $data) use ($agent, $path, $now, &$due) {
            $day = self::utcDay($now);
            $row = $day . "\t" . $agent . "\t" . self::cleanPath($path);
            if (!isset($data['counts'][$row]) && count($data['counts']) >= self::MAX_ROWS) {
                // Past the cap, new pages are counted together, so nobody can
                // grow the file by asking for made-up addresses.
                $row = $day . "\t" . $agent . "\t" . self::OTHER;
            }
            $data['counts'][$row] = (isset($data['counts'][$row]) ? (int) $data['counts'][$row] : 0) + 1;
            if (empty($data['next_at'])) {
                $data['next_at'] = $now + self::EVERY;
            } elseif ($now >= $data['next_at']) {
                $data['next_at'] = $now + self::EVERY;
                $due = true;
            }
            return $data;
        });
        return $due;
    }

    /**
     * The counts and waiting batches as they are now.
     */
    public function read(): array
    {
        $data = null;
        $this->change(function (array $now) use (&$data) {
            $data = $now;
            return null;
        });
        return $data !== null ? $data : self::blank();
    }

    /**
     * Hands the counts to the directory. A batch that did not arrive is sent
     * again under the same name, so it is never counted twice.
     *
     * @return array{sent:int,dropped:int,kept:int}
     */
    public function flush(Client $client): array
    {
        $result = array('sent' => 0, 'dropped' => 0, 'kept' => 0);
        if ($client->key() === null) {
            return $result;
        }
        $waiting = array();
        $this->change(function (array $data) use (&$waiting) {
            if (!$data['pending']) {
                $data = self::cut($data);
            }
            $data['next_at'] = time() + self::EVERY;
            $waiting = $data['pending'];
            return $data;
        });
        foreach ($waiting as $batch) {
            try {
                $client->sendVisits((string) $batch['day'], (string) $batch['batch'], (array) $batch['rows']);
                $result['sent']++;
            } catch (OwdException $e) {
                if ($e->getStatus() !== 422) {
                    break; // anything else waits for the next hour
                }
                $result['dropped']++; // the service refused the batch itself
            }
            $name = $batch['batch'];
            $this->change(function (array $data) use ($name) {
                $data['pending'] = array_values(array_filter($data['pending'], static function ($other) use ($name) {
                    return !isset($other['batch']) || $other['batch'] !== $name;
                }));
                return $data;
            });
        }
        $result['kept'] = count($this->read()['pending']);
        return $result;
    }

    /**
     * Puts a batch in the queue as it is. For tests and for moving counts between hosts.
     */
    public function push(array $batch): void
    {
        $this->change(function (array $data) use ($batch) {
            $data['pending'][] = $batch;
            return $data;
        });
    }

    private static function blank(): array
    {
        return array('counts' => array(), 'pending' => array(), 'next_at' => 0);
    }

    /**
     * Turns the counts into batches. Each batch gets a name once and keeps it until it is sent.
     */
    private static function cut(array $data): array
    {
        $oldest = self::utcDay(time() - 2 * 86400);
        $days = array();
        foreach ($data['counts'] as $row => $hits) {
            $parts = explode("\t", (string) $row, 3);
            if (count($parts) === 3 && $parts[0] >= $oldest) {
                $days[$parts[0]][] = array('agent' => $parts[1], 'path' => $parts[2], 'hits' => (int) $hits);
            }
        }
        $data['counts'] = array();
        ksort($days);
        foreach ($days as $day => $rows) {
            usort($rows, static function ($a, $b) {
                return $b['hits'] - $a['hits'];
            });
            foreach (array_chunk($rows, self::PER_CALL) as $chunk) {
                $data['pending'][] = array('batch' => self::uuid(), 'day' => (string) $day, 'rows' => $chunk);
            }
        }
        return $data;
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * Opens the file under an exclusive lock, hands its contents to $with, and
     * writes back what $with returns (nothing is written when it returns null).
     * The lock is never held across a call to the service.
     */
    private function change(callable $with): void
    {
        $old = umask(0077);
        $handle = @fopen($this->file, 'c+');
        umask($old);
        if ($handle === false) {
            return;
        }
        try {
            $locked = false;
            for ($try = 0; $try < 40 && !$locked; $try++) {
                $locked = flock($handle, LOCK_EX | LOCK_NB);
                if (!$locked) {
                    usleep(5000);
                }
            }
            if (!$locked) {
                return;
            }
            $raw = stream_get_contents($handle);
            $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            $data = (is_array($data) ? $data : array()) + self::blank();
            foreach (array('counts', 'pending') as $name) {
                if (!is_array($data[$name])) {
                    $data[$name] = array();
                }
            }
            $next = $with($data);
            if (is_array($next)) {
                $text = json_encode($next, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                if (is_string($text)) {
                    rewind($handle);
                    ftruncate($handle, 0);
                    fwrite($handle, $text);
                    fflush($handle);
                }
            }
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }
}
