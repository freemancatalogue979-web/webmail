# FastAPI backend for the HTML mirror

Serves `html/` (the converted PHP → HTML pages) with all relative asset paths
intact, plus a small JSON API.

## Run

```bash
pip install -r backend/requirements.txt
./run_backend.sh            # or: uvicorn backend.main:app --host 0.0.0.0 --port 8000
```

## Routes

| Route | Description |
|---|---|
| `GET /` | `html/index.html` (static mirror root) |
| `GET /<page>.html`, `/assets/...` | static pages and assets |
| `GET /api/health` | `{"status": "ok"}` |
| `GET /api/pages` | list of converted PHP → HTML pages (from `conversion-manifest.json`) |
| `POST /api/login` | **mock** login: validates email/password *format* only |

`html/app.js` (loaded by `index.html`, `error_a.html`, `error_b.html`) intercepts
the login form and POSTs to `/api/login`; on success it advances to the next
step, mirroring the original flow.

> The mock endpoint never stores, logs, or forwards credentials. There is no
> exfiltration path in this backend.
