"""The small private file that holds the proof, the secret and the key.

It is made with mode 0600. Keep it out of version control.
"""

import json
import os
import tempfile

FILE_NAME = ".owd-site.json"


class Store:
    """Reads and writes `.owd-site.json`."""

    def __init__(self, path=None):
        self.path = path or os.environ.get("OWD_SITE_FILE") or os.path.join(os.getcwd(), FILE_NAME)

    def read(self):
        try:
            with open(self.path, "r", encoding="utf-8") as handle:
                data = json.load(handle)
        except (OSError, ValueError):
            return {}
        return data if isinstance(data, dict) else {}

    def get(self, name):
        value = self.read().get(name)
        return value if isinstance(value, str) and value else None

    def update(self, **changes):
        """Sets the named values. A value of None removes the name."""
        data = self.read()
        for name, value in changes.items():
            if value is None:
                data.pop(name, None)
            else:
                data[name] = value
        self.write(data)
        return data

    def write(self, data):
        folder = os.path.dirname(os.path.abspath(self.path))
        handle, temp = tempfile.mkstemp(prefix=".owd-site.", dir=folder)
        try:
            os.chmod(temp, 0o600)
            with os.fdopen(handle, "w", encoding="utf-8") as out:
                json.dump(data, out, indent=2, sort_keys=True)
                out.write("\n")
            os.replace(temp, self.path)
            os.chmod(self.path, 0o600)
        except BaseException:
            try:
                os.unlink(temp)
            except OSError:
                pass
            raise
