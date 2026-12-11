# Texts: books holding two copies of the same chapters (migrated as they are)

**Category:** migration-texts
**Raised during:** Session 2026-12-09 (Than, solo), Sprint 5 TX15 uncited-notes spot-check
**Issue:** none
**Priority:** Low — editorial review after the Texts migration
**Owner:** Than

## Context

TX15's uncited-notes spot-check (2026-12-09) found that 96 of the 124 notes cited nowhere are
word-for-word copies of cited notes, because their books hold two copies of the same chapters.
Separately, two whole books are copies of the same Research Brief.

**Decided by Than on 2026-12-11: migrate them as they are, and list them here for review.**
The migration does not merge, drop or rename anything.

## The books

Counts are from the D7 Texts production dump of 2026-11-20 (pages = rows in D7's `book` table
for that book, root included).

| D7 book nid | Title | Pages | What repeats |
|---|---|---|---|
| 51691 | Compassion Science: Critical Links to Health and Wellbeing | 35 | Chapters appear twice; 68 notes are copies |
| 54836 | Yoga Interventions: A Curated Guide | 331 | Chapters appear twice; 24 notes are copies |
| 50481 | test text | 21 | Chapters appear twice; 4 notes are copies. Probably test content |
| 49446 and 49621 | Research Brief - Yoga Interventions / CU Research Brief - Yoga Interventions | 1 and 14 | Two books with the same brief |

## Questions for the review

- Were the copies intentional (for example, a curated guide that repeats a source chapter on
  purpose), or left over from editing?
- For the test book (50481), and the test book 51366 in
  [texts-unresolved-footnote-citations.md](texts-unresolved-footnote-citations.md): keep,
  unpublish or delete after migration?
- Before removing a copy, check which notes each copy's citations link to. The 96 uncited
  notes show that some citations in one copy link to notes in the other, so removing a copy
  can leave citations elsewhere with no note.
