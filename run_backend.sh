#!/usr/bin/env bash
# Start the FastAPI backend that serves the static HTML mirror.
set -euo pipefail
cd "$(dirname "$0")"
exec uvicorn backend.main:app --host 0.0.0.0 --port "${PORT:-8000}"
