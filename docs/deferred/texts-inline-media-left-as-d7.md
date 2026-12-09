# Texts: inline media the migration leaves as D7 has it

**Category:** migration-texts
**Raised during:** Session 2026-12-08 (Than, solo), Sprint 5 TX15 part B
**Issue:** none
**Priority:** Low — content clean-up for editors after the Texts migration
**Owner:** Than

## Context

TX15 part B converts the inline media that still works (D7 files, texts.thlib.org images,
THL place links, the retired IIIF host). Than decided on 2026-12-07 that media which is dead
in D7 already is **left as D7 has it and listed** for editors, not removed. This note is the
list. Counts and D7 node ids are from local DDEV after the body migration, on the
2026-11-20 production dump.

## Dead in D7 already (images)

| What | Images | Books | D7 nids |
|---|---|---|---|
| Google Docs paste (`lh*.googleusercontent.com`, 404) | 47 | 45 | 59201, 59241, 59286, 59406, 59441, 59481, 59521, 59601, 59666, 59801, 59991, 60121, 60161, 60201, 60251, 60296, 60336, 60376, 60421, 60961, 61016, 61081, 61156, 61236, 61406, 61446, 61486, 61531, 61571, 61616, 61656, 61696, 61736, 61776, 61816, 61861, 61901, 61946, 61986, 62026, 62071, 62151, 62191, 62231, 62271 |
| Local paths from a Word paste (`file:///…`) | 75 | 66 | 16000, 56876, 56881, 56886, 56991, 57001, 57006, 57011, 57016, 57021, 57026, 57031, 57036, 57046, 57056, 57061, 57066, 57071, 57081, 57091, 57096, 57106, 57116, 57121, 57131, 57141, 57151, 57161, 57166, 57171, 57181, 57191, 57201, 57206, 57216, 57221, 57261, 57276, 57286, 57306, 57321, 57356, 57361, 57366, 57371, 57376, 57386, 57396, 57401, 57406, 57411, 57421, 57431, 57436, 57446, 57456, 57536, 57546, 57551, 57591, 57606, 57616, 57636, 57651, 63356, 63416 |
| Browser `blob:` URLs from a paste | 16 | 4 | 67619, 67623, 67626, 67628 |
| mms.thlib.org (old THL image server, 404) | 30 | 9 | 15074, 15075, 15077, 15078, 15079, 15080, 49221, 49226, 49231 |
| iiif.lib.virginia.edu, id `shanti-image-296-301` (404) | 1 | 1 | 39306 |
| `<img>` with an empty `src` | 6 | 3 | 64096, 64111, 64116 |
| D7 file 1361, deleted from D7 (the same picture is the book's featured image, D7 file 1366) | 1 | 1 | 50031 |

Many of these are probably recoverable by an editor (the mms.thlib.org images may exist in
Mandala Images; the Word-paste books may have their source documents), which is why they are
listed rather than removed.

## Dead in D7 already (players)

- QuickTime `<object>` players for `.mov` files on texts.thlib.org: 4 players in D7 16095,
  16096, 16301, 16330 (Cabezon's Sera essays). No current browser plays them. The `.mov`
  files may still be fetchable from texts.thlib.org through its `/cocoon/` redirect; not
  checked.

## Working, left for later

- **Visuals (SHIVA) embeds:** since
  [Spike 14](../spikes/spike-14-texts-visuals-embeds-conversion.md) (2026-12-09), 130 of the
  136 iframes become Remote Video media. Six stay as D7 has them, and once Visuals is
  retired they show nothing:

  | Config | What | D7 nid (book) |
  |---|---|---|
  | 5761 | YouTube video, no longer available | 58696 (58661) |
  | 5851 | YouTube video, no longer available | 60816 (60806) |
  | 5821 | Vimeo video, no longer available | 58951 (58926) |
  | 5391 (2 iframes) | SHIVA word cloud of a Gutenberg ebook | 47126 ("Test") |
  | 235 | SHIVA ComboChart from a Google sheet | 39306 ("New Text", unpublished) |
- **D7 39306** embeds another Texts book through D7's old route
  (`texts.shanti.virginia.edu/shanti_texts/node_ajax/11956`): repoint when TX23 builds the
  D11 embed route.
- **D7 46671** embeds a JW Player video (works).
