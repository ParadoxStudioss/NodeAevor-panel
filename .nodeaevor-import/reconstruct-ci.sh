#!/usr/bin/env bash
# Read-only reconstruction for disposable CI. This script never pushes a Git ref.
set -euo pipefail
test "${GITHUB_ACTIONS:-}" = true
test "${GITHUB_REPOSITORY:-}" = 'ParadoxStudioss/NodeAevor-panel'
test "${GITHUB_REF:-}" = refs/heads/main
upstream_commit=8fd1225e316c52b2b98a8706e3c35b5ecae01925
upstream_tree=54a15af502f576b6da7e6372a0535f7a10917ccb
candidate_tree=92276c894918671d36a16936fa3e541323a395a2
patch_sha256=af247c63a1be455f0bf8821c7d7d415a3274be25f0bf71027e20e58f3594d7cc
patch_file=.nodeaevor-import/stage01.patch.b64
printf '%s  %s\n' "$patch_sha256" "$patch_file" | sha256sum --check --strict
base64 --decode "$patch_file" | gzip --decompress > "$RUNNER_TEMP/nodeaevor-stage01.patch"
git -c http.https://github.com/.extraheader= fetch --no-tags 'https://github.com/pterodactyl/panel.git' "$upstream_commit"
test "$(git rev-parse "$upstream_commit^{tree}")" = "$upstream_tree"
git update-ref refs/heads/upstream "$upstream_commit"
git worktree add --detach "$RUNNER_TEMP/nodeaevor-source" "$upstream_commit"
cd "$RUNNER_TEMP/nodeaevor-source"
git apply --index --binary --whitespace=nowarn "$RUNNER_TEMP/nodeaevor-stage01.patch"
test "$(git write-tree)" = "$candidate_tree"
printf 'Verified upstream and candidate source trees: %s %s\n' "$upstream_tree" "$candidate_tree"
