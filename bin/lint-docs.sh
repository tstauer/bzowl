#!/usr/bin/env bash
#
# Documentation lint: verifies that paths cited in the active docs actually exist.
#
# Checks:
#   1. Relative markdown links in docs/**/*.md, AGENTS.md, CLAUDE.md, CONTRIBUTING.md
#      resolve to existing files or directories.
#   2. Backtick-quoted repository paths (src/, docs/, config/, tests/, templates/,
#      assets/, translations/, migrations/, bin/) exist on disk.
#   3. Every file in docs/ is reachable (linked) from docs/INDEX.md.
#
# Usage: bin/lint-docs.sh   (run from the repository root, or via `make lint-docs`)

set -u
cd "$(dirname "$0")/.."

failures=$(
    doc_files=$(find docs -name '*.md'; ls AGENTS.md CLAUDE.md CONTRIBUTING.md 2>/dev/null)

    # --- 1. Relative markdown links must resolve ------------------------------
    for f in $doc_files; do
        dir=$(dirname "$f")
        grep -oE '\]\([^)#][^)]*\)' "$f" | sed -E 's/^\]\(//; s/\)$//; s/#.*$//' | sort -u | while read -r target; do
            case "$target" in
                http://*|https://*|mailto:*|"") continue ;;
            esac
            [ -e "$dir/$target" ] || echo "$f -> broken link: $target"
        done
    done

    # --- 2. Backtick-quoted repository paths must exist -----------------------
    for f in $doc_files; do
        grep -oE '`(src|docs|config|tests|templates|assets|translations|migrations|bin)/[A-Za-z0-9_./+-]*`' "$f" \
            | tr -d '`' | sort -u | while read -r path; do
            # tolerate documented placeholders like XxxVoter.php or my_feature_controller.js
            case "$path" in
                *Xxx*|*xxx*|*Something*|*my_*|*my-*|*My*|*YYYY*|*…*|*/) continue ;;
            esac
            [ -e "$path" ] || echo "$f cites missing path: $path"
        done
    done

    # --- 3. Every docs/ file must be linked from docs/INDEX.md ----------------
    for f in $(find docs -name '*.md' | sed 's|^docs/||'); do
        [ "$f" = "INDEX.md" ] && continue
        grep -q "($f)" docs/INDEX.md || echo "docs/$f is not linked from docs/INDEX.md"
    done
)

if [ -n "$failures" ]; then
    echo "$failures" | sed 's/^/FAIL: /'
    echo "docs lint: $(echo "$failures" | wc -l | tr -d ' ') problem(s) found."
    exit 1
fi
echo "docs lint: OK"
