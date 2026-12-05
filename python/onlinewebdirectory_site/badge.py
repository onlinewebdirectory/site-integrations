"""The directory badge: a small picture that links to this site's page in the
directory. Shown only where the owner puts it. Never shown automatically."""

import html
import re

_A = re.compile(r"<a\b([^>]*)>(.*?)</a\s*>", re.I | re.S)
_IMG = re.compile(r"<img\b([^>]*)>", re.I | re.S)
_ATTR = re.compile(r"""([a-zA-Z][a-zA-Z0-9_:-]*)\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'>]+))""")
_HTTPS = re.compile(r"\Ahttps://[^\s\"'<>\\]+\Z")


def _attributes(text):
    found = {}
    for match in _ATTR.finditer(text or ""):
        name = match.group(1).lower()
        value = next((group for group in match.groups()[1:] if group is not None), "")
        found.setdefault(name, html.unescape(value).strip())
    return found


def badge_html(source):
    """Cuts badge HTML down to exactly one <a href> holding one <img src alt width height>.

    https only. Everything else is dropped. Returns '' when no safe badge is left.
    """
    if isinstance(source, dict):
        badge = source.get("badge")
        source = badge.get("html") if isinstance(badge, dict) else None
    if not isinstance(source, str) or not source:
        return ""
    for link in _A.finditer(source):
        href = _attributes(link.group(1)).get("href", "")
        image = _IMG.search(link.group(2))
        if not image or not _HTTPS.match(href):
            continue
        attributes = _attributes(image.group(1))
        src = attributes.get("src", "")
        if not _HTTPS.match(src):
            continue
        out = '<a href="%s"><img src="%s" alt="%s"' % (html.escape(href, True), html.escape(src, True), html.escape(attributes.get("alt", ""), True))
        for name in ("width", "height"):
            if re.match(r"\A[0-9]{1,4}\Z", attributes.get(name, "")):
                out += ' %s="%s"' % (name, attributes[name])
        return out + "></a>"
    return ""
