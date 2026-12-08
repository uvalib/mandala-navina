<?php

namespace Drupal\mandala_migrations\Plugin\migrate\process;

use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Waits before passing its value through unchanged.
 *
 * For migrations that fetch from a server which refuses fast requests. Put it
 * just before `file_copy`. texts.thlib.org answered 503 after two requests sent
 * back to back, and 200 to every request sent 3 seconds apart (2026-12-07),
 * so d7_texts_remote_image waits 3 seconds per row.
 *
 * @code
 * uri:
 *   -
 *     plugin: mandala_throttle
 *     seconds: 3
 *     source: [source_url, destination_uri]
 *   -
 *     plugin: file_copy
 * @endcode
 *
 * @MigrateProcessPlugin(
 *   id = "mandala_throttle",
 *   handle_multiples = TRUE
 * )
 */
class Throttle extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {
    $seconds = (float) ($this->configuration['seconds'] ?? 1);
    if ($seconds > 0) {
      usleep((int) round($seconds * 1000000));
    }
    return $value;
  }

}
