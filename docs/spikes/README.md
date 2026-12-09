# Spikes

| # | Title | Lead | Mode | Status |
|---|-------|------|------|--------|
| [Spike 1](spike-01-kmaps-field.md) | KMaps field type on Drupal 11 | Yuji | — | ● Proven |
| [Spike 2](spike-02-solr-integration.md) | Solr index read-only integration | Yuji | Team candidate | ● Proven |
| [Spike 3](spike-03-group-collections.md) | Group module collections architecture | Than | Team candidate | ● Proven |
| [Spike 4](spike-04-ckeditor5-footnotes.md) | ~~CKEditor 5 footnotes + Tibetan Unicode~~ | Than | Individual | ◇ Split (2026-07-10) — see 4a/4b |
| [Spike 4a](spike-04a-tibetan-unicode-roundtrip.md) | Tibetan Unicode round-trip (NFC/NFD fidelity, cross-cutting) | Than | Individual | ● Proven (2026-07-22) |
| [Spike 4b](spike-04b-ckeditor5-footnotes.md) | CKEditor 5 footnotes (Texts-specific) | Than | Individual | ✅ Complete (2026-08-07) — Option 1+3, feasibility proven + prototype; production transform tracked for the Texts migration ([deferred note](../deferred/texts-footnotes-production-transform.md)) |
| [Spike 5](spike-05-bibcite-sources.md) | bibcite for Sources site | Than | Individual | ✅ **Complete (2026-10-30)** — Sources records will be `bibcite_reference` **entities**, not nodes ([ADR 020](../adr/020-sources-records-are-bibcite-reference-entities.md), Than; open to review by Xiaoming/Yuji). A local proof of concept showed legacy-key redirect and `/sources/{id}` paths, Group access, listing enforcement, the Solr visibility filter and a D7-style record display all working on a reference; the cost is bounded code changes (findings 8, 9). Also decided: CSE 9th edition, migrate D7 citekeys, keep Zotero Collections, dedicated Zotero item-key field, on-demand import. Remaining checks are Sources-build tasks (see the spike\'s handoff) |
| [Spike 6](spike-06-api-compatibility.md) | API compatibility for React application | Than | Team candidate | ● **Proven (closed 2026-08-21)** — Option A (generalized same-origin proxy) decided 2026-08-12 and browser-verified; D11 endpoint live for Images; all 8 D7 response formats live-verified (AJAX side is 6 routes, not 4). Per-site controllers handed to the [per-site migration checklist](../deferred/migration-legacy-nid-required-convention.md); 3 deferred notes carried forward |
| [Spike 7](spike-07-kaltura-av-integration.md) | Kaltura AV integration on Drupal 11 | Yuji | Individual | ✅ **Closed 2026-09-29.** The D7-only `kaltura` module confirmed a dead end (7.x-3.2, no D9/10/11 release, Unsupported); `drupal/kaltura_media` (1.0.4) verified installable on live Drupal 11.4.5 with a one-line `core_version_requirement` patch, and its embed output confirmed structurally identical to Spike 6's live production Kaltura evidence using the real partner/uiconf/entry IDs. Migration source plugin satisfied by AV4; the upload/ingest path (confirmed real, in-node chunked upload — Than confirmed this is the workflow AV staff actually use, not Kaltura's own KMC) is built as Sprint 3's AV11/AV12 |
| [Spike 8](spike-08-reindeer-x-consolidation.md) | reindeer_x consolidation as managed sync subsystem | Yuji | Individual | ◐ Partial |
| [Spike 9](spike-09-docs-hosting-confluence.md) | Documentation hosting & access control (mkdocs → public + Confluence) | Yuji | Individual | ○ Pending (low priority) — **partially superseded 2026-08-13**: two private docs repos now exist (`uvalib/mandala-legacy-docs`, `uvalib/mandala-navina-docs`), scoped to sensitive material only; submodule + Confluence sync still open |
| [Spike 10](spike-10-saml-oauth2-coexistence.md) | SAML + OAuth2 coexistence on D11 (`simplesamlphp_auth` + `simple_oauth`) | Yuji | Individual | ● Proven — **1b.1 unblocked** (2026-07-09) |
| [Spike 11](spike-11-av-transcript-replication.md) | AV time-synced transcript replication on D11 (data model + sync + search + migration) | Than | Individual | ✅ **Closed 2026-10-14** (Than approved the close-out and decisions; GO; join cost is a go/no-go checkpoint in Sprint 4 T9) — D7 already stores parsed TCUs in the DB (245k rows / 5,343 transcripts), so migration can skip the XSLT pipeline; WebVTT is the majority source format; authoring nearly dormant since 2021; 4,269 TCUs have bad timecodes. **Sync prototype works** (click-to-seek and highlight-on-play verified on one real node). **Data-model evaluation done: provisionally a dedicated transcript entity + one row per TCU** (Paragraphs and sidecar VTT rejected on evidence). Search and migration plan not started; relates to Spikes 7, 4a, 6 |
| [Spike 12](spike-12-authenticated-asset-fetch.md) | Authenticated asset-fetch identity forwarding (design only) — Sprint 2 D2 | Than | Individual | ✅ **Complete (design only, 2026-09-04)** — recommends resolving `sid`→uid via a new Redis key in the same shared instance ADR 014 already uses (reuses `mandala_solr_visibility`'s live write pattern), over a new synchronous cross-service HTTP call. Not recommended to build now — low priority per the existing deferred note; implementation explicitly out of scope for this spike |
| [Spike 13](spike-13-texts-whole-book.md) | Texts book outline and whole-book render (contrib Book, cache/access, PubReader/raw text/Voyant) | Than | Individual | ✅ Complete 2026-11-13 (go; [ADR 021](../adr/021-texts-book-outline-render-and-routes.md)) — S1 passed 2026-11-02 (four findings), S2 passed 2026-11-04 (three findings, incl. the sibling-tie decision for TX3: normalize, decided 2026-11-06), S3 passed 2026-11-06 (five findings: Book's tree API hides 1,410 published D7 pages, group-role grants, per-viewer cache contexts), S4 passed 2026-11-06 (Contents and anchors match D7; normalizing tied weights confirmed to fix the one order difference); S5 passed 2026-11-09 (footnote counts match D7; resolve per chapter, not per book; 25 wrapped XHTML pages render escaped in D11; variant A, keep the Notes pages, chosen by Than); S6 done 2026-11-13 (raw text and PubReader match D7; Voyant moved to a post-migration check on dev-0, see deferred note); gates [Sprint 5](../sprints/sprint-05-texts-core-implementation.md) TX3 |
| [Spike 14](spike-14-texts-visuals-embeds-conversion.md) | Convert Texts' Visuals (SHIVA) embeds into self-contained D11 embeds (Remote Video media) | Than | Individual | ✅ **Complete 2026-12-09:** passes, and the conversion is built into TX15. 136 Visuals iframes in 42 pages (35 books): **130 become `<drupal-media>` `remote_video` items** (101 distinct videos, new migration `d7_texts_visuals_video`), shown at 650 wide like D7. 6 are left as D7 has them and listed: 3 dead videos and 3 in two test books. Not checked: a CKEditor round trip of a built body, and the run order on dev-0 |

**Status key:** ● Proven · ✅ Complete · ◐ Partial / in progress · ○ Pending · ◇ Split into sub-spikes

- **● Proven** — the theory under test was demonstrated true; the pass criteria were met.
- **✅ Complete** — the spike's question is resolved, a direction is chosen and there are no
  open blockers, but **the original hypothesis did not pass**. Used when a fail criterion
  fired and the spike closed on an alternative approach instead. [Spike 4b](spike-04b-ckeditor5-footnotes.md)
  is the case: `footnotes` 4.x could not bridge D7's citation/definition field split unaided,
  so the spike closed on Option 1 + 3. Marking it *Proven* would imply the module worked,
  which is the opposite of what was found.
- **◐ Partial / in progress** — under way, not yet resolved.
- **○ Pending** — not started.
- **◇ Split into sub-spikes** — superseded by lettered children; see the child spikes.

Neither Proven nor Complete means "no work left" — both routinely hand downstream
implementation to `docs/deferred/` or a per-site checklist. What they describe is the
**state of the question**, not the state of the code.

See [docs/planning/spikes-plan.md](../planning/spikes-plan.md) for full spike definitions and pass/fail criteria.

---

Each file records the outcome of a time-boxed technical spike. The purpose is to
document what was proven (or disproven), what the demo shows, and what the spike
explicitly does *not* establish — so downstream decisions are made on accurate evidence.

## Template

```
# Spike N: Title
**Status:** Proven / Complete / Not proven / Partial
**Date:** YYYY-MM
**Branch/commit:** (link or SHA)

## Theory
One sentence: what we were trying to prove.

## Demo
How to see the result. URLs, drush commands, screenshots if needed.

## Findings
What was demonstrated. Be precise about scope.

## What this does NOT establish
Explicit statement of boundaries — what future work still needs to prove.

## Deferred notes
Links to docs/deferred/ items generated during this spike.
```
