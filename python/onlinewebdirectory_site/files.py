"""The text this package can answer for: an llms.txt made from the pages the
owner names, and robots.txt lines that let the named AI bots in. Both are off
until the owner switches them on. Nothing is written to disk."""

import re


def robots_lines(bots):
    """The lines that let each named bot in: `User-agent: X` / `Allow: /`."""
    out = []
    for bot in bots or []:
        name = re.sub(r"[^A-Za-z0-9._-]", "", str(bot))
        if name:
            out.append("User-agent: %s\nAllow: /" % name)
    return "\n\n".join(out)


def robots_bots(report):
    """The bots a fix report asks to let in (its `robots_allow` line), or []."""
    for line in (report or {}).get("lines") or []:
        apply = line.get("apply") if isinstance(line, dict) else None
        if isinstance(apply, dict) and apply.get("do") == "robots_allow":
            return [str(bot) for bot in apply.get("bots") or []]
    return []


def _plain(text):
    return re.sub(r"\s+", " ", re.sub(r"<[^>]*>", "", str(text or ""))).strip()


def _line(title, url, about=""):
    title = _plain(title).replace("[", " ").replace("]", " ").strip()
    url = re.sub(r"[\s()<>]", "", str(url or ""))
    about = _plain(about)
    if len(about) > 160:
        about = about[:157].rstrip() + "..."
    return "- [%s](%s)%s" % (title or url, url, ": " + about if about else "")


def llms_text(name, about="", pages=None):
    """An llms.txt (see https://llmstxt.org) from the site's name, one line about it and its public pages.

    `pages` is a list of dicts with `title`, `url` and optionally `about`, or (title, url) pairs.
    """
    out = ["# " + (_plain(name) or "Site"), ""]
    if _plain(about):
        out += ["> " + _plain(about), ""]
    out += ["## Main pages", ""]
    for page in pages or []:
        if isinstance(page, dict):
            out.append(_line(page.get("title"), page.get("url"), page.get("about", "")))
        else:
            out.append(_line(*list(page)[:3]))
    return "\n".join(out) + "\n"
