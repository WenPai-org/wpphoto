#!/usr/bin/env bash
set -euo pipefail

# Release Plugin Check for WenPai WPPhoto (self-hosted Update URI: https://updates.wenpai.net).
# Workflow: build/locate candidate ZIP -> unpack into clean temp dir -> audit tree
# -> stage unpacked tree into WordPress plugins/ -> run `wp plugin check`.
#
# Ignore ONLY (not submitted to WordPress.org):
#   plugin_updater_detected  : WenPai Update URI (https://updates.wenpai.net)
#   trademarked_term         : "wp" prefix in WPPhoto / wpphoto brand
#
# Usage:
#   bash scripts/plugin-check.sh [--path=<WP_ROOT>] [--zip=dist/wpphoto-0.3.0-candidate.zip]
#   bash scripts/plugin-check.sh --unpack-only [--zip=dist/wpphoto-0.3.0-candidate.zip]

PLUGIN_SLUG="wpphoto"
IGNORE_CODES="plugin_updater_detected,trademarked_term"
WP_PATH=""
ZIP_PATH=""
UNPACK_ONLY=0
EXTRA=()

while [[ $# -gt 0 ]]; do
  case "$1" in
    wpphoto) PLUGIN_SLUG="$1"; shift ;;
    --path=*) WP_PATH="${1#--path=}"; shift ;;
    --path) WP_PATH="${2:-}"; shift 2 ;;
    --zip=*) ZIP_PATH="${1#--zip=}"; shift ;;
    --zip) ZIP_PATH="${2:-}"; shift 2 ;;
    --unpack-only) UNPACK_ONLY=1; shift ;;
    *) EXTRA+=("$1"); shift ;;
  esac
done

REPO_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP_BASE="${TMPDIR:-/tmp}"
TMP_BASE="${TMP_BASE%/}"
STAGE=""
LIVE=""
BACKUP=""
STAGED=0
BUILT_TMP_ZIP=""

cleanup() {
  if [[ -n "$BUILT_TMP_ZIP" ]]; then
    rm -f "$BUILT_TMP_ZIP" "${BUILT_TMP_ZIP}.sha256" "${BUILT_TMP_ZIP%.zip}.manifest.txt"
  fi
  if [[ -n "$STAGE" && -d "$STAGE" ]]; then
    rm -rf "$STAGE"
  fi
  if [[ "$STAGED" -eq 1 ]]; then
    rm -rf "$LIVE"
    if [[ -n "$BACKUP" && -e "$BACKUP" ]]; then
      mv "$BACKUP" "$LIVE"
    fi
  fi
}
trap cleanup EXIT

audit_unpacked_tree() {
  local dir="$1"
  [[ -f "$dir/wpphoto.php" ]] || { echo "unpacked zip missing wpphoto.php" >&2; exit 2; }
  [[ -f "$dir/bisheng.json" ]] || { echo "unpacked zip missing bisheng.json" >&2; exit 2; }
  [[ -f "$dir/readme.txt" ]] || { echo "unpacked zip missing readme.txt" >&2; exit 2; }
  [[ -f "$dir/uninstall.php" ]] || { echo "unpacked zip missing uninstall.php" >&2; exit 2; }
  [[ -f "$dir/LICENSE" ]] || { echo "unpacked zip missing LICENSE" >&2; exit 2; }
  [[ -f "$dir/lib/wenpai-admin-ui/php/load.php" ]] || { echo "unpacked zip missing lib/wenpai-admin-ui/php/load.php" >&2; exit 2; }

  local forbidden
  for forbidden in tests scripts docs .git .forgejo .github node_modules vendor dist prototypes lib/wenpai-admin-ui/scripts lib/wenpai-admin-ui/phpcs.xml.dist lib/wenpai-admin-ui/VENDOR_MANIFEST.sha256; do
    if [[ -e "$dir/$forbidden" ]]; then
      echo "forbidden non-runtime entry found in unpacked candidate zip: $forbidden" >&2
      exit 2
    fi
  done

  if find "$dir" -name '.*' -print -quit | grep -q .; then
    echo "hidden dotfile found in unpacked candidate zip" >&2
    exit 2
  fi
}

prepare_candidate_zip() {
  if [[ -z "$ZIP_PATH" ]]; then
    local ver
    ver="$(php -r 'preg_match("/^\s*\*\s*Version:\s*(\S+)/m", file_get_contents($argv[1]), $m); echo $m[1] ?? "";' "$REPO_ROOT/wpphoto.php")"
    if [[ -z "$ver" ]]; then
      echo "failed to read Version from wpphoto.php" >&2
      exit 2
    fi
    BUILT_TMP_ZIP="${TMP_BASE}/${PLUGIN_SLUG}-${ver}-pcp-$$.zip"
    ZIP_PATH="$BUILT_TMP_ZIP"
    python3 "$REPO_ROOT/scripts/build-candidate.py" --version "$ver" --output "$ZIP_PATH" >/dev/null
  fi
  [[ -f "$ZIP_PATH" ]] || { echo "candidate zip missing: $ZIP_PATH" >&2; exit 2; }
}

if [[ "$UNPACK_ONLY" -eq 1 ]]; then
  prepare_candidate_zip
  STAGE="$(mktemp -d "${TMP_BASE}/wpphoto-pcp.XXXXXX")"
  unzip -q -o "$ZIP_PATH" -d "$STAGE"
  [[ -d "$STAGE/$PLUGIN_SLUG" ]] || { echo "zip missing $PLUGIN_SLUG/ root directory" >&2; exit 2; }
  audit_unpacked_tree "$STAGE/$PLUGIN_SLUG"
  FILE_COUNT="$(find "$STAGE/$PLUGIN_SLUG" -type f | wc -l | tr -d ' ')"
  echo "OK (--unpack-only): $ZIP_PATH unpacked cleanly ($FILE_COUNT runtime files, ignore-codes=$IGNORE_CODES)"
  exit 0
fi

WP_PATH="${WP_PATH:-${WENPAI_PLUGIN_CHECK_WP:-${WPPHOTO_WP_PATH:-}}}"
if [[ -z "$WP_PATH" && -f "./wp-load.php" ]]; then
  WP_PATH="$(pwd)"
fi
if [[ -z "$WP_PATH" ]]; then
  for cand in "$HOME/Studio/wpphoto-dev" "$HOME/Studio/wpsss-dev" "$HOME/Studio/wpslug-dev"; do
    if [[ -d "$cand/wp-content/plugins/plugin-check" ]]; then
      WP_PATH="$cand"
      break
    fi
  done
fi
if [[ -z "$WP_PATH" ]]; then
  echo "WP path required (--path or WENPAI_PLUGIN_CHECK_WP); plugin-check plugin must be installed" >&2
  exit 2
fi

if [[ "$WP_PATH" == *"/Studio/"* ]] && [[ -x /usr/local/bin/studio ]]; then
  WP=(/usr/local/bin/studio wp)
elif command -v wp >/dev/null 2>&1; then
  WP=(wp)
elif [[ -f /var/www/html/wp-cli.phar ]]; then
  WP=(php /var/www/html/wp-cli.phar)
else
  echo "wp-cli is required (or /usr/local/bin/studio for Studio sites)" >&2
  exit 127
fi

ROOT_ARGS=()
if [[ "$(id -u)" -eq 0 ]]; then
  ROOT_ARGS+=(--allow-root)
fi

PLUGINS_DIR="$WP_PATH/wp-content/plugins"
LIVE="$PLUGINS_DIR/$PLUGIN_SLUG"

if [[ "${WPPHOTO_SKIP_ZIP:-}" != "1" ]]; then
  prepare_candidate_zip
  STAGE="$(mktemp -d "${TMP_BASE}/wpphoto-pcp.XXXXXX")"
  unzip -q -o "$ZIP_PATH" -d "$STAGE"
  [[ -d "$STAGE/$PLUGIN_SLUG" ]] || { echo "zip missing $PLUGIN_SLUG/ root directory" >&2; exit 2; }
  audit_unpacked_tree "$STAGE/$PLUGIN_SLUG"
  if [[ -e "$LIVE" || -L "$LIVE" ]]; then
    BACKUP="$PLUGINS_DIR/.wpphoto-pcp-backup-$$"
    mv "$LIVE" "$BACKUP"
  fi
  mv "$STAGE/$PLUGIN_SLUG" "$LIVE"
  rm -rf "$STAGE"
  STAGE=""
  STAGED=1
fi

"${WP[@]}" plugin activate plugin-check --path="$WP_PATH" "${ROOT_ARGS[@]}" >/dev/null 2>&1 || true
"${WP[@]}" plugin activate "$PLUGIN_SLUG" --path="$WP_PATH" "${ROOT_ARGS[@]}" >/dev/null 2>&1 || true

"${WP[@]}" plugin check "$PLUGIN_SLUG" \
  --path="$WP_PATH" \
  --mode=update \
  --ignore-codes=plugin_updater_detected,trademarked_term \
  --format=strict-table \
  "${ROOT_ARGS[@]}" \
  "${EXTRA[@]}"
