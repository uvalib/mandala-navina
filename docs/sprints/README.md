# Sprints

Execution units that turn the [roadmap](../roadmap.md) phases into time-boxed,
trackable work. Where the roadmap and ADRs decide *what* and *in what order*, a sprint
records *the concrete backlog being built now* — goal, scope boundary, task breakdown,
owners, and the acceptance criteria that close it.

Sprints do not make architectural decisions. When a sprint surfaces one, it goes to
`docs/adr/`; gaps go to `docs/deferred/`. A sprint links to the ADRs and audits it
executes against rather than restating them.

| # | Title | Phase | Status |
|---|-------|-------|--------|
| [Sprint 1](sprint-01-images-implementation.md) | Mandala Images implementation (pilot) | Roadmap Phase 1 | ● Done (2026-10-01; staging promotion rehearsal deferred until a staging server exists) |
| [Sprint 2](sprint-02-theme-images-ui-and-endpoint-access.md) | D11 base theme, Images interactive UI, other-asset-type groundwork | Roadmap Phase 2 setup | ● Done (2026-09-04) |
| [Sprint 3](sprint-03-av-core-implementation.md) | AV core implementation (`audio`/`video`, Kaltura, access, collections) | Roadmap Phase 3 (reordered, [ADR 018](../adr/018-av-track-starts-in-parallel-not-strictly-last.md)) | ● Done (2026-10-01) |
| [Sprint 4](sprint-04-av-transcripts.md) | AV transcripts (D7 authoring pipeline replication) — depends on Sprint 3 | Roadmap Phase 3 | ◐ In progress (T1, T2, T5, T9 done; T4 in progress) |
| [Sprint 5](sprint-05-texts-core-implementation.md) | Texts core implementation (`book`, whole-book reader, collections, Views-tab formats) — gated on [Spike 13](../spikes/spike-13-texts-whole-book.md) | Roadmap Phase 2 (Texts track) | ○ Planned |

**Status key:** ● Done · ◐ In progress · ○ Planned

---

Each sprint file follows this shape:

```
# Sprint N: Title
**Status / Phase / Dates / Lead / Mode**

## Goal            One sentence: what shipping this sprint proves.
## Scope boundary  In / out, inherited from the governing ADRs.
## Backlog         The task breakdown, in dependency order, with owners.
## Acceptance      The criteria that close the sprint (verification gates).
## References      ADRs, audits, spikes, and deferred items this executes.
```
