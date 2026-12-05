"""The command line: connect, verify, status, listing, visits, buy, report, recheck, badge."""

import argparse
import sys

from .client import VERSION, Client, OWDError, clean_host
from .files import robots_lines
from .store import Store

PROOF_PATH = "/.well-known/owd-site.txt"
CLI = "python -m onlinewebdirectory_site"
BADGE_WORDS = {
    "found": "We found the badge on your home page. The link from your directory page to your site is now a normal followed link.",
    "wait": "We looked a moment ago. Try again in ten minutes.",
    "missing": "We could not find the badge on your home page yet. If your site uses a page cache, clear it, then run this command again.",
}


def money(cents):
    """A price in dollars, from the service's own cents."""
    cents = int(cents or 0)
    return "$%d" % (cents // 100) if cents % 100 == 0 else "$%.2f" % (cents / 100.0)


def day(stamp):
    return str(stamp)[:10] if stamp else ""


def advice_lines(site):
    """What to do next: the service's own words, in the order given, and how to act on each from here."""
    advice = site.get("advice")
    advice = [item for item in advice if isinstance(item, dict)] if isinstance(advice, list) else []
    if not advice:
        return []
    out = ["", "What to do next"]
    for item in advice:
        action = item.get("action") or ""
        how = ""
        if action in ("report", "monitor"):
            how = "%s buy %s --email <you@your-domain>" % (CLI, action)
        elif action == "claim":
            how = str(item.get("url") or "")
        elif action == "listing":
            how = '%s listing --email <you@your-domain> --name "<site name>" --about "<what it is>" --kind <kind>' % CLI
        elif action == "badge":
            how = "place the HTML from badge_html() on your home page, then run: %s badge" % CLI
        out.append("")
        out.append(str(item.get("title") or ""))
        if item.get("body"):
            out.append("  %s" % item["body"])
        if how:
            out.append("  %s%s" % ("%s: " % item["label"] if item.get("label") else "", how))
    out.append("")
    return out


def badge_line(answer):
    """One plain line for what the badge check said."""
    found = answer.get("badge") if isinstance(answer, dict) else None
    return BADGE_WORDS[found if found in ("found", "wait") else "missing"]


def status_lines(site, advice=False):
    """What the service said, in plain words. The free facts are pass or fail, the score and the date.

    With advice, what to do next follows the free facts.
    """
    prices = site.get("prices") or {}
    paid = site.get("paid") or {}
    out = ["Site: %s" % site.get("host", "")]
    if site.get("pass") is None:
        out.append("Can AI agents get in: not checked yet. A new site is looked at within minutes.")
    else:
        out.append("Can AI agents get in: %s" % ("pass" if site.get("pass") else "fail"))
    out.append("Score: %s" % ("%s out of 100" % site["score"] if site.get("score") is not None else "not checked yet"))
    out.append("Checked: %s" % (day(site.get("checked_at")) or "not yet"))
    if advice:
        out += advice_lines(site)
    listing = site.get("listing")
    if listing:
        words = 'Listing: %s, "%s" (%s)' % ("live" if listing.get("live") else "not live yet", listing.get("name") or "", listing.get("kind") or "")
        if listing.get("founding_number"):
            words += ", founding listing number %s" % listing["founding_number"]
        out.append(words)
    else:
        out.append("Listing: not confirmed yet. It is free. Run: listing --email ... --name ... --about ... --kind ...")
    if paid.get("monitor"):
        out.append("Monitor: running" + (" until %s" % day(paid["monitor_until"]) if paid.get("monitor_until") else ""))
    else:
        out.append("Monitor: not running. %s every %s days. Run: buy monitor --email ..." % (money(prices.get("monitor_cents")), prices.get("monitor_days", "")))
    if paid.get("report"):
        out.append("Fix report: bought. Run: report")
    else:
        out.append("Fix report: not bought. %s once. Run: buy report --email ..." % money(prices.get("report_cents")))
    if paid.get("verified"):
        out.append("Verified claim: yes")
    elif prices.get("claim"):
        words = "Verify %s for %s" % (site.get("host", ""), money(prices["claim_cents"])) if prices.get("claim_cents") else "Verify this site"
        out.append("Verified claim: no. %s: %s" % (words, prices["claim"]))
    if site.get("page"):
        out.append("Directory page: %s" % site["page"])
    return out


def visits_lines(visits):
    out = [
        "Requests from AI agents, last 7 days: %s" % visits.get("week", 0),
        "Requests from AI agents since %s: %s" % (visits.get("since", ""), visits.get("month", 0)),
    ]
    if not visits.get("detail"):
        out.append("Which agents came, which pages they asked for and the count for each day come with the monitor.")
        return out
    for title, name, label in (("By agent", "agents", "agent"), ("By page", "pages", "path"), ("By day", "days", "day")):
        out.append("")
        out.append(title + ":")
        for row in visits.get(name) or []:
            out.append("  %s  %s" % (row.get("hits", 0), row.get(label, "")))
    return out


def report_lines(report):
    out = ["Your score is %s." % report["score"] if report.get("score") is not None else "Your score is not known yet."]
    if report.get("within_reach") is not None:
        out[0] += " With every ordinary point fixed it would be %s." % report["within_reach"]
    out.append("Checked: %s" % (day(report.get("checked_at")) or "not yet"))
    for line in report.get("lines") or []:
        out.append("")
        mark = "ok " if line.get("ok") else "fix"
        extra = " (optional)" if line.get("optional") else ""
        out.append("[%s] %s: %s of %s%s" % (mark, line.get("title", line.get("key", "")), line.get("points", 0), line.get("max", 0), extra))
        for label, name in (("Found", "found"), ("Why", "why"), ("Fix", "fix"), ("Sample", "sample")):
            if line.get(name):
                out.append("  %s: %s" % (label, line[name]))
        apply = line.get("apply") or {}
        if apply.get("do") == "robots_allow":
            out.append("  This package can make the lines for your robots.txt:")
            out += ["    " + text for text in robots_lines(apply.get("bots")).split("\n")]
        elif apply.get("do") == "llms_txt":
            out.append("  This package can answer /llms.txt for you. See llms.txt in the README.")
    return out


def _parser():
    parser = argparse.ArgumentParser(prog="owd-site", description="Online Web Directory for your site, version %s." % VERSION)
    parser.add_argument("--file", help="where the private file is kept (default ./.owd-site.json, or OWD_SITE_FILE)")
    commands = parser.add_subparsers(dest="command")
    connect = commands.add_parser("connect", help="start connecting a site")
    connect.add_argument("host")
    verify = commands.add_parser("verify", help="finish connecting, once the proof is being served")
    verify.add_argument("--platform", default="python", help="lower-case name of what the site runs on, such as django")
    commands.add_parser("status", help="pass or fail, score, date checked, what to do next, listing, what is paid, prices")
    listing = commands.add_parser("listing", help="confirm or change the free listing")
    for name in ("email", "name", "about", "kind", "contact"):
        listing.add_argument("--" + name)
    commands.add_parser("visits", help="requests from AI agents")
    buy = commands.add_parser("buy", help="open a payment page")
    buy.add_argument("kind", choices=["monitor", "report"])
    buy.add_argument("--email", required=True)
    commands.add_parser("report", help="the fix report, once bought")
    commands.add_parser("recheck", help="ask for a fresh look, with the monitor or the fix report")
    commands.add_parser("badge", help="ask the service to look for the badge on your home page")
    return parser


def run(args, out):
    store = Store(args.file) if args.file else Store()
    client = Client(store=store, platform=getattr(args, "platform", None) or "python")

    if args.command == "connect":
        offer = client.connect(args.host)
        if not offer.get("proof") or not offer.get("secret"):
            raise OWDError("Online Web Directory gave no answer. Try again in a moment.")
        store.update(host=offer.get("host") or clean_host(args.host), proof=offer["proof"], secret=offer["secret"])
        out("The proof and its secret are saved in %s. Keep that file private and out of version control." % store.path)
        out("If your site runs somewhere else, set this line in its environment and deploy:")
        out("")
        out("OWD_SITE_PROOF=%s" % offer["proof"])
        out("")
        out("The proof must open at https://%s%s. It works for one hour (until %s)." % (offer.get("host", ""), offer.get("path", PROOF_PATH), offer.get("expires_at", "")))
        out("Then run: verify")
    elif args.command == "verify":
        saved = store.read()
        if not saved.get("host") or not saved.get("proof") or not saved.get("secret"):
            raise OWDError("There is no connection to finish. Run connect first.")
        answer = client.verify(saved["host"], saved["proof"], saved["secret"], platform=args.platform)
        store.update(key=answer["key"], proof=None, secret=None)
        out("Connected. This is your site key. It is shown once. Set it in the environment where your site runs:")
        out("")
        out("OWD_SITE_KEY=%s" % answer["key"])
        out("")
        out("It is also saved in %s. You can now remove OWD_SITE_PROOF." % store.path)
    elif args.command == "status":
        for text in status_lines(client.site(fresh=True), advice=True):
            out(text)
    elif args.command == "listing":
        site = client.listing(email=args.email, name=args.name, about=args.about, kind=args.kind, contact=args.contact)
        out("Listing saved.")
        for text in status_lines(site):
            out(text)
    elif args.command == "visits":
        for text in visits_lines(client.visits()):
            out(text)
    elif args.command == "buy":
        url = client.order(args.kind, args.email)
        out("Open this page to pay by card:")
        out(url)
    elif args.command == "report":
        for text in report_lines(client.report()):
            out(text)
    elif args.command == "badge":
        out(badge_line(client.badge_check()))
    elif args.command == "recheck":
        answer = client.recheck()
        out("Score: %s" % ("%s out of 100" % answer["score"] if answer.get("score") is not None else "not checked yet"))
        out("Checked: %s" % (day(answer.get("checked_at")) or "not yet"))
    else:
        return 2
    return 0


def main(argv=None, out=None):
    parser = _parser()
    args = parser.parse_args(argv)
    if not args.command:
        parser.print_help()
        return 2
    try:
        return run(args, out or print)
    except OWDError as error:
        print(error.message, file=sys.stderr)
        return 1
    except OSError as error:
        print("The private file could not be read or written: %s" % error.strerror, file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())
