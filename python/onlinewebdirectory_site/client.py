"""Talks to Online Web Directory. Nothing is sent until the owner connects the site."""

import json
import os
import threading
import time
import urllib.error
import urllib.request

from .store import Store

VERSION = "1.0.0"
DEFAULT_API = "https://onlinewebdirectory.net"
UNREACHABLE = "Online Web Directory could not be reached. Try again in a moment."
NO_ANSWER = "Online Web Directory gave no answer. Try again in a moment."
NOT_CONNECTED = "This site is not connected yet. Run connect, then verify."
STATE_FOR = 600  # seconds the site's answer is kept


class OWDError(Exception):
    """A refusal. `message` holds the service's own words, `status` the HTTP status (0 when there was none)."""

    def __init__(self, message, status=0):
        super().__init__(message)
        self.message = message
        self.status = status


def clean_host(raw):
    """The host as the directory names it: lower case, no scheme, no path, no www."""
    host = str(raw or "").strip().lower()
    if "://" in host:
        host = host.split("://", 1)[1]
    host = host.split("/", 1)[0].split("?", 1)[0].split("#", 1)[0]
    if host.startswith("www."):
        host = host[4:]
    return host


class Client:
    """Every call in the service contract."""

    def __init__(self, api=None, key=None, store=None, timeout=20, platform="python"):
        self.api = (api or os.environ.get("OWD_API") or DEFAULT_API).rstrip("/")
        self.store = store if store is not None else Store()
        self.timeout = timeout
        self.platform = platform
        self._given = key
        self._key = None
        self._dead = None
        self._looked_at = 0.0
        self._state = None
        self._state_at = 0.0
        self._lock = threading.Lock()

    # --- the key ---------------------------------------------------------

    def key(self):
        """The site key: OWD_SITE_KEY, else the local file. None when there is none."""
        if self._key:
            return self._key
        now = time.time()
        if now - self._looked_at < 30:
            return None
        return self.reload()

    def reload(self):
        """Looks for the key again now."""
        self._looked_at = time.time()
        for found in (self._given, os.environ.get("OWD_SITE_KEY"), self.store.get("key")):
            if found and found != self._dead:
                self._key = found
                return found
        self._key = None
        return None

    def forget_key(self):
        """After a 401: the key is no longer valid, so it is dropped everywhere this package keeps it."""
        with self._lock:
            dead = self._key
            self._dead = dead or self._dead
            self._key = None
            self._state = None
            try:
                if dead and self.store.get("key") == dead:
                    self.store.update(key=None)
            except OSError:
                pass

    # --- one call --------------------------------------------------------

    def call(self, method, path, body=None, keyed=True):
        """One call. Returns the decoded body or raises OWDError carrying the service's own words."""
        headers = {
            "Accept": "application/json",
            "Content-Type": "application/json",
            "User-Agent": "onlinewebdirectory-site-python/" + VERSION,
        }
        if keyed:
            key = self.key()
            if not key:
                raise OWDError(NOT_CONNECTED, 0)
            headers["Authorization"] = "Bearer " + key
        data = json.dumps(body).encode("utf-8") if body is not None else None
        request = urllib.request.Request(self.api + "/v1/" + path.lstrip("/"), data=data, headers=headers, method=method)
        try:
            with urllib.request.urlopen(request, timeout=self.timeout) as response:
                status, raw = response.status, response.read()
        except urllib.error.HTTPError as error:
            status = error.code
            try:
                raw = error.read()
            except Exception:
                raw = b""
        except Exception:
            raise OWDError(UNREACHABLE, 0) from None
        try:
            answer = json.loads(raw.decode("utf-8"))
        except (ValueError, UnicodeDecodeError):
            answer = None
        if 200 <= status < 300 and isinstance(answer, dict):
            return answer
        if status == 401 and keyed:
            self.forget_key()
        words = answer.get("error") if isinstance(answer, dict) else None
        raise OWDError(str(words) if words else NO_ANSWER, status)

    # --- joining ---------------------------------------------------------

    def connect(self, host):
        """Step one: asks for a proof to serve and a secret to keep."""
        return self.call("POST", "site/connect", {"host": clean_host(host)}, keyed=False)

    def verify(self, host, proof, secret, platform=None, version=VERSION):
        """Step two: the service reads the proof file once and hands back the key."""
        answer = self.call(
            "POST",
            "site/verify",
            {"host": clean_host(host), "proof": proof, "secret": secret, "platform": platform or self.platform, "version": version},
            keyed=False,
        )
        if not answer.get("key"):
            raise OWDError(NO_ANSWER, 0)
        self._dead = None
        self._key = str(answer["key"])
        if isinstance(answer.get("site"), dict):
            self._remember(answer["site"])
        return answer

    # --- the site --------------------------------------------------------

    def _remember(self, state):
        self._state = state
        self._state_at = time.time()
        return state

    def last_site(self):
        """What the service last said, without asking again. None when nothing is known."""
        return self._state

    def site(self, fresh=False):
        """The site as the service sees it, kept for ten minutes."""
        if not fresh and self._state is not None and time.time() - self._state_at < STATE_FOR:
            return self._state
        return self._remember(self.call("GET", "site"))

    def listing(self, email=None, name=None, about=None, kind=None, contact=None):
        """Saves the free listing. Returns the site."""
        body = {"email": email, "name": name, "about": about, "kind": kind, "contact": contact}
        return self._remember(self.call("POST", "site/listing", {k: v for k, v in body.items() if v is not None}))

    def send_visits(self, day, batch, rows):
        """Hands over counts. Returns how many rows were counted."""
        return self.call("POST", "site/visits", {"day": day, "batch": batch, "rows": rows}).get("counted", 0)

    def visits(self):
        return self.call("GET", "site/visits")

    def order(self, kind, email):
        """Opens a payment. Returns the page to pay on."""
        return self.call("POST", "site/orders", {"kind": kind, "email": email}).get("url", "")

    def report(self):
        return self.call("GET", "site/report")

    def recheck(self):
        answer = self.call("POST", "site/recheck")
        if isinstance(answer.get("site"), dict):
            self._remember(answer["site"])
        return answer

    def badge_check(self):
        """Asks the service to look for the badge on the home page. Returns {"badge": "found", "missing" or "wait", "site": ...}."""
        answer = self.call("POST", "site/badge")
        if isinstance(answer.get("site"), dict):
            self._remember(answer["site"])
        return answer
