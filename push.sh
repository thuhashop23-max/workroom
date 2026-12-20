#!/usr/bin/env bash
set -euo pipefail

MSG="${1:-chore: update NexCall AI}"
cd "$(dirname "$0")"

echo "=== NexCall AI One-Push System ==="

BRANCH="$(git rev-parse --abbrev-ref HEAD)"
if [ "$BRANCH" != "main" ]; then
  git checkout main
fi

if [ -n "$(git status --porcelain)" ]; then
  git add -A
  git commit -m "$MSG"
else
  echo "Working tree clean; pushing existing commits..."
fi

echo "Pushing to GitHub (origin/main)..."
git push -u origin main

echo "Push complete! GitHub Actions is building and auto-deploying to https://workroom.thuhashop.com"
