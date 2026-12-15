# Triage support for the transcript index retry queue

**Category:** solr-search, infrastructure-deploy
**Raised during:** Spike 11, write-path discussion 2026-10-02
**Jira:** (add when available)
**Priority:** Medium. Needed before production, not before the core is built.
**Issue:** none
**Owner:** unassigned

## What is deferred

Decided 2026-10-02 (Yuji): a transcript save always succeeds in the database, and the Solr
write is tried synchronously and, if Solr is unreachable or rejects it, **goes onto a retry
queue**. A queue needs someone to notice and handle jobs that keep failing. That triage
support is deferred; nothing is built yet.

## What closes it

1. A way to see the queue: depth, oldest job age, and failed jobs with the error, for example
   a Drush command and a status line on an admin page.
2. A retry policy: bounded attempts with backoff, then a visible "failed" state instead of
   silent infinite retry.
3. An alert when the queue is stuck or growing (route to whoever is on call for Mandala).
4. A manual re-queue and a reconcile command that compares the database against the index
   (modelled on `KmassetAuditor`) so a transcript that missed an index write can be repaired.
5. Document the runbook beside the other dev-notes.

**Owner:** unassigned.

## Status 2026-12-14

T4 phase 4 built the queue as a retry table, and covers:

- **point 1:** `drush av-transcripts:queue-status`
- **point 2:** 5 attempts with backoff, then a visible failed state
- **point 5:** [the runbook](../dev-notes/howto-transcript-index-retry.md)
- **the manual re-queue in point 4:** `av-transcripts:queue-retry`

T4 phase 5 (2026-12-14) adds the reconcile command in point 4: `drush av-transcripts:audit [--deep] [--fix]`
([runbook](../dev-notes/howto-transcript-index-audit.md)).

Still open:

- the alert in point 3, which needs an on-call route
- an admin-page status line (point 1 suggested one; drush only for now)

See the [T4 plan](../planning/t4-transcript-core-indexing-plan.md), phases 4 and 5.

## Related

- [Spike 11](../spikes/spike-11-av-transcript-replication.md): question 6, write path
- [Replica lag review](transcript-core-replica-lag-review.md)
