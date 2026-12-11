# Texts: 33 footnote citations with no note, left as D7 has them

**Category:** migration-texts
**Raised during:** Session 2026-12-09 (Than, solo), Sprint 5 TX15
**Issue:** #461
**Priority:** Low — content clean-up for editors after the Texts migration
**Owner:** Than

## Context

TX15's body transform links each footnote citation to its note (the first page at or after the
citation, in outline order, that defines its key). After the 2026-12-09 fixes (PR #459), 4,530
of 4,563 citations resolve. **33 citations in 6 books have no matching note anywhere in their
book**, so the transform leaves them exactly as D7 has them: a marker that opens nothing. D7
shows them the same way, so this is not a regression. Editors may still want to restore the
missing notes or remove the markers.

Decided by Than on 2026-12-11: track this as a GitHub issue for editors, not as a migration
change.

## The books

Counts and D7 node ids are from local DDEV after the body migration, on the 2026-11-20
production dump. Each D7 nid below is the book root.

| D7 book nid | Title | Unresolved citations |
|---|---|---|
| 15641 | Overview | 10 |
| 16013 | Let Prisoners Be Our Teachers: What We Can Learn from Teaching Yoga in Correctional Institutions | 10 |
| 47896 | སྒར་རྫོང་གི་སྐོར། | 7 |
| 49621 | CU Research Brief - Yoga Interventions | 1 |
| 51366 | Test.2.15.19 | 4 |
| 67743 | Self-Transformative Research: Effects on Researchers of a Holistic Collaborative Study of Spiritual Exemplars | 1 |

Notes: 49621's one citation is note 1, which has no `div` of its own in D7, so it stays
unlinked (TX15 row, "Uncited-notes spot-check"). 51366 looks like a test book (see
[texts-duplicate-chapter-books-review.md](texts-duplicate-chapter-books-review.md) for the
other test content).

## What to do after migration

For each book, an editor either restores the missing notes (from the source document if one
exists) or removes the citation markers. Re-running the counts: the TX15 row in
[sprint 5](../sprints/sprint-05-texts-core-implementation.md) describes the corpus check.
