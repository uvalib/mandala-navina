<?php

namespace Drupal\mandala_migrations\Plugin\migrate\source;

use Drupal\file\Plugin\migrate\source\d7\File;
use Drupal\migrate\Row;

/**
 * D7 Texts managed files that current Texts content still uses.
 *
 * Sprint 5 TX12. A file is in scope when it is:
 * - referenced by one of the `reference_fields` (the book PDF and the
 *   featured image of books, collections and subcollections), or
 * - embedded in a book's CURRENT body, as a D7 media tag
 *   (`[[{"fid":"75",...}]]`) or an `<img data-fid="441">`. TX15 part B
 *   rewrites those to D11 files through this migration's map.
 *
 * Left out on purpose: files used only by old revisions (22 PDFs, 103 body
 * images in the 2026-11-20 dump; D11 does not migrate revisions), and the 3
 * private Feeds importer files.
 *
 * NEVER KEEPS THE D7 FID. Every D7 site numbered its files from 1, and D11
 * has one file table, so a kept fid can land on another site's file entity
 * and overwrite it (issue #444: AV transcripts overwrote 9 Images featured
 * images). Fields that reference these files resolve them through
 * `migration_lookup` on this migration instead.
 *
 * FETCH URL. `files_base_url` is the live D7 site's public files directory.
 * It is configured rather than derived from D7's `file_public_path`, because
 * the dump's value (sites/texts.mandala.library.virginia.edu/files) is not
 * where the live site serves files (sites/mandala-texts.lib.virginia.edu/
 * files). The path after `public://` is encoded one segment at a time, as in
 * D7AvFile, so names with `?`, `#`, `%`, `[`, spaces or Tibetan survive.
 *
 * @code
 * source:
 *   plugin: d7_texts_file
 *   key: migrate_texts
 *   scheme: public
 *   files_base_url: 'https://texts.mandala.library.virginia.edu/sites/mandala-texts.lib.virginia.edu/files'
 *   reference_fields:
 *     - field_pdf_version
 *     - field_general_featured_image
 * @endcode
 *
 * @MigrateSource(
 *   id = "d7_texts_file",
 *   source_module = "file"
 * )
 */
class D7TextsFile extends File {

  /**
   * Fids embedded in current book bodies, computed once per instance.
   *
   * @var int[]|null
   */
  protected ?array $bodyFids = NULL;

  /**
   * {@inheritdoc}
   */
  public function query() {
    $query = parent::query();

    $fields = $this->configuration['reference_fields'] ?? [];
    if (empty($fields)) {
      throw new \RuntimeException('d7_texts_file requires a non-empty `reference_fields` list.');
    }

    $referenced = NULL;
    foreach ($fields as $field) {
      $part = $this->select('field_data_' . $field, 'r')
        ->condition('r.deleted', 0)
        ->isNotNull('r.' . $field . '_fid');
      // Only rows of nodes that still exist: D7 leaves field rows behind.
      $part->innerJoin('node', 'n', 'n.nid = r.entity_id');
      $part->condition('r.entity_type', 'node');
      $part->addField('r', $field . '_fid', 'fid');
      if ($referenced === NULL) {
        $referenced = $part;
      }
      else {
        $referenced->union($part);
      }
    }

    $in_scope = $query->orConditionGroup()
      ->condition('f.fid', $referenced, 'IN');
    $body_fids = $this->getBodyFids();
    if ($body_fids) {
      $in_scope->condition('f.fid', $body_fids, 'IN');
    }
    $query->condition($in_scope);
    return $query;
  }

  /**
   * Fids embedded in the current body of any existing book node.
   *
   * Reads `field_data_field_book_content`, as d7_texts_node does (D7 renders
   * field_data; 43 books' rows sit on revision ids missing from
   * node_revision).
   *
   * @return int[]
   *   Sorted, unique fids.
   */
  protected function getBodyFids(): array {
    if ($this->bodyFids !== NULL) {
      return $this->bodyFids;
    }
    $query = $this->select('field_data_field_book_content', 'b')
      ->fields('b', ['field_book_content_value']);
    $query->innerJoin('node', 'n', 'n.nid = b.entity_id');
    $query->condition('n.type', 'book');
    $query->condition('b.entity_type', 'node');
    $query->condition('b.deleted', 0);
    $or = $query->orConditionGroup()
      ->condition('b.field_book_content_value', '%' . $this->getDatabase()->escapeLike('[[{') . '%', 'LIKE')
      ->condition('b.field_book_content_value', '%' . $this->getDatabase()->escapeLike('data-fid') . '%', 'LIKE');
    $query->condition($or);

    $fids = [];
    foreach ($query->execute() as $record) {
      foreach (static::extractBodyFids((string) $record['field_book_content_value']) as $fid) {
        $fids[$fid] = $fid;
      }
    }
    ksort($fids);
    return $this->bodyFids = array_values($fids);
  }

  /**
   * Extracts the fids a D7 body embeds.
   *
   * Two forms: the Media module's JSON tag `[[{"fid":"75",...}]]` and the
   * rendered `<img ... data-fid="441">` that WYSIWYG left in some bodies.
   *
   * @param string $html
   *   A D7 body.
   *
   * @return int[]
   *   Fids in order of first appearance, unique.
   */
  public static function extractBodyFids(string $html): array {
    $fids = [];
    // One pattern, so fids come out in document order.
    if (preg_match_all('/\[\[\{"fid":"(\d+)"|<img\b[^>]*\bdata-fid\s*=\s*["\']?(\d+)/i', $html, $m, PREG_SET_ORDER)) {
      foreach ($m as $match) {
        $fid = (int) (($match[1] ?? '') !== '' ? $match[1] : $match[2]);
        $fids[$fid] = $fid;
      }
    }
    return array_values($fids);
  }

  /**
   * Builds the live fetch URL for a D7 `public://` URI.
   *
   * @param string $files_base_url
   *   The live site's public files directory, no trailing slash needed.
   * @param string $uri
   *   A D7 URI, e.g. `public://feature-image-book/Picture1_0.jpg`.
   *
   * @return string
   *   The absolute URL with each path segment encoded.
   */
  public static function fetchUrl(string $files_base_url, string $uri): string {
    $path = preg_replace('#^public://#', '', $uri);
    $encoded = implode('/', array_map('rawurlencode', explode('/', $path)));
    return rtrim($files_base_url, '/') . '/' . $encoded;
  }

  /**
   * {@inheritdoc}
   */
  public function prepareRow(Row $row) {
    if (parent::prepareRow($row) === FALSE) {
      return FALSE;
    }
    $base = (string) ($this->configuration['files_base_url'] ?? '');
    if ($base === '') {
      throw new \RuntimeException('d7_texts_file requires `files_base_url`.');
    }
    $uri = (string) $row->getSourceProperty('uri');
    $row->setSourceProperty('source_url', static::fetchUrl($base, $uri));
    // Each site copies into its own directory, so file_copy's replace can
    // only ever overwrite this migration's own earlier copy (issue #444).
    $row->setSourceProperty('destination_uri', preg_replace('#^public://#', 'public://texts/', $uri));
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    $fields = parent::fields();
    $fields['source_url'] = $this->t('Absolute, URL-encoded fetch URL on the live D7 site');
    $fields['destination_uri'] = $this->t('D11 URI under public://texts/');
    return $fields;
  }

}
