#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

cmd="${1:-verify-all}"

run_lint() {
  find . \( -path ./vendor -o -path ./node_modules -o -path ./.git \) -prune -o -type f -name '*.php' -print0 \
    | xargs -0 -n1 php -l >/dev/null
  if [ -f lib/wenpai-admin-ui/VENDOR_MANIFEST.sha256 ]; then
    (cd lib/wenpai-admin-ui && grep -v '^#' VENDOR_MANIFEST.sha256 | sha256sum -c - >/dev/null)
  fi
  if [ -f lib/wenpai-admin-ui/scripts/wenpai-admin-lint.py ]; then
    python3 lib/wenpai-admin-ui/scripts/wenpai-admin-lint.py --plugin-root "$ROOT" --strict >/dev/null
  fi
  if [ -f scripts/public-docs-gate.py ]; then
    python3 scripts/public-docs-gate.py >/dev/null
  fi
  echo "LINT PASS (wpphoto)"
}

run_test() {
  php tests/run.php
  echo "TEST PASS (wpphoto)"
}

run_package() {
  python3 scripts/build-candidate.py --check
  out_dir="${GATE_OUTPUT_DIR:-/tmp/wenpai-gate-pkg/wpphoto}"
  mkdir -p "$out_dir"
  zip_out="$out_dir/wpphoto-candidate.zip"
  python3 scripts/build-candidate.py --output "$zip_out"
  if grep -q -- '--unpack-only' scripts/plugin-check.sh 2>/dev/null; then
    bash scripts/plugin-check.sh --unpack-only --zip="$zip_out"
  fi
  echo "PACKAGE PASS (wpphoto)"
}

case "$cmd" in
  lint) run_lint ;;
  test) run_test ;;
  package) run_package ;;
  verify-all)
    run_lint
    run_test
    run_package
    echo "VERIFY-ALL PASS (wpphoto)"
    ;;
  *)
    echo "Usage: $0 {lint|test|package|verify-all}" >&2
    exit 2
    ;;
esac
