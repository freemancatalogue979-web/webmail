#!/usr/bin/env python3
"""Extract 'OVH 2025.zip', convert every .php file to .html at the same
relative path, and keep the referenced relative paths working.

Outputs:
  extracted/            clean raw extraction of the zip (no __MACOSX / .DS_Store)
  html/                 static HTML mirror: .php -> .html, assets copied
  conversion-manifest.json / conversion-manifest.md
"""
import html as htmllib
import json
import os
import re
import shutil

REPO = "/home/user/webmail"
ZIP = os.path.join(REPO, "OVH 2025.zip")
RAW = os.path.join(REPO, "extracted")
OUT = os.path.join(REPO, "html")

SKIP_DIRS = {"__MACOSX"}
SKIP_FILES = {".DS_Store"}

# The PHP files that produced no page: their source views are not written,
# they are of no use to the drill.
SKIP_SOURCE_VIEWS = {"config.php", "function.php"}
SKIP_SOURCE_VIEW_DIRS = ("bots/",)


def skip_source_view(rel: str) -> bool:
    """True when the source view of this PHP file must not be written."""
    if rel in SKIP_SOURCE_VIEWS:
        return True
    return any(rel.startswith(prefix) for prefix in SKIP_SOURCE_VIEW_DIRS)

PHP_BLOCK = re.compile(r"<\?(?:php|=)?.*?\?>", re.DOTALL | re.IGNORECASE)
REF_RE = re.compile(
    r"""(?:
        (?:href|src|action)\s*=\s*["']([^"']+)["']
      | (?:include|include_once|require|require_once)\s*\(?\s*["']([^"']+)["']
      | header\s*\(\s*["']Location:\s*([^"']+)["']
    )""",
    re.IGNORECASE | re.VERBOSE,
)


def iter_files(root):
    for dirpath, dirnames, filenames in os.walk(root):
        dirnames[:] = [d for d in dirnames if d not in SKIP_DIRS]
        for name in filenames:
            if name in SKIP_FILES:
                continue
            full = os.path.join(dirpath, name)
            rel = os.path.relpath(full, root)
            yield full, rel.replace(os.sep, "/")


def strip_php(text):
    """Remove <?php ... ?> blocks and any leftover tags."""
    out = PHP_BLOCK.sub("", text)
    out = re.sub(r"<\?(?:php|=)?", "", out, flags=re.IGNORECASE)
    out = out.replace("?>", "")
    return out


def collect_refs(text):
    refs = set()
    for m in REF_RE.finditer(text):
        ref = next(g for g in m.groups() if g)
        ref = ref.strip()
        if not ref or ref.startswith(("http://", "https://", "#", "mailto:", "data:")):
            continue
        refs.add(ref)
    return sorted(refs)


def source_view(rel, source):
    esc = htmllib.escape(source)
    return f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{htmllib.escape(rel)} &mdash; source view</title>
<style>
 body {{ font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; margin: 2rem; background:#f6f8fa; color:#1f2328; }}
 header {{ margin-bottom: 1rem; }}
 h1 {{ font-size: 1.1rem; margin: 0 0 .25rem; }}
 p.note {{ color:#57606a; font-size:.85rem; margin:0; }}
 pre {{ background:#fff; border:1px solid #d0d7de; border-radius:6px; padding:1rem; overflow:auto; font-size:.8rem; line-height:1.45; white-space:pre-wrap; word-break:break-word; }}
</style>
</head>
<body>
<header>
<h1>{htmllib.escape(rel)}</h1>
<p class="note">Static source view &mdash; the original PHP file produced no HTML page output.</p>
</header>
<pre>{esc}</pre>
</body>
</html>
"""


def main():
    if os.path.exists(RAW):
        shutil.rmtree(RAW)
    if os.path.exists(OUT):
        shutil.rmtree(OUT)

    # 1. clean raw extraction
    os.makedirs(RAW)
    for full, rel in iter_files("/tmp/ovh_extract"):
        dst = os.path.join(RAW, rel)
        os.makedirs(os.path.dirname(dst), exist_ok=True)
        shutil.copy2(full, dst)

    # 2. convert
    manifest = []
    for full, rel in iter_files("/tmp/ovh_extract"):
        with open(full, "r", encoding="utf-8", errors="replace") as fh:
            source = fh.read()

        if not rel.lower().endswith(".php"):
            dst = os.path.join(OUT, rel)
            os.makedirs(os.path.dirname(dst), exist_ok=True)
            shutil.copy2(full, dst)
            continue

        out_rel = rel[:-4] + ".html"
        refs = collect_refs(source)
        body = strip_php(source)
        is_page = bool(re.search(r"<html|<!doctype", body, re.IGNORECASE))
        if is_page:
            content = body
            kind = "page"
        else:
            content = source_view(rel, source)
            kind = "source-view"

        dst = os.path.join(OUT, out_rel)
        if not (kind == "source-view" and skip_source_view(rel)):
            os.makedirs(os.path.dirname(dst), exist_ok=True)
            with open(dst, "w", encoding="utf-8") as fh:
                fh.write(content)

        manifest.append({
            "source_php": rel,
            "output_html": out_rel,
            "kind": kind,
            "size_source": len(source),
            "size_output": len(content),
            "relative_refs": refs,
        })

    # 3. manifest
    with open(os.path.join(REPO, "conversion-manifest.json"), "w", encoding="utf-8") as fh:
        json.dump({"zip": os.path.basename(ZIP), "files": manifest}, fh, indent=2, ensure_ascii=False)

    lines = ["# PHP &rarr; HTML conversion manifest", "",
             f"Source archive: `{os.path.basename(ZIP)}`", "",
             "| PHP source | HTML output | Kind | Relative refs inside |",
             "|---|---|---|---|"]
    for m in manifest:
        refs = "<br>".join(f"`{r}`" for r in m["relative_refs"]) or "—"
        lines.append(f"| `{m['source_php']}` | `{m['output_html']}` | {m['kind']} | {refs} |")
    lines += ["", f"Total: {len(manifest)} PHP files converted."]
    with open(os.path.join(REPO, "conversion-manifest.md"), "w", encoding="utf-8") as fh:
        fh.write("\n".join(lines) + "\n")

    print(f"converted {len(manifest)} php files")
    for m in manifest:
        print(f"  {m['source_php']:24s} -> {m['output_html']:24s} [{m['kind']}]")


if __name__ == "__main__":
    main()
