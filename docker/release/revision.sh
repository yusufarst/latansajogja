#!/usr/bin/env bash
# Prints the `org.opencontainers.image.revision` label of an image (the full commit SHA the image was built from), read
# from the image configuration on stdin as `docker buildx imagetools inspect <ref> --format '{{json .Image}}'` prints it.
# That output is indented JSON ("key": "value", one key per line), so the label is read with jq from .config.Labels,
# never matched as text (a pattern without the space after the colon never matched and failed the approval, LJ-022).
# The input is read as data and nothing is evaluated. Prints nothing and exits 1 unless the label is a 40-character
# lowercase hexadecimal SHA. Used by release.yml and release-approval.yml (docs/07-DEPLOYMENT.md §2).
set -euo pipefail

revision=$(jq -r '.config.Labels["org.opencontainers.image.revision"] // empty' 2> /dev/null || true)
[[ $revision =~ ^[0-9a-f]{40}$ ]] || exit 1
printf '%s\n' "$revision"
