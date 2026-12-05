#!/usr/bin/env bash
# Installs codebase-memory-mcp for a cloud build session, in CLI mode only (AGENTS.md "Code graph").
#
# - Pinned release, Linux x86_64 static build; the archive's SHA-256 is checked against the value below,
#   which was read from the release's checksums.txt on 2026-12-05.
# - The upstream `install` command is NOT run: it registers hooks, skills and agent profiles for every
#   client it finds. No hooks, no watcher, no UI, no auto-indexing, no MCP registration here.
# - Never on the owner's laptop, never on the production server.
#
# Usage: scripts/agent/cbm-install.sh [install-dir]   (default: $HOME/.local/share/cbm)
# Then:  "$DIR/cbm" cli index_repository --repo-path "$PWD"
set -euo pipefail

VERSION=v0.12.1
ASSET=codebase-memory-mcp-linux-amd64-portable.tar.gz
SHA256=8c3d0341064301e78ecc84cf7348d4e2c6562a0f57448243ea560aaa34de36c1
DIR=${1:-$HOME/.local/share/cbm}
REPO_ROOT=$(git -C "$(dirname "$0")" rev-parse --show-toplevel)

[ "$(uname -s)-$(uname -m)" = "Linux-x86_64" ] || { echo "cbm-install: Linux x86_64 only" >&2; exit 1; }

mkdir -p "$DIR/bin" "$DIR/cache"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
curl -fsSL -o "$tmp/$ASSET" "https://github.com/DeusData/codebase-memory-mcp/releases/download/$VERSION/$ASSET"
echo "$SHA256  $tmp/$ASSET" | sha256sum -c --quiet -
tar -xzf "$tmp/$ASSET" -C "$tmp" codebase-memory-mcp
install -m 0755 "$tmp/codebase-memory-mcp" "$DIR/bin/codebase-memory-mcp"

# The wrapper keeps the index outside the repository and confines indexing to this checkout.
cat > "$DIR/cbm" <<EOF
#!/bin/sh
export CBM_CACHE_DIR="$DIR/cache"
export CBM_ALLOWED_ROOT="$REPO_ROOT"
export CBM_WORKERS=2
export CBM_MEM_BUDGET_MB=2048
exec "$DIR/bin/codebase-memory-mcp" "\$@"
EOF
chmod 0755 "$DIR/cbm"

"$DIR/cbm" config set auto_index false >/dev/null
"$DIR/cbm" config set auto_watch false >/dev/null
"$DIR/cbm" config set watcher_enabled false >/dev/null
"$DIR/cbm" config set ui_enabled false >/dev/null
"$DIR/cbm" --version
