"""WSGI and ASGI middleware. Both serve the proof file while the site connects,
count requests from AI agents, and optionally answer /llms.txt."""

from .site import Site, default_site


def _site(site, options):
    if site is not None:
        return site
    return Site(**options) if options else default_site()


class WSGIMiddleware:
    """`application = WSGIMiddleware(application)`"""

    def __init__(self, app, site=None, **options):
        self.app = app
        self.site = _site(site, options)

    def __call__(self, environ, start_response):
        answer = None
        try:
            method = environ.get("REQUEST_METHOD", "GET")
            path = (environ.get("SCRIPT_NAME") or "") + (environ.get("PATH_INFO") or "") or "/"
            answer = self.site.handle(method, path, environ.get("HTTP_USER_AGENT", ""))
        except Exception:
            answer = None
        if answer is None:
            return self.app(environ, start_response)
        _status, headers, body = answer
        start_response("200 OK", headers)
        return [b"" if method.upper() == "HEAD" else body]


class ASGIMiddleware:
    """`app.add_middleware(ASGIMiddleware)` or `application = ASGIMiddleware(application)`"""

    def __init__(self, app, site=None, **options):
        self.app = app
        self.site = _site(site, options)

    async def __call__(self, scope, receive, send):
        if scope.get("type") != "http":
            await self.app(scope, receive, send)
            return
        answer = None
        method = "GET"
        try:
            method = scope.get("method", "GET")
            agent = ""
            for name, value in scope.get("headers") or []:
                if name.lower() == b"user-agent":
                    agent = value.decode("latin-1")
                    break
            answer = self.site.handle(method, scope.get("path") or "/", agent)
        except Exception:
            answer = None
        if answer is None:
            await self.app(scope, receive, send)
            return
        _status, headers, body = answer
        await send({
            "type": "http.response.start",
            "status": 200,
            "headers": [(name.lower().encode("latin-1"), value.encode("latin-1")) for name, value in headers],
        })
        await send({"type": "http.response.body", "body": b"" if method.upper() == "HEAD" else body})
