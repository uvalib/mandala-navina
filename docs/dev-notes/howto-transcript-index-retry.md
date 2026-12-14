# How-To: Check and repair the transcript-core retry table

**Audience:** developers and operators of the Drupal 11 site
**Last reviewed:** 2026-12-14

## Goal

See which transcripts failed to reach the `mandala-av-transcripts` Solr core, and get them written.

## How it works

Every transcript or unit save writes to the transcript core straight away (T4 phase 3). If that write fails (Solr
down, a timeout, a rejected document), the save still succeeds and the transcript goes onto a retry table,
`mandala_av_transcripts_index_retry`: one row per transcript, however many edits failed.

- **Cron retries due rows**, up to 50 per run. A retry re-indexes the whole transcript. That is idempotent, and it
  also covers a failed delete, because indexing a soft-deleted transcript removes its documents.
- **Backoff:** after each failed retry, the next waits longer: 15 min, 30 min, 1 h, 2 h, then 3 h.
- **Limit:** after 5 failed retries the row is marked **failed** and is no longer retried. It stays visible until
  someone re-queues it, or until a later save writes the whole transcript successfully.
- **A run stops at its first failure,** so a Solr outage does not make every row wait out an HTTP timeout. The
  rows behind it wait for the next run.
- **A new failure** on a pending row keeps its backoff. On a failed row it starts a fresh set of attempts.
- **Cron cadence sets the real pace.** dev-0 runs Drupal's automated cron every 3 hours, so in practice a row is
  retried about once per cron run and is marked failed after roughly 15 hours of failures. Use `queue-run` to go
  faster.
- **Nothing is queued** when no core URL is set (DDEV unless opted in) or while a migration runs. After a
  migration, run `av-transcripts:index-all`.

Code: `mandala_av_transcripts/src/Index/TranscriptIndexRetry.php`. Design: the
[T4 plan](../planning/t4-transcript-core-indexing-plan.md), phase 4.

## Prerequisites

- A shell where drush runs against the site. On a deployed node that is the Drupal container
  (see [howto-access-mandala-nodes.md](howto-access-mandala-nodes.md)):
  ```bash
  sudo docker exec -w /opt/drupal/app/drupal mandala-drupal-0 vendor/bin/drush <command>
  ```
- On DDEV, the commands that write need `MANDALA_DDEV_TRANSCRIPTS_SOLR_URL` set to a local Solr; see the T4 plan,
  phase 2.

## Steps

1. Look at the table.
   ```bash
   drush av-transcripts:queue-status
   ```
   The first line gives the pending rows (and how many are due now), the failed rows, and the oldest entry. Below
   it is one row per transcript, failed first, with attempts, next try and the last error.
2. Fix the cause if the error points at one. The usual causes:
   - Solr master down or unreachable
   - the URL in `mandala_av_transcripts.settings:solr_master_url` is wrong for this environment
   - a document Solr rejects (the error names the field)
3. Retry the due rows now, without waiting for cron.
   ```bash
   drush av-transcripts:queue-run
   ```
4. Put failed rows back in line, then run again.
   ```bash
   drush av-transcripts:queue-retry --all-failed
   drush av-transcripts:queue-run
   ```
   To queue particular transcripts, name them:
   `drush av-transcripts:queue-retry 2375,2380`. A transcript not in the table is added.
5. For a single transcript you can also skip the table. This writes and commits at once:
   `drush av-transcripts:index <trid>`.

## Verify

- `drush av-transcripts:queue-status` shows `Pending: 0 ... Failed (gave up): 0`.
- The transcript's documents are in the core:
  `drush av-transcripts:index <trid>` reports the unit count. Or query the core for `is_trid:<trid>` and compare
  with the live units in `av_tcu`.

## Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| Rows pile up as pending and nothing changes | Cron is not running, or Solr is still down | `queue-run` by hand; the error says which |
| `queue-run` says "Tried 0" with rows pending | They are not due yet (backoff) | `queue-retry <trid>` or `--all-failed` makes them due now |
| `queue-run` refuses: URL not set | No core URL here (DDEV, CI) | Expected on DDEV; set `MANDALA_DDEV_TRANSCRIPTS_SOLR_URL` to a local Solr |
| A row fails again at once after re-queueing | Solr rejects that transcript's documents | Read the last error; it names the field. Fix the data or the schema, then re-queue |
| Log says "Could not queue transcript N" | The retry table itself could not be written | Run `drush av-transcripts:index N` once the database is healthy |

Log messages are on the `mandala_av_transcripts` channel:
- a warning for each failed write and failed retry
- an error when a row gives up

## Related

- [T4 plan](../planning/t4-transcript-core-indexing-plan.md), phases 3 and 4
- [Audit runbook](howto-transcript-index-audit.md): compare the whole core with the database, and repair it
- [Transcript index queue triage](../deferred/transcript-index-queue-triage.md). This covers its points 1, 2 and 5,
  and the manual re-queue in point 4. The reconcile command is the audit (phase 5), and alerting (point 3) stays
  deferred.
