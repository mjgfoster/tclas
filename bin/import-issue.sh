#!/usr/bin/env bash
#
# TCLAS magazine issue import — run an issue's import-issue.php with its photos.
#
#   bin/import-issue.sh <issue-dir>          run against LOCAL
#   bin/import-issue.sh --prod <issue-dir>   run against PROD (or a staging copy,
#                                            with TCLAS_REMOTE_PATH set)
#
# <issue-dir> is a newsletter-build folder holding import-issue.php and web/
# (the photos), e.g. ../newsletter-build/2026-12. New articles are created as
# DRAFTS; existing ones keep their status. The script prints the issue's
# board preview link at the end. Re-running updates the articles in place.
#
# Prod runs copy the folder up over SSH, run it, and remove it. Take a
# SiteGround on-demand backup first.

set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

TARGET="local"
DIR=""
for arg in "$@"; do
	case "$arg" in
		--prod) TARGET="prod" ;;
		*)      DIR="${arg%/}" ;;
	esac
done

[[ -n "$DIR" && -f "$DIR/import-issue.php" && -d "$DIR/web" ]] || {
	echo "Usage: bin/import-issue.sh [--prod] <issue-dir>   (folder with import-issue.php and web/)" >&2
	exit 1
}

if [[ "$TARGET" == "local" ]]; then
	WP="${HOME}/tclas-wp"
	[[ -x "$WP" ]] || WP="wp"
	echo "== Importing $(basename "$DIR") into LOCAL"
	"$WP" eval-file "$DIR/import-issue.php"
else
	CONF="bin/deploy.conf"
	[[ -f "$CONF" ]] || { echo "ERROR: $CONF not found (see bin/deploy.conf.example)." >&2; exit 1; }
	# shellcheck source=/dev/null
	source "$CONF"
	REMOTE_PATH="${TCLAS_REMOTE_PATH:-${REMOTE_PATH:-}}"
	: "${REMOTE:?}" "${REMOTE_PATH:?}"
	REMOTE_TMP=".issue-import-$(basename "$DIR")"
	echo "== Importing $(basename "$DIR") into $REMOTE:$REMOTE_PATH"
	echo "   (have you taken a SiteGround on-demand backup?)"
	rsync -az --delete --exclude '_scratch/' --exclude 'src/' "$DIR/" "$REMOTE:$REMOTE_PATH/$REMOTE_TMP/"
	ssh "$REMOTE" "cd $REMOTE_PATH && wp eval-file $REMOTE_TMP/import-issue.php; rm -rf $REMOTE_TMP"
fi
