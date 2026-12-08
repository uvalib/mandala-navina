# Spike 14: Convert Texts' Visuals embeds into self-contained D11 embeds
**Status:** In progress (step 1 done 2026-12-08)
**Date:** 2026-12
**Branch/commit:** none yet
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

To do.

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

## What this does NOT establish

To do.

## Deferred notes

- Until this spike decides, TX15 part B leaves the Visuals iframes as D7 has them (they
  keep working while Visuals is up).
