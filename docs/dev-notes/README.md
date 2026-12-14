# Developer Notes

Practical, working-level documentation for the team: **how-to guides** for common
tasks and **rituals** that describe how we run sessions and keep shared context.

Unlike [ADRs](../adr/README.md) (which record *why* a decision was made and are
immutable once accepted), developer notes are *living* documents. Update them
freely as our tools and practices evolve.

## What goes here

- **How-to's** — step-by-step task recipes (e.g. local rebuild, exporting config,
  adding a custom module, running the docs site).
- **Rituals** — the shared team practices that keep everyone's context in sync
  (session start/end, ADR/spike/deferred flushing, session logs).

## Naming convention

| Type | Pattern | Example |
|---|---|---|
| How-to | `howto-short-description.md` | `howto-run-docs-locally.md` |
| Ritual | `rituals-short-description.md` | `rituals-session-workflow.md` |

When adding a file, also list it in `.pages` (new files are invisible in mkdocs
until added there) and add a row to the index below.

## Index

| File | Type | Summary |
|---|---|---|
| [rituals-session-workflow.md](rituals-session-workflow.md) | Ritual | Session start/end rituals and shared-context discipline |
| [howto-local-dev.md](howto-local-dev.md) | How-to | Local development & rebuilds with DDEV; config workflow |
| [howto-run-docs-locally.md](howto-run-docs-locally.md) | How-to | Preview and build this docs site locally |
| [howto-access-mandala-nodes.md](howto-access-mandala-nodes.md) | How-to | SSH into dev/staging/production EC2 nodes; docker/DB inspection |
| [howto-long-running-jobs-on-dev-staging.md](howto-long-running-jobs-on-dev-staging.md) | How-to | Dev/staging's nightly 11pm–6am shutdown window; what survives it and what doesn't |
| [howto-verify-oauth2-authenticated-path.md](howto-verify-oauth2-authenticated-path.md) | How-to | Run the ADR 014 OAuth2 regression test (SAML → token → `/oauth/userinfo`); why only step 7 counts, and the deploy timing trap |
| [howto-verify-solr-proxy-visibility.md](howto-verify-solr-proxy-visibility.md) | How-to | Run the ADR 014 visibility test (does the user see exactly what they should?); why fail-closed makes a broken proxy look healthy, and why `id` is not unique in kmassets |
| [howto-flush-image-style-derivatives.md](howto-flush-image-style-derivatives.md) | How-to | `drush image:flush`/`image:derive` — why replacing a managed file's content in place doesn't update its already-generated image style derivatives, and how to force regeneration |
| [howto-check-deploy-status.md](howto-check-deploy-status.md) | How-to | One-shot deploy status snapshot (`deploy-status.sh`) and polling a deploy to completion (`watch-deploy.sh`) for all three Mandala CodePipelines |
| [howto-deploy-kmassets-schema-change.md](howto-deploy-kmassets-schema-change.md) | How-to | Push a kmassets Solr config change (TeamCity), why the replica only follows after a master index write, baseline/verify queries, and rollback |
| [howto-transcript-index-retry.md](howto-transcript-index-retry.md) | How-to | The transcript-core retry table: `av-transcripts:queue-status`, `queue-run`, `queue-retry`; backoff, give-up and how cron cadence sets the pace |
| [howto-transcript-index-audit.md](howto-transcript-index-audit.md) | How-to | Compare the transcript core with the database and repair it: `av-transcripts:audit [--deep] [--fix]`; what each check finds and what it cannot |
| [migration-config-rationale.md](migration-config-rationale.md) | Reference | Why each migration/settings config is shaped as it is, and the data findings behind it (formerly `#` comments in `config/sync`) |
| [howto-template.md](howto-template.md) | Template | Starting point for new how-to guides |
| [howto-list-replaced-file-transcripts.md](howto-list-replaced-file-transcripts.md) | How-to | `list-av-transcripts-replaced-file.sh`: the 68 transcripts whose units came from a file that no longer exists, for the T5 Q8 source-file review |
| [howto-dump-d7-production-source.md](howto-dump-d7-production-source.md) | How-to | `dump-d7-production-source.sh`: read-only dump of any D7 asset database from production into a dated local repository (cache and log tables skipped, row counts recorded) |
