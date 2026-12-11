# Spike 14: Convert Texts' Visuals embeds into self-contained D11 embeds
**Status:** ✅ Complete (2026-12-09): passes; the conversion is built into the Texts body migration (TX15)
**Date:** 2026-12
**Branch/commit:** `feat/spike14-visuals-embeds` (built into TX15)
**Owner:** Than

## Why

D7 Texts bodies embed SHIVA content from the **Visuals** site: 136 `<iframe>`s in 42 pages
of 35 books (2026-11-20 dump), all `go.htm?m=//visuals…/data/json/N`. 118 use the old
`visuals.shanti.virginia.edu` host, which still redirects to
`visuals.mandala.library.virginia.edu`. The team decided on 2026-08-25 to **retire Visuals,
not migrate it**, so these books lose their embeds when Visuals goes. Each SHIVA config is a
small JSON file at `https://visuals.mandala.library.virginia.edu/data/json/N`, and its
`shivaGroup` and `dataSourceUrl` say what it shows. Two sampled on 2026-12-07:

- `json/6065`: `"shivaGroup":"Video"`, `dataSourceUrl` a YouTube URL.
- `json/235`: `"shivaGroup":"Visualization"`, `"chartType":"ComboChart"` drawn from a
  Google spreadsheet (`dataSourceUrl` a `docs.google.com/spreadsheet` URL).

The highest-count pages are "Video Talks and Podcasts" pages (e.g. D7 56526, 9 embeds),
which suggests most are videos.

## Theory

Every Visuals embed in Texts can be replaced at migration time by an embed that does not
reference the Visuals site: a video becomes a D11 **Remote Video** media item (embedded in
the body as `<drupal-media>`), and a Google document or sheet becomes a plain `<iframe>` of
that document; anything else is listed for a decision.

## Plan

1. Fetch every distinct SHIVA config the Texts bodies use (once per second; they are
   small) and classify them by `shivaGroup` and source host. Record the counts here.
2. For videos: check that core's Remote Video (oEmbed) accepts each source (YouTube and
   Vimeo do; others may not), and that `<drupal-media>` survives `full_html` and a
   CKEditor 5 save. Decide where the start/end times SHIVA stores can go.
3. For Google documents and sheets: find the embeddable URL for each (published sheet,
   `/preview`, `/pubhtml`), check that it renders without login, and that the `<iframe>`
   survives `full_html` and a CKEditor 5 save. A SHIVA chart drawn *from* a sheet is not the
   sheet itself: decide whether showing the sheet (or a chart published from it) is good
   enough.
4. List whatever fits neither, with books, for a decision.
5. Pass if every embed has a working replacement or an agreed fallback; the conversion
   then becomes a step of the Texts body migration (TX15).

## Demo

On DDEV, after `drush migrate:import d7_texts_visuals_video` and
`drush migrate:import d7_texts_book_body --update`: open D7 page 56526 ("Video Talks and
Podcasts", resolved by `field_legacy_site` + `field_legacy_nid`). Its 9 Visuals iframes are 9
`<drupal-media>` videos at 650 wide, none loading anything from Visuals.

## Findings

### Step 1: what the 136 iframes show (2026-12-08)

Read from `field_data_field_book_content` (current bodies) in the local D7 Texts DB: 138
iframes, of which 136 point at Visuals, in **42 pages of 35 books** (one page unpublished).
118 use the old `visuals.shanti` host. They use **114 distinct SHIVA configs**, all fetched
(once per second). Each config is JSONP (`shivaDataWrapper({...})`), not plain JSON.

| Kind | Configs | Iframes |
|---|---|---|
| YouTube, oEmbed resolves | 106 | 127 |
| Vimeo, oEmbed resolves | 3 | 3 |
| YouTube, gone or embedding off (5761: 403, 5851: 404) | 2 | 2 |
| Vimeo, gone (5821: 404) | 1 | 1 |
| WordCloud of a Gutenberg ebook (5391), in book "Test" (47126) | 1 | 2 |
| ComboChart from a Google sheet (235), in unpublished book "New Text" (39306) | 1 | 1 |

- **Fetch each config by the iframe's full path.** Four iframes reference a config as
  `json/N-<key>`, not `json/N`. Two of those configs (5411, 5416, used by 5 iframes in the
  three "Curated Guide to Yoga Therapy" books) are private on Visuals: fetched by bare id
  they return `shivaDataWrapper("private" : true)`, and fetched by the full path they return
  the config. Both are public YouTube videos (the same ones as configs 6051 and 6056). The
  key is already in every reader's page, but it is not written here.
- **Video sources come in four forms:** full YouTube URLs (`watch?v=`, `youtu.be/`, some with
  `time_continue=`), bare 11-character YouTube ids, `v=ID` fragments (one with `&t=1s`), and
  bare numbers, which are Vimeo ids (3 of 4 resolve on Vimeo's oEmbed). The conversion has
  to normalize all four.
- **Start times:** two configs set one (5476 `"3.36"`, 5536 `"6.51"`, meaning minutes.seconds:
  5476's URL also carries `time_continue=216`, i.e. 3:36). No config sets an end time.
- **The 109 live configs (130 iframes, 101 distinct videos) are all YouTube or Vimeo**, the two providers D11's existing
  `remote_video` media type already allows.
- **What fits neither (6 iframes):** the 3 dead videos (books 58661, 58926, 60806), and two test books (the Gutenberg word cloud
  and the Google-sheet chart).
- **D11 side:** `remote_video` exists; `full_html` has no `media_embed` filter and its CKEditor
  toolbar no media button, so `<drupal-media>` in bodies needs that config added.

**Decided (Than, 2026-12-08):** videos become `remote_video` media items placed in the body
with `<drupal-media>`. The 6 iframes that fit neither (3 dead videos, 3 in the two test books)
are **left as D7 has them and logged**, as TX15 part B did for dead media.

### Step 2: Remote Video in a body, on DDEV (2026-12-08)

Done on DDEV only, nothing exported yet (snapshot `pre-spike14-20261208` is before it):

1. Enabled the `media_embed` filter on `full_html` (weight 100, after `filter_align`,
   `filter_caption` and `editor_file_reference`; default view mode, all media types) and the
   CKEditor 5 `media_media` plugin (`allow_view_mode_override: false`).
2. Created one `remote_video` item from `https://www.youtube.com/watch?v=vpYWSJFuZB0`
   (config 5411). The oEmbed fetch filled its name from the video title.
3. On the D11 copy of D7 page 53346 (resolved by `field_legacy_site` + `field_legacy_nid`),
   replaced the 5411 iframe with
   `<drupal-media data-entity-type="media" data-entity-uuid="…"></drupal-media>`.

Results:

- **Renders without Visuals.** The page shows an `<iframe>` of D11's own `/media/oembed`
  route, which serves YouTube's embed iframe. Anonymous users can load the `/media/oembed`
  URL (the page itself is in a private group).
- **Survives a CKEditor 5 save.** Than opened the page in the editor and saved it unchanged:
  the `<drupal-media>` element (with its closing tag) and the two remaining Visuals iframes
  came through; CKEditor only rewrote the iframes' `style` attribute. The page renders the
  same afterwards.
- **Size:** the item renders at 200×113, YouTube's oEmbed default, because the
  `remote_video` default display has `max_width: 0` and `max_height: 0`. D7 showed these at
  650 wide (iframe 650×416, SHIVA player 600×366). Setting the display's max width (and
  responsive CSS in TX20) fixes it.
- **No insert button for editors.** `media_library` is disabled, so the CKEditor toolbar has
  no media button: editors can keep and move existing embeds but cannot add new ones. That is
  a later editorial decision (enable `media_library`), not a migration blocker.
- **Start times are lost.** The oEmbed formatter has no start-time setting, so the two videos
  with one (5476 at 3:36, 5536 at 6:51) start at 0:00.

### Steps 3 to 5: built into the body migration (2026-12-09)

- **Step 3 (Google documents and sheets) is moot.** The only non-video configs are the
  Google-sheet chart and the Gutenberg word cloud, both in test books, which Than decided to
  leave as D7 has them (step 1).
- **Step 4:** the 6 iframes that fit neither are listed, with D7 nids, in
  [texts-inline-media-left-as-d7.md](../deferred/texts-inline-media-left-as-d7.md).
- **Display size (Than, 2026-12-09): 650 wide**, as D7. The `remote_video` default display
  is now max 650 × 366. Both are needed: YouTube's oEmbed ignores `maxwidth` alone when that
  would scale up (it answered 356×200), and fits the video in the box when both are given.
  87 videos render 650×366, 14 (4:3 videos) 488×366. `remote_video` is used nowhere else.
- **Built:**
  - `VisualsEmbeds` (new) parses an iframe's config path, keeping any `-<key>`. It decodes
    the JSONP and normalizes the video source to `https://www.youtube.com/watch?v=ID` or
    `https://vimeo.com/ID`. It fetches each config once (1 s apart) and keeps it in the
    key/value store `mandala_migrations.visuals_config`, so later runs do not need Visuals.
  - New migration **`d7_texts_visuals_video`** (source `d7_texts_visuals_video`) makes
    `remote_video` media, one row per distinct video URL, so a video that several configs
    play is one item. The oEmbed name fills from the video title. A video the provider no
    longer resolves is ignored with a message.
  - `D7TextsMediaTransformer` step 6 replaces each Visuals iframe whose video was migrated
    with `<drupal-media data-entity-type="media" data-entity-uuid="…">`. Only the iframe is
    replaced: D7's wrapper div (`visualplayer assetplayer`, with its float) and caption
    paragraph stay, for TX20 to style.
  - `d7_texts_book_body` looks the item up through `d7_texts_visuals_video`'s id map and
    lists that migration as an optional dependency.
  - `full_html` gains the `media_embed` filter and the CKEditor 5 `media_media` plugin,
    exported from the step 2 prototype. The prototype's media item was deleted, and the
    migration remade it.
- **Bug found while building:** config 5856's source is `D83VV18Lc5s&t=1s`, a bare id with
  a tail (step 1 had read it as a `v=` fragment). Found because the migration counted 103
  videos, not 104. Now parsed and unit tested.
- **Verified on DDEV:**
  - 115 config paths fetched, 104 videos: 101 created and 3 ignored with a message (5761,
    5821, 5851).
  - **130 `<drupal-media>` in bodies, 6 Visuals iframes left**: 235, 5391 ×2, 5761, 5821
    and 5851, exactly step 1's split. Every one of the 101 items is placed.
  - A second `--update` run is byte-identical.
  - D7 56526 renders all 9 videos.
  - 5 new unit tests (`VisualsEmbedsTest` and `testVisualsIframe`). The iframe test was
    shown to fail with the replacement taken out.

- **CKEditor 5 round trip (Than, 2026-12-09, after PR #455 merged):** Than saved the built
  D7 56526 page unchanged in the editor. All 9 videos and their captions still render. In the
  stored HTML, the 9 `<drupal-media>` elements, the 9 `visualplayer` wrapper divs and the 9
  `viscaption` paragraphs all survive. CKEditor only dropped the wrappers' empty `style=""`
  and put a `&nbsp;` inside each `<drupal-media>`, as it did in step 2.

**Pass:** every Visuals embed has a working replacement or an agreed fallback (left as D7
and listed).

## What this does NOT establish

- **Run order on dev-0:** `d7_texts_visuals_video` must run before `d7_texts_book_body`
  (it is an optional dependency, so `--group` honours it). Its first run needs Visuals up,
  to fetch the configs. Rolling it back deletes the media, so the bodies' `<drupal-media>`
  point at nothing until the body migration runs again.
- **Responsive width** (a 650-wide iframe on a phone) is TX20's.

## Deferred notes

- Editors cannot insert new media in `full_html` until `media_library` is enabled (step 2).
- Two videos lose their start time (step 2).
