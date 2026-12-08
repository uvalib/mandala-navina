#!/usr/bin/env bash
#
# Session-close checklist runner for Mandala Navina.
#
# Implements the objectively-checkable parts of CLAUDE.md's "Session end
# ritual". Two of its four steps are judgment calls (flushing decisions to
# docs/, refreshing Claude memory) and stay manual -- this script only
# prints them as reminders. The other two are real, mechanical, easy-to-
# forget gaps this script actually checks for:
#   - a new doc under docs/adr, docs/spikes, or docs/deferred that never
#     got added to that directory's .pages nav file (invisible in mkdocs
#     until listed) or to its README.md index table
#   - uncommitted or unpushed work left behind at session end
#   - config/sync changed this session but not verified against what Drupal
#     would export (runs scripts/config-check.sh; skipped if config/sync is
#     untouched or DDEV is not running)
#   - a file migration that keeps D7 fids or copies outside a per-site
#     directory (runs scripts/check-migration-file-ids.py; ADR 022)
#
# ── KEEP IN SYNC WITH CLAUDE.md ──────────────────────────────────────────
# This script is the executable form of CLAUDE.md's "Session end ritual".
# If that checklist changes, update this script to match (and vice versa).
# See the cross-reference note in that section.
# ──────────────────────────────────────────────────────────────────────────
#
# Usage:
#   ./scripts/session-close-check.sh
#
# Exit code: 0 if nothing mechanical was missed, 1 otherwise. A nonzero
# exit does NOT mean don't close the session -- it means read the FAIL/WARN
# lines before you do.

set -uo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$REPO_ROOT"

OVERALL_FAIL=0
fail() { echo "FAIL: $*"; OVERALL_FAIL=1; }
warn() { echo "WARN: $*"; }
pass() { echo "PASS: $*"; }

# ── 1. Docs added but not indexed ───────────────────────────────────────
echo "=== 1. New docs missing from .pages / README.md index ==="
for dir in docs/adr docs/spikes docs/deferred; do
  PAGES="$dir/.pages"
  README="$dir/README.md"
  MISSING=0
  for f in "$dir"/*.md; do
    base="$(basename "$f")"
    [ "$base" = "README.md" ] && continue
    if [ -f "$PAGES" ] && ! grep -qF "$base" "$PAGES"; then
      fail "$f not listed in $PAGES"
      MISSING=1
    fi
    if [ -f "$README" ] && ! grep -qF "$base" "$README"; then
      fail "$f not linked from $README"
      MISSING=1
    fi
  done
  [ "$MISSING" -eq 0 ] && pass "$dir -- every doc is indexed"
done
echo

# ── 1b. Deferred notes without an Issue header (advisory) ───────────────
# docs/deferred/README.md: every note carries an '**Issue:**' line (a GitHub
# Issue number, or 'none'). Existing notes are backfilled as touched, so this
# only checks notes added or modified vs origin/main plus uncommitted ones.
echo "=== 1b. Deferred notes missing an **Issue:** header ==="
CHANGED_DEFERRED="$( { git diff --name-only origin/main...HEAD -- docs/deferred 2>/dev/null; git status --porcelain -- docs/deferred 2>/dev/null | awk '{print $NF}'; } | sort -u | grep '\.md$' | grep -v '/README\.md$')"
NOISSUE=0
for f in $CHANGED_DEFERRED; do
  [ -f "$f" ] || continue
  if ! grep -qE '^\*\*Issue:\*\*' "$f"; then
    warn "$f has no '**Issue:**' header (add '#N' or 'none')"
    NOISSUE=1
  fi
done
[ "$NOISSUE" -eq 0 ] && pass "touched deferred notes all carry an Issue header"
echo

# ── 2. Working tree / push status ───────────────────────────────────────
echo "=== 2. Uncommitted or unpushed work ==="
DIRTY="$(git status --short)"
if [ -n "$DIRTY" ]; then
  fail "uncommitted changes present:"
  echo "$DIRTY" | sed 's/^/  /'
else
  pass "working tree clean"
fi

git fetch origin -q 2>/dev/null || true

# Two separate questions, deliberately not conflated: (a) is the CURRENT
# branch pushed to its own remote, and (b) did anyone commit straight onto
# local main. Comparing HEAD to origin/main (the old check) mislabelled (a)
# as (b) and false-FAILed on every pushed feature branch.
BRANCH="$(git rev-parse --abbrev-ref HEAD 2>/dev/null)"
if [ "$BRANCH" = "HEAD" ]; then
  warn "detached HEAD -- cannot tell whether this work is pushed anywhere"
elif UPSTREAM="$(git rev-parse --abbrev-ref --symbolic-full-name '@{upstream}' 2>/dev/null)"; then
  UNPUSHED="$(git rev-list --count "$UPSTREAM"..HEAD 2>/dev/null || echo 0)"
  if [ "$UNPUSHED" -gt 0 ]; then
    fail "branch $BRANCH is $UNPUSHED commit(s) ahead of $UPSTREAM -- push"
  else
    pass "branch $BRANCH is pushed (in sync with $UPSTREAM)"
  fi
else
  AHEAD_MAIN="$(git rev-list --count origin/main..HEAD 2>/dev/null || echo 0)"
  if [ "$AHEAD_MAIN" -gt 0 ]; then
    fail "branch $BRANCH has no upstream and is $AHEAD_MAIN commit(s) ahead of origin/main -- push it and open a PR"
  else
    pass "branch $BRANCH has no upstream but holds nothing beyond origin/main"
  fi
fi

if git rev-parse --verify -q main >/dev/null 2>&1; then
  MAIN_AHEAD="$(git rev-list --count origin/main..main 2>/dev/null || echo 0)"
  if [ "$MAIN_AHEAD" -gt 0 ]; then
    fail "local main is $MAIN_AHEAD commit(s) ahead of origin/main -- move them to a branch and open a PR"
  else
    pass "local main has nothing beyond origin/main"
  fi
fi
echo

# ── 3. config/sync verified ─────────────────────────────────────────────
# Only when this session touched drupal/config/sync (committed on the branch
# vs origin/main, or uncommitted). The deploy's drift guard is the backstop;
# this catches the same class of problem before it merges (see
# docs/deferred/config-export-drift-hand-edited-yaml.md -- no CI check by decision).
echo "=== 3. config/sync verified against a real export ==="
CONFIG_CHANGED="$( { git diff --name-only origin/main...HEAD -- drupal/config/sync 2>/dev/null; git diff --name-only HEAD -- drupal/config/sync 2>/dev/null; git ls-files --others --exclude-standard -- drupal/config/sync 2>/dev/null; } | sort -u)"
if [ -z "$CONFIG_CHANGED" ]; then
  pass "drupal/config/sync untouched this session -- nothing to verify"
elif ! command -v ddev >/dev/null 2>&1 || ! ddev describe >/dev/null 2>&1; then
  warn "drupal/config/sync changed but DDEV is not running -- start it and run ./scripts/config-check.sh before closing:"
  echo "$CONFIG_CHANGED" | sed 's/^/  /'
elif "$REPO_ROOT/scripts/config-check.sh"; then
  pass "config-check.sh clean"
else
  fail "config-check.sh found problems in config/sync -- see its output above (export from a live Drupal; do not hand-edit)"
fi
echo

# ── 3b. File migrations: no kept D7 fids, per-site directories ─────────
# ADR 022 / issue #444. Static (reads config/sync as text, no DB), so it
# runs every time, not only when config changed.
echo "=== 3b. File migrations keep no D7 fid and copy into a per-site directory (ADR 022) ==="
if ! "$REPO_ROOT/scripts/check-migration-file-ids.py"; then
  fail "a file migration breaks ADR 022 -- see FAIL lines above"
fi
echo

# ── 4. Open PRs (reminder, not a failure) ───────────────────────────────
echo "=== 4. Open PRs ==="
if command -v gh >/dev/null 2>&1; then
  OPEN_PRS="$(gh pr list --state open 2>/dev/null)"
  if [ -n "$OPEN_PRS" ]; then
    warn "open PRs remain -- merge or explicitly leave open on purpose:"
    echo "$OPEN_PRS" | sed 's/^/  /'
  else
    pass "no open PRs"
  fi
else
  warn "gh not available -- skipped open-PR check"
fi
echo

# ── 4b. Open deferral issues (reminder, feeds the manual 'review issue status' step)
echo "=== 4b. Open deferral issues (label 'deferred') ==="
if command -v gh >/dev/null 2>&1; then
  OPEN_DEFERRED="$(gh issue list --label deferred --state open --limit 50 2>/dev/null)"
  if [ -n "$OPEN_DEFERRED" ]; then
    echo "$OPEN_DEFERRED" | sed 's/^/  /'
    UNASSIGNED_DEFERRED="$(gh issue list --label deferred --state open --search 'no:assignee' --limit 50 2>/dev/null)"
    if [ -n "$UNASSIGNED_DEFERRED" ]; then
      echo "  Unassigned (free to pick up, or a group-meeting agenda item):"
      echo "$UNASSIGNED_DEFERRED" | sed 's/^/    /'
    fi
  else
    echo "  (none open, or gh unavailable)"
  fi
else
  warn "gh not available -- skipped deferral-issue listing"
fi
echo

# ── 5. Manual steps -- judgment calls, not scripted ─────────────────────
echo "=== 5. Manual steps (per CLAUDE.md -- not automatable) ==="
cat <<'EOF'
  [ ] Flush decisions to docs/adr/, findings to docs/spikes/, deferred
      notes to docs/deferred/ (content, not just indexing -- section 1
      above only catches docs that exist but aren't linked).
  [ ] For long planning/spike sessions: run scripts/save-session-log.py
      against this session's own transcript.
  [ ] Deferrals: new/changed deferred note has its GitHub Issue (label
      'deferred') opened, updated or closed -- public repo, so no detail
      of anything tracked privately in the issue title/body.
  [ ] Review issue status (list above): for each 'deferred' issue this
      session touched or affected, comment current state, reassign if
      ownership moved, or close it (add a dated Resolved section to the note).
      Re-check the unassigned ones: owner now? ready to pick up? group-meeting agenda?
  [ ] Refresh local Claude memory: update project-mandala-state (sprint/
      spike/ADR status, dates) and add/revise topic memories for anything
      decided this session. Memory is per-machine/per-driver -- committed
      docs/ remains the team source of truth.
EOF
echo

# ── Summary ──────────────────────────────────────────────────────────────
echo "=== Summary ==="
if [ "$OVERALL_FAIL" -eq 0 ]; then
  echo "Mechanical checks clean. Work through the manual checklist above, then close."
else
  echo "One or more mechanical checks failed -- see FAIL lines above before closing."
fi
exit "$OVERALL_FAIL"
