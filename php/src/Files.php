<?php

namespace OnlineWebDirectory\Site;

/**
 * The text this package can answer for: an llms.txt made from the pages the
 * owner names, and robots.txt lines that let the named AI bots in. Both are
 * off until the owner switches them on. Nothing is written to disk.
 */
class Files
{
    /**
     * The lines that let each named bot in: `User-agent: X` / `Allow: /`.
     */
    public static function robotsLines(array $bots): string
    {
        $out = array();
        foreach ($bots as $bot) {
            $name = preg_replace('/[^A-Za-z0-9._-]/', '', (string) $bot);
            if ($name !== '') {
                $out[] = "User-agent: {$name}\nAllow: /";
            }
        }
        return implode("\n\n", $out);
    }

    /**
     * The bots a fix report asks to let in (its `robots_allow` line), or none.
     */
    public static function robotsBots(array $report): array
    {
        $lines = isset($report['lines']) && is_array($report['lines']) ? $report['lines'] : array();
        foreach ($lines as $line) {
            if (isset($line['apply']['do'], $line['apply']['bots']) && $line['apply']['do'] === 'robots_allow' && is_array($line['apply']['bots'])) {
                return array_map('strval', $line['apply']['bots']);
            }
        }
        return array();
    }

    /**
     * An llms.txt (see https://llmstxt.org) from the site's name, one line about it and its public pages.
     *
     * @param array $pages each page is ['title' => , 'url' => , 'about' => ] or [title, url]
     */
    public static function llmsText(string $name, string $about = '', array $pages = array()): string
    {
        $out = array('# ' . (self::plain($name) !== '' ? self::plain($name) : 'Site'), '');
        if (self::plain($about) !== '') {
            $out[] = '> ' . self::plain($about);
            $out[] = '';
        }
        $out[] = '## Main pages';
        $out[] = '';
        foreach ($pages as $page) {
            if (!is_array($page)) {
                continue;
            }
            $title = isset($page['title']) ? $page['title'] : (isset($page[0]) ? $page[0] : '');
            $url = isset($page['url']) ? $page['url'] : (isset($page[1]) ? $page[1] : '');
            $words = isset($page['about']) ? $page['about'] : (isset($page[2]) ? $page[2] : '');
            $out[] = self::line((string) $title, (string) $url, (string) $words);
        }
        return implode("\n", $out) . "\n";
    }

    private static function plain(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', preg_replace('/<[^>]*>/', '', $text)));
    }

    private static function line(string $title, string $url, string $about = ''): string
    {
        $title = trim(str_replace(array('[', ']'), ' ', self::plain($title)));
        $url = preg_replace('/[\s()<>]/', '', $url);
        $about = self::plain($about);
        if (preg_match('/\A.{161}/us', $about) && preg_match('/\A.{157}/us', $about, $start)) {
            $about = rtrim($start[0]) . '...';
        }
        return '- [' . ($title !== '' ? $title : $url) . '](' . $url . ')' . ($about !== '' ? ': ' . $about : '');
    }
}
