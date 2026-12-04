# Session Log: TX15 part A, Texts footnotes

**Date:** 2026-12-03 / 2026-12-04  
**Participants:** Than Grove, Claude Code  
**Outcome:** TX7B deploy confirmed on dev-0; Than chose to follow the TX numbers (TX15, then TX23, then TX20); [Sprint 5](../sprints/sprint-05-texts-core-implementation.md) TX15 part A merged (PR #442): all three D7 footnote schemes converted, citations linked to notes by text at view time because CKEditor 5 keeps only `data-value`/`data-text`. Deferred note: [texts-footnotes-production-transform.md](../deferred/texts-footnotes-production-transform.md)

---

*This is the raw conversation transcript. Tool calls and code output are omitted; only*
*the text exchanges are recorded.*

---

## User — 2026-12-03 17:11

where are we? This is a solo session.

---

## Claude — 2026-12-03 17:12

Here's where things stand.

**Where we left off (12-02)**
- TX14 (Texts collections and groups) is merged in PR #435, and its deploy to dev-0 was confirmed.
- TX7 part B (each book gets one set of groups) is merged in PR #439, but its deploy is **not confirmed yet**. The SSH connection to dev-0 dropped while I was watching it.
- Your decision stands: no Texts migrations run on dev-0 until book display works on DDEV. All 7 Texts migrations are loaded locally.
- **Next work item: TX20, book display.** It will probably go together with TX15 (body text and footnotes: pop-up notes plus a per-page notes list, as in Spike 4b Option 3).

**Startup check**
- The pull was a clean fast-forward. Local config matches the committed config and matches GitHub.
- **dev-0 is unreachable** (SSH timed out, so VPN is probably off). That means I couldn't compare local and dev-0, and couldn't confirm the TX7B deploy. Once you're on VPN, run `./scripts/dev0-status.sh`: uptime should be after the #439 merge, and config:status should be clean apart from the usual simplesamlphp line.
- New on main since last session: PR #438 and PR #440, docs-only Sprint 4 transcript planning from a teammate (T2/T5/T9 done, T4 plan). They don't touch Texts.

**Housekeeping**
- PR #441 (the 12-02 session log, docs-only) is still open and waiting for you to merge it. I'm still on its branch locally. I'll switch to `main` before starting new work.
- Deferred issues: nothing new is assigned to you. Issue #408 (Voyant) and issue #289 (orphan sweep, now 187) are waiting on TX20 or post-migration work. The unassigned ones are unchanged; issue #436 (Phase B editor role) and issue #380 are cutover-review items for the group.
- **Reminder you asked for:** the 11-10 loose end is still open. Does D7's raw-text route (`node_ajax_text`) check node access? If it doesn't, that finding goes in the private docs repo, not here.

Shall I merge PR #441, switch to main, and start scoping TX20 against the D7 book display?

---

## User — 2026-12-03 17:19

I'm now on VPN.

---

## Claude — 2026-12-03 17:20

dev-0 is reachable now, but I can't confirm the TX7B deploy yet.

- **Config is clean.** The only difference is `simplesamlphp_auth.settings`, which is the expected one.
- **Uptime doesn't settle it.** Docker reports "Up 23 hours", which means the container started sometime between 17:20 and 18:20 UTC on 12-02. PR #439 merged at 18:12 UTC, and a build normally takes more than 8 minutes. So a restart from #439 would probably show "22 hours", not 23. It could still be the #439 deploy, but the timing is tight.

Two read-only commands would settle it. I haven't run them myself because of your no-actions-on-dev-0 rule:

```bash
ssh mandala-drupal-dev-0.internal.lib.virginia.edu "sudo docker inspect -f '{{.State.StartedAt}}' mandala-drupal-0"
ssh mandala-drupal-dev-0.internal.lib.virginia.edu "sudo docker exec mandala-drupal-0 sh -c 'cd /opt/drupal/app/drupal && vendor/bin/drush migrate:status --format=csv --fields=id,status' | grep -E 'book_group_alignment|texts_group_membership'"
```

The second one is the real test. If `d7_texts_book_group_alignment` is listed (it should show 0 imported, since Texts don't run on dev-0 yet), then #439's code is live. If it isn't listed, the deploy didn't happen and the pipeline needs a look, which means asking Yuji or Xiaoming because you don't have AWS access.

Paste the output here, or tell me I can run these two this once.

---

## User — 2026-12-03 17:21

output from #1: 2026-12-02T18:21:50.439461462Z

---

## Claude — 2026-12-03 17:21

The TX7B deploy (PR #439) is confirmed. The dev-0 container restarted at 18:21:50 UTC on 12-02, 9½ minutes after the merge at 18:12. That's a fast build, but it fits only that deploy, and config:status shows nothing besides the expected simplesamlphp line. You don't need to run the second command. I've noted the confirmation in my local memory.

That clears last session's loose ends except PR #441, the docs-only session log. Next steps:

1. You merge PR #441. It's docs-only, so it won't deploy.
2. I switch to `main` and pull.
3. We start TX20, book display. First I'll compare the D7 book page (Contents, page navigation, footnotes) with what DDEV currently renders for the James Gentry book. Then I'll propose how to split the work between TX20 and TX15 before I write any code.

Shall I start once PR #441 is merged?

---

## User — 2026-12-03 17:23

the second command has: 

<pasted_content id="46dd">
 [error]  Could not retrieve source count from d6_filter_format: SQLSTATE[42S02]: Base table or view not found: 1146 Table 'mandala_d7_images.filter_formats' doesn't exist: SELECT COUNT(*) AS "expression"
FROM
(SELECT 1 AS "expression"
FROM
"filter_formats" "f") "subquery"; Array
(
)

 [error]  Could not retrieve source count from d6_custom_block: SQLSTATE[42S02]: Base table or view not found: 1146 Table 'mandala_d7_images.boxes' doesn't exist: SELECT COUNT(*) AS "expression"
FROM
(SELECT 1 AS "expression"
FROM
"boxes" "b") "subquery"; Array
(
)

 [error]  Could not retrieve source count from d6_taxonomy_vocabulary: SQLSTATE[42S02]: Base table or view not found: 1146 Table 'mandala_d7_images.vocabulary' doesn't exist: SELECT COUNT(*) AS "expression"
FROM
(SELECT 1 AS "expression"
FROM
"vocabulary" "v") "subquery"; Array
(
)

 [error]  Could not retrieve source count from d6_file: SQLSTATE[42S02]: Base table or view not found: 1146 Table 'mandala_d7_images.files' doesn't exist: SELECT COUNT(*) AS "expression"
FROM
(SELECT 1 AS "expression"
FROM
"files" "f"
WHERE "f"."filepath" NOT LIKE :db_condition_placeholder_0 ESCAPE '\\') "subquery"; Array
(
    [:db_condition_placeholder_0] => /tmp%
)

 [error]  Could not retrieve source count from d6_language_content_taxonomy_vocabulary_settings: SQLSTATE[42S02]: Base table or view not found: 1146 Table 'mandala_d7_images.vocabulary' doesn't exist: SELECT COUNT(*) AS "expression"
FROM
(SELECT 1 AS "expression"
FROM
"vocabulary" "v") "subquery"; Array
(
)

^[ [error]  Could not retrieve source count from d6_taxonomy_term: SQLSTATE[42S02]: Base table or view not found: 1146 Table 'mandala_d7_images.term_data' doesn't exist: SELECT COUNT(*) AS "expression"
FROM
(SELECT DISTINCT "td".*, 1 AS "expression"
FROM
"term_data" "td") "subquery"; Array
(
)

 [error]  Could not retrieve source count from d6_vocabulary_field: SQLSTATE[42S02]: Base table or view not found: 1146 Table 'mandala_d7_images.vocabulary' doesn't exist: SELECT COUNT(*) AS "expression"
FROM
(SELECT 1 AS "expression"
FROM
"vocabulary" "v") "subquery"; Array
(
)

 [error]  Could not retrieve source count from d6_vocabulary_field_instance: SQLSTATE[42S02]: Base table or view not found: 1146 Table 'mandala_d7_images.vocabulary' doesn't exist: SELECT COUNT(*) AS "expression"
FROM
(SELECT 1 AS "expression"
FROM
"vocabulary" "v"
INNER JOIN "vocabulary_node_types" "nt" ON "v"."vid" = "nt"."vid") "subquery"; Array
(
)

 [error]  Could not retrieve source count from d6_vocabulary_entity_display: SQLSTATE[42S02]: Base table or view not found: 1146 Table 'mandala_d7_images.vocabulary' doesn't exist: SELECT COUNT(*) AS "expression"
FROM
(SELECT 1 AS "expression"
FROM
"vocabulary" "v"
INNER JOIN "vocabulary_node_types" "nt" ON "v"."vid" = "nt"."vid") "subquery"; Array
(
)

 [error]  Could not retrieve source count from d6_vocabulary_entity_form_display: SQLSTATE[42S02]: Base table or view not found: 1146 Table 'mandala_d7_images.vocabulary' doesn't exist: SELECT COUNT(*) AS "expression"
FROM
(SELECT 1 AS "expression"
FROM
"vocabulary" "v"
INNER JOIN "vocabulary_node_types" "nt" ON "v"."vid" = "nt"."vid") "subquery"; Array
(
)

d7_texts_book_group_alignment,Idle
</pasted_content id="46dd">

 I merged 441 alread and deleted the remote branch

---

## Claude — 2026-12-03 17:23

I've scoped TX20. The main finding is the build order: the sprint plan says TX20 depends on TX15 (the footnote/body transform) and TX23 (the alternative-format routes), and I think we should start with TX20 anyway.

**What exists today**
- Books on DDEV use the stock field display: every field is listed with a label, and there's no whole-book render, Contents tab or redirect.
- The Spike 13 prototype is still on `origin/spike/13-texts-whole-book-s1`. The useful part is `spike13_render/src/Controller/WholeBookController.php`, about 350 lines. It renders the whole book from the flat outline with each page's own access check, uses the cache setup ADR 021 adopted, and builds Contents in D7's shape. That gives us most of the core already.
- The D7 template we're porting is local at `Site/docroot/sites/all/themes/shanti_sarvaka_texts/templates/node--book.tpl.php`.

**Proposed TX20 (first PR)**
1. Move the prototype render into `mandala_texts` as production code, rendering on the book root. Keep D7's markup, section classes and `#shanti-texts-<D7 nid>` anchors.
2. Add a redirect so a page URL goes to its book root plus the page's anchor (ADR 021 §4), with the access check.
3. Add the sidebar from D7's template, with Contents, Description and Views tabs, plus the PDF icon. Port the styling into `shanti_sarvaka`.
4. Re-time the render on the largest books (14679, 14158, 15582).

**Deferred to later PRs**
- The footnote transform is TX15. Until it's built, footnotes show in their raw migrated form. The render is what lets us check TX15 visually, so it makes sense to build the render first.
- The three Views links are TX23. TX20 shows them with D7's labels, pointing at the `/texts/{nid}/…` routes, which will return "not found" until TX23 adds them.

All of this is local DDEV work. It touches `drupal/**`, so the merge will deploy, but nothing runs on dev-0. Per your 12-02 decision, the Texts migrations stay off dev-0 until display works here.

Do you want TX20 first, with footnotes temporarily raw, or TX15 first? I recommend TX20 first. If you agree, I'll create `feat/tx20-texts-book-display` and start by reading the D7 template next to the prototype controller.

---

## User — 2026-12-03 17:31

Why are the TX step numbered in a certain order but we keep skipping around?

---

## Claude — 2026-12-03 17:31

The numbers group tasks by phase. They were never the order we run them in. The Sprint 5 backlog has six phase headings: audit and decision, content model, migrations, access and search, look and feel, and acceptance. Tasks are numbered top to bottom within those headings. The "Depends on" column holds the real order, and it allows several tasks to be ready at once, so we've jumped ahead whenever the next number wasn't blocking anything.

**Where we've departed from number order so far:**
- **TX8** (the kmassets hooks) is still open. It's only needed by TX19 (search indexing), which is near the end, so we went on to TX9–TX11, the migrations themselves.
- **TX12** (files) and **TX13** (KMaps fields) are skipped for the same reason. Nothing that comes before display waits on them.
- **TX14 came before TX7 was finished.** TX7 part B needed the collection groups from TX14 to exist, so it was split around TX14. That split is why TX7 shows up twice.

**My TX20-first proposal is a different kind of departure.** The others followed the dependency column. This one goes against it: the doc lists TX15 and TX23 as prerequisites of TX20. I suggested it because you decided that books must display properly on DDEV before Texts go to dev-0, and TX15's footnotes are easiest to check on a working render. But that was me reordering the plan, and I should have said so plainly. If we do it, I'll change TX20's Depends column so it only needs TX15 and TX23 to be *finished*, not *started*. Otherwise the doc stops matching what we actually did.

**If you'd rather keep to the numbers,** the open tasks whose dependencies are met, in number order, are TX8, TX12, TX13, TX15, TX16 and TX23. TX15 → TX23 → TX20 also gets to book display, and it never contradicts the doc. It just takes longer before you can see a book rendered.

Which do you want: follow the numbers from here, or TX20 first with the doc updated to match?

---

## User — 2026-12-03 17:52

so the doc update you speak of is changing TX20's depends column?

---

## Claude — 2026-12-03 17:52

Yes. It's one cell in `docs/sprints/sprint-05-texts-core-implementation.md`, plus a sentence in TX20's status as the work goes along:

- **Depends on:** `TX3, TX15, TX23` becomes `TX3`, with a note saying the work can *start* on TX3 alone and can't be *marked done* until TX15 and TX23 are done.
- **Status:** when TX20's first PR merges, the row records what's built and what's waiting: footnotes display raw until TX15, and the Views links lead to "not found" until TX23.

No other rows change. TX15 and TX23 keep their own dependencies, and nothing else lists TX20 as a prerequisite except TX24, the acceptance run, which depends on everything anyway.

---

## User — 2026-12-03 17:53

Have we finished TX15 and 23?

---

## Claude — 2026-12-03 17:53

No, neither one has been started. Both are marked ○ in the sprint doc:

- **TX15**, the body transform: footnotes per Spike 4b resolved per chapter, inline media, NFC normalization, and the per-page notes list for split pages. Its dependencies are TX11 and TX3, and both are done, so it's ready to start.
- **TX23**, the endpoints: `/api/json`, embed, raw text, PubReader and Voyant routes, all with access checks. It only depends on TX3, which is done, so it's ready too.

So TX20 is the only one of the three that the doc says is blocked. That's why starting TX20 first means changing its Depends column, while starting with TX15 or TX23 doesn't.

---

## User — 2026-12-03 17:53

what are TX15 and 23?

---

## Claude — 2026-12-03 17:53

Both are in the Sprint 5 backlog. The design for each was settled in Spike 13 and ADR 021.

## TX15: body transform (migration work)

This is a step that rewrites each book page's text after the outline migration has run. It changes stored content, not display.

- **Footnotes (the main job).** In D7, a citation in the text and its footnote text can sit on different pages of the same book, matched by a key such as `n1`. The transform resolves each citation to the first page, at or after it in outline order, that defines that key. It then rewrites the citation as a self-contained `<footnotes data-value data-text>` tag that CKEditor 5's Footnotes module understands. Every citation and definition gets a new unique id, which fixes D7's duplicate `#n1` ids in anthologies, where clicks went to the wrong chapter. D7's existing "Notes" pages stay where they are as ordinary content (variant A, your choice on 11-09). This is Spike 4b's production transform, with a 6-item checklist in `docs/deferred/texts-footnotes-production-transform.md`.
- **Inline media.** 957 bodies have `<img>` tags and 292 have D7 media-module tags, which need converting to something D11 renders.
- **NFC.** Unicode-normalize the text, which matters for Tibetan.
- **XHTML wrappers.** Strip the whole-document wrapper from the 25 pages that have one, which otherwise render as escaped markup.
- **Split pages (your 11-16 decision).** Pages made by the splitter carry their footnotes inline. They show popovers plus a per-page notes list, built like Spike 4b Option 3.

The transform reads across pages, so it must run after the outline migration (TX11). It must also be safe to re-run and able to pick up where it stopped.

## TX23: endpoints (routes)

These are the URLs other than the book page itself, all with access checks:

| What | D7 path | D11 route |
|---|---|---|
| JSON API (any page returns its book root's document, with Contents) | `/api/json/{nid}` | same path |
| Embed (the requested page's fragment, `?nostyle`, JSONP, CORS) | `shanti_texts/node_embed/{nid}` | `/texts/{nid}/embed` |
| Raw text (whole book, tags stripped, whitespace collapsed, no KMaps popover text) | `shanti_texts/node_ajax_text/{nid}` | `/texts/{nid}/text` |
| PubReader (the outline fed into D7's bundled NCBI PubReader3) | `book_pubreader/{nid}` | `/texts/{nid}/pubreader` |
| Voyant (redirects to voyant-tools.org with the raw-text URL) | `shanti_texts/voyant/{nid}` | `/texts/{nid}/voyant` |

The old D7 paths will redirect to the new ones. The last three are what the Views tab in TX20's sidebar links to.

One link to the earlier reminder: TX23's raw-text route answers the D11 side of the open D7 question, because the new route checks access no matter what D7 did.

**How they relate to TX20:** TX20 is the page a reader sees. TX15 makes the text on it correct, mainly the footnotes. TX23 provides the routes behind the Views tab. That's why the doc lists both as TX20 prerequisites.

---

## User — 2026-12-03 17:54

let's follow the numbers, start TX15

---

## Claude — 2026-12-03 17:54

I'll start on TX15. One thing first: TX8, TX12 and TX13 also have lower numbers and are ready. I'm treating your choice as TX15 → TX23 → TX20 for the display path. Tell me if you meant to do those three first.

---

## Claude — 2026-12-03 17:55

Reading through what Spike 13 left behind. The transform logic is solid, but one piece needs a design decision before I write production code. Checking the Footnotes module's filter now.

---

## Claude — 2026-12-03 17:56

I'm stopping before writing code. One design point needs your call, and you'll know the D7 side of it better than the code does.

**What carries over from Spike 13 as-is**
- The resolution rule: each citation goes to the first page at or after it, in outline order, that defines its key.
- Keys are strings, so `-b7-1` style keys work too.
- The workaround for `<a name="nN"/>` being parsed as an open tag.
- The XHTML wrapper strip.
- Unique ids per page, and variant A: Notes pages stay in place.

All of this is in `drupal/spike13-tmp/s5-lib.php` and `s5-transform.php` on the spike branch, and it was checked against D7 for 684 citations.

**The problem: citations can't link to their notes**
The Footnotes filter (4.0.0-rc3) turns each `<footnotes>` tag into a link whose `href` points at the module's own notes list, which we have turned off. In variant A the real definitions sit on the Notes pages, under our ids. In the spike, the controller patched the hrefs at render time from a side table. That can't work in production, because the table goes stale the moment an editor changes a page. There are three ways to fix it:

1. **Keep `<footnotes>` tags and store each citation's target next to it (recommended).** The stored markup gets a wrapper such as `<span data-tx-note="txn-15581-12"><footnotes …></span>`. A small Mandala filter, running after the Footnotes filter, points the citation link at that id. We output one dialog per page with our own small click handler, which also fixes finding 6 (73 duplicate dialog elements, and the citation inside a table that did nothing when clicked). This matches ADR 021. The risk is that CKEditor 5 might strip the wrapper when someone edits the page. Testing a save through the editor is already on the checklist (item 3), so it becomes a pass/fail test for this option.
2. **Keep the side table, as in the spike.** It's quick, but it breaks as soon as anyone edits a page.
3. **Drop the `<footnotes>` tags and keep plain D7-style links with new ids.** This contradicts ADR 021 §3, so it would need a superseding ADR, and editors would lose the footnote widget in CKEditor.

**A D7 question for you:** when a reader hovers over or clicks a citation in D7, what happens? Does the page jump to the note, or does a popover open, or both? Option 1 can do either. I want to match D7.

**How I'd split TX15 into PRs** (each one touches `drupal/**`, so each merge deploys):
- **PR A:** footnotes, the XHTML wrapper strip and NFC normalization, done as a migration `d7_texts_book_body`. It runs after the outline migration. It always starts from the D7 source text and overwrites `field_book_content`, so re-running it is safe.
- **PR B:** inline media (957 bodies with `<img>`, 292 with D7 media-module tags).
- **PR C:** the per-page notes list for pages the splitter creates.

I'm on the new local branch `feat/tx15-texts-body-transform`. Nothing has been changed yet.

---

## User — 2026-12-03 18:09

Ok yes I like #1. The D7 site is broken with footnote or it doesn't do it right. The way we did it in the spike was correct. I beleive it showed a popup at the bottom of the screen when clicked.

---

## Claude — 2026-12-03 18:09

That settles the target: the click behavior from the spike, where the module's dialog opens at the bottom of the screen. D7 isn't a reliable reference here. I'll look at how the module's dialog works so our handler can reuse its look instead of copying D7.

---

## Claude — 2026-12-03 18:10

Before writing the transformer I'm scanning the whole D7 corpus for footnote markup variants. The spike only checked 6 books, and checklist item 6 asks for the full corpus.

---

## Claude — 2026-12-03 18:10

The corpus scan found something the spikes never covered. The `nb`/`n` scheme they studied is only one of three footnote schemes in D7 Texts. Measuring the other two now.

---

## Claude — 2026-12-03 18:11

The scan changes TX15's scope. Spike 4b and Spike 13 only studied D7's own `nb`/`n` footnote scheme, and most Texts books don't use it:

| Scheme | Example citation | Published pages | Books |
|---|---|---|---|
| D7 `nb`/`n` (the spikes) | `<a name="nb12" href="#n12" class="note">` | 360 | 31 |
| **Word paste** | `<a href="#_ftn1" name="_ftnref1">[1]</a>`, notes in `<div id="ftn1">` | 402 | **78** |
| **LibreOffice paste** | `<a class="sdfootnoteanc" href="#sdfootnote1sym">`, notes in `<div id="sdfootnote1">` | 36 | 5 |

Facts behind that table:
- No page mixes `nb` with Word notes.
- **Word notes also cross pages.** 101 pages have citations but no notes, and 86 have notes but no citations, so the citations are on one page and the notes on another.
- In the whole-book scroll, `#_ftn1` repeats in every chapter, so D7 jumps to the first chapter's note. That's the same collision Spike 13 found for `nb` keys.

The rule we just agreed applies unchanged to all three: a citation resolves to the first page at or after it, in outline order, that defines its key. Only the parser differs per scheme (how to recognise a citation and a definition). The output is the same `<footnotes>` tag and the same note ids for all three.

Do you want TX15 to convert all three schemes the same way? I recommend that. The alternative is to convert only `nb` now, as the spikes defined it. Then 83 books keep D7's plain jump links, which go to the wrong chapter's note in anthologies. Either way I'll record the finding in the TX15 row.

---

## User — 2026-12-03 18:50

Yes, convert all three schemes the same way.

---

## Claude — 2026-12-03 18:51

Agreed: all three schemes go through the same transform. Writing the transformer now, as a pure class with unit tests, then the migration source, then the render filter and dialog script.

---

## Claude — 2026-12-03 18:52

Now the migration source plugin, which loads each book's pages in D11 outline order and runs the transformer once per book.

---

## Claude — 2026-12-03 18:52

Now the migration config. I'll write it, import it, then re-export it so the committed YAML matches Drupal's own serialization.

---

## Claude — 2026-12-03 18:52

Taking a DDEV snapshot before anything writes to the local database. The body migration will overwrite `field_book_content` on every book.

---

## Claude — 2026-12-03 18:54

Config imports cleanly, and I reverted the unrelated export noise. Next is a dry run over the whole corpus that writes nothing: it transforms every book in memory and checks the results.

---

## Claude — 2026-12-03 18:57

All 11 pass. Now I'll check that the tests can actually fail, by injecting Spike 4b's book-wide rule into the resolver:

---

## Claude — 2026-12-03 18:58

The tests catch the book-wide rule: 2 fail with it injected, and all 11 pass again with the fix restored. Now the render side, a filter plus the dialog script in `mandala_texts`.

---

## Claude — 2026-12-03 18:59

No HTML-restricting filter in `full_html`, so the stored spans survive. Adding the new filter to `full_html` in the live DDEV site, right after Footnotes, then exporting:

---

## Claude — 2026-12-03 18:59

Expected noise again (stage_file_proxy, group relationship trailing newlines). Reverting those and keeping only the `full_html` change:

---

## Claude — 2026-12-03 18:59

Config is clean apart from the expected `stage_file_proxy` entries. Now running the body migration on DDEV:

---

## Claude — 2026-12-03 19:02

I'm checking the transformed pages in the browser on local DDEV. The admin session is active, so I'm going to the test page directly.

---

## Claude — 2026-12-03 19:02

The same-page case works: clicking a citation opens the dialog across the bottom with its note. Now the cross-page case (the `nb` scheme, notes on another page) and a LibreOffice page:

---

## Claude — 2026-12-03 19:03

The LibreOffice page works too, Tibetan text included, with no doubled superscript. Now the CKEditor save test: I'll record the stored body, open the edit form, save without changes, and compare.

---

## Claude — 2026-12-03 19:04

Option 1 doesn't hold up, and I need your decision before rebuilding part of it. The stored body is unchanged and nothing was saved.

**What works**
- The transform converts all three schemes in every book: 4,525 of 4,563 citations resolve.
- The migration ran on DDEV with 0 failures, and rolling it back leaves the nodes in place.
- 11 unit tests pass, and with the book-wide resolution rule put back in, 2 of them fail as they should.
- In the browser the bottom dialog works for the Word, `nb` and LibreOffice schemes, Tibetan included. Screenshot: `/var/folders/px/rrz5x77d1ndgwcy9k76p4klr0000gq/T/claude-chrome-screenshots-USKTyz/screenshot-1796324569497-0.jpg`

**What failed**
The CKEditor test. When a page is opened in the editor, CKEditor 5 keeps only `data-value` and `data-text` on each citation. It drops the wrapper span, any attribute on the tag, and every wrapper I tried around it. The notes survive with their ids. So the first editor save of a page would silently cut its citations off from their notes.

**Proposed fix: link citations to notes by their text when the page is shown, instead of storing the link**
- **Stored body:** plain `<footnotes data-value data-text>`, exactly as ADR 021 §3 describes, and the notes in place with their `txn-…` ids. CKEditor keeps both.
- **When the page is shown:** the script matches each citation to the first note at or after it whose text equals the citation's note text. That's the same forward rule, applied at view time. It then points the citation at that note and gives the citation the id the note's back-link expects. If no note matches (the note's page is hidden, or someone edited the note text), the dialog shows the citation's own plain-text copy, as it does now.
- **Cost:** the jump to the note needs JavaScript; without it the dialog and the jump don't work. And if two notes have identical text ("Ibid."), a citation may jump to a different "Ibid." note, but the dialog text is the same either way.
- **Gain:** the stored markup is simpler, and an editor's save can't break anything.

The alternative is to keep option 1 and accept that editing a migrated page in CKEditor degrades its citations to the plain-text dialog. I don't recommend that: it fails silently, and editors wouldn't know.

Shall I switch to the text matching?

---

## User — 2026-12-03 23:21

yes

---

## Claude — 2026-12-03 23:22

Switching to text matching. Three changes: the transformer stores plain `<footnotes>` tags, the filter only attaches the script, and the script does the matching.

---

## Claude — 2026-12-03 23:22

Before writing the script, I'll measure on the real data how often text matching picks the right note. For that the transformer will also return its own resolution as ground truth.

---

## Claude — 2026-12-03 23:22

Now the simulation. For every citation in the corpus, it applies the browser's text-matching rule and compares the result with the transformer's resolution:

---

## User — 2026-12-03 23:24

[Request interrupted by user]

---

## User — 2026-12-03 23:24

I just logged on again to the VPN.

---

## Claude — 2026-12-03 23:24

Thanks. I'll use the VPN later when we need dev-0. For now I'm continuing locally.

---

## Claude — 2026-12-03 23:25

The 7 failures are expected: the tests still look for the citation span I just removed. I'll fix the simulation script first, then update the tests to the new stored form.

---

## Claude — 2026-12-03 23:26

That attribute assertion came out convoluted. I'll simplify it and add a test for the nested-endnote case:

---

## Claude — 2026-12-03 23:26

All 12 pass. Checking that the new test can fail, by turning off the nested-definition exclusion:

---

## Claude — 2026-12-03 23:26

The new test catches the nesting bug: it fails with the exclusion off and passes with it restored. Now the filter only attaches the library, and the page script does the matching:

---

## Claude — 2026-12-03 23:27

Re-running the body migration with `--update`. It always starts from the D7 source, so this also shows that a re-run gives the same result:

---

## Claude — 2026-12-03 23:29

7,633 updated, 0 failed: 4,525 plain `<footnotes>` tags, no leftover spans, 4,544 notes. Running it once more to confirm a second pass produces byte-identical output:

---

## Claude — 2026-12-03 23:31

Identical checksum, so re-runs are idempotent. Now the browser: the same-page Word case, the nested-endnote page (67317, D11 node 130209), and the cross-page fallback.

---

## Claude — 2026-12-03 23:32

CKEditor keeps everything the new design needs: 109 citations, 109 notes with their ids, and 109 back-links. Now saving the page for real, locally, and re-checking the links after the save.

---

## Claude — 2026-12-03 23:32

Config is clean. Running the repo's config check to confirm `config/sync` matches a real export:

---

## Claude — 2026-12-03 23:32

Now the docs: the TX15 and TX17 rows in Sprint 5, and the deferred footnote note.

---

## Claude — 2026-12-03 23:33

Before handing back, a syntax check on the new PHP files and a final run of the unit tests:

---

## Claude — 2026-12-03 23:34

TX15 part A (footnotes, the XHTML wrapper strip and NFC normalization) is built and verified on local DDEV. Nothing is committed yet. The new branch `feat/tx15-texts-body-transform` holds the work. This session ran nothing on dev-0.

**What it does**
- **Migration `d7_texts_book_body`:** runs after the outline migration and rewrites `field_book_content` for all 7,633 Texts pages, with 0 failures. It always starts from the D7 text, so running it twice gave identical output. Rolling it back leaves the nodes in place.
- **All three footnote schemes:** D7's own `nb`/`n`, Word paste and LibreOffice paste. 4,525 of 4,563 citations resolve, and the total matches an independent count in every book.
- **Text matching instead of stored links:** citations are stored as plain `<footnotes data-value data-text>`, as ADR 021 describes, and notes keep their place with ids. A script links each citation to its note by text when the page is shown, and clicking a citation opens the note in the bottom dialog. Across the corpus, 4,366 citations link to exactly the right note, 159 to a different note with identical text such as "Ibid." (the dialog text is the same), and none fail to match.

**Checked in the browser**
- Word, `nb` and LibreOffice pages, Tibetan text included.
- D7 page 67317: all 109 citations link to their own endnote, and they still do after a real save through CKEditor. I then restored that page from the migration.

**Two findings recorded in the TX15 row**
- Word endnotes on some pages are stored with unclosed `<div>`s, so the parser nests each endnote inside the previous one. The transform now stops a note's text where the next note begins. A unit test covers it and fails if the fix is removed.
- 38 citations in 7 books have no definition anywhere in their book. They stay as D7 has them.

Before the deploy, the order of the Texts migrations becomes: book → outline → body. I added the body migration to the rollback order in the TX17 row.

**Docs:** I updated the TX15 and TX17 rows in Sprint 5, the deferred footnote note, and its README row.

**Still open in TX15**
- Part B: inline images and D7 media tags.
- Part C: the per-page notes list for pages the splitter creates.
- A spot-check of the 124 notes that nothing cites.

Shall I commit, push and open the PR? Merging it touches `drupal/**`, so it deploys to dev-0. The Texts migrations still don't run there until book display works on DDEV, so the deploy only adds code and config. Before you merge, the usual check applies: confirm dev-0 has no long-running job.

---

## User — 2026-12-04 17:31

yes commit, push and open pr

---

## Claude — 2026-12-04 17:32

PR #442 is open: https://github.com/uvalib/mandala-navina/pull/442

It's one commit on `feat/tx15-texts-body-transform`, with the code, the config (`full_html` filter, new migration) and the doc updates. The description covers what changes, how it was checked, and the deploy note.

**Before you merge:** merging deploys to dev-0, so check that dev-0 has no long-running job first. The deploy only adds code and config, because no Texts migrations have run on dev-0.

**State of local DDEV:** the body migration is applied on top of the earlier Texts migrations. Snapshot `pre-tx15-20261203` restores the database from before it.

**Next, following the numbers:**
1. TX15 part B: inline media (957 bodies with `<img>`, 292 with D7 media tags).
2. TX15 part C: the per-page notes list for pages the splitter creates.
3. A spot-check of the 124 uncited notes.
4. Then TX23 and TX20.

I've updated my local memory with TX15's status and your choice to follow the numbers.

---

## User — 2026-12-04 18:10

I merged it. Update memory, status logs, and docs as necessary. WE will end session here.

---
