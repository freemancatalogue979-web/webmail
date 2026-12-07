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
2. `html/app.js` posts them to `POST /api/login`; the server records the
   submission and the page waits, the button showing *« Vérification en
   cours… »*.
3. The administrator opens `html/admin.html`, sees the submission in the
   table and clicks **Oui — valider** or **Non — refuser**.
4. The waiting page polls `GET /api/submission/{id}`:
   - **Oui** → the participant is sent to <https://www.google.com>.
   - **Non** → the form shows *« Identifiant ou mot de passe incorrect.
     Veuillez réessayer. »* and the participant may try again.

## Admin panel

`html/admin.html` (with `html/admin.js`) lists every submission: the
identifier, the password, the page it came from, the visitor address, the
time and the decision. Passwords are blurred until *Afficher les mots de
passe* is pressed.

The panel asks for the administrator key, which is read from the
`ADMIN_KEY` environment variable (default `admin`):

```bash
ADMIN_KEY='choose-something-else' ./run_backend.sh
```

The captured values are written to `data/submissions.json` (git-ignored) so
the panel still shows yesterday's drill after a restart. Nothing is forwarded
to a third party: there is no exfiltration path in this backend.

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
