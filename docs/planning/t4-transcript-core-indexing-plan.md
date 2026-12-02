# T4 plan: index transcript units into `mandala-av-transcripts`

**Status:** plan; decisions 1-4 taken 2026-12-02 (Yuji). Nothing built yet. Sprint 4 task T4.
**Owner:** Yuji.
**Depends on:** T2 (entities and change events; built, in `main`), T5 (units migrated on dev-0, 2026-11-16),
T9 (the `trid_i` writer and the proxy's join filter; done, [#290](https://github.com/uvalib/mandala-navina/issues/290)).
**Unblocks:** T8 (transcript search UI), the React viewer on D11 at cutover, T6 editor saves reaching Solr, and
the first test of the T9 access filter on real units.

Background and decisions this plan builds on, not reopened here:
[Spike 11](../spikes/spike-11-av-transcript-replication.md) (questions 6 and 7, and "Search features D7 offers"),
[T2 plan](t2-transcript-entities-plan.md), [T5 plan](t5-transcript-migration-plan.md),
[ADR 019](../adr/019-av-transcript-lifecycle-soft-delete-and-existence-rule.md),
[core definition](../../solr/mandala-av-transcripts/README.md),
[replica lag note](../deferred/transcript-core-replica-lag-review.md),
[queue triage note](../deferred/transcript-index-queue-triage.md),
[tier analyzers note](../deferred/transcript-tier-analyzers-and-language-fields.md).

## Why T4 is needed

D7's AV site writes one Solr document per unit into its `mandala-av` core. Two readers depend on those documents:
the React app's transcript viewer (it queries `is_trid:<trid>` sorted by `fts_start`, through the visibility proxy)
and D7's own transcript search. When D7 stops writing at cutover, that core goes stale and is retired. Yuji and Than
decided on 2026-10-02 that the React viewer must keep working on D11, so D11 has to produce documents in the same
shape, in its own core.

What already exists, and what T4 adds:

| Piece | State |
|---|---|
| `mandala-av-transcripts` core (schema, `solrconfig.xml`) on the staging master and replica | done (#327) |
| `trid_i` on kmassets AV documents, so the client can find a node's transcript id | done (T9, #340, #420) |
| The proxy's join filter: a unit is visible only when its node's kmassets document is | done (T9, #315); tested only on synthetic units |
| Transcript data in the database | done (T5; 5,343 transcripts, 243,005 units on dev-0) |
| **Code that writes units from Drupal into the core** | **T4, this plan** |

The core is empty today. The Drupal-side viewer (T3) reads the database and does not need T4.

## Already decided (Spike 11, T2)

- **One document per unit.** No transcript-level document: the client selects everything matching `is_trid`, so any
  other document carrying `is_trid` would reach it.
- **Ids.** Solr `id` = `tcu-11-{unit id}` (deterministic, so a re-save overwrites). `entity_id` = unit id (D7's
  `tcuid`, preserved by T5), used for the `#tcu/{id}` deep link. `is_trid` = transcript id (D7's `trid`, preserved;
  an int, to match kmassets `trid_i` in the join). `nid` = the D11 node id.
- **No titles on documents.** Titles are looked up from Drupal by `nid` at render time (decided 2026-10-14).
- **No access fields on documents.** Access is the proxy's join to kmassets (option C). A unit with no kmassets
  document is never returned.
- **Field mapping is nearly direct.** `av_tcu.tiers` and `av_tcu.speakers` are JSON objects keyed by the Solr field
  names D7 used (`content_bod`, `dzo_bod`, `ts_content_eng`, `ss_speaker`, `ss_speaker_bod`, ...), NFC-normalised by
  T5. Each key becomes a field of the same name. `start` and `end` become `fts_start` and `fts_end`.
- **Write path.** A new sink modelled on `KmassetDirectSink`, with its own core URL setting. A single-unit edit
  writes that one unit with a short `commitWithin`. A whole-transcript change deletes by `is_trid`, then re-adds the
  unit set in one batch. Bulk loads post batches of a few hundred and commit once at the end. The core sets
  `openSearcher=false` on autoCommit on purpose, so the writer's commit is what makes changes visible.
- **Drupal is the source of truth.** The database save always succeeds. The Solr write is tried synchronously and,
  on failure, goes onto a retry queue.
- **Event hooks exist.** T2's `TranscriptChangeNotifier` dispatches `UNIT_SAVED`, `UNIT_DELETED`, `UNITS_REPLACED`,
  `TRANSCRIPT_SAVED` and `TRANSCRIPT_DELETED` (`mandala_av_transcripts/src/Event/TranscriptEvents.php`). A bulk
  operation wrapped in `suppressed()` sends one `UNITS_REPLACED` per transcript instead of one event per unit. A
  subscriber that throws cannot roll back the save; the notifier logs it.
- **Replica lag** of about 22-23 s (30 s poll) is accepted.

## Decisions taken 2026-12-02 (Yuji)

| # | Question | Decision | Why |
|---|---|---|---|
| 1 | Where does the "Transcript Languages" facet (`sm_has_tier`) live? D7 kept it on node documents, which the new core does not have. | **Copy the transcript's tier list onto every unit document as `sm_has_tier`.** Count transcripts, not units, with a JSON facet over `unique(is_trid)`. | T8 queries this core, so the facet belongs here; no new document type (which would break the client's `is_trid` query); the React client ignores extra fields. Cost: a tier-list change rewrites the whole transcript, which `UNITS_REPLACED` already does. |
| 2 | Which module holds the code? | **`mandala_av_transcripts`, under `src/Index/`.** | It owns the entities and the events. `mandala_kmassets_sync` is about kmassets. |
| 3 | Index units whose node is unpublished? | **Yes: index every transcript that is not soft-deleted, whatever the node's status.** | The join already hides them (an unpublished node has no kmassets document), so publishing or unpublishing a node never needs a transcript reindex. Soft-deleted transcripts and units are never indexed (ADR 019). |
| 4 | How much of the [queue triage note](../deferred/transcript-index-queue-triage.md) does T4 cover? | **Its points 1, 2, 4 and 5 (visibility, retry policy, reconcile, runbook). Point 3, alerting, stays deferred.** | A queue without a way to see it or repair from it is not usable. Alerting needs an on-call route that does not exist yet. |

## Phases

| # | Phase | Estimate | What |
|---|---|---|---|
| 0 | Capture D7's real output | ~1 h | Read-only: fetch the live `mandala-av` unit documents for 5-10 transcripts (one per source format, Tibetan, Dzongkha, a bad-timecode case, an edited one) and save them as test fixtures. Settles what the schema comments do not: what `ss_language` holds, how `fts_duration` is computed, what D7 wrote for a null or inverted `end`, and whether any other field reaches the client. Spike 11 called for this diff; it has not been done. Fixtures must hold no personal data (speaker names are content, but check). |
| 1 | Document builder | 2-3 h | `TranscriptDocBuilder`: a pure function from a unit plus its transcript's tier list and node id to a Solr document. A soft-deleted unit gives no document. Unit tests against the phase 0 fixtures. |
| 2 | Sink, setting, drush | 2-3 h | `TranscriptSolrSink` (post, delete by `is_trid`, select). New config `mandala_av_transcripts.settings.solr_master_url`, exported from a live Drupal, pointing at the staging master's `mandala-av-transcripts` core for dev-0. DDEV blanks it unless `MANDALA_DDEV_TRANSCRIPTS_SOLR_URL` is set, the same guard as kmassets (see `settings.php` and the 2026-09-18 incident). Drush: `av-transcripts:index <trid>`, `av-transcripts:index-all`, `av-transcripts:delete <trid>`. |
| 3 | Event subscriber | 2-3 h | `UNIT_SAVED` writes one unit (`commitWithin`). `UNIT_DELETED` deletes one document. `UNITS_REPLACED` and `TRANSCRIPT_SAVED` delete by `is_trid` and re-add the transcript's live units. `TRANSCRIPT_DELETED` deletes by `is_trid`. Skipped while a migration runs (as the kmassets `MigrateSyncSubscriber` does), and when the URL is blank. Never throws into the save. A failed write goes to the queue (phase 4). |
| 4 | Retry queue | 2-3 h | Drupal Queue API, one item per transcript id (re-index the whole transcript; simpler and idempotent). Cron worker. Bounded attempts with backoff, then a visible failed state, not endless retry. `av-transcripts:queue-status` (depth, oldest item, failures with the error). |
| 5 | Audit and reconcile | ~2 h | `av-transcripts:audit [--fix]`, modelled on `KmassetAuditor`: compare live unit counts per transcript in the database with Solr (`is_trid` facet), report missing, extra and orphaned transcripts, and re-index or delete with `--fix`. Runbook in `docs/dev-notes/`. |
| 6 | dev-0 run and checks | ~half a day | See "Verification on dev-0". |

Build time about 2-3 days, plus the dev-0 run. Phases 1-5 need DDEV and Kernel tests; phase 0 does not.

## Verification on dev-0

1. `av-transcripts:index-all` over all live transcripts. Record the runtime and rate (DDEV timings are not
   comparable to dev-0's).
2. Counts: Solr documents = live units in the database (243,005 at T5, less any since soft-deleted); distinct
   `is_trid` = live transcripts (5,343 at T5). `av-transcripts:audit` reports nothing.
3. Shape: diff the new documents against the phase 0 D7 captures, field by field, for the same transcripts.
4. Access on real data: re-run `scripts/verify-solr-proxy-visibility.py` against the transcript core. T9 was proved
   only on synthetic units.
5. Replica: the replica serves the same counts. Measure lag under this bulk load, which the
   [replica lag note](../deferred/transcript-core-replica-lag-review.md) lists as not measured.
6. Edit path: change one unit and soft-delete and restore one transcript through the entity API, and confirm each
   reaches the core.
7. Facet: the `sm_has_tier` counts over `unique(is_trid)` match the per-tier transcript counts from the database
   (Spike 11 recorded D7's live counts: `content_bod` 2,891, `ts_content_eng` 2,095, `dzo_bod` 1,787, ...).

## Open questions (answered by phase 0 unless noted)

1. `ss_language`: what D7 put there (a per-unit language, the transcript's main language, or empty).
2. `fts_duration`: computed as `end - start`, or taken from the source; and what D7 wrote when `end` is null
   (66 `last_unit_no_end` units) or before `start` (901 `inverted`). T4 indexes timecodes as stored; the client
   already hides `fts_start = 0` units (MANU-7271).
3. Whether the client reads any field beyond those in `audiovideo.js` (Spike 11's compatibility test).
4. Batch size and `commitWithin` value: start at 500 and 1,000 ms; tune in phase 6 (not a phase 0 question).

## Out of scope for T4, needed at cutover

- **Point the React client at the new core:** `REACT_APP_SOLR_TRANSCRIPTS` changes to the proxy's
  `/solr/mandala-av-transcripts`. A mandala-om change; owner to be agreed (probably Than).
- **Create the core in production.** Creation on production is not yet confirmed (Spike 11, question 6).
- **Alerting on a stuck queue** (queue triage note, point 3).
- **Tier analyzer changes** (English synonyms; see the tier analyzers note).
- T6 editor saves go through the phase 3 subscriber and need no extra work here.
