# CLAUDE.md

This file provides guidance to Claude Code when working with this repository.

## Project Overview

Monorepo for the Mandala Digital Library platform at the University of Virginia Library. This is a Drupal 11 rebuild of the legacy Drupal 7 multi-site installation, consolidating five sites (AV, Images, Sources, Texts, Mandala Home) into a single Drupal instance deployed on AWS via Terraform + Ansible + CodePipeline.

## Session startup

Run `./scripts/session-start-check.sh` first (`--local-only` if dev-0 is
unreachable, e.g. no VPN). It automates steps 1 and 3 below — git sync, and
the DB/config parity check against dev-0 — and exits nonzero if anything
needs attention before you proceed. Step 2 (reading the docs) is a
judgment call and stays manual; the script only prints pointers to the
right files. **This script and the checklist below are kept in sync
deliberately — if you change one, update the other in the same PR.**

At the start of every session, before doing any work:

1. Run `git status` then `git pull --ff-only` (in this repo directory) to make sure local is current — since sessions are driven by different team members on different machines, a stale local copy is a recurring source of working from outdated context. If the pull isn't a fast-forward, stop and surface it rather than resolving it silently.
2. Read these files to orient yourself:
   1. `docs/adr/README.md` — index of all architectural decisions; read any ADR that seems relevant to the task
   2. `docs/spikes/README.md` — spike status; read the doc for any spike being continued or referenced
   3. `docs/deferred/README.md` — known gaps and deferred work; open items are tracked as GitHub Issues labelled `deferred` (`gh issue list --label deferred`, also printed by the startup script)
   4. `docs/session-logs/` — scan for the most recent log in particular; it may be an agenda or handoff (e.g. drafted by one driver for another to pick up) with open decisions or context not yet reflected elsewhere
   5. **Review deferral issue status** — `gh issue list --label deferred` (printed by the startup script): note anything newly assigned, blocked, stale, or relevant to today's task, and surface it before starting work. **Also review the unassigned ones** (`--search "no:assignee"`): unassigned means it is either **available for any of us to pick up** or awaiting a group decision (the issue text says which). To take one, assign yourself and say so; if it needs a decision, raise it for the next group-meeting agenda instead of starting it. Don't start an issue another person owns without asking.
3. **Check config against dev-0; content is informational only.** dev-0 is the canonical shared state for *config* — a local DB that has quietly drifted from the committed config produces work that passes locally and fails for everyone else. *Content* is a different story: local DBs are expected to diverge from dev-0, because exercising the site locally means creating test collections, draft nodes, group memberships, and similar scratch content — that is normal and not something to flag or clean up on its own. Two gates and one informational check, cheap enough to run every time:
   1. **(gate)** `ddev drush config:status` — must say *"No differences between DB and sync directory."* Anything else means your local DB is behind (or ahead of) the committed config. One expected exception: `stage_file_proxy` (a dev-only file-proxy convenience, `composer require --dev`'d, never in `config/sync` — see `docs/deferred/local-dev-files-provisioning-mechanism.md`) is enabled locally by `session-start-check.sh`'s own step 3a-pre and discounted by step 3a's drift check; it never reaches dev-0/staging/production since the module itself is absent from the production image.
   2. **(informational)** Compare local content/identity counts against dev-0 — nodes by type, `users_field_data`, `groups`, `authmap`, and the `*-group_membership` relationship counts. **A nonzero diff is not itself a problem** — don't chase it down or treat it as drift to fix. Skim it only for something that would actually block today's task (e.g. a local DB with no real users at all, which can't exercise access/permissions meaningfully), or for content you recognize as real tracked work-in-progress worth following up on (e.g. a migration sweep run locally that still needs to happen on dev-0 — see `docs/deferred/orphaned-content-temp-group-on-migration.md` for an example of that pattern).
   3. **(gate)** Confirm `drupal/config/sync` is current **on GitHub**, not just locally — it is the shared contract, and it must be committed and pushed, not sitting dirty in someone's working tree.

   If check 1 or 3 drift, run `./scripts/update-db-from-remote.sh dev` to rebase the local DB onto dev-0 (it dumps, imports, then reasserts committed config on top). **This is destructive** — it replaces the local DB, so take a `ddev snapshot` first if you have local-only test content worth keeping. Skip this whole step only when doing migration *development*, where the local DB is deliberately scratch (see the script's header). The same script is also the **on-demand resync mechanism for check 2**: any individual can run it whenever *they* want their local content state back in line with dev-0 — there is no team-wide obligation to do so. **This only goes one direction, dev-0 → local.** dev-0 is the canonical source; there is deliberately no mechanism to push local content up to dev-0 — content a laptop needs to land on dev-0 (e.g. a review-group sweep for #289) gets redone there directly. Don't build a push path without raising it with the team first.

This ensures all team members' Claude instances start from the same shared context regardless of who drove the previous session.

## Team workflow

Development is driven collaboratively — team members take turns leading sessions. Key practices:

- **One repo, one session.** Always open Claude Code from this directory. Never work on Mandala from a legacy repo directory.
- **Session end ritual.** Run `./scripts/session-close-check.sh` first — it
  checks the mechanical traps (a doc that exists but never made it into
  its directory's `.pages` nav or `README.md` index; a touched deferred note with no `**Issue:**` header; uncommitted or
  unpushed work; if `drupal/config/sync` changed, that it matches a real
  export, via `scripts/config-check.sh`; and that no file migration keeps
  D7 fids or copies outside its site's directory, via
  `scripts/check-migration-file-ids.py`, per ADR 022) and prints the remaining judgment steps as a reminder. It
  does not replace the steps below, only catches the parts that are
  objectively checkable. **Kept in sync with this checklist deliberately —
  if you change one, update the other in the same PR.** Before closing a
  significant session:
  1. Flush any decisions to `docs/adr/`, findings to `docs/spikes/`, and deferred notes to `docs/deferred/`. A deferred note with an owner or start trigger also gets a GitHub Issue labelled `deferred` — and any deferral can be promoted even with no owner yet (`./scripts/promote-deferral.sh <note>`) (note = the why, issue = status; issues are public, so same "say that it exists, never what" rule). Convention: `docs/deferred/README.md`.
     **Review issue status** before closing: for every `deferred` issue this session touched or affected, comment the current state, reassign if ownership moved, or close it (with a dated *Resolved* section in the note) when the work shipped or was dropped. Re-check the unassigned issues too: does any now have an owner, is it ready to be picked up, or does it belong on the next group-meeting agenda?
  2. Update the corresponding `.pages` file for every directory you added a doc to (`docs/adr/.pages`, `docs/spikes/.pages`, `docs/deferred/.pages`). New files are invisible in mkdocs until listed there. `docs/session-logs/.pages` uses `...` and self-updates.
  3. Run `scripts/save-session-log.py` for long planning or spike sessions.
  4. Refresh your local Claude memory so the next session doesn't start stale: update `project-mandala-state` (sprint/spike/ADR status, dates) and add or revise topic memories for anything decided this session, marking superseded framings as superseded. Note: memory is **per-machine and per-driver** — each lead refreshes their own; the committed `docs/` tree remains the team source of truth, and memory only mirrors it.
- **ADRs are immutable.** Once accepted, don't edit an ADR — write a new one that supersedes it.
- **Spikes over engineering.** Prove unknowns with the lightest possible demo before building production code.
- **This repo is public.** Almost everything belongs here anyway — ADRs, spikes, deferred
  notes and session logs are public by design, and over-classifying hides work from the
  team. But material that would hand a stranger a working recipe against a live, unfixed
  system goes in one of two private docs repos instead (`uvalib/mandala-legacy-docs`,
  `uvalib/mandala-navina-docs`; each carries an identical `CONVENTION.md`). See
  [docs/non-public-documentation.md](docs/non-public-documentation.md). When writing here
  about something tracked privately: **say that a problem exists and who to ask, never
  what it is** — and check anything that *references* it, not just the note itself.

## Team

- **Yuji Shinozaki** — Lead Architect & DevOps (UVA Library)
- **Xiaoming Wang** — Software Engineer & DevOps (UVA Library)
- **Carla Arton** — Project Manager / Coordinator (UVA Library)
- **Dave Goldstein** — Director, Cloud Infrastructure (UVA Library)
- **David Germano** — Director, Mandala Project (UVA Religious Studies)
- **Than Grove** — Software Engineer (CSC); original D7 developer on texts, collections, and APIs; React front-end / KMaps React app
- **Andres Montano** — Rails KMaps application (Casa Tibet Guatemala)

See `/docs/` for architecture and planning documentation.

## Related Services (independent repos)

- [`uvalib/mandala-reindeer_x`](https://github.com/uvalib/mandala-reindeer_x) — kmterms→kmassets sync service (Node.js, `reindeer_x` container); formerly `shanti-uva/kmaps-solr-sync`. Maintains the 1:1 shadow kmasset entries for `subjects`, `places`, and `terms` asset types so that KMaps taxonomy terms are discoverable as first-class assets in a single Solr index. See [ADR 006](docs/adr/006-kmterms-in-kmassets-shadow-pattern.md) and [ADR 007](docs/adr/007-reindeer-x-independent-service.md).

## Local Development

Uses DDEV. From the repo root:

```bash
ddev start                    # Start environment (first run installs Composer deps)
ddev drush site:install       # Fresh Drupal install
ddev drush config:import      # Import CMI config
ddev drush cache:rebuild      # Clear caches
./scripts/rebuild.sh          # Full local rebuild
```

Site URL: https://mandala.ddev.site

## Config changes: export from live Drupal, never hand-edit

`drupal/config/sync` is the shared contract, and the deploy guard compares it to
Drupal's own serialization by exact value. Hand-edited YAML has twice failed the
pipeline (PRs #177, #209) because Drupal reorders keys on save. The practice
(stated by Yuji 2026-10-05; details in
`docs/deferred/config-export-drift-hand-edited-yaml.md`):

1. Make the change in a live Drupal (DDEV or dev-0), then export it.
2. `git diff drupal/config/sync` afterward and revert anything unexplained —
   a bare `drush config:export` is not scoped. **`--diff` is not a preview**: it
   still writes. To inspect without writing, use `./scripts/config-check.sh` or
   `--destination=<temp dir>`.
3. Require `ddev drush config:status` to say "No differences between DB and sync
   directory" before pushing.
4. The only hand-edit allowed is changing a single scalar value in an existing
   file. Anything structural (a view display's `content` order, adding a
   component or key) must come from a live Drupal save.
5. No `#` comments in `config/sync` — an export strips them. Put the explanation
   in `docs/` instead.

## Content identity across environments

**Never hardcode a raw D11 node/entity id in application code.** Each
environment (DDEV, dev-0, staging, and eventually production) has its own
independent migration/rollback history, so the same D7 content can land
on a *different* D11 id in each one — confirmed 2026-09-22: DDEV's and
dev-0's AV node ids diverged by a clean, uniform offset after a local
migration re-run, silently showing wrong demo content on dev-0's home
page until caught (PRs #236/#238/#239). This will recur — migration
development on DDEV routinely involves rollback/re-run cycles, and
that's expected, not a mistake to avoid.

Resolve content via `field_legacy_site` + `field_legacy_nid` instead
(ADR 017's composite key), never a direct `->load($id)` on a value
written into code. See
`docs/deferred/migration-legacy-nid-required-convention.md` for the full
convention, and `scripts/session-start-check.sh`'s step 3d for an
automated, non-blocking spot-check that surfaces id drift between local
and dev-0 every session.

## Custom Modules

All custom modules live in `drupal/web/modules/custom/`. Key modules:

- `shanti_kmaps_fields` — KMaps term reference field type (Spike 1 — proven on D11)
- `shanti_kmaps_admin` — KMaps server configuration
- `solr_proxy` — Solr authentication proxy

## Deployment

Deployment follows the UVA Library standard pattern (same as drupal-dsf, drupal-library):
- `pipeline/buildspec.yml` — Docker image build → ECR push
- `pipeline/deployspec.yml` — Terraform + Ansible deploy
- Terraform in `uvalib/terraform-infrastructure/mandala/drupal/`

Merging to `main` already triggers a deploy via GitHub webhook **only when
the merge touches `drupal/**`, `package/**`, or `pipeline/**`** — the
drupal pipeline's trigger has been path-filtered since 2026-07-16 so
docs/scripts-only merges don't force a container restart. Don't call
`start-pipeline-execution` manually for an in-scope merge, or you'll create
a real duplicate (known trap, see `feedback-codepipeline-webhook-auto-triggers`
memory). See `docs/dev-notes/howto-check-deploy-status.md` for all three
pipelines' path filters, including `solr-proxy`'s (which is build-only and
needs the drupal pipeline triggered by hand to actually reach dev-0).
After merging, find the webhook-triggered execution
(`aws codepipeline list-pipeline-executions ...`) and watch **that specific
execution ID** — `./scripts/watch-deploy.sh <execution-id>` — rather than
polling the pipeline's own `latestExecution.status`, which lags behind
which execution is actually current and can read a previous run's stale
"Succeeded" right after triggering a fresh one.

For "what's the deploy status right now" (no polling), use
`./scripts/deploy-status.sh [drupal|ingest|solr-proxy]` — see
[docs/dev-notes/howto-check-deploy-status.md](docs/dev-notes/howto-check-deploy-status.md)
for the three pipeline names/stage specs and both scripts' usage.

## Related Repositories (legacy — being consolidated here)

- `mandala-drupal` — D7 source codebase
- `mandala_drupal_docker` — legacy Aegir/Docker deployment
- `mandala-solr-proxy` — being merged into `solr-proxy/`
- `mandala_s3_synch` — being merged into `s3-sync/`
- `shanti-uva/kmaps-solr-sync` — transferred to `uvalib/mandala-reindeer_x` (independent repo, not in monorepo)
