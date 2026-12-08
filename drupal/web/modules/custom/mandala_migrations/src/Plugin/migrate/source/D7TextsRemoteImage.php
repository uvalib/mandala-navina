<?php

namespace Drupal\mandala_migrations\Plugin\migrate\source;

use Drupal\migrate\Plugin\migrate\source\SqlBase;
use Drupal\migrate\Row;

/**
 * Images that D7 Texts bodies hotlink from a remote host, one row per URL.
 *
 * Sprint 5 TX15 part B. Than decided (2026-12-07) to copy the images hotlinked
 * from texts.thlib.org (an old THL server, http only, about to go) into D11
 * files, so the body transform can point at local copies. Each distinct `src`
 * of an `<img>` in a current book body whose host is in `hosts` is one row,
 * keyed by the URL exactly as the body has it (after entity decoding), which
 * is also how the transform looks it up.
 *
 * Destination: `public://texts/<directory>/<URL path>`, e.g.
 * http://texts.thlib.org/essays/c/cabezon/types-1.jpg becomes
 * public://texts/thlib/essays/c/cabezon/types-1.jpg.
 *
 * @code
 * source:
 *   plugin: d7_texts_remote_image
 *   key: migrate_texts
 *   hosts:
 *     - texts.thlib.org
 *   directory: thlib
 * @endcode
 *
 * @MigrateSource(
 *   id = "d7_texts_remote_image",
 *   source_module = "node"
 * )
 */
class D7TextsRemoteImage extends SqlBase {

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
    $hosts = $query->orConditionGroup();
    foreach ($this->hosts() as $host) {
      $hosts->condition('b.field_book_content_value', '%' . $this->getDatabase()->escapeLike($host) . '%', 'LIKE');
    }
    $query->condition($hosts);
    $query->orderBy('b.entity_id');
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  protected function initializeIterator() {
    $rows = [];
    foreach ($this->query()->execute() as $record) {
      foreach (static::extractImageUrls((string) $record['field_book_content_value'], $this->hosts()) as $url) {
        $rows[$url] ??= ['url' => $url, 'first_nid' => (int) $record['entity_id']];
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
   * The `src` of every `<img>` on one of the hosts, entity-decoded, unique.
   *
   * @param string $html
   *   A D7 body.
   * @param string[] $hosts
   *   Host names, e.g. ['texts.thlib.org'].
   *
   * @return string[]
   *   URLs in order of first appearance.
   */
  public static function extractImageUrls(string $html, array $hosts): array {
    $urls = [];
    if (!preg_match_all('/<img\b[^>]*?\bsrc\s*=\s*(["\'])(.*?)\1/is', $html, $m)) {
      return [];
    }
    foreach ($m[2] as $src) {
      $src = trim(html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
      $host = parse_url($src, PHP_URL_HOST);
      if ($host !== NULL && $host !== FALSE && in_array(strtolower($host), $hosts, TRUE)) {
        $urls[$src] = $src;
      }
    }
    return array_values($urls);
  }

  /**
   * The D11 URI a remote image is copied to.
   */
  public static function destinationUri(string $url, string $directory): string {
    $path = rawurldecode((string) parse_url($url, PHP_URL_PATH));
    return 'public://texts/' . trim($directory, '/') . '/' . ltrim($path, '/');
  }

  /**
   * {@inheritdoc}
   */
  public function prepareRow(Row $row) {
    $url = (string) $row->getSourceProperty('url');
    $directory = (string) ($this->configuration['directory'] ?? '');
    if ($directory === '') {
      throw new \RuntimeException('d7_texts_remote_image requires `directory`.');
    }
    $uri = static::destinationUri($url, $directory);
    $row->setSourceProperty('destination_uri', $uri);
    $row->setSourceProperty('filename', basename($uri));
    $row->setSourceProperty('filemime', \Drupal::service('file.mime_type.guesser')->guessMimeType($uri) ?? 'application/octet-stream');
    // The path segments of the URL are already encoded as the body has them.
    $row->setSourceProperty('source_url', $url);
    return parent::prepareRow($row);
  }

  /**
   * The configured hosts, lower-cased.
   *
   * @return string[]
   */
  protected function hosts(): array {
    $hosts = array_map('strtolower', $this->configuration['hosts'] ?? []);
    if (!$hosts) {
      throw new \RuntimeException('d7_texts_remote_image requires a non-empty `hosts` list.');
    }
    return $hosts;
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    return [
      'url' => $this->t('The image URL as the D7 body has it'),
      'first_nid' => $this->t('First D7 book node that uses it'),
      'source_url' => $this->t('Fetch URL'),
      'destination_uri' => $this->t('D11 URI under public://texts/'),
      'filename' => $this->t('File name'),
      'filemime' => $this->t('MIME type guessed from the name'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getIds() {
    return ['url' => ['type' => 'string']];
  }

}
