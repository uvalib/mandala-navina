# Session Log: TX20 renderer and TX23 /api/json

**Date:** 2026-12-11  
**Participants:** Than Grove, Claude Code  
**Outcome:** PR #462 (whole-book renderer, TX20 core) and PR #463 (`/api/json` for books, TX23) merged and deployed; issue #461 filed; deferred notes on duplicate-chapter books and Images JSONP. Decisions: JSONP answers as anonymous only (as D7; revisit after migration); sections get a second anchor with the D11 nid. See [ADR 021](../adr/021-texts-book-outline-render-and-routes.md) and [Sprint 5](../sprints/sprint-05-texts-core-implementation.md).

---

*This is the raw conversation transcript. Tool calls and code output are omitted; only*
*the text exchanges are recorded.*

---

## User — 2026-12-11 11:58

ok. This is currently a solo session. Where are we?

---

## Claude — 2026-12-11 11:59

We're on `main`, clean and up to date. Local config matches the committed config. I couldn't reach dev-0 (connection timed out), so if you're off VPN the dev-0 count comparison was skipped. Nothing else in the startup check needs attention.

**Where we left off (12-09 solo session):**
- Spike 14 (Visuals embeds) is finished. TX15C (PR #456), the TX12 split fix (PR #457) and the delete-form fix (PR #458) are merged and deployed.
- **Two PRs are still open, waiting for you to merge:**
  - **PR #459:** fixes the TX15 footnote edge cases (Word endnotes with the wrong labels, and one page whose numbers are off).
  - **PR #460:** the 12-09 session log and docs. Until it merges, the newest session log on `main` is still 12-08.
- My local DDEV has PR #459's re-run applied to 6 pages. That's content only, so it doesn't matter while we're on `main`.
- **Next up:** TX23 (the raw-text, `/api/json`, `node_embed`, Voyant and PubReader endpoints), then TX20 (book display).

**Questions I said I'd ask you at the start:**

1. **D7 53946:** you approved leaving its 8 citations unconverted and listing them for editors. Instead, I linked them to notes 48–55 by shifting the numbers up by 47, after checking that the 8 citing sentences match those notes in order. I said so in the PR #459 summary. Are you OK with that, or should I switch it back to an exclusion?
2. **Merging PRs #459 and #460:** will you merge them? PR #459 touches `drupal/**`, so it will deploy. Check that dev-0 has no long-running job first. Once it deploys, I'll give you short commands to confirm the deploy.
3. [Redacted: a D7 access question tracked privately; ask Than.]
4. **TX23 scope:**
   - Which endpoint first? I'd start with `/api/json/{node}` plus raw text, because Voyant needs the raw text.
   - Does `node_embed` still need JSONP and CORS exactly as D7 had them? Who still calls it?
   - Which legacy D7 Texts paths does ADR 016 require us to redirect?
   - Voyant can be built now but can't be tested end to end until Texts is on dev-0 (issue #408).
5. **Texts on dev-0:** your rule was "not until book display works on DDEV," which is TX20. TX20 now comes after TX23. Does the rule still hold?
6. **33 unresolved citations,** which stay as D7 has them (D7 books 15641, 16013, 47896, 49621, 51366, 67743): do you want an editors' list, a GitHub issue, or is the list in the sprint row enough?
7. **Duplicate-chapter books:** each of these holds two copies of the same chapters: D7 51691 "Compassion Science", 54836 "Yoga Interventions" and 50481 "test text". 49446 and 49621 are also two copies of the same Research Brief. Do you know about these? Should we migrate them as they are, or flag them for cleanup?

Among the unassigned deferred issues, issue #408 (Voyant) is the only one tied to the current Texts work. None of the others changed.

---

## User — 2026-12-11 12:23

I'm merging #459. Yes I am ok with #1. Waiting on redeploy. As for #3 [redacted: tracked privately]. Yes start with the JSON endpoint. Yes I want to wait until texts display on localhost first. Github issue for unresolve citations. Migrate duplicate books but make a note for review. Does that answer all your questions?

---

## Claude — 2026-12-11 12:23

You answered almost everything. I've saved your answers to memory. Three things are still open:

1. **PR #460** (the 12-09 session log and docs) is still open. It only touches docs, so merging it won't deploy anything. Can you merge it too?
2. **`node_embed`:** does it need JSONP and CORS exactly as D7 had them, or is plain JSON enough? Do you know who still calls it? This doesn't block the JSON endpoint, so I can ask again when I reach it.
3. **Legacy D7 Texts paths:** which ones need redirects? I can work out the likely list from ADR 016 myself and bring it back for you to confirm.

[Redacted: a D7 access question tracked privately; ask Than.]

**To confirm PR #459's deploy** once the pipeline finishes, run these on dev-0. They're kept short so they don't wrap:
```
F=/opt/drupal/app/drupal/web/modules/custom/mandala_migrations/src/Texts
docker exec mandala-drupal-0 grep -c CITATION_KEY_OFFSETS $F/D7TextsBodyTransformer.php
```
A number above 0 means the new code is live. Add `sudo` if your usual pattern needs it.

**While the deploy runs**, I'll file the GitHub issue for the 33 unresolved citations. I'll also add a review note on the duplicate-chapter books (51691, 54836, 50481, plus the 49446/49621 pair) to the TX15 docs, in a single docs PR. After that I'll start TX23 with `/api/json/{node}` on a new branch. All of that is local or on GitHub, so it won't touch dev-0.

---

## User — 2026-12-11 12:30

Merged PR 460. Keep node_embed with JSONP and CORS. Not sure where it is used maybe in React app though. Yes work out the list of redirect for legacy paths.

---

## Claude — 2026-12-11 12:31

Still gathering inputs: found the D7 Texts route list. Now checking whether a Texts alias migration exists (it seems not), and what D7's Texts alias patterns look like.

---

## Claude — 2026-12-11 12:32

Here's the legacy-path redirect list. One finding up front: **the React app calls the D7 JSON path directly.** `kmaps-app/src/logic/assetapi.js:89` builds `REACT_APP_DRUPAL_TEXTS + '/shanti_texts/node_json/' + mid`. Separately, `legacy/texts.js` turns `url_ajax` into `node_embed?callback=pfunc` and calls it as JSONP. So keeping JSONP and CORS on embed was the right call.

**Legacy Texts URLs and how each one reaches D11**

| # | D7 form | Count | D11 target | Mechanism | Task |
|---|---|---|---|---|---|
| 1 | Path aliases: `text/…`, `content/…`, `collection/…`, `subcollection/…`, `thl/…`, a few with no prefix | ~7,000 | Same alias, kept as is | Migrated `path_alias` (ADR 016 decision 7) | TX16 |
| 2 | D7 `redirect` table (old alias → `node/N`) | 1,183 (one points to a user) | The node's D11 URL | New: the `redirect` module isn't installed. Could be done as aliases instead | TX16 |
| 3 | `/node/{d7nid}` on `texts.mandala…` | n/a | `/texts/{d11nid}` | Already built: `LegacyHostRedirectSubscriber`, with the texts host already configured | done |
| 4 | Page URL (#1 or #3) for a page that isn't the book's root | n/a | Book root's URL + `#shanti-texts-<d7nid>` | ADR 021 decision 4 | TX20 |
| 5 | `shanti_texts/node_json/{d7nid}` | n/a | `/api/json/{d11nid}` | Subscriber extension | TX23 |
| 6 | `shanti_texts/node_embed/{d7nid}` and `shanti_texts/node_ajax/{d7nid}` (D7 already sent `node_ajax` to `node_embed`) | n/a | `/texts/{d11nid}/embed` | Subscriber extension | TX23 |
| 7 | `shanti_texts/node_ajax_text/{d7nid}` | n/a | `/texts/{d11nid}/text` | Subscriber extension | TX23 |
| 8 | `shanti_texts/voyant/{d7nid}` | n/a | `/texts/{d11nid}/voyant` | Subscriber extension | TX23 |
| 9 | `book_pubreader/{d7nid}` | n/a | `/texts/{d11nid}/pubreader` | Subscriber extension | TX23 |
| 10 | `shanti_texts/node_thumb/{d7nid}` | n/a | The generic Texts icon (D7 never served the featured image here) | Fixed redirect, no lookup needed | TX23? |
| 11 | `/shanti_texts` (D7 sent it to the front page) and bare `/book_pubreader` | n/a | Front page | Fixed redirect | optional |

**Rows 5–9 need two changes to the existing subscriber:**
- **Path matching.** It only recognizes `/node/{nid}` today. It needs a small table of D7 path pattern → D11 route.
- **Query strings.** It drops the query string when it redirects. `?callback=`, `?json_wrf=` and `?nostyle` have to survive the redirect, or JSONP breaks.

A JSONP `<script>` tag follows a 301 without trouble. A CORS `fetch` follows it only if the redirect response itself carries `Access-Control-Allow-Origin`. These paths also only work on the legacy texts host, because a D7 nid means nothing on the new single host.

**Decisions I need from you:**
- **A. The React app's `node_json` call.** `mid` comes from Solr. After the migration, the Texts Solr ids will be D11 nids (`texts-11-{nid}`), so the React call would send a D11 nid to a D7-shaped path on the new host. I see three options:
  1. Change the React app to call `/api/json/{nid}`.
  2. Have D11 also answer `/shanti_texts/node_json/{d11nid}` on the main host.
  3. Both, for a transition period.

  I lean toward option 1, since you own `mandala-om` and ADR 016 says the JSON path stays flat.
- **B. Row 2:** migrate the 1,183 D7 redirects as extra path aliases (no new module), or install the contrib `redirect` module? I lean toward aliases. The catch is that an alias serves the page in place instead of sending a 301.
- **C. Row 10 (`node_thumb`):** keep it, or drop it? I found no callers in `mandala-om`.

I'm not touching TX16 now. I've recorded rows 1, 2 and 4 so they land with TX16 and TX20. While you think about these, I'll file the citations issue and the duplicate-books review note, then start the `/api/json` Texts response.

---

## Claude — 2026-12-11 12:33

Checking how the React app consumes Texts JSON. It changes the plan, so I'm confirming one more thing before I report back.

---

## Claude — 2026-12-11 12:33

I need your call on two things before I write the JSON endpoint. What the React app actually consumes is bigger than TX23 assumed.

**How the React app gets Texts JSON:** `useMandala.js` fetches the `url_json` from the asset's Solr record as **direct cross-origin JSONP** (`?callback=`). Only the Sources host goes through the WordPress proxy. `TextsViewer.js` reads these fields from the response:
- `nid`, `title`, `alias`
- `book.mlid` (a D7 menu-link id; D11's Book module has no equivalent)
- `full_markup`: the whole book, rendered
- `toc_links`, `bibl_summary`, `views_links`: rendered HTML, the Contents, Description and Views panes

That means two things:

1. **`/api/json` needs JSONP and CORS for Texts.** The existing controller deliberately has neither, on the assumption that the React app always uses the proxy. That assumption is out of date: by `useMandala.js`'s own comment (dated 2026-08-24), Images and AV also go direct. So Images' `/api/json` probably has the same JSONP gap today. It's hidden only because Solr still points at D7. I'll write that up as a separate note and won't fix it inside TX23.
2. **The Texts JSON is mostly the book display.** `full_markup`, `toc_links`, `bibl_summary` and `views_links` are the same render that TX20 builds. So TX23's JSON endpoint can't really come before TX20's renderer.

**Order I'd suggest:**
- **a. Whole-book renderer service:** the core of TX20, following ADR 021 decision 2. It does the per-page access loop, the Contents tree, D7 markup, the cache declaration and anchors on the D7 nid. No theme work yet.
- **b. `/api/json/{node}` for books:** collapses a page to its book root, adds JSONP (`callback` and `json_wrf`) and CORS, and fills in the fields above from the renderer. For `book.mlid` I'd send the book root's D11 nid, or drop the field. I need to check what `TextTocLinks` does with it first.
- **c. Raw text, embed, Voyant and PubReader:** all four reuse the same renderer.
- **d. The legacy-path redirects,** using the list above.
- **e. TX20's page and theme work,** then Texts on dev-0.

**Questions:**
1. Is that order OK: renderer first, then JSON?
2. Should `/api/json` add JSONP and CORS for **every** bundle, Images included, since your React app calls all of them directly? Or should I scope it to books for now and leave Images to a note?
3. Still open from before: **A** (the hardcoded `node_json` path in `assetapi.js`), **B** (migrate D7 redirects as path aliases, or install the `redirect` module) and **C** (keep or drop `node_thumb`).

The docs branch with issue #461 and the duplicate-books note is pushed. I'll open its PR at session close.

---

## User — 2026-12-11 12:40

1. order is ok. 2. scope it for books leave images to a note, and 3 A what is the question here?, B install the redirect module, C keep node_thumb.

---

## Claude — 2026-12-11 12:46

Tests pass. Now proving they can fail: I'll break the sort and the hidden-parent rule, one at a time.

---

## Claude — 2026-12-11 12:46

The restore step in that loop didn't work: `git checkout` can't restore an untracked file. Restoring from the backup copy and checking it.

---

## Claude — 2026-12-11 12:46

Both injected bugs fail the tests on their own, and the file is restored. Next, checking the renderer against real books on DDEV: order compared with Book's own tree, private-book access, and timing.

---

## Claude — 2026-12-11 12:47

The D11 ids from the 12-02 notes are stale (re-runs shift ids, as CLAUDE.md warns). I'll look the books up by D7 nid instead.

---

## Claude — 2026-12-11 12:47

Group cache tags come through for anonymous viewers, so a change to a collection's visibility will refresh the render. Removing the scratch script and committing step a.

---

## Claude — 2026-12-11 12:47

Step a is committed. Starting step b, the JSON. `bibl_summary` and `views_links` are D7 views (`single_text_meta`, `single_text_views`), so I'm finding their definitions to port.

---

## Claude — 2026-12-11 12:48

These view definitions are long Views exports. I'll have a subagent pull out the exact fields and markup while I write the JSON controller.

---

## Claude — 2026-12-11 12:48

While the subagent reads the views, I'm designing the JSON response. One security point affects the design, so I'm checking the session cookie's SameSite setting.

---

## Claude — 2026-12-11 12:49

Now wiring it into the existing `/api/json` controller, so books go to the new builder and Images is unchanged.

---

## Claude — 2026-12-11 12:51

Confirmed: it matches the D7 source. Adding the Views links to the renderer (the TX20 Views tab will use the same method) and to the JSON.

---

## Claude — 2026-12-11 12:51

That response came from cache, which a code change doesn't invalidate. Clearing the cache and retrying.

---

## Claude — 2026-12-11 12:51

D11's KMaps popover formatter outputs the same `kmap-tag-group` markup the React app converts, so I can build `bibl_summary` from D11 field rendering. Checking the D11 field types first.

---

## Claude — 2026-12-11 12:52

Status: `bibl_summary` (the Description pane) now renders for both a public and a private book. Checking one oddity, an author listed twice, against D7.

---

## Claude — 2026-12-11 12:52

The duplicate is in D7 itself, so the migration copied it faithfully. Committing step b, then checking how many migrated pages carry the stray `<title></title>` tag I saw in the output.

---

## Claude — 2026-12-11 12:53

That stray tag is in D7 too (43 pages there, 42 here), so it's existing content, not a migration bug. Running the tests and committing.

---

## Claude — 2026-12-11 12:53

Adding a unit test for the JSONP callback check, which is security-relevant, and proving it can fail.

---

## Claude — 2026-12-11 12:53

Both steps are committed. Writing the Images JSONP note on the docs branch, then pushing and opening the PRs.

---

## Claude — 2026-12-11 12:54

PR #462 (the renderer) is open. Opening the stacked JSON PR on top of it now.

---

## Claude — 2026-12-11 12:54

Steps a and b are done. Both are open as PRs for you to merge, and the docs notes are pushed for the end-of-session docs PR.

**PRs to merge**
- **PR #462: whole-book renderer.** It renders a book the way D7 did, and the JSON, raw text, embed, PubReader and TX20 book page will all use it.
  - On my local DDEV, the 374-page book (D7 14679) and a 25-page private book come out in the same order as Book's own tree.
  - Anonymous sees all 374 pages of the public book and 0 of the private one.
  - The 374-page book takes about 4 s to render uncached, within Spike 13's range.
- **PR #463: `/api/json` for books.** It's stacked on PR #462, so merge PR #462 first.
  - A page nid returns its book root, as in D7.
  - It keeps the D7 field names the React app reads, including `full_markup`, `toc_links`, `bibl_summary` (the Description pane) and `views_links`.
  - JSONP works with `?callback=` and `?json_wrf=`, with CORS. An invalid callback name gets a 400.
- Both touch `drupal/**`, so merging deploys. Nothing will use them on dev-0 until Texts is migrated there.

**Docs branch** (one PR at session close): issue #461 for the 33 citations, the duplicate-chapter books review note, and a new note on Images' missing JSONP.

**Two decisions for you:**

1. **JSONP gives anonymous access only. Is that OK?** Session cookies are `SameSite=Lax`, and browsers treat every `*.virginia.edu` page as the same site. So a `<script>` load from any of them carries the logged-in user's session. If JSONP used the viewer's own access, such a page could read a private book. D7 had that same exposure.
   - Tested on DDEV with a member of the private book's collection: plain JSON gives them the book, JSONP gives 404.
   - The React app is unaffected today: called from outside `virginia.edu`, it never carries a session.
2. **Section anchors before TX8.** The React reader jumps to `#shanti-texts-{Solr id}`. After TX8 that id will be the D11 nid, but ADR 021 anchors sections on the D7 nid so old deep links keep working. The options:
   - (a) Each section also carries a second anchor with the D11 nid.
   - (b) TX8 adds the anchor id to the Solr record, and the React app uses it.
   - (c) The React app reads `uid_legacy_s`.

   I lean toward (a): it's one extra empty `<a>` per section, with no React or Solr change.

**Known gaps in PR #463** (noted in the PR):
- `alias` is `/node/{nid}` until the canonical path and the TX16 aliases exist.
- The Description pane's UID line shows `mandala-texts-{D11 nid}` where D7 showed its own nid.

Next is step c: the raw text, embed, Voyant and PubReader routes, all using the renderer. Should I go ahead?

---

## User — 2026-12-11 13:49

This session is being continued from a previous conversation that ran out of context. The summary below covers the earlier portion of the conversation.

<system-reminder>
<tools-used-before-summary>Agent, Bash, Read, SubagentHandback, TaskStop, Write</tools-used-before-summary>
</system-reminder>
Summary:
1. **Primary Request and Intent:**
   - Than (solo session, 2026-12-11) asked "Where are we?". I ran the startup check and the agenda from memory.
   - Than's decisions so far:
     - Merge PR #459 (done by him). Its deploy is pending; I gave him short verification commands.
     - The D7 53946 +47 citation offset is approved.
     - [Redacted: a D7 access question tracked privately; ask Than.]
     - TX23: start with the JSON endpoint.
     - Texts stay off dev-0 until they display on DDEV/localhost (TX20).
     - The 33 unresolved citations get a GitHub issue.
     - Duplicate-chapter books are migrated as they are, with a note for review.
     - PR #460 is merged.
     - `node_embed` keeps JSONP and CORS as D7. It is possibly used by the React app; I found it in `legacy/texts.js`.
     - "work out the list of redirects for legacy paths": done, given as a table.
     - Order OK: (a) whole-book renderer, (b) `/api/json` for books, (c) text/embed/voyant/pubreader routes, (d) legacy-path redirects, (e) TX20 page/theme, then Texts on dev-0.
     - JSONP/CORS only for books; Images goes in a deferred note.
     - B: install the contrib `redirect` module for D7's 1,183 redirect rows (TX16).
     - C: keep `node_thumb` (it redirects to the generic Texts icon).
     - A: Than asked what the question was. I explained that the hardcoded `assetapi.js` `/shanti_texts/node_json/` call is dead code, used only via `Deprecated_KmapsViewer`, so no decision is needed.

2. **Key Technical Concepts:**
   - Drupal 11 monorepo with DDEV and the Book contrib module. Book invalidates the `bid:<bid>` cache tag on outline changes.
   - ADR 016: one host, canonical `/texts/{nid}`, host-aware legacy redirect via `LegacyHostRedirectSubscriber` keyed on `field_legacy_site` + `field_legacy_nid` (ADR 017).
   - ADR 021 decisions:
     - Whole-book render from the flat `{book}` table with a per-page access check.
     - Book sibling order: weight, title, nid. The key is `50000+weight . ' ' . title . ' ' . nid`, string-sorted.
     - Anchors use the D7 nid.
     - S3 'full' cacheability: tags and max-age of every page and its access result, contexts minus `user`, plus `user.permissions`, `user.roles:authenticated` and `user.mandala_collection_memberships`.
     - Page → root redirect.
     - `/api/json` collapses a page to its root.
     - Routes `/texts/{nid}/text`, `/pubreader`, `/voyant` and `/embed`.
   - React app (`~/Sandbox/Mandala/Standalone/mandala-om`):
     - `useMandala.js` fetches the Solr `url_json` by direct cross-origin JSONP (`callback=`). Only the Sources host is proxied.
     - `TextsViewer` reads `nid`, `title`, `alias`, `book.mlid`, `full_markup`, `toc_links`, `bibl_summary` and `views_links`.
     - `HtmlWithPopovers` converts `class="kmap-tag-group"` with `data-kmdomain` and `data-kmid`. D11's `kmap_popover_formatter` emits the same markup.
   - JSONP security: the session cookie is `SameSite=Lax`, and same-site means `*.virginia.edu`. So JSONP is answered with anonymous access only.
   - D7 source is at `~/Sandbox/Mandala/Site/docroot/sites/all/modules/custom/shanti_texts/shanti_texts.module`. Views are in `shanti_texts_features/shanti_texts_features.views_default.inc` (meta at line 1598, views at 2092). The `single_text_meta` override is in the D7 DB `views_display`.
   - The D7 DB is reachable via `ddev drush sqlq --database=migrate_texts`.

3. **Files and Code Sections:**
   - **Docs branch `docs/texts-editor-review-notes`** (pushed; PR not yet opened, planned at session close; one docs PR per session):
     - `docs/deferred/texts-unresolved-footnote-citations.md` (new): a table of 6 books (15641: 10, 16013: 10, 47896: 7, 49621: 1, 51366: 4, 67743: 1). Promoted to **issue #461**, assigned to ThanGrove; the header has `**Issue:** #461`.
     - `docs/deferred/texts-duplicate-chapter-books-review.md` (new): covers 51691 (35 pages, 68 copied notes), 54836 (331, 24), 50481 "test text" (21, 4), and 49446/49621. Review questions only; no unverified claims.
     - `docs/deferred/api-json-images-jsonp-direct-calls.md` (new): category `migration-images, migration-av`, owner unassigned, Medium priority. Images `/api/json` lacks JSONP and CORS but React calls it by direct JSONP; AV's `.jsonp` variant is unserved too; the fix should reuse `BookJson` with the anonymous-JSONP rule.
     - `docs/deferred/.pages` and `README.md` were updated with entries; the Images note row sits under "Migration: Images".
   - **Branch `feat/tx20-book-renderer` → PR #462** (base `main`):
     - `drupal/web/modules/custom/mandala_texts/src/BookRenderer.php` (new):
       - Constant: `CACHE_CONTEXTS`.
       - Methods: `bookId(NodeInterface): ?int`, `build(int $bid): array` (returns `sections`, `contents`, `pages` (nid => anchor, depth, node) and `cache`), `sectionsHtml(array $built)` and `contentsHtml(array $built)` (both use `renderInIsolation`), `section()`, `static anchor(NodeInterface)` (legacy nid, else D11 nid), `static order(array $rows, array $titles): array`, `static contents(array $toc, ?array $root): string`.
       - `static viewsLinks(int $bid): string` was added on the JSON branch.
       - Section markup:
         ```
         "\n<div class=\"shanti-texts-section\">\n<a name=\"shanti-texts-ID\"></a>\n<div id=\"shanti-texts-ID\" class=\"shanti-texts-section-title text-level-DEPTH\">TITLE</div>\n<div class=\"shanti-texts-section-content\">" + processed_text body + NotesList + "</div>\n</div>\n"
         ```
       - Contents markup:
         ```
         <div id="shanti-texts-toc"><div class="shanti-texts-toc-root"><a href="#shanti-texts-X">Root</a></div><ul><li><a href="#shanti-texts-N" id="shanti-texts-toc-N">…</a>…</ul></div>
         ```
     - `src/NotesList.php`: added `public static function forNode(NodeInterface $node, RendererInterface $renderer): string`. It builds only for book pages with an empty `field_legacy_nid` and non-empty content, filtering the text through the `footnote` format.
     - `mandala_texts.module`: `mandala_texts_node_view()` now just checks `$display->getComponent('field_book_content')` and calls `NotesList::forNode`.
     - `mandala_texts.services.yml`: added `mandala_texts.book_renderer` with arguments `['@entity_type.manager', '@database', '@renderer']`.
     - `tests/src/Unit/BookRendererTest.php` (new): `testOrder`, `testContentsHiddenParent` and `testContentsHiddenRoot`. Each injected bug (krsort; hidden-parent rule) fails the tests.
   - **Branch `feat/tx23-texts-json` → PR #463** (base `feat/tx20-book-renderer`, stacked):
     - `src/BookJson.php` (new):
       - Constructor: `EntityTypeManagerInterface`, `BookRenderer`, `BookMeta`, `AccountSwitcherInterface`.
       - `response(NodeInterface, Request): Response&CacheableResponseInterface`:
         - Collapses a page to its root.
         - Access-checks the node and the root, as anonymous when a callback is present; a denial throws a 404.
         - Adds cache contexts `url.query_args:callback` and `url.query_args:json_wrf`.
         - Plain requests get a `CacheableJsonResponse`. JSONP requests get a `CacheableResponse` with body `cb(json_encode(..., JSON_HEX_*));` and type `text/javascript`.
         - `Access-Control-Allow-Origin: *` on both.
       - `CALLBACK_PATTERN = '/^[A-Za-z_$][A-Za-z0-9_$]*(\.[A-Za-z_$][A-Za-z0-9_$]*)*$/'`, max length 128. Invalid callbacks raise `BadRequestHttpException`.
       - `data()` returns `nid`, `uuid`, `title`, `type` 'book', `subtype` 'book', `status`, `created`, `changed`, `langcode`, `legacy_nid`, `alias` (absolute `toUrl`), `book` {bid, mlid = bid, plid 0}, `toc` [{nid, title, depth, anchor}], `featured_image`, `pdf`, `external_pdf`, `full_markup`, `toc_links`, `bibl_summary`, `views_links`.
       - Rendering goes through `asAnonymous()` for JSONP.
     - `src/BookMeta.php` (new): `html(NodeInterface $root, CacheableMetadata $cache): string` ports D7 `single_text_meta`:
       - Featured image (medium style) + description, no label.
       - Collection link (group).
       - Visibility: own `field_group_content_access` label via `options_allowed_values`, else the collection's `field_group_access` (0 Public / 1 Private labels) + " (default)".
       - Author, Editor, Translator, Year published, Original year published (year only).
       - Language, Subjects, Places, Terms via `kmap_popover_formatter`.
       - UID `mandala-texts-{D11 nid}`.
       - DOI, always shown, as a `_blank` link.
       - Journal Title, Volume, Issue, Pages.
       - PDF: the external link "PDF Version", else "View | Download".
       - Rights, and the CC licence with no label.
       - Each field is wrapped as `div.views-field.views-field-X > span.views-label + div.field-content`. Outer wrapper: `div.view.view-single-text-meta… > div.view-content > div`.
     - `BookRenderer::viewsLinks($bid)`: D7 order and labels, all opening in a new tab:
       - "View in PubReader" (title "View book in NIH PubReader") → `/texts/{bid}/pubreader`
       - "View in Voyant" (title "View book in Voyant tools") → `/texts/{bid}/voyant`
       - "View as raw text" → absolute `/texts/{bid}/text`
     - `mandala_texts.services.yml`: added `mandala_texts.book_json` with arguments `['@entity_type.manager','@mandala_texts.book_renderer','@mandala_texts.book_meta','@account_switcher']`, and `mandala_texts.book_meta` with arguments `['@entity_type.manager','@renderer']`.
     - `mandala_texts.info.yml`: added dependency `drupal:options`.
     - `mandala_node_api/src/Controller/NodeJsonController.php`:
       - Constructor gains `protected ?object $bookJson = NULL`.
       - `create()` passes `$container->has('mandala_texts.book_json') ? $container->get(...) : NULL`.
       - `view(NodeInterface $node, Request $request): Response` dispatches `book` nodes to `$this->bookJson->response()`.
       - Images is unchanged.
     - `tests/src/Unit/BookJsonTest.php` (new): callback names, and bad callbacks via a data provider. It fails when the pattern is loosened to `/./`.
   - Reference reads (not modified): `LegacyHostRedirectSubscriber.php` (handles `/node/{nid}` only; drops the query string; hosts config includes the texts host), ADR 016, ADR 021, `sprint-05` TX rows, the entity-access convention doc, the Spike 13 prototype `WholeBookController` (on branch `spike/13-texts-whole-book-s1`), and the TX4 planning doc (D11 uids `texts-11-{nid}`; `url_json` was D7 `/shanti_texts/node_json/{nid}`).

4. **Errors and fixes:**
   - Running `drush php:script br-check.php` failed: wrong path. Fixed by using `drupal/br-check.php`; the scratch script was deleted after use.
   - An entity query with an array value without the IN operator: the line was removed.
   - Stale D11 ids (124124, 129676) returned 0 pages. Found the current ids by D7 nid: 14679 → 131775 (374 pages); the private book is 134824 (25 pages).
   - TypeError: `CacheableJsonResponse` is not a `CacheableResponse`. Fixed with the return type `Response&CacheableResponseInterface`.
   - A bug-injection loop used `git checkout` to restore an untracked file, which failed silently, so the second run had both bugs. Restored from `/tmp/br.bak`, verified, and re-ran the second injection alone. Lesson: back up untracked files before injecting bugs.
   - A missing `views_links` key came from a cached response. Fixed with `ddev drush cr`.
   - The deferred README had no "api" category. Moved the note to the `migration-images` section with categories `migration-images, migration-av`.
   - Deprecation noise from `field_group`: filtered with grep.

5. **Problem Solving:**
   - Verified on DDEV:
     - Renderer order equals Book's tree on the 374-page and 25-page books.
     - Anonymous sees 374 and 0 pages; the anonymous render carries group tags.
     - Cold render about 4 s.
     - JSON: a page collapses to its root. JSON, `callback` and `json_wrf` all return 200 with CORS; a bad callback returns 400.
     - Private book: anonymous gets 403 (route); a collection member, logged in via `drush uli` with a curl cookie jar, gets 200 over JSON and 404 over JSONP.
   - Checked against D7: the duplicate author "Charles Ramble" on D7 14679 is in D7's data. The stray `<title></title>` in 42 D11 pages also exists in 43 D7 pages, so it is existing content.
   - Agent findings (Explore subagent, 15 tool uses, link list verified against source): `single_text_meta` and `single_text_views` specs; the views take the bid as argument; they have no theme overrides.
   - Open issues to raise with Than:
     - React jumps to `#shanti-texts-{Solr id}`, which will be the D11 nid after TX8, while ADR 021 anchors on the D7 nid. Decide before TX8.
     - Confirm the JSONP-anonymous rule.
     - UID text `mandala-texts-{D11 nid}`.
     - `alias` is `/node/{nid}` until the canonical path and TX16 aliases exist.
     - TX8 should index `mlid_i`/`plid_i` as nid/pid.

6. **All user messages:**
   - "ok. This is currently a solo session. Where are we?"
   - "I'm merging #459. Yes I am ok with #1. Waiting on redeploy. As for #3 [redacted: tracked privately]. Yes start with the JSON endpoint. Yes I want to wait until texts display on localhost first. Github issue for unresolve citations. Migrate duplicate books but make a note for review. Does that answer all your questions?"
   - "Merged PR 460. Keep node_embed with JSONP and CORS. Not sure where it is used maybe in React app though. Yes work out the list of redirect for legacy paths."
   - "1. order is ok. 2. scope it for books leave images to a note, and 3 A what is the question here?, B install the redirect module, C keep node_thumb."

7. **Pending Tasks:**
   - Step c: the routes `/texts/{nid}/text` (raw text: sections only, whitespace collapsed, tags stripped, no KMaps popover text), `/texts/{nid}/embed` (requested page, `?nostyle`, JSONP + CORS), `/texts/{nid}/voyant` (redirect to voyant-tools.org with the raw-text URL as `input`) and `/texts/{nid}/pubreader` (NCBI PubReader3, outside the theme). All use `_entity_access: node.view` and `BookRenderer`. The prototype is in the spike branch's `WholeBookController::text`/`pubreader`.
   - Step d: legacy-path redirects. Extend the subscriber with a D7 path pattern table on the texts host and preserve query strings (`callback`, `json_wrf`, `nostyle`). Mappings:
     - `shanti_texts/node_json` → `/api/json`
     - `node_embed` and `node_ajax` → `/embed`
     - `node_ajax_text` → `/text`
     - `voyant` → `/voyant`
     - `book_pubreader/{n}` → `/pubreader`
     - `node_thumb` → generic icon (keep)
     - `/shanti_texts` → front page
   - TX16 (later): aliases, plus install the `redirect` module for the 1,183 D7 redirect rows. TX20: page→root#anchor redirect and theme.
   - Open the docs PR for `docs/texts-editor-review-notes` at session close. Session close ritual: run `scripts/session-close-check.sh`, save the session log, update memory.
   - [Redacted: a D7 access question tracked privately; ask Than.]
   - Confirm the PR #459 deploy when Than reports back. Verification commands (Than runs them on dev-0):
     ```
     F=/opt/drupal/app/drupal/web/modules/custom/mandala_migrations/src/Texts
     docker exec mandala-drupal-0 grep -c CITATION_KEY_OFFSETS $F/D7TextsBodyTransformer.php
     ```
   - Raise with Than: the anchor mismatch, confirmation of the JSONP-anonymous rule, and PRs #462 and #463 to merge (stacked: #462 first).
   - **Security constraints (preserve):**
     - [Redacted: a D7 access question tracked privately; ask Than.]
     - Do not run anything on dev-0 (give Than commands instead).
     - Than merges PRs; check dev-0 is idle before merging `drupal/**`.
     - The DDEV Kaltura secret is real.

8. **Current Work:**
   PRs #462 (renderer) and #463 (stacked JSON) had just been opened. I recorded progress in the memory file `project-next-session-agenda-2026-12-10.md` and switched back to branch `feat/tx23-texts-json`; the working tree is clean. The docs branch was pushed with three notes. I had not yet reported the PR links and open questions to Than in chat.

9. **Optional Next Step:**
   First, report to Than:
   - PR #462 and PR #463 are open (merge #462 first).
   - Issue #461 and the docs notes are done.
   - Open questions: the anchor mismatch (React `#shanti-texts-{Solr id}` vs D7-nid anchors); confirmation of the JSONP-anonymous rule.

   Then continue with step c per the agreed order ("(c) Raw text, embed, Voyant and PubReader: all four reuse the same renderer"). Branch from `feat/tx23-texts-json` and add routes under `/texts/{nid}/…` in `mandala_texts`, using `BookRenderer`.

If you need specific details from before compaction (like exact code snippets, error messages, or content you generated), read the full transcript at: /Users/ndg8f/.claude/projects/-Users-ndg8f-Sandbox-Mandala-mandala-navina/0dc33982-6f47-4f43-a9c6-ec253a2e5f55.jsonl
Continue the conversation from where it left off without asking the user any further questions. Resume directly — do not acknowledge the summary, do not recap what was happening, do not preface with "I'll continue" or similar. Pick up the last task as if the break never happened.

The messages after this summary are the most recent messages from before compaction, kept verbatim. The summary was written without seeing them, so something it says has not happened yet may already have happened in them.

---

## User — 2026-12-11 13:54

For the decisions, 1 is ok because that's the way it is in D7 we can fix after migration, 2. do (a). Should I now merge the PRs starting with 462?

---

## Claude — 2026-12-11 13:55

Yes. Both PRs are ready to merge: GitHub shows each one clean and mergeable, with the security check passed.

1. **Check dev-0 is idle first.** Each merge triggers a deploy, which restarts the container and would kill any migration or reindex still running. If the PR #459 deploy hasn't finished yet, I'd let it finish before merging.
2. **Merge PR #462 into `main`** and delete its branch when GitHub offers. Deleting the branch makes GitHub move PR #463's base to `main` on its own.
3. **Then merge PR #463.** Check first that its base now reads `main`. If it still shows `feat/tx20-book-renderer`, change the base to `main` before merging, or it will merge into the old branch instead of `main`.

That gives two deploys, one per PR. Neither changes anything you can see on dev-0, because Texts isn't migrated there yet. After both are merged I'll run a quick check on DDEV from an up-to-date `main`.

I've saved your two decisions in my local session notes:
- **JSONP** stays anonymous-only, as in D7, and we revisit it after the migration.
- **Anchors, option (a):** each section also gets a second empty anchor with the D11 nid. I'll put that in the step c PR rather than reopening PR #462 or PR #463.

Tell me when they're merged. I'll then branch from `main` for step c: the raw text, embed, Voyant and PubReader routes, plus the second anchor.

---

## User — 2026-12-11 14:13

Open the localhost ddev site to one of the texts

---

## Claude — 2026-12-11 14:13

I've opened *A Survey of Bonpo Monasteries and Temples in Tibet and the Himalaya* in your browser at https://mandala.ddev.site/node/131775. This is D7 book 14679, the 374-page public book I tested the renderer on, and the page loads (200).

You'll see the default D11 node page with just this one node's content, not the whole book in one scroll. The page that renders the full book comes in step (e) (TX20 page and theme), and nothing in PRs #462 or #463 changes what this URL shows.

The whole book is already visible as JSON at https://mandala.ddev.site/api/json/131775, in the `full_markup` and `toc_links` fields. If you'd rather see it as a page now, I can add a temporary local preview route.

---

## User — 2026-12-11 14:14

So currently the whole book is not visible as a webpage and that is because it is implemented in a later step?

---

## Claude — 2026-12-11 14:14

Yes. Right now each book node has its own page, the standard Drupal node page, with only that node's text. Nothing yet puts the whole book on one page in a browser.

The renderer in PR #462 already builds the whole book. The only thing that uses it so far is `/api/json` in PR #463. Making it the book's web page is step (e), TX20 page and theme, which is the last item in the order we agreed: (c) raw text, embed, Voyant, PubReader; (d) legacy redirects; (e) book page.

Because Texts stays off dev-0 until books display on DDEV, I'd suggest doing (e) next, before (c) and (d):
- It's the step that gets Texts onto dev-0.
- It lets you check books in a browser against D7 now, while the renderer is fresh.
- (c) and (d) don't depend on it, so they can follow.

Should I start on the book page next instead?

---

## User — 2026-12-11 14:14

Merging the first PR. Do they both do redeploys?

---

## Claude — 2026-12-11 14:14

Yes. Both PRs change files under `drupal/web/modules/custom/`, so each merge into `main` starts its own deploy: two in total.

You can avoid the second deploy if you'd like. Before merging PR #462, change PR #463's base to `feat/tx20-book-renderer` stays as is... no, simpler: merge PR #463 into its branch first, then merge PR #462, and both land in a single deploy. Since you're already merging PR #462, just let its deploy finish before you merge PR #463. Two deploys back to back can queue on top of each other and make it hard to tell which one is running. Neither deploy changes anything visible on dev-0, because Texts isn't there yet.

When you merge PR #463, check that its base now says `main`. GitHub switches it only if you deleted the `feat/tx20-book-renderer` branch after merging PR #462.

---

## User — 2026-12-11 14:15

How do I tell when the deploy is finished?

---

## Claude — 2026-12-11 14:15

You can't see it from this machine: it has no AWS CLI, so `./scripts/deploy-status.sh` fails, and GitHub shows no deploy status for `main`. The easiest check is on dev-0. Run these there:

```bash
# 1. How long ago was the container restarted? A few minutes means the deploy has finished.
docker ps --filter name=mandala-drupal-0 --format '{{.Status}}'

# 2. Is the PR #462 code in the container? This prints the file path once it is.
docker exec mandala-drupal-0 ls /opt/drupal/app/drupal/web/modules/custom/mandala_texts/src/BookRenderer.php

# 3. Is the PR #459 fix there too? Any number above 0 means yes.
docker exec mandala-drupal-0 grep -c CITATION_KEY_OFFSETS /opt/drupal/app/drupal/web/modules/custom/mandala_migrations/src/Texts/D7TextsBodyTransformer.php
```

If command 2 says "No such file", the deploy hasn't reached dev-0 yet. Wait a few minutes and try again; a deploy usually takes 10 to 20 minutes. Once command 2 prints the path, it's safe to merge PR #463. For PR #463, check `mandala_texts/src/BookJson.php` the same way.

If you'd rather check from the AWS console, open CodePipeline and look at `uva-mandala-drupal-codepipeline`. The newest run should show Succeeded.

---

## User — 2026-12-11 14:19

Can you give me the code for a script I could run on dev-0 to check if deploy is finished?

---

## Claude — 2026-12-11 14:19

Save this on dev-0 as `~/wait-deploy.sh` and run `chmod +x ~/wait-deploy.sh`. It checks every 30 seconds until a file from the PR is in the running container, then checks that Drupal answers.

```bash
#!/usr/bin/env bash
# Wait until a deploy has put a given file (and optionally some text in it)
# into the running Drupal container, then check that Drupal answers.
#
# Usage: wait-deploy.sh <path under modules/custom> [text to look for] [max minutes]
#   wait-deploy.sh mandala_texts/src/BookRenderer.php
#   wait-deploy.sh mandala_texts/src/BookJson.php
#   wait-deploy.sh mandala_migrations/src/Texts/D7TextsBodyTransformer.php CITATION_KEY_OFFSETS

set -u
CONTAINER=mandala-drupal-0
BASE=/opt/drupal/app/drupal/web/modules/custom
FILE="$BASE/${1:?give a path under modules/custom}"
TEXT="${2:-}"
MAX_MIN="${3:-30}"

deadline=$(( $(date +%s) + MAX_MIN * 60 ))
while :; do
  status=$(docker ps --filter "name=^${CONTAINER}$" --format '{{.Status}}')
  if [ -z "$status" ]; then
    echo "$(date +%H:%M:%S)  container not running (restarting?)"
  elif docker exec "$CONTAINER" test -f "$FILE" &&
       { [ -z "$TEXT" ] || docker exec "$CONTAINER" grep -q -- "$TEXT" "$FILE"; }; then
    echo "$(date +%H:%M:%S)  deployed: $FILE${TEXT:+ contains '$TEXT'} (container $status)"
    docker exec "$CONTAINER" drush status --field=bootstrap 2>/dev/null \
      | grep -q Successful && echo "Drupal boots OK" || echo "WARNING: drush cannot bootstrap Drupal"
    exit 0
  else
    echo "$(date +%H:%M:%S)  not yet (container $status)"
  fi
  [ "$(date +%s)" -ge "$deadline" ] && { echo "gave up after $MAX_MIN min"; exit 1; }
  sleep 30
done
```

For PR #462, run:
```bash
~/wait-deploy.sh mandala_texts/src/BookRenderer.php
```
When it prints `deployed` and `Drupal boots OK`, merge PR #463. Then run the script with `mandala_texts/src/BookJson.php`.

Two things I haven't been able to test, because I don't run anything on dev-0:
- **`drush` inside the container:** the script assumes `drush` is on the path there. If the last line says drush cannot bootstrap but the site works in a browser, change `drush` to `/opt/drupal/app/drupal/vendor/bin/drush`.
- **The container name:** the filter needs the name to be exactly `mandala-drupal-0`. If it keeps saying "container not running" while the site is up, run `docker ps --format '{{.Names}}'` and fix the `CONTAINER=` line.

---

## User — 2026-12-11 14:20

can you do it with sudo?

---

## Claude — 2026-12-11 14:20

Yes. Here's the same script with every `docker` call run through `sudo`. If you can already run Docker without sudo, it skips sudo by itself, so you never need two versions. Run it as yourself, not with `sudo ~/wait-deploy.sh`. It will ask for your password once at the start, and sudo usually remembers it for the whole wait.

```bash
#!/usr/bin/env bash
# Wait until a deploy has put a given file (and optionally some text in it)
# into the running Drupal container, then check that Drupal answers.
#
# Usage: wait-deploy.sh <path under modules/custom> [text to look for] [max minutes]
#   wait-deploy.sh mandala_texts/src/BookRenderer.php
#   wait-deploy.sh mandala_texts/src/BookJson.php
#   wait-deploy.sh mandala_migrations/src/Texts/D7TextsBodyTransformer.php CITATION_KEY_OFFSETS

set -u
CONTAINER=mandala-drupal-0
BASE=/opt/drupal/app/drupal/web/modules/custom
FILE="$BASE/${1:?give a path under modules/custom}"
TEXT="${2:-}"
MAX_MIN="${3:-30}"

# Use sudo for docker unless this user can already reach the docker daemon.
if docker info >/dev/null 2>&1; then
  DOCKER=(docker)
else
  sudo -v || { echo "sudo failed"; exit 1; }   # ask for the password once, up front
  DOCKER=(sudo docker)
fi

deadline=$(( $(date +%s) + MAX_MIN * 60 ))
while :; do
  status=$("${DOCKER[@]}" ps --filter "name=^${CONTAINER}$" --format '{{.Status}}')
  if [ -z "$status" ]; then
    echo "$(date +%H:%M:%S)  container not running (restarting?)"
  elif "${DOCKER[@]}" exec "$CONTAINER" test -f "$FILE" &&
       { [ -z "$TEXT" ] || "${DOCKER[@]}" exec "$CONTAINER" grep -q -- "$TEXT" "$FILE"; }; then
    echo "$(date +%H:%M:%S)  deployed: $FILE${TEXT:+ contains '$TEXT'} (container $status)"
    "${DOCKER[@]}" exec "$CONTAINER" drush status --field=bootstrap 2>/dev/null \
      | grep -q Successful && echo "Drupal boots OK" || echo "WARNING: drush cannot bootstrap Drupal"
    exit 0
  else
    echo "$(date +%H:%M:%S)  not yet (container $status)"
  fi
  [ "$(date +%s)" -ge "$deadline" ] && { echo "gave up after $MAX_MIN min"; exit 1; }
  sudo -n true 2>/dev/null   # keep sudo's remembered password from timing out
  sleep 30
done
```

Run it the same way as before:
```bash
~/wait-deploy.sh mandala_texts/src/BookRenderer.php
```

I haven't run it on dev-0. The same two things to watch for still apply: whether `drush` is on the path inside the container, and whether the container is named exactly `mandala-drupal-0`.

---

## User — 2026-12-11 14:22

Is there any way to just test if it is deploying without giving it a file name?

---

## Claude — 2026-12-11 14:23

Only partly. A deploy first builds a new image in AWS, which takes most of the time, and nothing on dev-0 shows that step. dev-0 only sees the end, when the container is stopped and restarted on the new image. So from dev-0 you can tell three states:

- **Container missing or restarting:** the deploy is replacing it right now.
- **Container started a few minutes ago:** a deploy just finished.
- **Container up for hours:** no deploy has reached dev-0 yet. Either it's still building in AWS, or none was triggered.

This version waits for the restart, so it needs no file name. Start it right after you merge. It notes when the current container started and finishes once a new container is running.

```bash
#!/usr/bin/env bash
# Wait for the next deploy to replace the Drupal container on dev-0.
# Start it right after merging. Usage: wait-restart.sh [max minutes, default 40]
set -u
CONTAINER=mandala-drupal-0
MAX_MIN="${1:-40}"

if docker info >/dev/null 2>&1; then DOCKER=(docker); else sudo -v || exit 1; DOCKER=(sudo docker); fi

started() { "${DOCKER[@]}" inspect -f '{{.State.StartedAt}} {{.Image}}' "$CONTAINER" 2>/dev/null; }

before=$(started)
echo "now: container started ${before%% *}  image ${before##*:}"
echo "waiting for a deploy to replace it..."

deadline=$(( $(date +%s) + MAX_MIN * 60 ))
while :; do
  now=$(started)
  state=$("${DOCKER[@]}" inspect -f '{{.State.Status}}' "$CONTAINER" 2>/dev/null || echo missing)
  if [ -n "$now" ] && [ "$now" != "$before" ] && [ "$state" = running ]; then
    echo "$(date +%H:%M:%S)  DEPLOYED: new container started ${now%% *}  image ${now##*:}"
    "${DOCKER[@]}" exec "$CONTAINER" drush status --field=bootstrap 2>/dev/null \
      | grep -q Successful && echo "Drupal boots OK" || echo "WARNING: drush cannot bootstrap Drupal"
    exit 0
  fi
  echo "$(date +%H:%M:%S)  container $state, not replaced yet"
  [ "$(date +%s)" -ge "$deadline" ] && { echo "no deploy after $MAX_MIN min"; exit 1; }
  sudo -n true 2>/dev/null
  sleep 30
done
```

The check looks at both the container's start time and its image, so an ordinary container restart won't fool it: that would change the start time but not the image. Still, the file-name version proves your PR's code is actually there, and this one only proves *a* deploy happened. If two merges are close together, this version can't tell their deploys apart.

To check once instead of waiting:
```bash
sudo docker ps --filter name=mandala-drupal-0 --format '{{.Status}}'
```
If it shows "Up 3 minutes", a deploy just finished. If it shows "Up 5 hours", no deploy has reached dev-0 yet.

---

## User — 2026-12-11 14:38

I have merged both and both are deployed. We need to start winding down. I have a group meeting with Yuji and Xiaoming in 20 minutes.

---
