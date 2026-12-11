# Images /api/json has no JSONP, but the React app calls it by direct JSONP

**Category:** migration-images, migration-av
**Raised during:** Session 2026-12-11 (Than, solo), Sprint 5 TX23
**Issue:** none
**Priority:** Medium — blocks the React app's Images detail view once Solr's `url_json` points at D11
**Owner:** unassigned

## Context

`mandala_node_api`'s `/api/json/{node}` for `shanti_image` deliberately has no JSONP
(`?callback=`) and no CORS header. Its docblock says why: Spike 6's Option A had the React app
(`mandala-om`) always fetch through the same-origin `mandala-wp-proxy`, so no browser
cross-origin request would happen.

That is no longer how the React app works. `mandala-om`'s `kmaps-app/src/hooks/useMandala.js`
(2026-08-24) proxies **only the Sources host** (`PROXY_HOSTS`, from
`REACT_APP_DRUPAL_SOURCES`) and fetches every other `url_json`, Images and AV included, by
**direct cross-origin JSONP** with `callback=`. The standalone builds have no WordPress proxy at
all.

So once the kmassets `url_json` for Images points at D11's `/api/json/{nid}`, the React app's
JSONP request gets plain JSON, which a `<script>` load cannot use, and the detail view breaks.
It does not show today only because Solr still points at D7.

## Decided so far

Than, 2026-12-11: TX23 adds JSONP and CORS to `/api/json` **for Texts books only**; Images
stays as it is and is tracked here.

## What the fix needs

- Reuse the books implementation in `mandala_texts` (`BookJson`): strict callback names
  (`callback`, and `json_wrf` if any client uses it), `text/javascript`, CORS `*`.
- Keep the books rule that **JSONP answers with anonymous access only**: with session cookies
  `SameSite=Lax`, a `<script>` load from any `*.virginia.edu` page carries the viewer's session,
  so a JSONP answer computed for the logged-in viewer could hand private-collection data to that
  page.
- Check AV the same way: `useMandala.js` appends `p` to AV's `url_json` (`.jsonp` path variant,
  D7 `mb_services`), which D11 does not serve either.
