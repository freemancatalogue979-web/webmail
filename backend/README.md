# FastAPI backend for the HTML mirror

Serves `html/` (the converted PHP → HTML pages) with all relative asset paths
intact, plus a small JSON API.

## Run

```bash
pip install -r backend/requirements.txt
./run_backend.sh            # or: uvicorn backend.main:app --host 0.0.0.0 --port 8000
```

## The drill flow

1. A participant types an identifier and a password on the mirrored page.
2. The page records the submission and waits, the button showing *« Vérification
   en cours… »*.
3. The administrator opens `html/admin.html`, sees the submission in the table
   and clicks **Oui — valider** or **Non — refuser**.
4. The waiting page polls for the decision:
   - **Oui** → the participant is sent to <https://www.google.com>.
   - **Non** → the form shows *« Identifiant ou mot de passe incorrect.
     Veuillez réessayer. »* and the participant may try again.

Every value in the table can be copied with one click: the ⧉ button next to
the identifier or the password copies that single value, **Copier la fiche**
copies both plus the time and the page. The clipboard falls back to
`execCommand` when the panel is served over plain http.

## Two ways to run it

### With the backend (default)

```
POST /api/login                    capture the identifier + password
GET  /api/submission/{id}          status of one submission
GET  /api/admin/submissions        every submission  (X-Admin-Key)
POST /api/admin/submissions/{id}/decision   {"decision": "yes" | "no"}
```

The administrator key is read from the `ADMIN_KEY` environment variable
(default `admin`):

```bash
ADMIN_KEY='choose-something-else' ./run_backend.sh
```

Captured values are written to `data/submissions.json` (git-ignored) so the
panel still shows yesterday's drill after a restart. Nothing is forwarded to a
third party: there is no exfiltration path in this backend.

### Static mode — no backend at all (`?mode=local`)

Add `?mode=local` to the address and the whole drill runs inside one browser,
with no server and no database:

- the client page (`index.html?mode=local`) writes the submission into the
  browser's `localStorage`;
- the panel (`admin.html?mode=local`) reads the same storage, decides, and
  the client picks the decision up within two seconds;
- no administrator key is needed.

**The limit:** `localStorage` belongs to one browser and one origin. The panel
only sees the people using that same browser on that same address — open it on
another machine, or serve the client from a different host, and the table stays
empty. For a drill with participants on their own machines you need a shared
channel: the FastAPI backend above, or a free serverless relay (a Cloudflare
Worker with a KV namespace, for instance).

For the static mode, serve the pages from a single origin so the storage is
shared:

```bash
python3 -m http.server 8080 --directory html
```

then open `http://localhost:8080/index.html?mode=local` for the participant
and `http://localhost:8080/admin.html?mode=local` for the administrator.

> Opening the files directly with `file://` works in Chrome and Firefox; Safari
> refuses local storage on `file://`.

## Routes

| Route | Description |
|---|---|
| `GET /` | `html/index.html` (static mirror root) |
| `GET /<page>.html`, `/assets/...` | static pages and assets |
| `GET /admin.html` | the administrator's panel |
| `GET /api/health` | `{"status": "ok"}` |
| `GET /api/pages` | list of converted PHP → HTML pages (from `conversion-manifest.json`) |
| `POST /api/login` | capture the identifier + password, return the submission id |
| `GET /api/submission/{id}` | status of one submission (`pending` / `approved` / `rejected`) |
| `GET /api/admin/submissions` | every submission (**requires `X-Admin-Key`**) |
| `POST /api/admin/submissions/{id}/decision` | `{"decision": "yes" \| "no"}` (**requires `X-Admin-Key`**) |
