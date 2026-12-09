<?php

namespace Drupal\mandala_migrations\Plugin\migrate\source;

use Drupal\mandala_migrations\Texts\VisualsEmbeds;
use Drupal\media\OEmbed\ResourceException;
use Drupal\migrate\Plugin\MigrateIdMapInterface;
use Drupal\migrate\Plugin\MigrationInterface;
use Drupal\migrate\Plugin\migrate\source\SqlBase;
use Drupal\migrate\Row;

/**
 * Videos that D7 Texts bodies embed through Visuals, one row per video.
 *
 * Spike 14. Visuals is retired, so each SHIVA video embedded in a current book
 * body becomes a D11 remote_video media item (Than, 2026-12-08), which the
 * body migration places with `<drupal-media>`. Rows are keyed by the video's
 * canonical URL (VisualsEmbeds::videoUrl), so a video several configs point
 * at is one media item.
 *
 * Building the rows fetches each distinct SHIVA config once (VisualsEmbeds
 * keeps them), so the first run needs Visuals up. A config that is not a
 * YouTube or Vimeo video gives no row. A video whose provider no longer
 * resolves it (deleted, or embedding turned off) is ignored with a message:
 * its iframe stays as D7 has it and the body migration counts it.
 *
 * @code
 * source:
 *   plugin: d7_texts_visuals_video
 *   key: migrate_texts
 * @endcode
 *
 * @MigrateSource(
 *   id = "d7_texts_visuals_video",
 *   source_module = "node"
 * )
 */
class D7TextsVisualsVideo extends SqlBase {

  /**
   * {@inheritdoc}
   */
  public function query() {
    $query = $this->select('field_data_field_book_content', 'b')
      ->fields('b', ['entity_id', 'field_book_content_value']);
    $query->innerJoin('node', 'n', 'n.nid = b.entity_id');
    $query->condition('n.type', 'book');
    $query->condition('b.entity_type', 'node');
    $query->condition('b.deleted', 0);
    $query->condition('b.field_book_content_value', '%go.htm?m=%', 'LIKE');
    $query->orderBy('b.entity_id');
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  protected function initializeIterator() {
    $rows = [];
    foreach ($this->query()->execute() as $record) {
      foreach (VisualsEmbeds::iframeSrcs((string) $record['field_book_content_value']) as $src) {
        $path = VisualsEmbeds::configPath($src);
        $config = VisualsEmbeds::config($path);
        $url = $config ? VisualsEmbeds::videoUrl($config) : NULL;
        if ($url === NULL) {
          continue;
        }
        $rows[$url] ??= [
          'url' => $url,
          'first_nid' => (int) $record['entity_id'],
          'config_id' => (int) preg_replace('/\D.*$/', '', substr($path, strlen('data/json/'))),
        ];
      }
    }
    return new \ArrayIterator(array_values($rows));
  }

  /**
   * {@inheritdoc}
   */
  public function count($refresh = FALSE): int {
    return iterator_count($this->initializeIterator());
  }

  /**
   * {@inheritdoc}
   */
  public function prepareRow(Row $row) {
    $url = (string) $row->getSourceProperty('url');
    try {
      $resource_url = \Drupal::service('media.oembed.url_resolver')->getResourceUrl($url);
      \Drupal::service('media.oembed.resource_fetcher')->fetchResource($resource_url);
    }
    catch (ResourceException $e) {
      // A source plugin cannot throw MigrateSkipRowException here (only the
      // hooks parent::prepareRow() runs are guarded), so record the skip the
      // way the executable would: ignored, with a message.
      $this->idMap->saveIdMapping($row, [], MigrateIdMapInterface::STATUS_IGNORED);
      $this->idMap->saveMessage($row->getSourceIdValues(), sprintf('Visuals config %d: %s no longer resolves (%s); its iframe stays as D7 has it.', $row->getSourceProperty('config_id'), $url, $e->getMessage()), MigrationInterface::MESSAGE_INFORMATIONAL);
      return FALSE;
    }
    return parent::prepareRow($row);
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    return [
      'url' => $this->t('Canonical YouTube or Vimeo URL'),
      'first_nid' => $this->t('First D7 book node that embeds it'),
      'config_id' => $this->t('First SHIVA config id that plays it'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getIds() {
    return ['url' => ['type' => 'string']];
  }

}
