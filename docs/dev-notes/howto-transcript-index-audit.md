# How-To: Audit and repair the transcript core

**Audience:** developers and operators of the Drupal 11 site
**Last reviewed:** 2026-12-14

## Goal

Check that the `mandala-av-transcripts` Solr core holds exactly the live transcript units in the database, and
repair it where it does not.

## How it works

The database is the source of truth. Saves write to the core straight away (T4 phase 3), and failed writes are
retried from a table (phase 4, [retry runbook](howto-transcript-index-retry.md)). Writes can still go missing:

- nothing is written while a migration runs
- a save that rolls back after its write leaves the core ahead of the database
- a retry row that gave up and was never re-queued
- someone wrote to the core by hand

`drush av-transcripts:audit` compares the two sides.

**The quick check** (default) runs one query on each side: live units per transcript in the database, and
documents per `is_trid` in the core. It reports:

| Class | Meaning |
|---|---|
| Missing | A live transcript with live units has no documents |
| Extra | Documents for a transcript that is soft-deleted or gone |
| Mismatched | Both sides have the transcript, with different counts |
| No `is_trid` | Documents with no transcript id (the code never writes these) |

**The deep check** (`--deep`) also pages through every document (`id`, `is_trid`, `nid`) and compares each with the
live units. It finds drift that leaves the counts equal, and reports those transcripts as **Differs**:

- a unit's document missing while another, stale one is present
- a document filed under the wrong transcript
- a stale `nid` after a transcript moved to another node

**Neither check compares unit text.** A lost text edit with nothing else changed is not found. Re-index the
transcript (`av-transcripts:index <trid>`), or everything (`av-transcripts:index-all`).

**The repair** (`--fix`):
- re-indexes every transcript reported, from the database, in batches, then commits once
- deletes documents with no `is_trid`
- clears those transcripts' rows from the retry table

Re-indexing a soft-deleted or missing transcript deletes its documents, so one step covers both directions.

**Edits during the audit.** The audit reads the database first and then Solr, so a transcript edited in between can
show as drift. Repairing it is harmless (it re-reads the database); re-run the audit to confirm.

Code: `mandala_av_transcripts/src/Index/TranscriptIndexAuditor.php`. Design: the
[T4 plan](../planning/t4-transcript-core-indexing-plan.md), phase 5.

## Prerequisites

- A shell where drush runs against the site. On a deployed node that is the Drupal container
  (see [howto-access-mandala-nodes.md](howto-access-mandala-nodes.md)):
  ```bash
  sudo docker exec -w /opt/drupal/app/drupal mandala-drupal-0 vendor/bin/drush <command>
  ```
- On DDEV, set `MANDALA_DDEV_TRANSCRIPTS_SOLR_URL` to a local Solr (T4 plan, phase 2); without it the audit refuses.

## Steps

1. Run the quick check.
   ```bash
   drush av-transcripts:audit
   ```
   The first line gives the totals on both sides. Each class follows with its count and up to 20 transcripts
   (`--limit=N` for more). The command exits 1 when it finds drift and 0 when the core is in step.
2. If the counts agree but you suspect drift (after a node move, or a migration rerun), run the deep check.
   ```bash
   drush av-transcripts:audit --deep
   ```
3. Repair.
   ```bash
   drush av-transcripts:audit --deep --fix
   ```
   It prints the same report, then how many transcripts, unit documents and requests it wrote.
4. If the repair fails part-way (Solr down), fix the cause and run it again. Requests already sent stay written; the
   next audit finds what is left.

## Verify

`drush av-transcripts:audit --deep` ends with `In step (deep check).` and exits 0.

## Timings

On DDEV against a local Solr 7.7.3, with 5,343 transcripts and 243,005 units (2026-12-14):
- the quick check took 0.3 s
- the deep check took 2 s

dev-0 will be slower (RDS, network to the staging master); record it in phase 6. The deep check holds two integer
maps of the live units in memory, about 20 MB at this size.

## Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| Refuses: URL not set | No core URL here (DDEV, CI) | Expected on DDEV; set `MANDALA_DDEV_TRANSCRIPTS_SOLR_URL` to a local Solr |
| Every transcript is Missing | The core is empty, or the URL points at the wrong core | Check the URL; for an empty core, `av-transcripts:index-all` is quicker than `--fix` |
| The same transcript shows up on every run | It is being edited, or its writes are failing | Check `av-transcripts:queue-status` and the `mandala_av_transcripts` log channel |
| Counts agree but the viewer shows old text | A lost text edit; the audit does not compare text | `drush av-transcripts:index <trid>` |

## Related

- [Retry runbook](howto-transcript-index-retry.md)
- [T4 plan](../planning/t4-transcript-core-indexing-plan.md), phase 5
- [Transcript index queue triage](../deferred/transcript-index-queue-triage.md), point 4 (reconcile)
