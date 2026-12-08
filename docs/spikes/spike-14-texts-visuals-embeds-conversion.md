# Spike 14: Convert Texts' Visuals embeds into self-contained D11 embeds
**Status:** Pending (planned 2026-12-08, the step after Sprint 5 TX15 part B)
**Date:** 2026-12
**Branch/commit:** none yet
**Owner:** Than

## Why

D7 Texts bodies embed SHIVA content from the **Visuals** site: 136 `<iframe>`s in 42 books
(2026-11-20 dump), all `go.htm?m=//visuals…/data/json/N`. 118 use the old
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

To do.

## What this does NOT establish

To do.

## Deferred notes

- Until this spike decides, TX15 part B leaves the Visuals iframes as D7 has them (they
  keep working while Visuals is up).
