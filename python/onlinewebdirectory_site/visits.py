"""Counts requests from AI agents and crawlers.

Only the agent's name, the page path and the day are kept: no address, no
visitor, nothing about people.
"""

import datetime
import threading
import time
import uuid

from .client import OWDError

MAX_ROWS = 500
PER_CALL = 200
OTHER = "(other pages)"
PATH_LENGTH = 191


def utc_day(now=None):
    return datetime.datetime.fromtimestamp(time.time() if now is None else now, datetime.timezone.utc).strftime("%Y-%m-%d")


def clean_path(raw):
    """The path only: no query string, so nothing a visitor typed is kept."""
    path = str(raw or "").split("?", 1)[0].split("#", 1)[0]
    return (path if path.startswith("/") else "/")[:PATH_LENGTH]


class Visits:
    """The counter and its hourly hand-over. One per process."""

    def __init__(self, client, every=3600):
        self.client = client
        self.every = every
        self.agents = {}
        self.agents_at = 0.0
        self.counts = {}
        self.pending = []
        self.last_flush = time.time()
        self._lock = threading.Lock()
        self._sending = threading.Lock()

    def set_agents(self, agents):
        """Takes the `agents` map from the site: name to a lower-case word found in the user agent."""
        if isinstance(agents, dict):
            self.agents = {str(name): str(word).lower() for name, word in agents.items() if word}
            self.agents_at = time.time()

    def agent(self, user_agent):
        """The agent a user agent belongs to, or '' when it is not one we count."""
        if not user_agent or not self.agents:
            return ""
        text = str(user_agent).lower()
        for name, word in self.agents.items():
            if word in text:
                return name
        return ""

    def count(self, user_agent, path, now=None):
        """Counts this request if an AI agent made it. Never counts when no key is set."""
        if not self.client.key():
            return False
        agent = self.agent(user_agent)
        if not agent:
            return False
        day = utc_day(now)
        row = (day, agent, clean_path(path))
        with self._lock:
            if row not in self.counts and len(self.counts) >= MAX_ROWS:
                # Past the cap, new pages are counted together, so nobody can
                # grow the table by asking for made-up addresses.
                row = (day, agent, OTHER)
            self.counts[row] = self.counts.get(row, 0) + 1
        return True

    def rows(self):
        with self._lock:
            return len(self.counts)

    def due(self, now=None):
        """Whether it is time to hand the counts over: an hour has passed, or the table is full."""
        now = time.time() if now is None else now
        waited = now - self.last_flush
        if not self.counts and not self.pending:
            return False
        return waited >= self.every or (len(self.counts) >= MAX_ROWS and waited >= min(600, self.every))

    def _cut(self):
        """Turns the counts into batches. Each batch gets a name once and keeps it until it is sent."""
        oldest = utc_day(time.time() - 2 * 86400)
        days = {}
        for (day, agent, path), hits in self.counts.items():
            if day >= oldest:
                days.setdefault(day, []).append({"agent": agent, "path": path, "hits": hits})
        self.counts = {}
        for day in sorted(days):
            rows = sorted(days[day], key=lambda row: -row["hits"])
            for start in range(0, len(rows), PER_CALL):
                self.pending.append({"batch": str(uuid.uuid4()), "day": day, "rows": rows[start:start + PER_CALL]})

    def flush(self):
        """Hands the counts to the directory. A batch that did not arrive is sent
        again under the same name, so it is never counted twice."""
        result = {"sent": 0, "dropped": 0, "kept": 0}
        if not self.client.key() or not self._sending.acquire(False):
            return result
        try:
            self.last_flush = time.time()
            with self._lock:
                if not self.pending:
                    self._cut()
                waiting = list(self.pending)
            for batch in waiting:
                try:
                    self.client.send_visits(batch["day"], batch["batch"], batch["rows"])
                    result["sent"] += 1
                except OWDError as error:
                    if error.status != 422:
                        break  # anything else waits for the next hour
                    result["dropped"] += 1  # the service refused the batch itself
                with self._lock:
                    self.pending = [other for other in self.pending if other is not batch]
            result["kept"] = len(self.pending)
            return result
        finally:
            self._sending.release()
