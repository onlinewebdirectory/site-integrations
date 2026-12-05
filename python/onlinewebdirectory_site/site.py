"""One site: the client, the counter and the few files this package answers for."""

import atexit
import os
import threading
import time

from .badge import badge_html
from .client import Client
from .files import llms_text, robots_lines
from .store import Store
from .visits import Visits, clean_path

PROOF_PATH = "/.well-known/owd-site.txt"
LLMS_PATH = "/llms.txt"


class Site:
    """Framework-neutral. The WSGI and ASGI middleware are thin wrappers around `handle`.

    Options, all optional:
      llms_text     the whole llms.txt, in the owner's own words
      llms_pages    a list of pages ({title, url, about}) to make an llms.txt from
      site_name     the heading of a made llms.txt
      site_about    one line under the heading
      skip          path beginnings that are never counted, such as ("/static/", "/admin/")
      every         seconds between hand-overs of the counts (default 3600)
      flush_on_exit hand the counts over when the process stops (default True)
    """

    def __init__(self, client=None, store=None, llms_text=None, llms_pages=None, site_name="", site_about="",
                 skip=(), every=3600, flush_on_exit=True):
        self.store = store if store is not None else (client.store if client is not None else Store())
        self.client = client if client is not None else Client(store=self.store)
        self.visits = Visits(self.client, every=every)
        self.own_llms = llms_text
        self.llms_pages = llms_pages
        self.site_name = site_name
        self.site_about = site_about
        self.skip = tuple(skip or ())
        self._working = threading.Lock()
        self._tried = 0.0
        if flush_on_exit:
            atexit.register(self._goodbye)

    # --- what the service said -------------------------------------------

    def refresh(self):
        """Reads the site now and takes the list of agents to count from it."""
        state = self.client.site(fresh=True)
        self.visits.set_agents(state.get("agents"))
        return state

    def state(self, fresh=False):
        state = self.client.site(fresh=fresh)
        self.visits.set_agents(state.get("agents"))
        return state

    def badge_html(self):
        """The badge for a template, from what the service last said. '' when there is none.
        It never calls the service, so it cannot slow a page down."""
        return badge_html(self.client.last_site() or {})

    # --- files -----------------------------------------------------------

    def proof(self):
        """The proof to serve while connecting: OWD_SITE_PROOF, else the local file."""
        return (os.environ.get("OWD_SITE_PROOF") or self.store.get("proof") or "").strip()

    def llms(self):
        """The llms.txt text, or '' when the owner has not switched it on."""
        if self.own_llms and str(self.own_llms).strip():
            return str(self.own_llms)
        if self.llms_pages:
            return llms_text(self.site_name, self.site_about, self.llms_pages)
        return ""

    @staticmethod
    def robots_lines(bots):
        return robots_lines(bots)

    # --- one request -----------------------------------------------------

    def handle(self, method, path, user_agent):
        """Returns (status, headers, body) when this package answers the request, else None.

        A request that is not answered here is counted if an AI agent made it.
        Counting can never break the request: every failure is swallowed.
        """
        try:
            path = clean_path(path)
            if str(method).upper() in ("GET", "HEAD"):
                if path == PROOF_PATH:
                    proof = self.proof()
                    return self._text(proof) if proof else None
                if path == LLMS_PATH:
                    text = self.llms()
                    if text:
                        return self._text(text)
            if not any(path.startswith(start) for start in self.skip):
                self.visits.count(user_agent, path)
            self._tick()
        except Exception:
            pass
        return None

    @staticmethod
    def _text(body):
        data = body.encode("utf-8")
        return 200, [
            ("Content-Type", "text/plain; charset=utf-8"),
            ("Content-Length", str(len(data))),
            ("Cache-Control", "no-store"),
            ("X-Robots-Tag", "noindex"),
        ], data

    # --- background work -------------------------------------------------

    def _tick(self):
        """From the request path: starts a background thread when the agent list
        is missing or old, or when the counts are due. Never waits for it."""
        if not self.client.key():
            return
        now = time.time()
        visits = self.visits
        if visits.agents_at:
            stale = now - visits.agents_at >= max(visits.every, 600)
        else:
            stale = now - self._tried >= 60
        due = visits.due(now)
        if not (stale or due) or not self._working.acquire(False):
            return
        self._tried = now
        try:
            threading.Thread(target=self._work, args=(due,), name="owd-site", daemon=True).start()
        except Exception:
            self._working.release()

    def _work(self, due):
        try:
            self.refresh()
        except Exception:
            pass
        try:
            if due:
                self.visits.flush()
        except Exception:
            pass
        finally:
            self._working.release()

    def flush(self):
        """Hands the counts over now."""
        return self.visits.flush()

    def _goodbye(self):
        try:
            if self.visits.counts or self.visits.pending:
                self.client.timeout = min(self.client.timeout, 5)
                self.visits.flush()
        except Exception:
            pass


_default = None
_default_lock = threading.Lock()


def default_site():
    """The one Site shared by the middleware and the template helpers in this process."""
    global _default
    with _default_lock:
        if _default is None:
            _default = Site()
        return _default
