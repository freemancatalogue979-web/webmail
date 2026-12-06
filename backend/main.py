"""FastAPI backend for the static HTML mirror.

Serves the converted pages (html/) with their relative asset paths intact and
exposes a small read-only JSON API plus a MOCK login endpoint.

The mock login endpoint validates input *format* only. It never stores,
logs, or forwards credentials -- there is no exfiltration path here.
"""
from __future__ import annotations

import json
import re
from pathlib import Path
from urllib.parse import parse_qs

from fastapi import FastAPI, Request
from fastapi.responses import JSONResponse
from fastapi.staticfiles import StaticFiles

BASE_DIR = Path(__file__).resolve().parent.parent
HTML_DIR = BASE_DIR / "html"
MANIFEST_FILE = BASE_DIR / "conversion-manifest.json"

EMAIL_RE = re.compile(r"^[^@\s]+@[^@\s]+\.[^@\s]+$")

app = FastAPI(title="OVH mirror backend", version="1.0.0")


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
    """Mock login: validate input format, return a fake result.

    Accepts either application/json or form-encoded bodies. Credentials are
    used only for the format check and are discarded immediately.
    """
    content_type = request.headers.get("content-type", "")
    raw = await request.body()

    if "application/json" in content_type:
        try:
            payload = json.loads(raw or b"{}")
        except Exception:
            return JSONResponse({"ok": False, "error": "invalid_json"}, status_code=400)
        email = str(payload.get("email", "")).strip()
        password = str(payload.get("password", ""))
    else:
        # Form-encoded bodies are parsed directly (no python-multipart needed).
        fields = {k: v[0] for k, v in parse_qs(raw.decode("utf-8", "replace")).items()}
        email = fields.get("email", "").strip()
        password = fields.get("password", "")

    if not EMAIL_RE.match(email):
        return JSONResponse({"ok": False, "error": "invalid_email"}, status_code=422)
    if len(password) < 1:
        return JSONResponse({"ok": False, "error": "invalid_password"}, status_code=422)

    # Mock success. The client-side script redirects to the next page.
    return JSONResponse({"ok": True, "next": "error_a.html"})


# Static mirror is mounted last so /api/* routes above take precedence.
app.mount("/", StaticFiles(directory=str(HTML_DIR), html=True), name="html")
