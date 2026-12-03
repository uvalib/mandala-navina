# Session Log: TX14 deploy, TX7 part B (one set of groups per Texts book)

**Date:** 2026-12-02  
**Participants:** Than Grove (solo), Claude Code  
**Outcome:** [Sprint 5](../sprints/sprint-05-texts-core-implementation.md). Merged: #435 (TX14 collections, subcollections, memberships, asset_links; deploy confirmed on dev-0) and #439 (TX7 part B; deploy NOT confirmed at close, dev-0 became unreachable over SSH, so check with `./scripts/dev0-status.sh`). #434's deploy (TX11) confirmed on dev-0. **Decided (Than):** no Texts migrations on dev-0 until books and their display work on DDEV (TX20); none has run there yet (all `mandala_texts` migrations at 0 imported). Each book gets one set of groups: the 34 group-less pages take their root's group; root 62276 (*Anchors*) takes its pages' subcollection; page 58666 (*Overview*) moves to its root's private subcollection only. **Findings:** orphan sweep now 187 (54 roots + 133 pages); without the alignment, anonymous could open 24 of private book 129676's pages by URL; the Book tree and TOC as non-admin match node access. The "Publish docs" run for #437 failed on a GitHub Pages artifact glitch (rerun found 2 artifacts; the workflow has no manual trigger), fixed by the next docs-touching merge. Next: TX20 book display.

---

*This is the raw conversation transcript. Tool calls and code output are omitted; only*
*the text exchanges are recorded.*

---

## User — 2026-12-02 13:36

Remember where I am. This is a solo session.

---

## Claude — 2026-12-02 13:39

Here's where you are. Solo session, Wednesday 2026-12-02.

**Current branch:** `feat/tx14-texts-collections-groups`. It's clean and matches origin.

**Main task: TX14 is built but not merged (PR #435)**
- It has 4 migrations: 65 collections, 57 subcollections, 7,411 book memberships and 228 user memberships. All ran locally with 0 failures and match D7.
- Since my last memory note, the branch picked up two more commits:
  - `9b02392` migrates the 8 Texts asset_link nodes and their memberships. My memory listed these as "left out, raise as a gap", so that gap is closed.
  - `6521a36` is a docs note that flags the "Mysql Update Test" subcollection for cleanup after migration.
- Still left out on purpose: featured images (moved to TX12) and `og_users_roles` (Phase B, now issue #436).
- Yuji and Xiaoming handed the Texts migration to you, so you can merge #435 yourself. It touches `drupal/**`, though, so the merge will deploy to dev-0.

**Startup check results**
- Local config:status: **pass**.
- `config/sync` vs origin/main: **fail**, but that's expected. TX14's config is on this branch and hasn't merged yet.
- dev-0: **unreachable** (SSH timed out, so the VPN is probably off). The content comparison was skipped. This also blocks the idle check you need before merging #435.

**Other open PRs**
- PR #438: docs, Sprint 4 reconciled (T2, T5, T9 done). Docs-only, so merging it won't deploy.

**Reminder I'm carrying for you (since 11-10)**
- *(Redacted: a D7 question tracked privately; ask Than Grove.)*

**Next steps**
1. Connect the VPN. Check dev-0 is idle: `./scripts/dev0-status.sh` plus a look at running processes.
2. Merge PR #435, then confirm it deployed to dev-0.
3. TX7B: the 34 book pages with no group take their root book's group, then check the Book tree.

Want to start with the VPN and the idle check, or do something else first while dev-0 is down?

---

## User — 2026-12-02 14:02

Ok I'm connected to VPN and dev-0 is idle, but there was a merge failure with #427. It says under actions in github, "

<pasted_content id="8c4b">

Merge pull request #437 from uvalib/docs/phase-b-cutover-decision
failed:
Publish docs
#427:
Commit
b49cbc8
pushed
by
ThanGrove
</pasted_content id="8c4b">

"

---

## Claude — 2026-12-02 14:05

While that runs, I'll update my notes.

---

## Claude — 2026-12-02 14:05

I've merged PR #435 (TX14), and the docs site is fixed. The deploy to dev-0 hasn't landed yet.

**The failed Actions run:** `#427` was the run number, not a PR. That run was publishing the docs site after PR #437 merged. The docs built and uploaded fine, but GitHub then couldn't find the upload, a fault on GitHub's side. Re-running didn't help: the second try failed the other way, finding two copies once the first one showed up. The workflow can't be started by hand, so a re-run was never going to fix it. The fresh docs run from merging #435 passed, so the site is current, including #437's changes.

**PR #435 (TX14):** I merged it at about 14:04 UTC, after you confirmed dev-0 was idle. Your local copy is now on `main` at `50ab263`.

**Deploys:**
- PR #434 (yesterday's TX11) did reach dev-0, which my notes still listed as unconfirmed. Before the merge, dev-0's container had been up 23 hours, which matches that deploy. Config is clean apart from the usual `simplesamlphp_auth` difference.
- PR #435's deploy is still running. A background check polls dev-0 every 45 seconds for up to 30 minutes and will tell me when the container restarts.

**After the deploy lands:**
1. You run the TX14 migrations on dev-0, since I don't run commands there. I'll give you the commands and the counts they should produce.
2. Then TX7B: the 34 book pages with no group take their root book's group, then the Book tree check.

I've updated my notes with today's status. *(Redacted: a reminder about a privately tracked D7 item.)*

---

## User — 2026-12-02 14:11

<task-notification>
<task-id>biy1ane0b</task-id>
<tool-use-id>toolu_019R2bWzzvNbFdKk954n4rn5</tool-use-id>
<output-file>/private/tmp/claude-503/-Users-ndg8f-Sandbox-Mandala-mandala-navina/3380ce30-b151-49cc-876f-cd8106cd314c/tasks/biy1ane0b.output</output-file>
<status>completed</status>
<summary>Background command "Poll dev-0 until container restarts from deploy" completed (exit code 0)</summary>
</task-notification>

---

## Claude — 2026-12-02 14:11

PR #435's deploy finished. dev-0's container restarted (uptime 38 seconds) and config is clean apart from the expected `simplesamlphp_auth` difference.

Next, the TX14 migrations on dev-0, for you to run. Step 1 is a status check, because I don't know whether `d7_texts_book` (TX10) and the outline migration (TX11) have run on dev-0 yet. The book-membership migration needs `d7_texts_book` to have run first.

**Step 1: check status** (on dev-0):
```bash
sudo docker exec mandala-drupal-0 sh -c 'cd /opt/drupal/app/drupal && vendor/bin/drush migrate:status --group=mandala_texts'
```

**Step 2: run TX14** in dependency order. If step 1 shows `d7_texts_book` at 0 imported, run it first. This is long enough to use `nohup` and run detached:
```bash
sudo docker exec mandala-drupal-0 sh -c 'cd /opt/drupal/app/drupal && for m in d7_texts_collections d7_texts_subcollections d7_texts_asset_link d7_texts_book_collection_membership d7_texts_user_memberships; do vendor/bin/drush migrate:import $m || break; done'
```

**What step 2 should produce**, matching what we got on DDEV (0 failures for each):

| Migration | Expected |
|---|---|
| `d7_texts_collections` | 65 |
| `d7_texts_subcollections` | 57 |
| `d7_texts_asset_link` | 8 |
| `d7_texts_book_collection_membership` | 7,419 (7,411 books + 8 asset_links) |
| `d7_texts_user_memberships` | 228 pairs, giving 374 memberships in D11 (146 more are added automatically from parent collections) |

Paste me the step 1 output and I'll tell you whether anything needs to run first.

---

## User — 2026-12-02 14:14

Step 1 produced: 

<pasted_content id="8c4b">
------- ------------------------------------- -------- ------- ---------- ------------- --------------- ---------------
  Group   Migration ID                          Status   Total   Imported   Unprocessed   Message Count   Last Imported
 ------- ------------------------------------- -------- ------- ---------- ------------- --------------- ---------------
          d7_texts_asset_link                   Idle     8       0          8             0
  M
  a
  n
  d
  a
  l
  a

  T
  e
  x
  t
  s

  (
  S
  p
  r
  i
  n
  t

  5
  )

  (
  m
  a
  n
  d
  a
  l
  a
  _
  t
  e
  x
  t
  s
  )
          d7_texts_book                         Idle     7633    0          7633          0
  M
  a
  n
  d
  a
  l
  a

  T
  e
  x
  t
  s

  (
  S
  p
  r
  i
  n
  t

  5
  )

  (
  m
  a
  n
  d
  a
  l
  a
  _
  t
  e
  x
  t
  s
  )
          d7_texts_collections                  Idle     65      0          65            0
  M
  a
  n
  d
  a
  l
  a

  T
  e
  x
  t
  s

  (
  S
  p
  r
  i
  n
  t

  5
  )

  (
  m
  a
  n
  d
  a
  l
  a
  _
  t
  e
  x
  t
  s
  )
          d7_texts_subcollections               Idle     57      0          57            0
  M
  a
  n
  d
  a
  l
  a

  T
  e
  x
  t
  s

  (
  S
  p
  r
  i
  n
  t

  5
  )

  (
  m
  a
  n
  d
  a
  l
  a
  _
  t
  e
  x
  t
  s
  )
          d7_texts_book_collection_membership   Idle     7419    0          7419          0
  M
  a
  n
  d
  a
  l
  a

  T
  e
  x
  t
  s

  (
  S
  p
  r
  i
  n
  t

  5
  )

  (
  m
  a
  n
  d
  a
  l
  a
  _
  t
  e
  x
  t
  s
  )
          d7_texts_book_outline                 Idle     7633    0          7633          0
  M
  a
  n
  d
  a
  l
  a

  T
  e
  x
  t
  s

  (
  S
  p
  r
  i
  n
  t

  5
  )

  (
  m
  a
  n
  d
  a
  l
  a
  _
  t
  e
  x
  t
  s
  )
          d7_texts_user_memberships             Idle     228     0          228           0
  M
  a
  n
  d
  a
  l
  a

  T
  e
  x
  t
  s

  (
  S
  p
  r
  i
  n
  t

  5
  )

  (
  m
  a
  n
  d
  a
  l
  a
  _
  t
  e
  x
  t
  s
  )
 ------- ------------------------------------- -------- ------- ---------- ------------- --------------- ---------------
</pasted_content id="8c4b">

---

## Claude — 2026-12-02 14:15

Nothing in the Texts group has run on dev-0 yet, including `d7_texts_book` (TX10) and `d7_texts_book_outline` (TX11). Both need to go first, so this is the full Texts run, in this order:

1. `d7_texts_book`
2. `d7_texts_book_outline`
3. `d7_texts_collections`
4. `d7_texts_subcollections`
5. `d7_texts_asset_link`
6. `d7_texts_book_collection_membership`
7. `d7_texts_user_memberships`

I checked whether creating 7,633 books on dev-0 would write anything to the shared kmassets Solr index. It won't: those writes are only set up for `shanti_image`, `audio` and `video`, not `book`.

**Run it detached** so a dropped SSH connection doesn't kill it (on dev-0):
```bash
sudo docker exec -d mandala-drupal-0 sh -c 'cd /opt/drupal/app/drupal && for m in d7_texts_book d7_texts_book_outline d7_texts_collections d7_texts_subcollections d7_texts_asset_link d7_texts_book_collection_membership d7_texts_user_memberships; do echo "== $m $(date -u +%T)"; vendor/bin/drush migrate:import $m || { echo "FAILED $m"; break; }; done > /tmp/texts-migrate.log 2>&1; echo DONE >> /tmp/texts-migrate.log'
```

**Follow progress:**
```bash
sudo docker exec mandala-drupal-0 tail -f /tmp/texts-migrate.log
```
It's finished when the log's last line is `DONE`. Books took 53 seconds on DDEV, so expect a few minutes in total.

**Then check the status**, adding `--format=table` this time so the Group column doesn't print one letter per line like it did above:
```bash
sudo docker exec mandala-drupal-0 sh -c 'cd /opt/drupal/app/drupal && vendor/bin/drush migrate:status --group=mandala_texts --fields=id,total,imported,unprocessed,messages --format=table'
```
Every row should show Imported equal to Total, with 0 unprocessed and 0 messages: books 7,633, outline 7,633, collections 65, subcollections 57, asset_link 8, book memberships 7,419, user memberships 228.

One thing to know if this ever needs a re-run: rolling back the outline migration leaves its outline rows behind, and a re-run can't update them. Before re-running the outline, those rows have to be deleted. A first run like this one isn't affected.

While this is running, nothing touching `drupal/**` should be merged, because that would redeploy and restart the container mid-run. Paste me the log or the status output when it's done.

---

## User — 2026-12-02 14:16

ok so what are these commands doing? Are we doing the actual migration on dev-0? Have we done it locally first?

---

## Claude — 2026-12-02 14:17

Yes. These commands run the actual Texts migration on dev-0. They bring D7 Texts content into the shared D11 environment the whole team uses, and nothing Texts-related is there yet.

**What each command does**
- **The run command** imports the seven Texts migrations in order:
  - the 7,633 books;
  - their Book outline (the page hierarchy and order);
  - 65 collections and 57 subcollections, as Groups;
  - the 8 asset_link nodes;
  - 7,419 memberships linking books and asset_links to their collections;
  - 228 user memberships.

  It reads straight from the D7 Texts source database, which Yuji connected to dev-0 on 11-20. `-d` runs it in the background inside the container and writes a log to `/tmp/texts-migrate.log`. It stops at the first failure.
- **`tail -f`** follows that log.
- **`migrate:status`** shows how many rows each migration imported. My status command in the last message had a wrong field name and would have errored. Use this one:
  ```bash
  sudo docker exec mandala-drupal-0 sh -c 'cd /opt/drupal/app/drupal && vendor/bin/drush migrate:status --group=mandala_texts --format=table --fields=id,total,imported,unprocessed,message_count'
  ```

**Yes, all of it has run locally first.** It ran on DDEV against the 2026-11-20 production dump, and every row was checked against D7. Your local status right now:

| Migration | Imported / Total | Messages |
|---|---|---|
| `d7_texts_book` | 7,633 / 7,633 | 0 |
| `d7_texts_book_outline` | 7,633 / 7,633 | 491 |
| `d7_texts_collections` | 65 / 65 | 0 |
| `d7_texts_subcollections` | 57 / 57 | 0 |
| `d7_texts_asset_link` | 8 / 8 | 0 |
| `d7_texts_book_collection_membership` | 7,419 / 7,419 | 0 |
| `d7_texts_user_memberships` | 228 / 228 | 0 |

The 491 outline messages match the 491 weights that TX11 deliberately evened out where D7 had ties. They are notes, not failures, so expect the same 491 on dev-0.

**Before you run it**
- **It changes dev-0 for everyone.** It can be rolled back with `migrate:rollback`, apart from the outline problem I mentioned earlier.
- **Access hasn't been fully verified.** The access mapping and the fix that makes access checks work on Book queries are both on dev-0 now. But the full check on real content (TX18) and the 34 book pages with no group (TX7B) are still open. dev-0 is only reachable on the VPN, but private books will exist there before that check is done.
- **Timing.** TX7B and TX18 need this content on dev-0 eventually, and you own the Texts migration, so whether to run it now is your call. If you'd rather keep it local until after TX7B, that's fine too. TX7B can be built and tested on DDEV first.

---

## User — 2026-12-02 14:19

I want to look at what we have done on localhost first. Can you start it up and point me to where I would see the migrated texts?

---

## Claude — 2026-12-02 14:20

Local DDEV is already running at https://mandala.ddev.site. All seven Texts migrations are loaded there. These are places to look:

**Log in as admin first.** This one-time link expires after use:
https://mandala.ddev.site/user/reset/1/1796221202/u1Fw9fLESBdFPdOU0k78j-K6O0j4RqbIS_Z5cZisr_w/login

**Lists of everything**
- All books: https://mandala.ddev.site/admin/content?type=book (7,633: book roots plus their pages)
- All groups, including the 65 Texts collections and 57 subcollections mixed in with AV and Images: https://mandala.ddev.site/admin/group

**Collections, from TX14**
- THL Texts, the largest Texts collection (412 items): https://mandala.ddev.site/group/416
- University of Flourishing: https://mandala.ddev.site/group/446
- Bhutan Cultural Library: https://mandala.ddev.site/group/420
- Tibetan Monastic Guidebooks, a subcollection: https://mandala.ddev.site/group/481

Each group's **Nodes** tab lists its member books, and **Members** lists its users.

**Books, from TX10 and TX11**
- *A Survey of Bonpo Monasteries and Temples*, the largest book (374 pages): https://mandala.ddev.site/node/124124
- *Volume II: Archaic Ceremonial Monuments* (326 pages): https://mandala.ddev.site/node/124699
- A Tibetan-script book (294 pages): https://mandala.ddev.site/node/123717

To see the page outline TX11 built (hierarchy and order), go to https://mandala.ddev.site/admin/structure/book and click **Edit order and titles** on a book.

**Asset links, from TX14**
- *Portrait of a Poison: Datura in Buddhist Magic*: https://mandala.ddev.site/node/130635

**What to expect**
- **These pages are plain Drupal so far.** What's built is the data. The Texts reading experience isn't: the contents sidebar, whole-book view, footnote popovers and collection page layout are later tasks (TX15, TX21 and others). So check *what's there*, not how it looks.
- **The site title reads "Drush Site-Install".** That's just an unset site name on the local install, not something the migration did.
- **Viewing as someone else.** Anonymous visitors can open the Bonpo book and the collections above, so they're public. To see what private books look like to a non-member, use curl with a fresh session rather than logging out in the browser, which is unreliable on DDEV.

Tell me which book or collection you'd like to compare against D7 and I can pull the D7 side up next to it.

---

## User — 2026-12-02 14:26

So the first link gives all pages. Is there a view where I can see just the "books" whatever the initial link is for them?

---

## Claude — 2026-12-02 14:26

Yes. **https://mandala.ddev.site/admin/structure/book** lists just the books, meaning the top page of each one rather than every page inside it.

- It lists 1,051 books, all on one page with no paging. Each book's title links to its top page.
- **Edit order and titles** beside each book shows that book's full page outline, which TX11 built.
- I checked the numbers: the 7,633 items in the content list are those 1,051 book roots plus their inner pages, and every one of them sits in a book outline.

The usual content list at `/admin/content` can't filter to book roots, because roots and inner pages are both the `book` content type. A dedicated Texts listing with filters is part of the later Texts display work. For now, the Books page above is the list to use.

---

## User — 2026-12-02 14:30

Ok I'm looking at James Gentry's article on Philosophy and Practice of Amultets in Tibetan Buddhist Tantra. I see the book page and under the child order link I see all the child pages in the correct order. So it seems correct but the display of the book has not yet been properly implemented. I would like to wait on doing any migration on Dev until we succeed in getting the books and their display properly on ddev localhost.

---

## Claude — 2026-12-02 14:31

Agreed. Nothing runs on dev-0 until books display properly on DDEV. dev-0 stays as it is: the TX14 code is deployed, but no Texts content has been imported. I've saved that decision to my notes. I'll also add it to the Sprint 5 doc in this session's docs PR, so the team knows why Texts isn't on dev-0 yet.

What you saw on the Gentry article is what's built: correct data and outline order, but no Texts display yet. The display work lives in these Sprint 5 tasks:

- **TX20, book display:** this is the core of it. It's the whole-book render, with the Contents / Description / Views sidebar ported from D7's `node--book.tpl.php`, the PDF icon and the Notes list. ADR 021 already settles how it should work: any page URL shows the whole book, scrolled to that page.
- **TX15, body transform:** footnotes as popovers plus a notes list on each page. TX20's Notes list depends on it, so the two probably go together.
- **TX21, collection pages:** the same gap for collections (featured image, body, member listing). Not needed to judge books.

**TX7B** (the 34 book pages with no group, plus the end-to-end Book tree check as a non-admin) is also DDEV-only and small. It could go before or alongside TX20.

My suggestion is to start TX20 now, on a fresh branch from `main`, and pull in TX15's footnote work when the Notes list needs it. Shall I start by reading ADR 021 and D7's `node--book.tpl.php` and sketching the display plan?

---

## User — 2026-12-02 14:32

Let's get TX7B out of the way first.

---

## Claude — 2026-12-02 14:32

I'll check the D7 query directly against the `d7_texts` source database first. It takes each page's book from the root of its menu link, as TX11 does, rather than from `book.bid`.

---

## Claude — 2026-12-02 14:33

I've confirmed the 34 pages in D7 and found two other books whose pages and top page don't share a group. Two quick decisions are yours before I build anything.

---

## Claude — 2026-12-02 14:37

Now a unit test for the rule logic, with cases taken from the real D7 data:

---

## Claude — 2026-12-02 14:38

Both tests pass. Next I'll check that the test can actually fail, by temporarily breaking the "top page takes its pages' group" rule:

---

## Claude — 2026-12-02 14:39

The test fails when the rule is broken and passes with it restored. Now the config: I'll create the new migration in local Drupal and export it, rather than hand-writing it into `config/sync`.

---

## Claude — 2026-12-02 14:39

The export picked up unrelated changes. Before reverting, I'll look at what they are:

---

## Claude — 2026-12-02 14:39

Config is clean. Now the local run. The membership migration has already imported the row that should now be dropped, so I'll roll it back, re-import it, then run the new migration.

---

## Claude — 2026-12-02 14:43

Exactly as predicted: 7,418 memberships and 36 alignments, with 0 failures. Next I'm checking the end result in D11: every book should now have one group set.

---

## Claude — 2026-12-02 14:45

The docs are updated. Last, the checks before committing:

---

## Claude — 2026-12-02 14:46

Everything passes. The only `config:status` difference is the local-only `stage_file_proxy`, which is expected. Committing and opening the PR:

---

## Claude — 2026-12-02 14:46

TX7B is finished and passes all checks on DDEV. It's in **PR #439** (https://github.com/uvalib/mandala-navina/pull/439), which is not merged yet.

**What it does:** every page in a book now has the same collection groups as the book's top page, since a book displays as one scroll. On your local data:
- **The 34 pages with no group** take their top page's group.
- **Anchors** (your call): the book's top page joins *Practices: K-12*, where its 7 pages already are.
- **Overview** (your call): the page moves out of the public *University of Flourishing* and into its book's private *Curated Guides* only.

That's 36 memberships added by a new migration and 1 dropped from the existing membership migration, with 0 failures. No book now has pages whose groups differ from its top page's. **187** items with no group are left for the orphan sweep: 54 top pages and the 133 pages under them, one fewer than TX4 predicted, because the Anchors top page now has a group.

**Access check as non-admins on real content:**

| Book | Anonymous | Logged-in non-member | Member |
|---|---|---|---|
| 129676, private, 25 pages | 0 | 0 | 25 |
| 124124 Bonpo, public, 374 pages | 374 | 374 | 374 |

To prove the check can catch a problem, I undid the new memberships. Anonymous visitors could then open **24 of that private book's pages by URL**. The table of contents only hid them because the top page was private. With the change back in place, they can open none. The rule logic also has a unit test, and I confirmed it fails when the rule is broken.

**Docs updated in the same PR:**
- Sprint 5: TX7 is marked done.
- TX17: the rollback order now includes the new migration.
- The TX17 row also records your decision that Texts migrations stay off dev-0 until display works.
- TX4: the sweep count is updated.

**Your local DDEV is on the PR branch** (`feat/tx7b-texts-groupless-pages`), with all of this loaded.

**Merging deploys to dev-0**, because it touches `drupal/**`. No Texts migrations will run there. Check dev-0 is idle, then merge it or tell me to. Next up is TX20, book display.

---

## User — 2026-12-02 18:09

So the fact that we have not yet imported texts into dev-0 will not affect this merging of the PR?

---

## Claude — 2026-12-02 18:09

Right, it won't. Merging only changes code and configuration on dev-0. It doesn't import any content.

A deploy builds a new container, then runs `drush updb` (database updates) and a full config import. It never runs a migration. Every Texts import so far has been someone running `drush migrate:import` by hand.

On dev-0, this merge will:
- add the new PHP classes;
- add the new migration definition, `d7_texts_book_group_alignment`;
- switch the existing book-membership migration to the new source plugin.

**No content changes.** The migrations will still show 0 imported. They'll just be defined and waiting. TX14 was in the same position: it's deployed but has never run there.

**Nothing on dev-0 depends on the Texts content being there.** The new code only reads D7 data when a migration runs, or when someone runs `migrate:status`. dev-0 already has the D7 Texts source connected (Yuji set that up on 11-20), and today's `migrate:status` worked.

The only thing to watch is the usual one: the deploy restarts dev-0's container, so nothing long-running should be in progress there. If dev-0 is still idle, it's safe to merge.

---

## User — 2026-12-02 18:12

ok merge 439

---

## Claude — 2026-12-02 18:12

I merged PR #439, and your local copy is now on `main` at `1df908d`. The deploy to dev-0 is running. I'm checking in the background and will tell you when the container restarts and config comes back clean.

Next up is **TX20, book display**. Shall I start by reading ADR 021 and D7's `node--book.tpl.php` while the deploy runs, then sketch the display plan for you?

---

## User — 2026-12-02 18:17

ok, remember, document and write session log about all this.

---
