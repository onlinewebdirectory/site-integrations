<?php

namespace OnlineWebDirectory\Site;

/**
 * The command line: connect, verify, status, listing, visits, buy, report, recheck, badge, flush.
 */
class Cli
{
    const USAGE = <<<'TEXT'
Online Web Directory for your site, version 1.0.0.

php bin/owd-site connect YOUR-DOMAIN   start connecting a site
php bin/owd-site verify [--platform laravel]
                                       finish connecting, once the proof is being served
php bin/owd-site status                pass or fail, score, date checked, what to do next, listing,
                                       what is paid, prices
php bin/owd-site listing --email E --name N --about A --kind K [--contact C]
                                       confirm or change the free listing
php bin/owd-site visits                requests from AI agents
php bin/owd-site buy monitor|report --email E
                                       open a payment page
php bin/owd-site report                the fix report, once bought
php bin/owd-site recheck               ask for a fresh look, with the monitor or the fix report
php bin/owd-site badge                 ask the service to look for the badge on your home page
php bin/owd-site flush                 hand the counts over now (for cron, once an hour)

--file PATH   where the private file is kept (default ./.owd-site.json, or OWD_SITE_FILE)
--dir PATH    the writable folder for the counts (default OWD_SITE_DIR, else the system temp folder)
TEXT;

    const NAME = 'php bin/owd-site';

    const BADGE_WORDS = array(
        'found' => 'We found the badge on your home page. The link from your directory page to your site is now a normal followed link.',
        'wait' => 'We looked a moment ago. Try again in ten minutes.',
        'missing' => 'We could not find the badge on your home page yet. If your site uses a page cache, clear it, then run this command again.',
    );

    /**
     * A price in dollars, from the service's own cents.
     */
    public static function money($cents): string
    {
        $cents = (int) $cents;
        return '$' . ($cents % 100 === 0 ? (string) intdiv($cents, 100) : number_format($cents / 100, 2));
    }

    private static function day($stamp): string
    {
        return is_string($stamp) ? substr($stamp, 0, 10) : '';
    }

    private static function score($value): string
    {
        return $value === null ? 'not checked yet' : $value . ' out of 100';
    }

    /**
     * What to do next: the service's own words, in the order given, and how to act on each from here.
     *
     * @return string[]
     */
    public static function adviceLines(array $site): array
    {
        $advice = isset($site['advice']) && is_array($site['advice']) ? array_values(array_filter($site['advice'], 'is_array')) : array();
        if (!$advice) {
            return array();
        }
        $out = array('', 'What to do next');
        foreach ($advice as $item) {
            $action = isset($item['action']) && is_string($item['action']) ? $item['action'] : '';
            $how = '';
            if ($action === 'report' || $action === 'monitor') {
                $how = self::NAME . ' buy ' . $action . ' --email <you@your-domain>';
            } elseif ($action === 'claim') {
                $how = !empty($item['url']) && is_string($item['url']) ? $item['url'] : '';
            } elseif ($action === 'listing') {
                $how = self::NAME . ' listing --email <you@your-domain> --name "<site name>" --about "<what it is>" --kind <kind>';
            } elseif ($action === 'badge') {
                $how = 'place the HTML from badgeHtml() on your home page, then run: ' . self::NAME . ' badge';
            }
            $out[] = '';
            $out[] = isset($item['title']) && is_scalar($item['title']) ? (string) $item['title'] : '';
            if (isset($item['body']) && is_scalar($item['body']) && (string) $item['body'] !== '') {
                $out[] = '  ' . $item['body'];
            }
            if ($how !== '') {
                $label = isset($item['label']) && is_scalar($item['label']) ? (string) $item['label'] : '';
                $out[] = '  ' . ($label !== '' ? $label . ': ' : '') . $how;
            }
        }
        $out[] = '';
        return $out;
    }

    /**
     * One plain line for what the badge check said.
     */
    public static function badgeLine(array $answer): string
    {
        $found = isset($answer['badge']) && is_string($answer['badge']) ? $answer['badge'] : '';
        return self::BADGE_WORDS[$found === 'found' || $found === 'wait' ? $found : 'missing'];
    }

    /**
     * What the service said, in plain words. The free facts are pass or fail, the score and the date.
     * With $advice, what to do next follows the free facts.
     *
     * @return string[]
     */
    public static function statusLines(array $site, bool $advice = false): array
    {
        $prices = isset($site['prices']) && is_array($site['prices']) ? $site['prices'] : array();
        $paid = isset($site['paid']) && is_array($site['paid']) ? $site['paid'] : array();
        $out = array('Site: ' . (isset($site['host']) ? $site['host'] : ''));
        if (!isset($site['pass'])) {
            $out[] = 'Can AI agents get in: not checked yet. A new site is looked at within minutes.';
        } else {
            $out[] = 'Can AI agents get in: ' . ($site['pass'] ? 'pass' : 'fail');
        }
        $out[] = 'Score: ' . self::score(isset($site['score']) ? $site['score'] : null);
        $checked = self::day(isset($site['checked_at']) ? $site['checked_at'] : null);
        $out[] = 'Checked: ' . ($checked !== '' ? $checked : 'not yet');
        if ($advice) {
            $out = array_merge($out, self::adviceLines($site));
        }
        if (!empty($site['listing']) && is_array($site['listing'])) {
            $listing = $site['listing'];
            $words = 'Listing: ' . (!empty($listing['live']) ? 'live' : 'not live yet') . ', "' . (isset($listing['name']) ? $listing['name'] : '') . '" (' . (isset($listing['kind']) ? $listing['kind'] : '') . ')';
            if (!empty($listing['founding_number'])) {
                $words .= ', founding listing number ' . $listing['founding_number'];
            }
            $out[] = $words;
        } else {
            $out[] = 'Listing: not confirmed yet. It is free. Run: listing --email ... --name ... --about ... --kind ...';
        }
        if (!empty($paid['monitor'])) {
            $out[] = 'Monitor: running' . (!empty($paid['monitor_until']) ? ' until ' . self::day($paid['monitor_until']) : '');
        } else {
            $out[] = 'Monitor: not running. ' . self::money(isset($prices['monitor_cents']) ? $prices['monitor_cents'] : 0) . ' every ' . (isset($prices['monitor_days']) ? $prices['monitor_days'] : '') . ' days. Run: buy monitor --email ...';
        }
        if (!empty($paid['report'])) {
            $out[] = 'Fix report: bought. Run: report';
        } else {
            $out[] = 'Fix report: not bought. ' . self::money(isset($prices['report_cents']) ? $prices['report_cents'] : 0) . ' once. Run: buy report --email ...';
        }
        if (!empty($paid['verified'])) {
            $out[] = 'Verified claim: yes';
        } elseif (!empty($prices['claim'])) {
            $words = !empty($prices['claim_cents']) ? 'Verify ' . (isset($site['host']) ? $site['host'] : '') . ' for ' . self::money($prices['claim_cents']) : 'Verify this site';
            $out[] = 'Verified claim: no. ' . $words . ': ' . $prices['claim'];
        }
        if (!empty($site['page'])) {
            $out[] = 'Directory page: ' . $site['page'];
        }
        return $out;
    }

    /**
     * @return string[]
     */
    public static function visitsLines(array $visits): array
    {
        $out = array(
            'Requests from AI agents, last 7 days: ' . (isset($visits['week']) ? (int) $visits['week'] : 0),
            'Requests from AI agents since ' . (isset($visits['since']) ? $visits['since'] : '') . ': ' . (isset($visits['month']) ? (int) $visits['month'] : 0),
        );
        if (empty($visits['detail'])) {
            $out[] = 'Which agents came, which pages they asked for and the count for each day come with the monitor.';
            return $out;
        }
        foreach (array(array('By agent', 'agents', 'agent'), array('By page', 'pages', 'path'), array('By day', 'days', 'day')) as $part) {
            $out[] = '';
            $out[] = $part[0] . ':';
            foreach (isset($visits[$part[1]]) && is_array($visits[$part[1]]) ? $visits[$part[1]] : array() as $row) {
                $out[] = '  ' . (isset($row['hits']) ? (int) $row['hits'] : 0) . '  ' . (isset($row[$part[2]]) ? $row[$part[2]] : '');
            }
        }
        return $out;
    }

    /**
     * @return string[]
     */
    public static function reportLines(array $report): array
    {
        $first = isset($report['score']) ? 'Your score is ' . $report['score'] . '.' : 'Your score is not known yet.';
        if (isset($report['within_reach'])) {
            $first .= ' With every ordinary point fixed it would be ' . $report['within_reach'] . '.';
        }
        $checked = self::day(isset($report['checked_at']) ? $report['checked_at'] : null);
        $out = array($first, 'Checked: ' . ($checked !== '' ? $checked : 'not yet'));
        foreach (isset($report['lines']) && is_array($report['lines']) ? $report['lines'] : array() as $line) {
            $out[] = '';
            $out[] = '[' . (!empty($line['ok']) ? 'ok ' : 'fix') . '] ' . (isset($line['title']) ? $line['title'] : (isset($line['key']) ? $line['key'] : ''))
                . ': ' . (isset($line['points']) ? (int) $line['points'] : 0) . ' of ' . (isset($line['max']) ? (int) $line['max'] : 0) . (!empty($line['optional']) ? ' (optional)' : '');
            foreach (array('Found' => 'found', 'Why' => 'why', 'Fix' => 'fix', 'Sample' => 'sample') as $label => $name) {
                if (isset($line[$name]) && is_scalar($line[$name]) && (string) $line[$name] !== '') {
                    $out[] = '  ' . $label . ': ' . $line[$name];
                }
            }
            $do = isset($line['apply']['do']) ? $line['apply']['do'] : '';
            if ($do === 'robots_allow') {
                $out[] = '  This package can make the lines for your robots.txt:';
                foreach (explode("\n", Files::robotsLines(isset($line['apply']['bots']) && is_array($line['apply']['bots']) ? $line['apply']['bots'] : array())) as $text) {
                    $out[] = '    ' . $text;
                }
            } elseif ($do === 'llms_txt') {
                $out[] = '  This package can answer /llms.txt for you. See llms.txt in the README.';
            }
        }
        return $out;
    }

    /**
     * @param string[]      $argv the words after the script name
     * @param callable|null $out  takes one line of output
     * @param callable|null $err  takes one line for the error stream
     */
    public static function run(array $argv, ?callable $out = null, ?callable $err = null): int
    {
        $out = $out ?: static function ($line) {
            fwrite(STDOUT, $line . "\n");
        };
        $err = $err ?: static function ($line) {
            fwrite(STDERR, $line . "\n");
        };
        $options = array();
        $words = array();
        $names = array('file', 'dir', 'email', 'name', 'about', 'kind', 'contact', 'platform');
        for ($i = 0; $i < count($argv); $i++) {
            $word = (string) $argv[$i];
            if (strncmp($word, '--', 2) !== 0) {
                $words[] = $word;
                continue;
            }
            $parts = explode('=', substr($word, 2), 2);
            if (!in_array($parts[0], $names, true)) {
                $err('Unknown option: ' . $word);
                return 2;
            }
            if (isset($parts[1])) {
                $options[$parts[0]] = $parts[1];
            } elseif (isset($argv[$i + 1])) {
                $options[$parts[0]] = (string) $argv[++$i];
            } else {
                $err('Missing value for ' . $word);
                return 2;
            }
        }
        $command = array_shift($words);
        $site = new Site(array('file' => isset($options['file']) ? $options['file'] : null, 'dir' => isset($options['dir']) ? $options['dir'] : null));
        $client = $site->client;
        $store = $site->store;
        $say = static function (array $lines) use ($out) {
            foreach ($lines as $line) {
                $out($line);
            }
        };

        try {
            switch ($command) {
                case 'connect':
                    if (!isset($words[0])) {
                        $err(self::USAGE);
                        return 2;
                    }
                    $offer = $client->connect($words[0]);
                    if (empty($offer['proof']) || empty($offer['secret'])) {
                        throw new OwdException(Client::NO_ANSWER);
                    }
                    $host = !empty($offer['host']) ? (string) $offer['host'] : Client::cleanHost($words[0]);
                    $store->update(array('host' => $host, 'proof' => (string) $offer['proof'], 'secret' => (string) $offer['secret']));
                    $say(array(
                        'The proof and its secret are saved in ' . $store->path . '. Keep that file private and out of version control.',
                        'If your site runs somewhere else, set this line in its environment and deploy:',
                        '',
                        'OWD_SITE_PROOF=' . $offer['proof'],
                        '',
                        'The proof must open at https://' . $host . (isset($offer['path']) ? $offer['path'] : Site::PROOF_PATH) . '. It works for one hour (until ' . (isset($offer['expires_at']) ? $offer['expires_at'] : '') . ').',
                        'Then run: verify',
                    ));
                    return 0;
                case 'verify':
                    $saved = $store->read();
                    if (empty($saved['host']) || empty($saved['proof']) || empty($saved['secret'])) {
                        throw new OwdException('There is no connection to finish. Run connect first.');
                    }
                    $answer = $client->verify((string) $saved['host'], (string) $saved['proof'], (string) $saved['secret'], isset($options['platform']) ? $options['platform'] : null);
                    $store->update(array('key' => $answer['key'], 'proof' => null, 'secret' => null));
                    if (isset($answer['site']) && is_array($answer['site'])) {
                        $site->remember($answer['site']);
                    }
                    $say(array(
                        'Connected. This is your site key. It is shown once. Set it in the environment where your site runs:',
                        '',
                        'OWD_SITE_KEY=' . $answer['key'],
                        '',
                        'It is also saved in ' . $store->path . '. You can now remove OWD_SITE_PROOF.',
                    ));
                    return 0;
                case 'status':
                    $say(self::statusLines($site->state(true), true));
                    return 0;
                case 'listing':
                    $state = $site->remember($client->listing($options));
                    $out('Listing saved.');
                    $say(self::statusLines($state));
                    return 0;
                case 'visits':
                    $say(self::visitsLines($client->visits()));
                    return 0;
                case 'buy':
                    if (!isset($words[0]) || !in_array($words[0], array('monitor', 'report'), true) || empty($options['email'])) {
                        $err(self::USAGE);
                        return 2;
                    }
                    $url = $client->order($words[0], $options['email']);
                    $say(array('Open this page to pay by card:', $url));
                    return 0;
                case 'report':
                    $say(self::reportLines($client->report()));
                    return 0;
                case 'recheck':
                    $answer = $client->recheck();
                    if (isset($answer['site']) && is_array($answer['site'])) {
                        $site->remember($answer['site']);
                    }
                    $checked = self::day(isset($answer['checked_at']) ? $answer['checked_at'] : null);
                    $say(array('Score: ' . self::score(isset($answer['score']) ? $answer['score'] : null), 'Checked: ' . ($checked !== '' ? $checked : 'not yet')));
                    return 0;
                case 'badge':
                    $answer = $client->badgeCheck();
                    if (isset($answer['site']) && is_array($answer['site'])) {
                        $site->remember($answer['site']);
                    }
                    $out(self::badgeLine($answer));
                    return 0;
                case 'flush':
                    if ($site->key() === null) {
                        throw new OwdException(Client::NOT_CONNECTED);
                    }
                    $site->state(true);
                    $result = $site->flush();
                    $out('Sent ' . $result['sent'] . ', dropped ' . $result['dropped'] . ', waiting ' . $result['kept'] . '.');
                    return 0;
                default:
                    $err(self::USAGE);
                    return 2;
            }
        } catch (OwdException $e) {
            $err($e->getMessage());
            return 1;
        } catch (\RuntimeException $e) {
            $err($e->getMessage());
            return 1;
        }
    }
}
