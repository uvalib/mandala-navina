# Session Log: TX13 PR and TX18 Texts access verification

**Date:** 2026-12-15  
**Participants:** Than Grove, Claude Code  
**Outcome:** TX13 PR #475 opened (held for Yuji's dev-0 go-ahead). TX18 done: [Sprint 5](../sprints/sprint-05-texts-core-implementation.md) row, `scripts/verify-texts-access.php`, PR #477. The 4 stale-grant Hagar of the Pawn-Shop books stay public (Than).

---

*This is the raw conversation transcript. Tool calls and code output are omitted; only*
*the text exchanges are recorded.*

---

## User — 2026-12-15 14:19

ok where were we?

---

## Claude — 2026-12-15 14:19

We're on `feat/tx23d-legacy-redirects` with a clean tree. Your Sprint 5 Texts work is finished locally, but none of it has been pushed. As of this morning we were waiting on the 10am group session.

**Open PRs (both deploy on merge, both waiting for Yuji's OK because of the dev-0 redeploy):**
- PR #467: TX20 book page. Its local branch is 2 commits ahead of the PR (the Description/Views tabs now render as D7's record table, plus active-tab styling). **Those 2 commits have to be pushed before #467 merges.**
- PR #468: TX23c alternative formats, stacked on #467. The local branch is 4 ahead.
- Docs PR #469 was merged this morning (no deploy).

**Local only, unpushed:**
- `feat/tx23d-legacy-redirects`: TX23 step d, stacked on tx23c. Old D7 Texts paths (`node_json`, `node_embed`, `node_ajax*`, `voyant`, `book_pubreader`) now redirect to the D11 routes, and `node_thumb` sends the generic texts icon. 35 tests pass, and two bugs I injected on purpose were caught.
- `feat/tx13-texts-kmaps`: TX13, KMaps fields on books. All 2,134 values match D7. This should get its own PR off main.
- `docs/session-2026-12-14-tx13-description`: the 12-14 session log, plus the deferred note `kmassets-url-templates-still-on-legacy-hosts.md` (no issue filed yet). This branch is 10 behind main, and the Sprint 5 rows for TX13/TX20/TX23 aren't written yet.

**Three questions were on the agenda for the group session:**
1. Can you merge #467 and then #468?
2. Should TX13 go up as its own PR off main?
3. When do Texts migrations run on dev-0, now that TX20 is ready to deploy?

Did the group meeting happen, and what was decided? If Yuji cleared the merges, I'll push the tx20/tx23c commits, open PRs for TX13 and TX23d, and then rebase the docs branch onto main to add the sprint rows. If not, the next local work is TX18 (book access check).

---

## User — 2026-12-15 14:21

Can't merge until we get go ahead from Yuji who just reinstalled the site or redid migrations or something. Is TX13 ready for its own PR? Should it be off main or wait until the other PRs are merged?

---

## Claude — 2026-12-15 14:22

Yes, TX13 is ready, and it should go off main without waiting for the other PRs. I checked:

- **It doesn't depend on #467, #468 or TX23d.** It's one commit that changes one file, `migrate_plus.migration.d7_texts_book.yml`, and adds four KMaps mappings to it. None of the stacked branches touch that file.
- **It merges cleanly into the current main.** The branch was cut from main at PR #466, but it still merges cleanly with #474 included.
- **All four target fields are already on main.** `field_kmap_term`, `field_kmap_places`, `field_kmap_terms` and `field_language_kmap` all exist as `field.field.node.book.*`, so it doesn't need config from another branch.
- **Merge order doesn't matter.** It can go in before, between or after #467 and #468.

When it deploys, it only changes the migration's config. No Texts migrations have run on dev-0 yet, so it won't change any content there. It sits in `drupal/config/sync`, though, so it still triggers a deploy, and it waits for Yuji like the others.

Pushing the branch and opening the PR doesn't merge or deploy anything, so the PR can be open and reviewable while you wait. I'd mark it "hold until Yuji OKs dev-0" in the description.

Should I push `feat/tx13-texts-kmaps` to GitHub and open its PR against main, marked as on hold?

---

## User — 2026-12-15 14:22

yes, push it and open the PR

---

## Claude — 2026-12-15 14:22

I pushed `feat/tx13-texts-kmaps` and opened PR #475 against main: https://github.com/uvalib/mandala-navina/pull/475

The PR title ends in "(HOLD for Yuji)" and the description opens with a note not to merge until Yuji OKs dev-0, because merging triggers a deploy. The description also says it's independent of PR #467, PR #468 and TX23d, so they can merge in any order. It records the DDEV checks too: all 2,134 KMaps values match D7, and the config re-exports byte-identical.

Still unpushed: the 2 new commits on `feat/tx20-book-page` (needed before #467 merges), the 4 on `feat/tx23c-alt-formats`, `feat/tx23d-legacy-redirects`, and the 12-14 docs branch.

While we wait on Yuji, I can start TX18 (the book access check) locally, or bring the 12-14 docs branch up to date with main and write the Sprint 5 rows for TX13, TX20 and TX23.

---

## User — 2026-12-15 14:24

let's start TX18

---

## Claude — 2026-12-15 14:34

Logins work now; my first attempt had appended a second `/login`. Re-running the matrix:

---

## Claude — 2026-12-15 14:34

My mistake on both counts: the host is `texts.mandala.library.virginia.edu`, and the paths have a `/shanti_texts/` prefix. Re-probing:

---

## Claude — 2026-12-15 14:35

TX18 is basically done on DDEV. One decision is yours, and there are two side effects you should know about.

**Results**

- **Node visibility matches D7 for every account type**, compared against D7's own `node_access` table:
  - anonymous users and an authenticated non-member: checked both with the listing query and with per-node entity access;
  - all 41 D7 members as their real accounts;
  - `content_editor` and administrator, who see all 7,576 published books and asset links.

  The 13 members who are D7 administrators are covered by the administrator check.
- **The only differences are 39 nodes, and both groups are explained:**
  - 35 pages are hidden in D11 but public in D7. These are exactly the TX7B alignment migration's rows (decided 12-02): D7 left these pages with no group, so private pages fell back to public.
  - 4 nodes have stale D7 grants: books 53196 (with its 2 pages) and 53531, in "Victorian Pawnbroking in Fiction" (53191), under "Hagar of the Pawn-Shop" (50441). That collection and subcollection were both made public on 2020-07-28. OG doesn't re-grant existing content when a group's access changes, so live D7 still hides these books from anonymous users. By D7's own rule they're public, and D11 shows them as public.
- **The check can fail.** I made collection 48601 public, and the script reported 426 leaked books for every account. I restored the value and the run is clean again. A mistake in my first draft also made specific members fail, so the member comparison can fail too.
- **No D11 book mixes visible and hidden pages**, so the whole-book renders (page, `/api/json`, raw text, PubReader, embed) can't leak a hidden page. I also tested the routes with curl. On a private book and one of its pages, anonymous users and non-members get 403 on all six routes, and the member gets through. The legacy D7 paths return 404 for a private book and redirect for a public one.

**Side effects to know about (consistent with TX23, not bugs)**

- **Voyant won't work on private books.** voyant-tools.org fetches the raw-text URL without a login, so it gets 403. This follows from TX23's per-page access requirement.
- **Old links to private books return 404, even for members.** The legacy hostname never receives the D11 session cookie, and TX23d deliberately never redirects to something the requester can't see.

**The script** is `scripts/verify-texts-access.php` (run it with `ddev drush php:script scripts/verify-texts-access.php`). It reads D7 directly and finds both known groups itself; nothing is hardcoded.

The plan is to put the script and the Sprint 5 TX18 row (marked ✓) on a branch off main, `feat/tx18-texts-access`. It only touches `scripts/` and `docs/`, so it won't deploy, and you could merge it before Yuji gives the go-ahead.

Should the 4 Hagar of the Pawn-Shop books stay public in D11, following their collection's current setting, or be made private to match what live D7 shows today? I'd keep them public.

---

## User — 2026-12-15 14:50

yes keep them public

---

## Claude — 2026-12-15 14:51

TX18 is committed locally as `81a678d` on a new branch, `feat/tx18-texts-access`, cut from main. It hasn't been pushed. It contains:

- `scripts/verify-texts-access.php`
- the Sprint 5 TX18 row, now ✓. It records the results, both known deviations, your 12-15 decision to keep the 4 Hagar of the Pawn-Shop books public, the injected-bug run, and the curl results. It also notes that Voyant can't read private books and that old links to private books return 404 even for members.
- the TX18 acceptance box, ticked with a note to rerun the script on dev-0 once the Texts migration runs there.

The branch only touches `scripts/` and `docs/`, so merging it won't trigger a deploy and doesn't need Yuji's go-ahead. DDEV is back on `feat/tx23d-legacy-redirects`, so the book page and the format routes still work there.

Should I push `feat/tx18-texts-access` to GitHub and open its PR against main?

---

## User — 2026-12-15 14:51

yes

---

## Claude — 2026-12-15 14:51

I pushed `feat/tx18-texts-access` and opened PR #477 against main: https://github.com/uvalib/mandala-navina/pull/477

It only changes `scripts/` and `docs/`, so merging it won't trigger a deploy, and you can merge it whenever you like without waiting for Yuji. The description covers all the accounts checked, the two known differences from D7 (including your decision to keep the Hagar of the Pawn-Shop books public), the run where I broke a collection's setting on purpose and the script caught it, and the curl results.

Where things stand now:
- **Open, waiting for Yuji:** PR #467 (TX20), PR #468 (TX23c) and PR #475 (TX13).
- **Open, safe to merge any time:** PR #477 (TX18).
- **Still unpushed:** 2 new commits on `feat/tx20-book-page`, 4 on `feat/tx23c-alt-formats`, the TX23d branch, and the 12-14 docs branch. The `feat/tx20-book-page` commits need pushing before #467 merges.

Next we could catch the 12-14 docs branch up with main and add the Sprint 5 rows for TX13, TX20 and TX23, or start another Sprint 5 item.

---

## User — 2026-12-15 14:52

let's wrap up this private session as we area bout to starta  group one

---

## Claude — 2026-12-15 14:53

Now the memory refresh: project state and the task queue.

---

## Claude — 2026-12-15 14:53

The session is wrapped up and ready for the group meeting.

**Opened this session:**
- **PR #475 (TX13):** on hold for Yuji; it triggers a deploy when merged.
- **PR #477 (TX18):** only `scripts/` and `docs/`, so you can merge it any time.
- **PR #478 (docs):** the 12-14 and 12-15 session logs, plus the deferred note on kmassets URL templates still pointing at the legacy hosts. Once #478 merges, the note can be filed as a GitHub issue with `./scripts/promote-deferral.sh`. I held off now because the issue would link to a note that isn't on main yet.

**Still on hold for Yuji:** PR #467 (TX20) and PR #468 (TX23c). Before you merge #467, push the 2 extra local commits on `feat/tx20-book-page`.

**Left unpushed on purpose:** `feat/tx23c-alt-formats` (4 ahead of #468) and `feat/tx23d-legacy-redirects`, which gets its PR after #468. The close check marks `feat/tx23d-legacy-redirects` as a FAIL for being unpushed, but that's intended. The Sprint 5 rows for TX13, TX20 and TX23 wait until those PRs merge.

DDEV is on `feat/tx23d-legacy-redirects`, so the book page works if you want to show it in the group session. My memory notes are updated, including your decision to keep the 4 Hagar of the Pawn-Shop books public.

**For the group:**
1. When can dev-0 take #467, #468 and #475?
2. When do the Texts migrations run on dev-0? After that, `verify-texts-access.php` needs a rerun there.

---

## User — 2026-12-15 14:54

for #1 yuji says it's ok now, but I don't want to merge yet because we are starting a group session.

---

## Claude — 2026-12-15 14:54

Understood. I've noted that Yuji has cleared PRs #467, #468 and #475, and that you'll merge after the group session.

When you're ready to merge:
1. Push `feat/tx20-book-page` first, so #467 includes its last 2 commits.
2. Merge #467.
3. Merge #468. GitHub retargets it to main once #467 is in. Push the 4 newer commits on `feat/tx23c-alt-formats` before merging it.
4. Merge #475. Its order doesn't matter.
5. Open the TX23d PR.

Each of these merges triggers a deploy, so check that dev-0 is idle first.

---

## User — 2026-12-15 14:54

ok wrap up

---
