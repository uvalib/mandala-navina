# T4 plan: index transcript units into `mandala-av-transcripts`

**Status:** decisions 1-4 taken 2026-12-02 (Yuji). Phase 0 done 2026-12-02 (see "Phase 0 findings"); phase 1 built
2026-12-11 (see "Phase 1 findings", merged #465); phase 2 built 2026-12-11 (see "Phase 2 findings", merged #466 2026-12-14); phase 3 built 2026-12-14 (see
"Phase 3 findings", merged #470); phase 4 built 2026-12-14 (see "Phase 4 findings", merged #471); phase 5 built 2026-12-14
(see "Phase 5 findings", merged #472); phase 6 run on dev-0 2026-12-14 (see "Phase 6 findings"). **T4 is done.**
One defect found, in `solr-proxy`, not T4: JSONP was wrapped twice. Fixed by #474 and deployed to dev-0 on
2026-12-14 (see phase 6 findings). Sprint 4 task T4.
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
| 0 | Capture D7's real output | ~1 h | **Done 2026-12-02**, see "Phase 0 findings". Read-only: fetch the live `mandala-av` unit documents for 5-10 transcripts (one per source format, Tibetan, Dzongkha, a bad-timecode case, an edited one) and save them as test fixtures. Settles what the schema comments do not: what `ss_language` holds, how `fts_duration` is computed, what D7 wrote for a null or inverted `end`, and whether any other field reaches the client. Spike 11 called for this diff; it has not been done. Fixtures must hold no personal data (speaker names are content, but check). |
| 1 | Document builder | 2-3 h | **Built 2026-12-11**, see "Phase 1 findings". `TranscriptDocBuilder`: a pure function from a unit plus its transcript's tier list and node id to a Solr document. A soft-deleted unit gives no document. Unit tests against the phase 0 fixtures. |
| 2 | Sink, setting, drush | 2-3 h | **Built 2026-12-11**, see "Phase 2 findings". `TranscriptSolrSink` (post, delete by `is_trid`, select). New config `mandala_av_transcripts.settings.solr_master_url`, exported from a live Drupal, pointing at the staging master's `mandala-av-transcripts` core for dev-0. DDEV blanks it unless `MANDALA_DDEV_TRANSCRIPTS_SOLR_URL` is set, the same guard as kmassets (see `settings.php` and the 2026-09-18 incident). Drush: `av-transcripts:index <trid>`, `av-transcripts:index-all`, `av-transcripts:delete <trid>`. |
| 3 | Event subscriber | 2-3 h | **Built 2026-12-14**, see "Phase 3 findings". `UNIT_SAVED` writes one unit (`commitWithin`). `UNIT_DELETED` deletes one document. `UNITS_REPLACED` and `TRANSCRIPT_SAVED` delete by `is_trid` and re-add the transcript's live units. `TRANSCRIPT_DELETED` deletes by `is_trid`. Skipped while a migration runs (as the kmassets `MigrateSyncSubscriber` does), and when the URL is blank. Never throws into the save. A failed write goes to the queue (phase 4). |
| 4 | Retry queue | 2-3 h | **Built 2026-12-14 as a retry table, not the Queue API**, see "Phase 4 findings". Planned as: Drupal Queue API, one item per transcript id (re-index the whole transcript; simpler and idempotent). Cron worker. Bounded attempts with backoff, then a visible failed state, not endless retry. `av-transcripts:queue-status` (depth, oldest item, failures with the error). |
| 5 | Audit and reconcile | ~2 h | **Built 2026-12-14**, see "Phase 5 findings". Planned as: `av-transcripts:audit [--fix]`, modelled on `KmassetAuditor`: compare live unit counts per transcript in the database with Solr (`is_trid` facet), report missing, extra and orphaned transcripts, and re-index or delete with `--fix`. Runbook in `docs/dev-notes/`. |
| 6 | dev-0 run and checks | ~half a day | **Done 2026-12-14**, see "Phase 6 findings". See "Verification on dev-0". |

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

## Phase 0 findings (2026-12-02)

**Method (read-only).** Nine public transcripts were chosen at random from dev-0's live, published ones to cover
every case: source formats xml (2435, 2375), vtt (9976, 14976, 17016, 13836, 12506), txt (8001) and srt (26940);
Tibetan with English (2375); Dzongkha (14976 and others); inverted units (17016); a last unit with no end (12506); a
zero-length unit (2435); edited transcripts (13836, 26940, 2375). Each was checked as `public` in the production
kmassets index before anything was saved. Their unit documents were fetched from the live D7 `mandala-av` core with
the client's own query (`is_trid:<trid>`, 1,000 rows), and compared field by field with the D11 `av_tcu` rows on
dev-0. Whole-core checks used Solr facets and function-range filters on the same core.

**Results.**

- **All 283 units match.** Every D7 unit document has a D11 unit with the same id, and the reverse. Timecodes are
  identical within float precision for every status, including `inverted`, `last_unit_no_end` and
  `zero_length_other`, so T5 stored exactly what D7 indexed. Tier and speaker text is identical except 34 values
  that differ only by NFC normalisation (T5 normalised them on purpose). No field is present on one side and not the
  other.
- **The builder can emit stored values unchanged.** No D11 unit has a null `end` (the 66 `last_unit_no_end` units
  store `0.000`, as D7 indexed them), and D7 has no unit without `fts_end`.
- **`fts_duration` is `fts_end - fts_start`**, negative where the unit is inverted or has no end (970 units in the
  whole core). The 82 units whose stored duration differs from that by more than a millisecond all start above
  62,950 s: float32 rounding, not a different rule. Compute in decimal, then let Solr store the float.
- **`ss_language` is `und` on every one of the 245,159 D7 units.** The client copies it into each segment. Emit the
  constant `und`.
- **`content` and `teaser` are always empty** and the client does not read them. Not carried (as the schema
  already says).
- **What the client reads** (`kmaps-app/src/legacy/audiovideo.js`, around line 990): `fts_start`, `fts_end`,
  `fts_duration`, `ss_speaker_bod`, `ss_language`, and the tier fields in its language map. It reads no other
  speaker field; D11 still writes every `ss_speaker*` field it stores, as D7 did, for search.
- **The client uses JSONP** (`json.wrf`) and sorts client-side (no `sort` parameter). The proxy already supports
  JSONP (`Searcher.php`, `json_wrf`). Phase 6 must test the client's exact request through the proxy, JSONP
  included.
- **1,000-row cap.** The client asks for 1,000 rows. Five transcripts have more than 1,000 live units (the largest
  1,380), so 965 units never display in the React viewer. This is the same on D7 today; T4 does not change it.
  Raise it with whoever owns the React client.
- **Language facet.** D7's node-level `sm_has_tier` equals D11's `av_transcript.tiers` as a set for all nine
  transcripts (order differs, which a facet ignores). Decision 1 reproduces it.

**Fixtures.** One JSON file per transcript (D11 input rows, the D7 documents trimmed to the fields above plus ids,
and D7's `sm_has_tier`) in `mandala_av_transcripts/tests/fixtures/t4-d7-mandala-av/`. They are committed with the
phase 1 code, not with this plan, because a change under `drupal/` triggers a deploy.

## Phase 1 findings (2026-12-11)

`Drupal\mandala_av_transcripts\Index\TranscriptDocBuilder`, with `TranscriptDocBuilderTest` (Unit). It takes plain
unit rows in `TranscriptRead`'s unit shape, so phase 3 can feed it either the reader or its own bulk query; it does no
loads and no access checks. Soft-deleted rows are the caller's to filter out.

- **Every fixture unit matches D7** for every field the client reads (ids, timecodes at float32 precision, language,
  tier and speaker text after NFC), and `sm_has_tier` matches D7's facet values for all nine transcripts. A deliberate
  bug in the duration (sign dropped) failed 6 tests, so the comparison does catch drift.
- **Run over all 243,005 live units** of a local copy of dev-0 (2026-12-11): every unit builds. The first run found the
  case below; nothing else.
- **Empty tier values.** 215 live units hold an empty value: 161 in a tier (e.g. `{"content_bod": ""}`), 65 in a
  speaker field. D7 indexed those as empty
  string fields, so the builder writes them as stored. Fixture: `empty-tier-values.json` (units 101467, 155618).
- **Legacy speaker name `speaker_bod`.** 1,249 units in 21 transcripts (trids 8906-9326) store their Tibetan speaker
  as `speaker_bod`, not `ss_speaker_bod`; none of them also has `ss_speaker_bod`. D7 indexed it under that name (1,249
  D7 documents carry `speaker_bod`), a Tibetan text field the React client does not read, so the viewer has never
  shown those speakers. The builder keeps D7's behaviour and accepts that one name. Fixture: `legacy-speaker-bod.json`
  (unit 672101, trid 8906). Whether to rename it to `ss_speaker_bod`, which would make those speakers appear in the
  React viewer, is a content question for Than (open question 3).
- **Field names are checked.** Tier names must match `ts_*` or `*_bod`, speaker names `ss_speaker`, `ss_speaker_*` or
  `speaker_bod`; anything else throws, so a stray key cannot land in an arbitrary Solr field. Names in use (2026-12-11): 17 tiers
  (`content_bod`, `dzo_bod`, and `ts_content_` `eng`, `gloss`, `gvr`, `gyal`, `kjz`, `kte`, `nep`, `nmm`, `npa`, `tsj`,
  `tsum`, `und`, `wylie`, `xkf`, `zho`) and 13 speaker fields (`ss_speaker`, and `ss_speaker_` `bod`, `dzo`, `eng`,
  `kjz`, `neh`, `nep`, `phon`, `tsj`, `und`, `wylie`, `xkf`, `zho`), besides `speaker_bod`.
- **A NULL `end`** is indexed as 0, matching how T5 stored D7's 66 "no end" units; no live unit has a NULL end today.

## Phase 2 findings (2026-12-11)

Built in `mandala_av_transcripts`:

- **`Index\TranscriptSolrSink`**, the only class that talks to the core. A transcript is replaced in **one** update
  request (`{"delete":{"query":"is_trid:(…)"},"add":…,"add":…}`; Solr applies repeated commands in order), so no
  commit can land between the delete and the adds and a reader never sees a transcript empty. Writes take an optional
  `commitWithin`; bulk runs commit once at the end. A Solr error response or a transport failure throws with Solr's
  message. An empty URL means indexing is off: writes throw rather than silently doing nothing.
- **`Index\TranscriptIndexer`** reads `av_transcript` and `av_tcu` directly (no access check, decision 3), skips
  soft-deleted transcripts and units, builds with `TranscriptDocBuilder`, and hands whole transcripts to the sink.
  `indexAll()` packs transcripts into requests of about 500 units without ever splitting one, then commits once.
  Indexing a soft-deleted or missing transcript removes its documents.
- **Setting** `mandala_av_transcripts.settings:solr_master_url` (schema, empty install default, `update_10004` creates
  it on existing sites). `config/sync` carries the staging master's `mandala-av-transcripts` URL for dev-0, exported
  from a live DDEV. As with kmassets, that one value applies wherever `config/sync` is imported; a staging or production
  D11 needs its own (same open item as `docs/deferred/solr-cross-environment-write-targets.md`).
- **DDEV guard** in `settings.php`: the URL is blanked unless `MANDALA_DDEV_TRANSCRIPTS_SOLR_URL` is set. Checked: the
  stored value is the staging URL, the effective value on DDEV is empty, and `av-transcripts:index` refuses.
- **Drush:** `av-transcripts:index <trid>`, `av-transcripts:index-all [--batch-size=500] [--clear]`,
  `av-transcripts:delete <trid>`. Each commits at the end.
- **Nothing writes automatically yet.** Until phase 3's subscriber, the core changes only when someone runs these
  commands. Deploying this to dev-0 configures the URL there but writes nothing.

**Tests.** `TranscriptSolrSinkTest` (Unit, mocked HTTP: request shape, one-request replace, commit, error and
transport failures, unconfigured) and `TranscriptIndexerTest` (Kernel: live units only, sequence order, node and tier
list, soft-deleted and missing transcripts removed, batches never split a transcript, one commit). The module's whole
suite passes (201 tests); phpcs clean on the new files.

**Real run against a throwaway local Solr 7.7.3** with this repo's core config (`solr/mandala-av-transcripts/conf`),
from DDEV opted in with `MANDALA_DDEV_TRANSCRIPTS_SOLR_URL`, over the local copy of dev-0:

- `av-transcripts:index-all`: **5,343 transcripts, 243,005 units, 526 requests, one commit, 17 s** (a DDEV number;
  dev-0 will differ). The core then held 243,005 documents and 5,343 distinct `is_trid`.
- **112 transcripts compared with the live D7 core** (100 at random plus the fixture ones), using the client's query:
  4,130 units, **0 differences** in ids or any field the client reads (timecodes at float32, text after NFC).
- **Language facet** over `unique(is_trid)`: `content_bod` 2,892, `ts_content_eng` 2,095, `dzo_bod` 1,787,
  `ts_content_wylie` 611, `ts_content_und` 483, `ts_content_nep` 146, `ts_content_zho` 80. Equal to D7's live counts
  (Spike 11), except `content_bod` 2,892 against 2,891, in line with D7's 5,342 node documents for 5,343 transcripts.
- `delete` then `index` of one transcript (76 units) removed and restored exactly its documents; indexing it twice left
  the count unchanged; indexing an unknown id wrote nothing.

## Phase 3 findings (2026-12-14)

Built in `mandala_av_transcripts`:

- **`Index\TranscriptIndexSubscriber`**, on the module's transcript events:
  - `UNIT_SAVED` and `UNIT_DELETED` call the new `TranscriptIndexer::indexUnit()`. It reads the unit back from the
    database: if the unit and its transcript are live it writes that one document, otherwise it deletes it by `id`.
    Soft-delete and restore of a single unit therefore need no special case.
  - `TRANSCRIPT_SAVED` and `UNITS_REPLACED` re-index the whole transcript (one request, as in phase 2). That covers a
    tier-list change, a move to another node (documents carry `nid`), a restore, and bulk unit work done inside the
    notifier's `suppressed()`, which arrives as one `UNITS_REPLACED`.
  - `TRANSCRIPT_DELETED` (soft or hard) deletes the transcript's documents.
  - Event writes carry `commitWithin` 1,000 ms (open question 1).
- **Off while a migration runs.** The subscriber counts migrate imports and rollbacks in this process, starting
  before any other `PRE_*` handler (priority 1000) and ending after every other `POST_*` handler (priority -1000).
  So it also skips the one `UNITS_REPLACED` per transcript that the T5 migration subscriber releases on
  `POST_IMPORT`. As for kmassets, index after a migration with `av-transcripts:index-all`, or with the audit
  (phase 5). The migrate events are named by string, so the module still does not depend on `migrate`.
- **Off when the URL is blank** (DDEV unless opted in, CI).
- **A failed write never reaches the save.** It is logged on the `mandala_av_transcripts` channel with the repair
  command (`drush av-transcripts:index <trid>`). Phase 4 replaces that with the retry queue.
- **Sink:** `addDocuments()` and `deleteDocuments()` for the single-unit path.

**Not done, by design:**

- Writes happen during the save, inside the storage transaction, as the kmassets node hooks do. If the save then
  rolls back, Solr is ahead of the database until the next write or the audit. Deferring writes until after the
  commit was considered and left out to keep phase 3 small. Raise it again if phase 6 or the audit shows real drift.
- A restore writes the transcript twice (its save, then the lifecycle's `UNITS_REPLACED`). The second write is
  redundant and harmless.
- **Once deployed, dev-0 writes on every transcript change.** `config/sync` points dev-0 at the staging master's
  transcript core, which is still empty until phase 6's `index-all`. Until then each edit writes just its own
  documents.

**Tests.** `TranscriptIndexSubscriberTest` (Kernel, 8 tests): real entity saves, notifier, indexer and subscriber,
with a recording sink (`RecordingSolrSink`) in place of Solr. It covers unit add, edit, soft-delete, restore and
delete; transcript save; lifecycle soft-delete and restore; `suppressed()` bulk work becoming one write; nothing
written during overlapping migrations, including the release at `POST_IMPORT`; nothing when unconfigured; and a
failed write logged while the save stands. The module's whole suite passes (209 tests), as do the T5 migration
Kernel test and the `mandala_kmassets_sync` suite. phpcs is clean on the new files.

**Real run** from DDEV against the throwaway local Solr 7.7.3 (holding the phase 2 index), on transcript 1605
(446 units), through the entity API:

- A unit edit was visible in Solr within 2 s, and the revert removed it.
- Soft-deleting the unit removed only its document (446 to 445), and restoring it brought it back.
- Soft-deleting the transcript removed all 446 documents, and restoring it brought them back.
- The core total stayed at 243,005.
- One trap: after changing `services.yml`, run `drush cr` first, or the subscriber is not registered and nothing is
  written.

## Phase 4 findings (2026-12-14)

**A retry table, not Drupal's Queue API** (decided 2026-12-14, Yuji). The core queue cannot do three things this
needs:

- keep one entry per transcript (during an outage, every edit to the same transcript would add an item)
- change an item's attempt count (delaying an item keeps its data as it was)
- list entries that gave up

`{mandala_av_transcripts_index_retry}` is keyed by transcript id, with `failed`, `attempts`, `next_attempt`,
`first_failed`, `last_failed` and `last_error`. It is created by `update_10005`.

Built in `mandala_av_transcripts`:

- **`Index\TranscriptIndexRetry`:**
  - `enqueue()` adds a pending row, due at once. A pending row keeps its backoff; a failed row starts again.
  - `processDue()` re-indexes whole transcripts, oldest due first. A success removes the row. A failure counts an
    attempt and pushes the row back 15 min, then 30 min, 1 h, 2 h and 3 h. After 5 failed retries the row is marked
    failed. A run stops at its first failure, so an outage costs one timeout per run, not one per row.
  - `retry()` re-queues every failed row, or named transcripts, adding them if absent.
  - `summary()` and `rows()` feed the status command.
- **Subscriber:** a failed write now goes onto the table, with a warning in the log. A whole-transcript write that
  succeeds clears the transcript's row. The row is written inside the save's transaction, so a rolled-back save
  leaves none.
- **Cron** (`hook_cron`) runs `processDue()`, at most 50 rows. dev-0's automated cron runs every 3 hours, so in
  practice a row is retried once per cron run and is marked failed after about 15 hours. Shortening the cron
  interval is a site-wide change, so it was left alone.
- **Drush:** `av-transcripts:queue-status`, `av-transcripts:queue-run [--limit]`,
  `av-transcripts:queue-retry <trids> | --all-failed`.
- **Runbook:** [howto-transcript-index-retry.md](../dev-notes/howto-transcript-index-retry.md).

This covers points 1, 2 and 5 of the [queue triage note](../deferred/transcript-index-queue-triage.md), and the
manual re-queue in point 4. The reconcile command (point 4) is phase 5, and alerting (point 3) stays deferred.

**Tests:**

- `TranscriptIndexRetryTest` (Kernel, 9 tests, on a test clock): the backoff schedule, a successful retry, a
  failure that backs off and stops the run, giving up after 5, enqueue on pending and on failed rows, re-queueing,
  unconfigured, a deleted transcript's retry deleting, and cron.
- `TranscriptIndexSubscriberTest` gains three tests: a failure queued once per transcript, a whole-transcript
  success clearing the row, and a rolled-back save leaving no row.
- The module's whole suite passes (220 tests). phpcs is clean on the changed files; `OrphanCommands` still has two
  long-line errors from before this change.

**Real run on DDEV** (after `updb` 10005), on transcript 1605, using an unused port to stand in for an outage and
the local Solr 7.7.3 for recovery:

- An edit made while Solr was "down" was saved and queued (pending, 0/5), and Solr was unchanged.
- `queue-run` while still down counted 1/5 and set the next try 15 minutes later. With Solr back, `queue-run`
  found nothing due (backoff), as designed.
- `queue-retry 1605`, then `queue-run`, wrote the transcript. The edit was in Solr, and the table was empty.
- In a repeat with the row due at once, one `queue-run` after recovery wrote the edit.
- Reverting the edit with Solr up went straight through. The core total stayed at 243,005.

## Phase 5 findings (2026-12-14)

Built in `mandala_av_transcripts`:

- **`Index\TranscriptIndexAuditor`**, run by `drush av-transcripts:audit [--deep] [--fix] [--limit=N]`.
  - **Quick check:** live unit counts per transcript in the database against one `is_trid` facet on the core. It
    reports transcripts that are *missing* (live, no documents), *extra* (soft-deleted or gone, still indexed) and
    *mismatched* (different counts), and counts documents with no `is_trid`.
  - **Deep check** (`--deep`): pages through every document's `id`, `is_trid` and `nid` with a cursor and compares
    each with the live units. Reports *differs* for transcripts whose counts agree but whose documents do not: a
    unit missing and a stale one present, a unit filed under the wrong transcript, or a stale `nid` after a node
    move. It holds two integer maps (about 20 MB at 243,005 units).
  - **Neither compares unit text.** A lost text edit on its own is found by neither; `index <trid>` or `index-all`
    repairs it. Comparing text would mean rebuilding every document, about what `index-all` costs.
  - **Repair** (`--fix`): one call to the new `TranscriptIndexer::indexTranscripts()`, which re-indexes the reported
    transcripts in batches from the database (so a soft-deleted or missing one has its documents deleted) and
    commits once. It also deletes documents with no `is_trid` and clears the repaired transcripts' retry rows.
  - The command exits 1 when it finds drift it did not fix, so it can be scripted.
- **Not KmassetAuditor's shape.** kmassets has one document per node, so that auditor checks ids. A transcript has
  many units, so counts per transcript come first and the per-document check is opt-in.
- **Sink:** `transcriptCounts()` (facet), `documentCursor()` (cursorMark on `id`), `deleteUnattached()`.
- **Indexer:** `indexAll()` and the new `indexTranscripts()` share one batching routine.
- **Edits during an audit** can show as drift, because the database is read before Solr. Repairing a false positive
  is harmless (it re-reads the database).

**Tests.**

- `TranscriptIndexAuditorTest` (Kernel, 8 tests) runs on an in-memory core (`InMemorySolrSink`). It covers:
  - a full index being in step
  - each class reported, with nothing written
  - drift with equal counts found only by the deep check
  - a unit under the wrong transcript
  - the repair, quick and deep
  - retry rows cleared for repaired transcripts only
  - refusing when unconfigured
- Breaking the node-id comparison fails two of them.
- `TranscriptSolrSinkTest` gains four tests for the new sink methods.
- The module's whole suite passes (232 tests). phpcs is clean on the changed files.

**Real run on DDEV** against the local Solr 7.7.3 (243,005 documents):

- The core was in step. The quick check took 0.3 s, the deep check 2 s. These are DDEV numbers; dev-0 will differ.
- Drift was then made by hand in Solr:
  - transcript 1605's 446 documents deleted
  - one document of 2507 deleted
  - one document of 7206 swapped for a unit that does not exist
  - a document added for a transcript id that does not exist
  - a document with no `is_trid` added
  - one document of 8401 given a wrong `nid`
- The quick check reported 1605 missing, 2507 mismatched, the unknown transcript extra, and one document with no
  `is_trid`. It exited 1.
- The deep check also reported 7206 (1 missing, 1 extra) and 8401 (1 stale node id).
- `--deep --fix` re-indexed the 5 transcripts (4,257 unit documents, 5 requests) and deleted the stray document. A
  second deep audit was clean, and the core was back to 243,005 documents.

## Phase 6 findings (2026-12-14)

Run on dev-0 after #472 deployed (exec `7f4b5843`). The staging master and dev replica cores were empty beforehand
(generation 19). dev-0 held 5,343 live transcripts and 243,005 live units, the same as at T5.

1. **`index-all`:** 5,343 transcripts, 243,005 units, 526 requests, one commit, **30.2 s** (about 8,000 units a
   second), exit 0. Started under `nohup` on the host so an SSH drop could not stop it. Earlier guesses of 5-15
   minutes were far too high: the bulk path reads the database directly and posts 500 units per request, unlike the
   kmassets reindex (34 min for 11,582 node documents, one entity load and one request per node).
2. **Counts:** the master held 243,005 documents and 5,343 distinct `is_trid` at the commit.
   `av-transcripts:audit` was in step (0.7 s) and so was `--deep` (4.7 s). The retry table was empty.
3. **Shape:** 110 transcripts compared with the live D7 `mandala-av` core: the nine phase 0 fixtures, 8906
   (`speaker_bod`) and 100 at random. That is 6,206 units, with **0 differences** in unit ids or in any field D7
   carries, except D7's ten Drupal framework fields (`bundle`, `bundle_name`, `entity_type`, `hash`, `label`, `path`,
   `site`, `spell`, `timestamp`, `url`). The client reads none of those, so phase 0 left them out on purpose. Floats
   compared at float32 precision, text after NFC.
4. **Access on real units**, through the dev proxy with `scripts/verify-solr-proxy-visibility.py --real-transcripts`
   (new mode, see the [howto](../dev-notes/howto-verify-solr-proxy-visibility.md)): 20 of 21 checks pass.
   - Anonymous users see all 446 units of public 1605, none of semi-private 3302, and none of private 3311. An
     injected visibility `fq` has no effect. Anonymous users see 229,846 of the 243,005 units.
   - uid 600 sees all 1605 units and all 29 units of 3302 (the positive case), and none of 3311. A forged `sid`
     falls back to anonymous.
   - uid 600 has no private transcript in its collections, so on real data the positive case is semi-private. The
     collection path stays covered by the synthetic units (T9).
   - **Failed: JSONP.** The React viewer's own request (`json.wrf`) comes back as `cb(cb({...}))`, which hands the
     browser's handler `undefined`. This is the D11 proxy, for **every core** (kmassets too), not T4. The proxy
     forwards `json.wrf` to Solr, which wraps the answer, and then wraps it again itself. The legacy proxy fixed this
     on 2026-10-30 (shanti-uva `mandala-solr-proxy` `0bbe260`: skip `json.wrf`/`json_wrf` in `setParams()`); the
     D11 fork (`solr-proxy/`) was taken before that. Nothing reads the D11 proxy with JSONP yet, but the React
     client will at cutover.
   - **Fixed the same day:** #474 ported the legacy fix, with a new smoke test (`solr-proxy/tests/jsonp-once.php`,
     test 9) that fails on the old code. The solr-proxy build ran it green, and a hand-started drupal pipeline run
     deployed the image to dev-0. A rerun of `verify-solr-proxy-visibility.py --real-transcripts` then passed all
     21 checks, and JSONP comes back wrapped once on kmassets and on the transcript core.
5. **Replica:** it served all 243,005 between 31 and 42 s after the commit, one 30 s poll plus the fetch of the
   whole index. Recorded in the [replica lag note](../deferred/transcript-core-replica-lag-review.md).
6. **Edit path on dev-0**, through the entity API, on transcript 1605:
   - a unit edit reached the core in about 1 s, and so did its revert
   - a lifecycle soft-delete removed all 446 documents
   - the restore brought all 446 back within about 1 s
   - nothing was queued for retry
   - afterwards the transcript was live with 446 units, the marker was gone, and the deep audit was clean
   - the check left new revisions on unit 101379 and transcript 1605
7. **Facet:** `sm_has_tier` over `unique(is_trid)` equals the database's per-tier transcript counts for all 17
   tiers (`content_bod` 2,892, `ts_content_eng` 2,095, `dzo_bod` 1,787, `ts_content_wylie` 611,
   `ts_content_und` 483, `ts_content_nep` 146, `ts_content_zho` 80, and ten smaller ones). These match D7's live
   counts from Spike 11, except `content_bod` 2,892 against 2,891, which phase 2 already explained.

## Open questions

1. ~~Batch size and `commitWithin`~~ Settled in phase 6: 500 units and 1,000 ms stay. `index-all` takes 30 s on
   dev-0 and event writes are visible within about a second, so nothing needs tuning.
2. The 1,000-row cap in the React client (see phase 0 findings): who owns the fix, and whether it is wanted before
   cutover.
3. `speaker_bod` on 1,249 units (see phase 1 findings): keep as D7 had it (current), or rename to `ss_speaker_bod` in
   the data so the React viewer shows those speakers. For Than.

## Out of scope for T4, needed at cutover

- **Point the React client at the new core:** `REACT_APP_SOLR_TRANSCRIPTS` changes to the proxy's
  `/solr/mandala-av-transcripts`. A mandala-om change; owner to be agreed (probably Than).
- **Create the core in production.** Creation on production is not yet confirmed (Spike 11, question 6).
- **Alerting on a stuck queue** (queue triage note, point 3).
- **Tier analyzer changes** (English synonyms; see the tier analyzers note).
- T6 editor saves go through the phase 3 subscriber and need no extra work here.
