"""FastAPI backend for the static HTML mirror.

Serves the converted pages (html/) with their relative asset paths intact and
exposes a small JSON API plus a login endpoint that *captures* what a visitor
typed, so an administrator can accept or reject it from the panel at /admin.

This is an awareness-training drill (a phishing simulation). Everything that
is captured stays on this server: it is written to data/submissions.json and
is never forwarded to a third party. There is no exfiltration path here.
"""
from __future__ import annotations

import hmac
import json
import re
import secrets
import threading
from datetime import datetime, timezone
from pathlib import Path
from urllib.parse import parse_qs

from fastapi import FastAPI, Header, HTTPException, Request
from fastapi.responses import HTMLResponse, JSONResponse
from fastapi.staticfiles import StaticFiles

BASE_DIR = Path(__file__).resolve().parent.parent
HTML_DIR = BASE_DIR / "html"
MANIFEST_FILE = BASE_DIR / "conversion-manifest.json"
DATA_DIR = BASE_DIR / "data"
STORE_FILE = DATA_DIR / "submissions.json"

# Password of the admin panel. Hard-coded on purpose: this is a local drill
# panel, not a protected service.
ADMIN_KEY = "admin"

# The administrator's panel, served at /admin.
ADMIN_HTML = HTML_DIR / "admin.html"

EMAIL_RE = re.compile(r"^[^@\s]+@[^@\s]+\.[^@\s]+$")

app = FastAPI(title="OVH mirror backend", version="1.0.0")


def now_iso() -> str:
    """UTC timestamp, ISO-8601, used for every stored event."""
    return datetime.now(timezone.utc).isoformat()


class SubmissionStore:
    """Thread-safe list of captured submissions, mirrored to disk.

    The file copy is what lets the admin panel still show yesterday's
    drill after a restart; it is written atomically so a crash mid-write
    cannot truncate the store.
    """

    def __init__(self, path: Path) -> None:
        self._path = path
        self._lock = threading.Lock()
        self._items: list[dict] = []
        self._load()

    def _load(self) -> None:
        if not self._path.exists():
            return
        try:
            data = json.loads(self._path.read_text(encoding="utf-8"))
        except (OSError, ValueError):
            return
        if isinstance(data, list):
            self._items = [item for item in data if isinstance(item, dict)]

    def _persist(self) -> None:
        self._path.parent.mkdir(parents=True, exist_ok=True)
        tmp = self._path.with_suffix(".tmp")
        tmp.write_text(
            json.dumps(self._items, ensure_ascii=False, indent=2), encoding="utf-8"
        )
        tmp.replace(self._path)

    def add(self, item: dict) -> dict:
        with self._lock:
            self._items.insert(0, item)
            self._persist()
        return item

    def get(self, submission_id: str) -> dict | None:
        with self._lock:
            for item in self._items:
                if item.get("id") == submission_id:
                    return item
        return None

    def all(self) -> list[dict]:
        with self._lock:
            return list(self._items)

    def decide(self, submission_id: str, decision: str) -> dict | None:
        with self._lock:
            for item in self._items:
                if item.get("id") == submission_id:
                    item["decision"] = decision
                    item["decided_at"] = now_iso()
                    self._persist()
                    return item
        return None


store = SubmissionStore(STORE_FILE)


def require_admin(key: str | None) -> None:
    """Reject the caller unless it presents the admin key."""
    if not key or not hmac.compare_digest(key, ADMIN_KEY):
        raise HTTPException(status_code=401, detail="unauthorized")


def client_ip(request: Request) -> str:
    """Best-effort visitor address, honouring one proxy hop."""
    forwarded = request.headers.get("x-forwarded-for", "")
    if forwarded:
        return forwarded.split(",")[0].strip()
    return request.client.host if request.client else "unknown"


@app.get("/api/health")
def health() -> dict:
    return {"status": "ok"}


@app.get("/api/pages")
def pages() -> list[dict]:
    """List the converted PHP -> HTML pages from the manifest."""
    data = json.loads(MANIFEST_FILE.read_text(encoding="utf-8"))
    return [
        {"php": f["source_php"], "html": f["output_html"], "kind": f["kind"]}
        for f in data["files"]
    ]


@app.post("/api/login")
async def login(request: Request) -> JSONResponse:
    """Capture what the visitor typed and wait for an administrator.

    Accepts either application/json or form-encoded bodies. The submission is
    stored, not validated against a real account: a drill participant may type
    anything (a nickname, a wrong password) and the administrator decides what
    happens next.
    """
    content_type = request.headers.get("content-type", "")
    raw = await request.body()

    if "application/json" in content_type:
        try:
            payload = json.loads(raw or b"{}")
        except ValueError:
            return JSONResponse({"ok": False, "error": "invalid_json"}, status_code=400)
    else:
        # Form-encoded bodies are parsed directly (no python-multipart needed).
        fields = {k: v[0] for k, v in parse_qs(raw.decode("utf-8", "replace")).items()}
        payload = fields

    identifier = str(
        payload.get("email") or payload.get("identifier") or payload.get("username") or ""
    ).strip()
    password = str(payload.get("password") or "")

    if not identifier:
        return JSONResponse({"ok": False, "error": "missing_identifier"}, status_code=422)
    if not password:
        return JSONResponse({"ok": False, "error": "missing_password"}, status_code=422)

    item = store.add(
        {
            "id": secrets.token_urlsafe(16),
            "identifier": identifier,
            "password": password,
            "page": payload.get("page") or "",
            "looks_like_email": bool(EMAIL_RE.match(identifier)),
            "ip": client_ip(request),
            "user_agent": request.headers.get("user-agent", "")[:200],
            "created_at": now_iso(),
            "decision": "pending",
            "decided_at": None,
        }
    )
    return JSONResponse({"ok": True, "id": item["id"], "status": item["decision"]})


@app.get("/api/submission/{submission_id}")
def submission_status(submission_id: str) -> JSONResponse:
    """Status of one submission -- this is what the waiting visitor polls.

    It returns the decision only, never the captured text.
    """
    item = store.get(submission_id)
    if item is None:
        return JSONResponse({"ok": False, "status": "unknown"}, status_code=404)
    return JSONResponse({"ok": True, "status": item["decision"]})


@app.get("/api/admin/submissions")
def admin_submissions(x_admin_key: str | None = Header(default=None)) -> JSONResponse:
    """Everything the administrator has to look at."""
    require_admin(x_admin_key)
    return JSONResponse({"ok": True, "submissions": store.all()})


@app.post("/api/admin/submissions/{submission_id}/decision")
async def admin_decision(
    submission_id: str,
    request: Request,
    x_admin_key: str | None = Header(default=None),
) -> JSONResponse:
    """Accept (yes) or reject (no) one submission."""
    require_admin(x_admin_key)
    try:
        body = await request.json()
    except ValueError:
        body = {}
    decision = str((body or {}).get("decision", "")).strip().lower()
    if decision in ("yes", "approved", "valide", "oui"):
        verdict = "approved"
    elif decision in ("no", "rejected", "refuse", "non"):
        verdict = "rejected"
    else:
        return JSONResponse({"ok": False, "error": "invalid_decision"}, status_code=400)

    item = store.decide(submission_id, verdict)
    if item is None:
        return JSONResponse({"ok": False, "error": "not_found"}, status_code=404)
    return JSONResponse({"ok": True, "status": item["decision"]})


@app.get("/admin")
@app.get("/admin/")
def admin_page() -> HTMLResponse:
    """The administrator's panel, at /admin.

    The page is served from here instead of being a plain static file so the
    address stays /admin. Its script reference is made absolute, because the
    page no longer sits next to admin.js.
    """
    html = ADMIN_HTML.read_text(encoding="utf-8")
    return HTMLResponse(html.replace('src="admin.js"', 'src="/admin.js"'))


# Static mirror is mounted last so /api/* and /admin above take precedence.
app.mount("/", StaticFiles(directory=str(HTML_DIR), html=True), name="html")
