# FastAPI backend for the HTML mirror

Serves `html/` (the converted PHP → HTML pages) with all relative asset paths
intact, plus a small JSON API.

## Run

```bash
pip install -r backend/requirements.txt
./run_backend.sh            # or: uvicorn backend.main:app --host 0.0.0.0 --port 8000
```

## Hosting on cPanel instead

This backend needs Python, which shared hosting does not have. The `cpanel/`
folder holds a **PHP version of the same API**: upload the contents of
`html/` and of `cpanel/` to `public_html`, copy `cpanel/config.js` over
`html/config.js` (that one file tells the pages which API to use), open
`install.php` once and delete it afterwards.

The step-by-step guide is **`cpanel/README-cpanel.md`**. The pages, the admin
panel and the behaviour are exactly the same — only the API behind them
changes.

## The drill flow

1. A participant types an identifier and a password on the mirrored page.
2. The page records the submission and waits, the button showing *« Vérification
   en cours… »*.
3. The administrator opens **http://<host>:8000/admin**, sees the submission in
   the table and clicks **Oui — valider** or **Non — refuser**.
4. The waiting page polls for the decision:
   - **Oui** → the participant is sent to <https://www.google.com>.
   - **Non** → the form shows *« Identifiant ou mot de passe incorrect.
     Veuillez réessayer. »* and the participant may try again.

Every value in the table can be copied with one click: the ⧉ button next to
the identifier or the password copies that single value, **Copier la fiche**
copies both plus the time and the page. The clipboard falls back to
`execCommand` when the panel is served over plain http.

## The admin panel

The panel lives at **`/admin`** (both `/admin` and `/admin/` work) and the
same file is still reachable as the static `/admin.html`. The password is
hard-coded: **`admin`** — it is prefilled in the field, so `Déverrouiller`
is enough. This is a local drill panel, not a protected service; the panel
has to be reachable by the administrator only.

The captured values are written to `data/submissions.json` (git-ignored) so
the panel still shows yesterday's drill after a restart. Nothing is forwarded
to a third party — unless the administrator turns the Telegram notifications
on, which is described below.

## Notifications Telegram

The **Telegram** tab of the panel takes two values:

- **Token du bot** — from [@BotFather](https://t.me/BotFather);
- **Chat ID** — the id of the chat that receives the messages.

**Enregistrer et tester** checks the token against Telegram (`getMe`), stores
both values in `data/settings.json` and sends a test message. **Envoyer un
test** sends another one, **Désactiver** switches the notifications off.

Once it is configured, every new submission sends a message like:

```
Nouvelle saisie — exercice de hameçonnage

Identifiant : obmaa
Mot de passe : ogamki
Page : index.html
Heure : 2026-12-07T10:04:11+00:00
IP : 203.0.113.7
```

The message is sent by the server in a background thread, so it arrives even
if the panel is closed, and the participant is never delayed. The token stays
on the server: the panel only ever receives a masked preview of it.

> To find the chat id: send any message to your bot, then open
> `https://api.telegram.org/bot<token>/getUpdates` and read `chat.id`. For a
> group, it is a negative number such as `-1001234567890`.

In static mode (`?mode=local`) there is no server to hold the token: the
panel sends the notification itself, straight from the browser to Telegram, and
the token only lives in that browser's local storage.

## Two ways to run it

### With the backend (default)

```
POST /api/login                    capture the identifier + password
GET  /api/submission/{id}          status of one submission
GET  /api/admin/submissions        every submission  (X-Admin-Key: admin)
POST /api/admin/submissions/{id}/decision   {"decision": "yes" | "no"}
GET  /api/admin/telegram           is Telegram configured?
POST /api/admin/telegram           {"token": "...", "chat_id": "..."}
POST /api/admin/telegram/test      send a test message
```

### Static mode — no backend at all (`?mode=local`)

Add `?mode=local` to the address and the whole drill runs inside one browser,
with no server and no database:

- the client page (`index.html?mode=local`) writes the submission into the
  browser's `localStorage`;
- the panel (`/admin?mode=local`) reads the same storage, decides, and the
  client picks the decision up within two seconds;
- no administrator password is needed.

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
| `GET /admin` | the administrator's panel (password: `admin`) |
| `GET /api/health` | `{"status": "ok"}` |
| `GET /api/pages` | list of converted PHP → HTML pages (from `conversion-manifest.json`) |
| `POST /api/login` | capture the identifier + password, return the submission id |
| `GET /api/submission/{id}` | status of one submission (`pending` / `approved` / `rejected`) |
| `GET /api/admin/submissions` | every submission (**requires `X-Admin-Key: admin`) |
| `POST /api/admin/submissions/{id}/decision` | `{"decision": "yes" \| "no"}` (**requires `X-Admin-Key: admin`) |
| `GET /api/admin/telegram` | the Telegram settings (masked token) |
| `POST /api/admin/telegram` | save the token + chat id, then send a test |
| `POST /api/admin/telegram/test` | send a test message |
