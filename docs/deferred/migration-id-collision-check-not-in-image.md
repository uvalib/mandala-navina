# ADR 022's after-run collision check can't run inside the deployed container

**Category:** migration-general, infrastructure-deploy
**Raised during:** Session 2026-12-08 (Yuji, Than, Xiaoming), repairing issue #444 on dev-0
**Issue:** #451
**Priority:** Medium; needed before the staging full migration, whose verification ADR 022 says includes this check
**Owner:** n/a (resolved)
**Resolved:** 2026-12-08 -- option 1, `drush mandala:migration-id-collisions` (Than)

## Observation

[ADR 022](../adr/022-migrations-assign-new-ids-and-per-site-file-directories.md) adds an
after-run guard, `scripts/check-migration-id-collisions.php`, run with
`drush php:script`. It fails if any D11 entity id appears in two migrations' id maps for
the same entity type. That works on DDEV, where the repo is mounted. On dev-0 (and staging
and production), `.dockerignore` keeps `scripts/` out of the Drupal image on purpose, so
the file isn't there to run. For the issue #444 repair on dev-0, equivalent `drush sqlq`
queries were run by hand instead.

## Options

1. **Move it into the image as a drush command** in `mandala_migrations` (e.g.
   `drush mandala:migration-id-collisions`). It then ships with every deploy, the staging
   verification can call it directly, and it stays in the code next to the migrations it
   checks. Likely the simplest.
2. **Run it from outside the container:** pipe the script in over SSH
   (`docker exec -i … drush php:script -`, if drush accepts stdin) or `docker cp` it in
   first. This needs no code change, but it's easy to forget and depends on how each
   environment is reached.

Either way, keep its allowlist (`d7_texts_book` / `d7_texts_book_body`) and its exit
codes. `drush php:script` reports any `exit()`, even `exit(0)`, as status 1, so the
script exits only on failure. A drush command would return its status normally.

## Notes

- On dev-0, `drush sqlq` also needs `--extra=--skip-ssl-verify-server-cert` (RDS
  certificate). A drush command uses Drupal's own connection, so it avoids that problem.

## Resolved 2026-12-08

Option 1, chosen by Than: the check is now the drush command
**`drush mandala:migration-id-collisions`**
(`mandala_migrations/src/Drush/Commands/MigrationIdCollisionCommands.php`), and
`scripts/check-migration-id-collisions.php` is removed. Same logic, allowlist and output.
It returns 0 when clean and 1 on a collision; tested on DDEV against the clean DB and an
injected collision. It ships with every deploy, so it runs as-is on dev-0, staging and
production, through Drupal's own connection (no `sqlq` certificate problem).

ADR 022 (immutable) still names the script. Where ADR 022 says
`scripts/check-migration-id-collisions.php` (`drush php:script`), read
`drush mandala:migration-id-collisions`.
