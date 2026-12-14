# kmassets URL templates still name the legacy hosts, so a legacy-host `/api/json/{n}` is ambiguous

**Category:** migration-images, solr-search, migration-general
**Raised during:** Session 2026-12-14 (Than, solo), Sprint 5 TX23 step d
**Issue:** none
**Priority:** Medium — nothing breaks while the legacy hosts still serve D7; must land before the Images (and AV) hosts are pointed at D11
**Owner:** unassigned

## Context

[ADR 016](../adr/016-public-url-structure-single-host.md) decision 5 says the
`mandala_kmassets_sync` URL templates return to the `__BASE_URL__` token form, so documents
D11 writes to Solr name the one public host. That was never done. The module's install
default has the token form, and `KmassetDocBuilder` substitutes `__BASE_URL__`, but the
committed `drupal/config/sync/mandala_kmassets_sync.settings.yml` still hardcodes the legacy
hosts:

```
shanti_image  url_json: https://images.mandala.library.virginia.edu/api/json/__NID__
audio/video   url_json: https://av.mandala.library.virginia.edu/api/json/__NID__
```

(`url_html` and `url_ajax` likewise.) `__NID__` is the **D11** nid, so every `images-11-*`
document D11 has indexed advertises a D11 nid on a legacy host.

## Why it matters now

TX23 step d taught `mandala_legacy_redirect` to map D7 paths other than `/node/{nid}`
(`LEGACY_PATHS`; the Texts formats). D7 Images also served `/api/json/{d7nid}` on its own
host, and that path is **not** mapped, so once the Images host reaches D11 an old link
falls through to `mandala_node_api` and serves whichever D11 node has that number.
Confirmed on DDEV 2026-12-14: `Host: images.mandala.library.virginia.edu`,
`GET /api/json/130653` returned a Texts book.

The one-line fix (map `/api/json/{n}` on the `images` site to `mandala_node_api.node_json`)
cannot go in yet: on the Images host the same path currently means a D7 nid (old links)
**and** a D11 nid (what D11 itself writes to Solr). Mapping it would read every D11-written
`url_json` as a D7 nid and send it to the wrong image or a 404.

AV has no such collision: D7 AV's JSON path was `/api/v1/media/node/{nid}.json`, so on the
AV host `/api/json/{n}` is only ever D11's. Its templates still need the same switch.

## What to do (in order)

1. Change the templates in a live Drupal to the `__BASE_URL__` form (`url_json:
   __BASE_URL__/api/json/__NID__`, and the matching `url_ajax`/`url_html`; `url_html`'s path
   waits on the ADR 016 decision 2 canonical routes, which do not exist yet), export, and
   check `config:status` (config practice in `CLAUDE.md`).
2. Re-index D11's existing kmassets documents so none still names a legacy host. Note the
   committed `base_url` is the production URL for every environment (ADR 016 decision 5's
   per-environment point is not settled either).
3. Then add the `images` `/api/json/{n}` row to `LegacyHostRedirectSubscriber::LEGACY_PATHS`
   (route `mandala_node_api.node_json`, with the CORS header like Texts' `node_json`), plus
   a kernel test case.

Related: [api-json-images-jsonp-direct-calls.md](api-json-images-jsonp-direct-calls.md)
(the React app calls these `url_json` values by direct JSONP), and
[legacy-url-host-aware-redirect-mechanism.md](legacy-url-host-aware-redirect-mechanism.md)
(the redirect subscriber itself).
