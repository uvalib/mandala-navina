# ADR 022: Migrations from per-site D7 tables let D11 assign ids; each site's files go in their own directory

**Status:** Accepted — 2026-12-08. Proposed by Than Grove; approved by Yuji Shinozaki and Xiaoming Wang
in a joint session (issue #444).
**Date:** 2026-12-08
**Deciders:** Yuji Shinozaki, Than Grove, Xiaoming Wang
**Relates to:** issue #444, [ADR 017](017-legacy-identity-composite-key.md) (the same lesson for node
ids), [Sprint 5](../sprints/sprint-05-texts-core-implementation.md) TX12

## Context

The five D7 sites each had their own database, so their per-site tables (`file_managed`, `node`, …)
used overlapping id ranges. D11 has one table per entity type.

Two migrations kept D7's file id (`fid: fid`): `d7_av_files` and
`d7_images_collection_featured_image`. Where both sites used the same fid, both migrations wrote
the same D11 file entity and the later one won: 9 Images collections ended up with an AV transcript
XML file as their featured image (issue #444). Rolling the Images rows back would have deleted AV's
files.

There is a second way for sites to overwrite each other: the path on disk. AV, Images and Texts
copied files into the root of `public://`, and `file_copy` replaces an existing file by default, so
two sites' files with the same name would overwrite each other on a fresh run even with distinct
fids. No real case was found on DDEV (2026-12-08), but nothing prevented one.

## Decision

1. **A migration from a per-site D7 table never keeps the D7 id.** D11 assigns the id, and
   references resolve through `migration_lookup` (or ADR 017's legacy key for nodes). Keeping ids is
   allowed only for D7's **shared** tables (users: one `uid` meant the same person on every site) and
   for entity types that only one site writes (e.g. `av_transcript`, `av_tcu`).
2. **Each site copies files into its own directory:** `public://av/`, `public://images/`,
   `public://texts/`, `public://sources/`. `file_copy`'s replace can then only overwrite that
   site's own earlier copy, which is what a re-run needs. The D7 path below the site directory is
   kept (e.g. `public://av/transcripts/t643.xml`).
3. **Two automated guards**, so this doesn't depend on people remembering it:
   - **Static** — `scripts/check-migration-file-ids.py`, run by `session-close-check.sh`: reads
     `config/sync` as text and fails if an `entity:file` migration maps `fid` or copies to the raw D7
     `uri` instead of a per-site `destination_uri`.
   - **After a run** — `scripts/check-migration-id-collisions.php` (`drush php:script`): fails if any
     D11 entity id appears in the id maps of two migrations writing the same entity type, except
     pairs listed in the script as designed updaters (with a reason). Part of the staging and
     production migration verification (issue #297).

## Consequences

- **Fresh runs (staging, production, a rebuilt DDEV)** get new fids and per-site directories.
- **Existing environments don't need a full re-run.** Migrate's id map keeps the fids of rows
  already imported, so DDEV's and dev-0's correct AV files keep their fids and paths. Only the 9
  colliding Images rows are repaired: delete just those map rows (not a rollback), re-import them,
  then `--update` the 9 groups that reference them. A later `--update` of `d7_av_files` moves a file
  into `public://av/` and keeps its fid (verified on DDEV with fid 91).
- The after-run check warns, without failing, about files at the root of `public://`. That warning
  is expected on DDEV and dev-0, which were migrated before this rule, and should be empty on staging.
- Nothing in the code hardcodes `public://transcripts/`; file URLs come from the file entity's `uri`.
