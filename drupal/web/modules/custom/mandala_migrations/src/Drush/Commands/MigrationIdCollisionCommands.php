<?php

declare(strict_types=1);

namespace Drupal\mandala_migrations\Drush\Commands;

use Drupal\Core\Database\Connection;
use Drupal\migrate\Plugin\MigrationPluginManagerInterface;
use Drupal\migrate\Plugin\MigrateIdMapInterface;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * After-run guard for migrations (ADR 022, issues #444 and #451).
 *
 * Fails if any D11 entity id appears in the id maps of two or more
 * migrations that write the same entity type. That is how issue #444 was
 * found: d7_av_files and d7_images_collection_featured_image both kept D7
 * file ids, so 9 file entities were written by both and the later one won.
 *
 * Also warns (never fails) about file migrations that left files at the
 * root of public://, or that share a top-level directory with a file
 * migration of a different site (migration_group). Root-level files are
 * expected on environments migrated before ADR 022 (DDEV, dev-0); on a
 * fresh staging/production run the warnings should be empty.
 *
 * A drush command rather than a script because the deployed image leaves
 * out scripts/ (.dockerignore), and because it uses Drupal's own database
 * connection, which avoids `drush sqlq`'s RDS certificate error on dev-0.
 * Read-only. Static counterpart: scripts/check-migration-file-ids.py.
 */
final class MigrationIdCollisionCommands extends DrushCommands {

  use AutowireTrait;

  /**
   * Migration pairs DESIGNED to write the same entities.
   *
   * A second migration that updates entities the first one created. Keyed
   * by entity type; each entry is [migration, migration, reason].
   */
  private const ALLOWED = [
    'node' => [
      [
        'd7_texts_book',
        'd7_texts_book_body',
        'book_body fills field_book_content on the book nodes d7_texts_book created (destination overwrite_properties)',
      ],
    ],
  ];

  public function __construct(
    #[Autowire(service: 'plugin.manager.migration')]
    private readonly MigrationPluginManagerInterface $migrationManager,
    #[Autowire(service: 'database')]
    private readonly Connection $database,
  ) {
    parent::__construct();
  }

  /**
   * Checks every entity-destination migration's id map for shared ids.
   *
   * @return int
   *   Exit status: 0 if clean, 1 if a collision was found.
   */
  #[CLI\Command(name: 'mandala:migration-id-collisions')]
  #[CLI\Usage(name: 'drush mandala:migration-id-collisions', description: 'Fail (exit 1) if any D11 entity id was written by more than one migration of the same entity type; warn about file-directory layout.')]
  public function check(): int {
    $byType = [];
    $group = [];
    foreach ($this->migrationManager->createInstances([]) as $id => $migration) {
      $dest = $migration->getDestinationConfiguration()['plugin'] ?? '';
      if (!preg_match('/^entity(?:_revision)?:(.+)$/', $dest, $m)) {
        continue;
      }
      $table = 'migrate_map_' . $id;
      if (!$this->database->schema()->tableExists($table)) {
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
      foreach ($this->database->query($sql) as $row) {
        $groups[$row->migs][] = $row->d;
      }
      foreach ($groups as $migs => $ids) {
        if ($this->isAllowed($type, explode(',', $migs))) {
          continue;
        }
        $failed = TRUE;
        $sample = implode(', ', array_slice($ids, 0, 10)) . (count($ids) > 10 ? ', ...' : '');
        $this->io()->writeln("FAIL: $type: " . count($ids) . " id(s) written by more than one migration ($migs): $sample");
      }
    }

    foreach ($this->fileDirectoryWarnings($byType['file'] ?? [], $group) as $warning) {
      $this->io()->writeln("WARN: $warning");
    }

    if ($failed) {
      return self::EXIT_FAILURE;
    }
    $this->io()->writeln('PASS: no D11 entity id is written by more than one migration of the same entity type');
    return self::EXIT_SUCCESS;
  }

  /**
   * Whether a set of migrations sharing ids is an allowlisted updater pair.
   */
  private function isAllowed(string $type, array $migrations): bool {
    if (count($migrations) !== 2) {
      return FALSE;
    }
    foreach (self::ALLOWED[$type] ?? [] as [$a, $b]) {
      if (in_array($a, $migrations, TRUE) && in_array($b, $migrations, TRUE)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Root-level files, and top-level directories shared across sites.
   *
   * @param array<string, string> $maps
   *   File migration id => its map table.
   * @param array<string, string> $group
   *   Migration id => migration_group.
   *
   * @return string[]
   *   Warning lines.
   */
  private function fileDirectoryWarnings(array $maps, array $group): array {
    $dirs = [];
    foreach ($maps as $id => $table) {
      $sql = "SELECT CASE WHEN LOCATE('/', SUBSTRING(f.uri, LOCATE('://', f.uri) + 3)) = 0 THEN '(root)' ELSE SUBSTRING_INDEX(SUBSTRING(f.uri, LOCATE('://', f.uri) + 3), '/', 1) END AS dir, COUNT(*) AS n FROM {" . $table . "} m JOIN {file_managed} f ON f.fid = m.destid1 GROUP BY dir";
      foreach ($this->database->query($sql) as $row) {
        $dirs[$row->dir][$id] = (int) $row->n;
      }
    }
    $warnings = [];
    foreach ($dirs as $dir => $migs) {
      if ($dir === '(root)') {
        foreach ($migs as $id => $n) {
          $warnings[] = "$id: $n file(s) at the root of public:// (expected only on environments migrated before ADR 022)";
        }
      }
      elseif (count(array_unique(array_map(fn($id) => $group[$id], array_keys($migs)))) > 1) {
        $warnings[] = "directory '$dir/' is shared by migrations of different sites: " . implode(', ', array_keys($migs));
      }
    }
    return $warnings;
  }

}
