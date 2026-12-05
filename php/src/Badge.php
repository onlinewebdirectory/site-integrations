<?php

namespace OnlineWebDirectory\Site;

/**
 * The directory badge: a small picture that links to this site's page in the
 * directory. Shown only where the owner puts it. Never shown automatically.
 */
class Badge
{
    const HTTPS = '~\Ahttps://[^\s"\'<>\\\\]+\z~';

    /**
     * Cuts badge HTML down to exactly one <a href> holding one <img src alt width height>.
     * https only. Everything else is dropped. Returns '' when no safe badge is left.
     *
     * @param string|array|null $source badge HTML, or the site as the service returned it
     */
    public static function html($source): string
    {
        if (is_array($source)) {
            $source = isset($source['badge']['html']) ? $source['badge']['html'] : null;
        }
        if (!is_string($source) || $source === '') {
            return '';
        }
        if (!preg_match_all('~<a\b([^>]*)>(.*?)</a\s*>~is', $source, $links, PREG_SET_ORDER)) {
            return '';
        }
        foreach ($links as $link) {
            $anchor = self::attributes($link[1]);
            $href = isset($anchor['href']) ? $anchor['href'] : '';
            if (!preg_match('~<img\b([^>]*)>~is', $link[2], $image) || !preg_match(self::HTTPS, $href)) {
                continue;
            }
            $found = self::attributes($image[1]);
            $src = isset($found['src']) ? $found['src'] : '';
            if (!preg_match(self::HTTPS, $src)) {
                continue;
            }
            $out = '<a href="' . self::escape($href) . '"><img src="' . self::escape($src) . '" alt="' . self::escape(isset($found['alt']) ? $found['alt'] : '') . '"';
            foreach (array('width', 'height') as $name) {
                if (isset($found[$name]) && preg_match('~\A[0-9]{1,4}\z~', $found[$name])) {
                    $out .= ' ' . $name . '="' . $found[$name] . '"';
                }
            }
            return $out . '></a>';
        }
        return '';
    }

    private static function attributes(string $text): array
    {
        $found = array();
        if (preg_match_all('~([a-zA-Z][a-zA-Z0-9_:-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~', $text, $all, PREG_SET_ORDER)) {
            foreach ($all as $one) {
                $name = strtolower($one[1]);
                $value = isset($one[4]) && $one[4] !== '' ? $one[4] : (isset($one[3]) && $one[3] !== '' ? $one[3] : (isset($one[2]) ? $one[2] : ''));
                if (!isset($found[$name])) {
                    $found[$name] = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
            }
        }
        return $found;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
