# Sprint 4: AV transcripts (D7 authoring/rendering pipeline replication)

**Status:** ◐ In progress (reconciled 2026-12-01; T4 updated 2026-12-14). T1, T2, T4, T5 and T9 are done (T4 on
dev-0 2026-12-14); T3, T6, T7 and T8 are open. Both original gates are cleared: [Sprint 3](sprint-03-av-core-implementation.md)
closed 2026-10-01 and [Spike 11](../spikes/spike-11-av-transcript-replication.md) closed 2026-10-14.
**Phase:** [Roadmap](../roadmap.md) Phase 3 (AV), the second of AV's two independently-
scheduled sprints per [ADR 018](../adr/018-av-track-starts-in-parallel-not-strictly-last.md).
**Lead:** Yuji Shinozaki (tentative — same as Sprint 3; not yet confirmed as a separate
assignment).
**Mode:** Individual.
**Relates to:** [ADR 018](../adr/018-av-track-starts-in-parallel-not-strictly-last.md),
[Spike 11](../spikes/spike-11-av-transcript-replication.md) (this sprint builds what
Spike 11 recommends), [Spike 4a](../spikes/spike-04a-tibetan-unicode-roundtrip.md)
(multilingual/Tibetan fidelity, already proven — reused here, not re-proven),
[Spike 2](../spikes/spike-02-solr-integration.md) (transcript search), **[Sprint 3](sprint-03-av-core-implementation.md)
— this sprint depends on Sprint 3's content type and migrated nodes; Sprint 3 does NOT
depend on this sprint.**

---

## Goal

Replicate D7's transcript **authoring/rendering pipeline** — Toolbox/SRT/XML source
files → Java Saxon XSLT transform → multi-tier TCUs (Time-Coded Units) → a
scroll-synced, searchable viewer — on D11, scoped to the Drupal-side system only. The
React app's independent transcript viewer (a separate client-side engine reading its
own `mandala-av` Solr core) is deliberately out of scope; see Spike 11's 2026-09-04
scope note for why and how to revisit that decision later.

This sprint exists as a separate, later unit specifically because `field_transcript` is
a plain file field on the D7 `audio`/`video` node — Sprint 3 migrates it inertly, so
this sprint's job is entirely the processing/display/search layer on top of nodes that
already exist, not the node migration itself.

## Scope boundary

| In scope (Sprint 4) | Out of scope |
|---|---|
| Spike 11's central open question: reproduce the XSLT authoring pipeline as a live workflow, or convert existing transcripts once at migration time? | The React app's independent transcript viewer / `mandala-av` Solr core reconciliation (system 2) — deliberately deferred |
| D11 data model for TCUs (Paragraphs vs. a dedicated entity vs. sidecar WebVTT — Spike 11 to recommend) | Spike 6 (API/URL reconciliation) — not assumed relevant unless system 2 comes back in scope |
| Display/sync mechanism (scroll-synced viewer matching the D7 pattern, or a WebVTT `<track>`) | Kaltura-native captions/cue-points, unless Spike 11's fail-criteria table routes there |
| Multilingual/Tibetan fidelity for parallel-language transcripts (tx/mb/ge/ft tiers), reusing Spike 4a's proven approach | A new Tibetan round-trip proof — Spike 4a already closed this generally |
| Search-within-transcript, indexed appropriately (whole-transcript vs. per-TCU) | Segment-level search requiring a new Solr index shape beyond MVP, unless explicitly scoped in during Spike 11 |
| Migration of existing D7 transcript content (all three source formats) into the chosen D11 model, with timecode fidelity preserved | Live editor UI for TCU authoring/correction, **unless** Spike 11 decides the authoring pipeline must be reproduced live (see the first row) |

## Backlog

| | Task | Depends on | Status |
|---|---|---|---|
| T1 | Run Spike 11 in full: confirm TCU shape/volume per input format against real data; resolve the authoring-pipeline-vs-migration-time-conversion question; evaluate D11 data-model and display/sync options; confirm multilingual fidelity; define a search strategy and migration path | Sprint 3 (for a real node to prototype against); Spike 11's "live evidence" section (already recorded) | ✅ closed 2026-10-14 (Than approved) |
| T2 | Build the chosen D11 transcript data model on the AV content type | T1, Sprint 3 AV2/AV3 | ● Done (2026-11-17): `av_transcript` and `av_tcu` entities, soft-delete ([ADR 019](../adr/019-av-transcript-lifecycle-soft-delete-and-existence-rule.md)), orphan manager, and the phase 7 resolver swap (#420). The retired workflow fields went on `av_workflow` instead (#368). See the [T2 plan](../planning/t2-transcript-entities-plan.md) |
| T3 | Build the display/sync mechanism (field formatter + JS, or WebVTT `<track>`) | T2 | ○ |
| T4 | Wire search indexing: a **new, separate transcript core, `mandala-av-transcripts`,** holding unit documents only, compatible with the React client (decided 2026-10-02; not kmassets, not D7's `mandala-av`). Plan: [T4 plan](../planning/t4-transcript-core-indexing-plan.md) (decisions 2026-12-02) | T2 | ● Done on dev-0 (2026-12-14): phase 0 (D7 capture) done 2026-12-02; phase 1 doc builder (#465) and phase 2 sink, indexer, drush (#466) merged and on dev-0; phase 3 event subscriber (#470) merged and on dev-0; phase 4 retry table (#471) and phase 5 audit (#472) merged and on dev-0. Phase 6 dev-0 run: `index-all` wrote all 243,005 units in 30 s; audit, D7 shape diff (6,206 units, 0 differences), access on real units, replica, edit path and facet all pass. Outside T4: the `solr-proxy` double-wrapped JSONP; fixed by #474 and deployed to dev-0 2026-12-14 (proxy check 21/21) |
| T5 | Migrate existing D7 transcript content (all three formats) into the chosen D11 model; replace Sprint 3's inert `field_transcript` placeholder | T2, Sprint 3 AV4 (relaxed from T2–T4, 2026-11-10, Yuji: the import needs neither the viewer nor the core; T4 is needed afterwards to see results in search). Plan: [T5 plan](../planning/t5-transcript-migration-plan.md) | ● Done on dev-0 (2026-11-16): 5,343 transcripts and 243,005 units, 0 failed; `verify-av-transcript-migration.sh` passed. Still owed: Than's source-file review (plan question 8, incl. the 68 replaced files), needed for the acceptance spot-check below. The bad-timecode repair stays with #353 |
| T6 | Build an editor UI equivalent to D7's `transcripts_editor`. **Decided 2026-10-02 (Than): the editor is kept, not dropped**; D7's editing is in live use (540 nodes flagged, latest 2026-04-30). Must tolerate flagged timecodes and offer a review marker; see Spike 11 | T1 | ○ |
| T7 | Revert-to-upload: when staff discard a transcript's edits, rebuild its units from the originally uploaded file (D7 re-ran the XSLT for this). Needs a parser per source format (VTT, XML, Toolbox, SRT) producing the migrated unit shape, and the source files kept reachable. **Starts with an inventory of every original transcript file** (exists on disk/S3, parses to the stored units; for the 68 replaced files the current attachment is the original, 3 transcripts have no file at all), see Spike 11. **Required, decided 2026-10-02 (Yuji, Than)**; also migrate the `keep_transcript_edits` flag as `has_edits` + date | T1, T2, real source files from Than (Spike 11 question 4) | ○ |
| T8 | Transcript search UI, same features as D7: search within a transcript (phrase match per tier, `<mark>` highlights, hits-only), cross-transcript search page and header block with highlighted unit snippets and `#tcu/{id}` deep links, sort by time and title, and the "Transcript Languages" facet (confirmed live in D7, 5,342 nodes). Reads the new transcript core (T4). **Decided 2026-10-02 (Yuji)** | T2, T4 | ○ |
| T9 | Keep the React client able to find transcripts on D11: write `trid_i` onto AV kmassets documents in the kmassets sync (11,584 dev-0 AV documents have none today), and add the join-based access filter to `solr-proxy` for the transcript core (cross-core join to kmassets, decided 2026-10-02; prototype done 2026-10-07, see `solr/mandala-av-transcripts/README.md`). **Owned by Yuji, both halves (2026-10-07):** the proxy filter and the `trid_i` kmassets writer. **Go/no-go checkpoint (2026-10-14):** once the writer has populated `trid_i` on dev, measure cross-core join query time through the proxy; if the join does not hold, reopen the access design. **Threshold set 2026-11-10 (Yuji):** the 2026-10-15 measurements pass (see [howto](../dev-notes/howto-write-trid-i-to-kmassets.md)); the checkpoint reopens only if the unmeasured cases (user in many collections; many users after a searcher reopen) come in materially worse | T2, T4 | ● Done (2026-11-20, #290 closed): proxy filter #315, `trid_i` writer #340, entity-backed resolver #420; full dev-0 reindex through the resolver held 11,582 AV docs / 5,343 with `trid_i` |

## Acceptance criteria

- [ ] Spike 11's own pass criteria are all met (documented D7 mechanism, a chosen D11 mechanism with rationale, a working prototype, multilingual confirmation, a defined search strategy, a defined migration strategy)
- [ ] Existing D7 transcripts migrate with timecode fidelity preserved, spot-checked against real source files from each of the three input formats (Toolbox, SRT, XML)
- [ ] Multilingual/Tibetan parallel-tier transcripts round-trip correctly (verified against Spike 4a's approach, not re-derived)
- [ ] The transcript viewer renders and stays in sync with Kaltura playback on a real migrated AV node from Sprint 3
- [ ] Search-within-transcript works and deep-links to the correct timecode
- [ ] A decision is recorded (not left implicit) on whether live multi-format transcript authoring is reproduced in D11, or transcripts are migration-only content going forward

## References

See the **Relates to** line above. This sprint closes Phase 3's transcript half of
ADR 018; [Sprint 3](sprint-03-av-core-implementation.md) is the AV-core half this
sprint depends on.
