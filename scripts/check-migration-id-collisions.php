<?php

/**
 * @file
 * After-run guard for migrations (issue #444).
 *
 * Fails if any D11 entity id appears in the id maps of two or more
 * migrations that write the same entity type. That is how issue #444 was
 * found: d7_av_files and d7_images_collection_featured_image both kept D7
 * file ids, so 9 file entities were written by both and the later one won.
 *
 * Also warns (does not fail) about file migrations that left files at the
 * root of public:// or share a top-level directory with another file
 * migration. That is expected on environments migrated before the per-site
 * directory rule (DDEV, dev-0); on a fresh staging/production run it should
 * be empty.
 *
 * Read-only. Run wherever drush can reach the D11 database:
 *   ddev drush php:script scripts/check-migration-id-collisions.php
 *   drush php:script /path/to/check-migration-id-collisions.php   (staging)
 *
 * Exit code: 0 clean, 1 if a collision was found.
 *
 * Static counterpart: scripts/check-migration-file-ids.py.
 */

use Drupal\migrate\Plugin\MigrateIdMapInterface;

// Pairs of migrations that are DESIGNED to write the same entities (a
// second migration updating entities the first created). Each entry needs
// a reason. Key: entity type; value: list of [migration, migration, why].
$allowed = [
  'node' => [
    ['d7_texts_book', 'd7_texts_book_body', 'book_body fills field_book_content on the book nodes d7_texts_book created (destination overwrite_properties)'],
  ],
];

$manager = \Drupal::service('plugin.manager.migration');
$db = \Drupal::database();

$byType = [];
$group = [];
foreach ($manager->createInstances([]) as $id => $migration) {
  $dest = $migration->getDestinationConfiguration()['plugin'] ?? '';
  if (!preg_match('/^entity(?:_revision)?:(.+)$/', $dest, $m)) {
    continue;
  }
  $table = 'migrate_map_' . $id;
  if (!$db->schema()->tableExists($table)) {
    continue;
  }
  $byType[$m[1]][$id] = $table;
  $group[$id] = $migration->getPluginDefinition()['migration_group'] ?? '';
}

$failed = FALSE;
foreach ($byType as $type => $maps) {
  if (count($maps) < 2) {
    continue;
  }
  $parts = [];
  foreach ($maps as $id => $table) {
    $parts[] = "SELECT destid1 AS d, '$id' AS mig FROM {" . $table . "} WHERE destid1 IS NOT NULL AND source_row_status <> " . MigrateIdMapInterface::STATUS_IGNORED;
  }
  $sql = 'SELECT d, GROUP_CONCAT(DISTINCT mig ORDER BY mig) AS migs, COUNT(DISTINCT mig) AS n FROM (' . implode(' UNION ALL ', $parts) . ') x GROUP BY d HAVING n > 1';
  $groups = [];
  foreach ($db->query($sql) as $row) {
    $groups[$row->migs][] = $row->d;
  }
  foreach ($groups as $migs => $ids) {
    $pair = explode(',', $migs);
    foreach ($allowed[$type] ?? [] as [$a, $b]) {
      if (count($pair) === 2 && in_array($a, $pair, TRUE) && in_array($b, $pair, TRUE)) {
        continue 2;
      }
    }
    $failed = TRUE;
    $sample = implode(', ', array_slice($ids, 0, 10)) . (count($ids) > 10 ? ', ...' : '');
    echo "FAIL: $type: " . count($ids) . " id(s) written by more than one migration ($migs): $sample\n";
  }
}

// Directory layout of file migrations (warning only).
if (!empty($byType['file'])) {
  $dirs = [];
  foreach ($byType['file'] as $id => $table) {
    $sql = "SELECT CASE WHEN LOCATE('/', SUBSTRING(f.uri, LOCATE('://', f.uri) + 3)) = 0 THEN '(root)' ELSE SUBSTRING_INDEX(SUBSTRING(f.uri, LOCATE('://', f.uri) + 3), '/', 1) END AS dir, COUNT(*) AS n FROM {" . $table . "} m JOIN {file_managed} f ON f.fid = m.destid1 GROUP BY dir";
    foreach ($db->query($sql) as $row) {
      $dirs[$row->dir][$id] = (int) $row->n;
    }
  }
  foreach ($dirs as $dir => $migs) {
    if ($dir === '(root)') {
      foreach ($migs as $id => $n) {
        echo "WARN: $id: $n file(s) at the root of public:// (expected only on environments migrated before the per-site directory rule)\n";
      }
    }
    elseif (count(array_unique(array_map(fn($id) => $group[$id], array_keys($migs)))) > 1) {
      // Same-site migrations (one migration_group) may share a directory.
      echo "WARN: directory '$dir/' is shared by migrations of different sites: " . implode(', ', array_keys($migs)) . "\n";
    }
  }
}

if ($failed) {
  // Only exit on failure: drush php:script reports ANY exit() -- even
  // exit(0) -- as status 1, so the success path must fall off the end.
  exit(1);
}
echo "PASS: no D11 entity id is written by more than one migration of the same entity type\n";
