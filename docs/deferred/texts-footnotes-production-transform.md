# Texts footnotes: production transform + Notes-list aggregation (downstream of Spike 4b)

**Category:** migration-texts
**Raised during:** Spike 4b closeout, 2026-08-07 (spike marked Complete; this is its downstream implementation work, preserved so it isn't lost)
**Jira:** (add when available)
**Priority:** **Medium** — not current-phase; belongs to the **Texts-site migration**. No open technical risk (feasibility proven + prototype working in Spike 4b), so this is build-out, not investigation.
**Owner:** unassigned
**Issue:** none

## Context

[Spike 4b](../spikes/spike-04b-ckeditor5-footnotes.md) is **Complete**: it chose **Option 1 +
Option 3** and proved the whole approach feasible end-to-end, with a working prototype
(`spike_footnotes_demo`). What remains is the **production implementation**, which happens during
the Texts-site migration — not spike scope. This note is the checklist so that work is remembered.

**The chosen approach (recap):**
- **Option 1** — a migration-time, *book-outline-aware* transform resolves each D7 `nb{N}`/`n{N}`
  citation/definition pair across a book (`bid`) and rewrites **each citing page's own field** to
  inline the resolved text into a self-contained `<footnotes data-value data-text>` tag. D11 keeps
  one node per page (D7's exact granularity — no node-merge, no CKEditor editing-UX risk).
  Per-citation popovers work unconditionally (text is baked into each tag).
- **Option 3** — the end-of-book Notes list is built from the transform's own resolved output (a
  dedicated table/field), **not** the stock `footnotes_footer_disable` + `FootnotesGroupBlock`
  accumulator, which Spike 4b **empirically confirmed broken** under Drupal's default entity
  render cache (silently drops any footnote from a page ever rendered standalone). The
  `spike_footnotes_demo` module proves the dedicated aggregation is correct against that exact
  cache-HIT precondition.

**Update 2026-11-09 ([Spike 13 S5](../spikes/spike-13-texts-whole-book.md), section "S5 footnotes"):**
the transform was run inside the whole-book render, and parts of the list below are corrected
there. Resolution must be per chapter (first page at or after the citation that defines the key),
not per `bid`; keys can be `-b7-1` as well as numbers; the two "outliers" in item 5 were miscounted;
and the module's dialog needs the definitions in its own markup. Read S5 before building items 1, 2,
4 and 5. Than chose variant A (keep the D7 Notes pages in place; no aggregated list).

**Update 2026-12-03 ([Sprint 5](../sprints/sprint-05-texts-core-implementation.md) TX15 part A, merged
in PR #442, verified on DDEV; the TX15 row has the numbers):** item 1 is built as migration `d7_texts_book_body`, and covers
**three** footnote schemes, not one: D7's `nb`/`n`, Word paste (`_ftn`/`_edn`) and LibreOffice paste
(`sdfootnote`/`sdendnote`); the Word scheme alone is in 78 books. Item 2 is replaced by variant A
(no aggregated list). Item 3 is done and changed the design: CKEditor 5 keeps only `data-value` and
`data-text` on a citation, so citations are stored as plain `<footnotes>` tags and linked to their
notes by text when the page is shown (`mandala_texts/footnotes`). Item 5 was settled by S5
(miscounts). Item 6: the full corpus is scanned; it found Word endnotes nested by unclosed divs,
now handled. Still open: item 4 (spot-check the uncited notes: 124 over the corpus) and the 38
citations with no definition anywhere (7 books), which stay as D7 has them.

**Update 2026-12-09 (TX15 part C):** Option 3 is built for D11-made pages only (splitter pages
and new content, no D7 nid): `mandala_texts` adds a per-page notes list built from the page's own
citations (`NotesList`), so it is right under the render cache. Migrated pages get no list (variant
A, Than). Still open: item 4 (the 124 uncited notes).

**Update 2026-12-09 (item 4 done):** all 124 uncited notes reviewed; the
[Sprint 5](../sprints/sprint-05-texts-core-implementation.md) TX15 row has the breakdown. 96 are
copies of cited notes in books that hold two copies of their chapters, and 14 had no citation in D7
either (the "orphan note" convention: unmarked source notes), so both stay as they are. The other 14
were real wrong links in D7 49446/49621 (mislabeled Word endnotes) and 53946 (a page numbered 1-8
for notes 48-55); the transform now links them correctly. Unresolved citations drop from 38 in 7
books to **33 in 6** (D7 books 15641, 16013, 47896, 49621, 51366, 67743), which stay as D7 has
them. Nothing on this checklist is open now except those 33, which are for editors.

## What remains to build (production, Texts migration)

1. **Book-outline-aware transform.** For each citing page, resolve its `nb{N}` citations to their
   `n{N}` definitions anywhere in the same book (via `bid`) and rewrite *that page's own field*
   to inline the resolved text into a self-contained `<footnotes data-value data-text>` tag.
   **Must match both D7 footnote-div markup variants**, including the `xmlns:i18n`-namespaced form
   (~3.3% of rows — 299 of 9,013). Writes back **per-page**, never merged.
2. **Integrate Option 3 with the real transform.** Wire the `spike_footnotes_demo` mechanism to
   the migration's actual resolved-footnote output (replace the hand-seeded `spike_footnotes_resolved`
   table), add book-outline-aware batch integration, styling/theming, and **automated test coverage**.
3. **CKEditor 5 render verification** of the transformed markup (round-trip through the editor).
4. **"Orphan footnote 1" convention.** Spot-check 1–2 of the 11 books that show the benign
   single extra `[1]` definition with no matching inline ref — confirm it's the expected
   editorial convention (unmarked introductory/translator's note), not a data bug.
5. **Two real content-quality outliers** (manual review — content, not markup):
   - `bid=15582` — 25 refs vs. 56 defs (def-heavy).
   - `bid=15988` — 21 refs vs. only 1 def (ref-heavy / definitions missing).
   Decide fix-in-D7-first vs. migrate-as-is.
6. **Full-corpus edge-case scan** beyond Spike 4b's 22-node sample: nested footnotes, footnotes
   inside list items (seen in the sample, not yet stress-tested against `footnotes` 4.x).

## Reference

- Spike doc: [`spike-04b-ckeditor5-footnotes.md`](../spikes/spike-04b-ckeditor5-footnotes.md) —
  full D7/D11 findings, the CONFIRMED render-cache bug, and the Option 3 prototype writeup.
- Prototype module: `drupal/web/modules/custom/spike_footnotes_demo/` (isolated reference impl,
  safe to keep; not production).
- The once-speculative "is this the same proof as the AV-transcript reshaping?" question is now
  tracked separately as [Spike 11 (AV transcript replication)](../spikes/spike-11-av-transcript-replication.md).
