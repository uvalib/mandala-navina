# File migrations that keep D7 fids overwrite other sites' files

**Category:** migration-general
**Raised during:** Session 2026-12-07 (Than, solo), while scoping Sprint 5 TX12 (Texts files)
**Issue:** [#444](https://github.com/uvalib/mandala-navina/issues/444)
**Priority:** High for the staging and production full migration: the fix must be in place before it runs, so that no migration can overwrite another's entities or files
**Owner:** n/a (resolved)
**Resolved:** 2026-12-08 -- fixed in PR #450 (ADR 022) and repaired on DDEV and dev-0

## Observation

On local DDEV, 9 Images collections (groups 1, 2, 3, 5, 6, 10, 56, 58, 59) have an AV
transcript XML file as their featured image. `d7_images_collection_featured_image`
and `d7_av_files` both keep D7's file ids (`fid: fid`). AV and Images were separate D7
sites, each numbering its files from 1, but D11 has one `file_managed` table. Images
imported on 2026-09-03; `d7_av_files` ran on 2026-09-09, found the 9 file entities
already there and overwrote them. The issue has the full table and a read-only dev-0
query.

## A second way to overwrite: the path on disk

Neither migration sets `file_exists` on `file_copy`, so the default (replace) applies,
and both copy into the root of `public://`. On a fresh run, two sites with a same-named
file would overwrite each other's file on disk, even with fids no longer kept.

## Suggested approach (Yuji to decide, on the issue)

1. No migration from a per-site D7 table keeps the D7 id; references resolve through
   `migration_lookup`. Keeping ids is fine for D7's shared tables (users) and for entity
   types only one site writes (`av_transcript`, `av_tcu`).
2. Each site copies files into its own directory (`public://av/`, `public://images/`,
   `public://texts/`, `public://sources/`), so replace only overwrites the same
   migration's earlier copy.
3. Automated guards: a static config check (an `entity:file` migration that maps `fid`,
   or a `file_copy` target outside a site directory) and a post-run check that no D11
   entity id appears in two migrations' id maps.

## Texts

Sprint 5 TX12 (`d7_texts_file`, 2026-12-07) already follows the approach: new fids,
`migration_lookup` from the book, collection and subcollection fields, files under
`public://texts/`. D7 Texts fids 75, 102 and 856 are AV transcripts in D11, so keeping
fids would have hit the same problem.

## Resolved 2026-12-08

Decided by Yuji, Than and Xiaoming in a joint session; recorded as
[ADR 022](../adr/022-migrations-assign-new-ids-and-per-site-file-directories.md). All
three suggestions were adopted.

- **PR #450:** `d7_av_files` and `d7_images_collection_featured_image` no longer keep
  D7 fids, and they copy into `public://av/` and `public://images/` through a
  `destination_uri` `str_replace`. Adds the static guard
  (`scripts/check-migration-file-ids.py`, section 3b of `session-close-check.sh`) and the
  after-run guard (`scripts/check-migration-id-collisions.php`).
- **Repair (DDEV, then dev-0 after the deploy):** only the 9 colliding featured-image map
  rows were deleted (a rollback would have deleted AV's files). They were re-imported
  with new fids under `public://images/`, and the 9 groups were updated with
  `mim d7_images_collections/_subcollections --update --idlist`. dev-0 had the same 9
  rows and the same D7 ids as DDEV. Verified on dev-0: no collisions are left, the 9
  groups point at `public://images/…`, and AV's 9 transcripts are intact.
- Existing AV files kept their fids and paths: the id map keeps them. A later
  `--update` moves a file into `public://av/` and keeps its fid (tested on DDEV, fid 91).
- The issue's table called nodes 115613 and the others "collection nodes"; they are
  actually the AV video nodes that hold those transcripts.
- **Follow-up:** the after-run guard can't run on dev-0 or staging as is, because
  `.dockerignore` keeps `scripts/` out of the image. See
  [migration-id-collision-check-not-in-image.md](migration-id-collision-check-not-in-image.md).
- **On dev-0, `drush sqlq` needs `--extra=--skip-ssl-verify-server-cert`.** Without it,
  the RDS certificate fails with a self-signed-certificate error.
