<?php

namespace Drupal\mandala_migrations\Plugin\migrate\source;

use Drupal\mandala_migrations\Texts\D7TextsBodyTransformer;
use Drupal\mandala_migrations\Texts\D7TextsMediaTransformer;
use Drupal\mandala_migrations\Texts\VisualsEmbeds;
use Drupal\migrate\Row;

/**
 * D7 Texts book bodies, transformed per book (Sprint 5 TX15).
 *
 * Each row is one D7 book node, as d7_texts_node gives it, plus
 * `body_transformed`: field_book_content after D7TextsBodyTransformer ran over
 * the node's whole book. Footnotes resolve across pages, so the transform needs
 * every page of the book in outline order; that order is read from D11's
 * {book} table (written by d7_texts_book_outline, whose normalized weights
 * make it equal to D7's), and the pages' text from D7, so a re-run always
 * starts from the D7 source and is idempotent.
 *
 * Rows are ordered by D7 book root, so one book is transformed once and kept
 * until the next book starts. A node with no outline row is transformed on its
 * own.
 *
 * Then each page goes through D7TextsMediaTransformer (TX15 part B): D7 files
 * resolve through d7_texts_file's id map, copied remote images through
 * d7_texts_remote_image's, both looked up in D11. Optional `remote_hosts`
 * names the hosts d7_texts_remote_image copies (an image on one of them that
 * was not copied is counted as unresolved and left as it is). Visuals iframes
 * become `<drupal-media>` for the remote_video items d7_texts_visuals_video
 * made (Spike 14), looked up by the video URL of the iframe's SHIVA config.
 *
 * @MigrateSource(
 *   id = "d7_texts_book_body",
 *   source_module = "node"
 * )
 */
class D7TextsBookBody extends D7TextsNode {

  /**
   * D11 book id of the cached result, and the result (D7 nid => body).
   */
  protected ?int $cachedBid = NULL;
  protected array $cached = [];

  /**
   * Lookup caches for the media pass.
   */
  protected array $filesByFid = [];
  protected ?array $remoteFiles = NULL;
  protected ?array $visualsVideos = NULL;

  /**
   * {@inheritdoc}
   */
  public function query() {
    $query = parent::query();
    // Book root first, so consecutive rows share a book.
    $query->leftJoin('book', 'tx_b', '[tx_b].[nid] = [n].[nid]');
    $query->leftJoin('menu_links', 'tx_ml', '[tx_ml].[mlid] = [tx_b].[mlid]');
    $query->orderBy('tx_ml.p1');
    $query->orderBy('n.nid');
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function prepareRow(Row $row) {
    if (parent::prepareRow($row) === FALSE) {
      return FALSE;
    }
    $d7nid = (int) $row->getSourceProperty('nid');
    $own = (string) ($row->getSourceProperty('field_book_content')[0]['value'] ?? '');

    $bid = $this->d11BookId($d7nid);
    if ($bid === NULL) {
      $result = D7TextsBodyTransformer::transformBook([$d7nid => $own]);
      $row->setSourceProperty('body_transformed', $this->media($result['pages'][$d7nid]));
      return TRUE;
    }
    if ($bid !== $this->cachedBid) {
      $this->cached = array_map([$this, 'media'], D7TextsBodyTransformer::transformBook($this->bookPages($bid))['pages']);
      $this->cachedBid = $bid;
    }
    $row->setSourceProperty('body_transformed', $this->cached[$d7nid] ?? $own);
    return TRUE;
  }

  /**
   * Runs the media pass over one page.
   */
  public function media(string $html): string {
    if (!function_exists('shanti_kmaps_admin_explorer_url')) {
      throw new \RuntimeException('d7_texts_book_body needs shanti_kmaps_admin enabled for the place links.');
    }
    $icon = \Drupal::service('file_url_generator')->generateString(
      \Drupal::service('extension.list.module')->getPath('mandala_texts') . '/images/place-icon.svg'
    );
    return D7TextsMediaTransformer::transformPage(
      $html,
      fn(int $fid) => $this->fileByFid($fid),
      fn(string $src) => $this->fileByUrl($src),
      fn(int $id) => shanti_kmaps_admin_explorer_url('places', $id),
      $icon,
      fn(string $src) => $this->visualsMedia($src),
    )['html'];
  }

  /**
   * The uuid of the remote_video item for a Visuals iframe, if migrated.
   */
  protected function visualsMedia(string $src): ?string {
    if ($this->visualsVideos === NULL) {
      $this->visualsVideos = [];
      $db = \Drupal::database();
      if ($db->schema()->tableExists('migrate_map_d7_texts_visuals_video')) {
        $this->visualsVideos = $db->query('SELECT m.sourceid1, md.uuid FROM {migrate_map_d7_texts_visuals_video} m JOIN {media} md ON md.mid = m.destid1')->fetchAllKeyed();
      }
    }
    if (!$this->visualsVideos) {
      return NULL;
    }
    $config = VisualsEmbeds::config((string) VisualsEmbeds::configPath($src));
    $url = $config ? VisualsEmbeds::videoUrl($config) : NULL;
    return $url === NULL ? NULL : ($this->visualsVideos[$url] ?? NULL);
  }

  /**
   * The D11 copy of a D7 Texts file, through d7_texts_file's id map.
   */
  protected function fileByFid(int $fid): ?array {
    if (!array_key_exists($fid, $this->filesByFid)) {
      $this->filesByFid[$fid] = $this->d11File(
        'SELECT f.uri, f.uuid, f.filemime, f.filename FROM {migrate_map_d7_texts_file} m JOIN {file_managed} f ON f.fid = m.destid1 WHERE m.sourceid1 = :s',
        [':s' => $fid]
      );
    }
    return $this->filesByFid[$fid];
  }

  /**
   * The D11 copy of a remote image, through d7_texts_remote_image's id map.
   *
   * FALSE when the image's host is not one d7_texts_remote_image copies.
   */
  protected function fileByUrl(string $src): array|null|false {
    $host = strtolower((string) parse_url($src, PHP_URL_HOST));
    if (!in_array($host, array_map('strtolower', $this->configuration['remote_hosts'] ?? []), TRUE)) {
      return FALSE;
    }
    if ($this->remoteFiles === NULL) {
      $this->remoteFiles = [];
      $db = \Drupal::database();
      if ($db->schema()->tableExists('migrate_map_d7_texts_remote_image')) {
        foreach ($db->query('SELECT m.sourceid1 AS src, f.uri, f.uuid, f.filemime, f.filename FROM {migrate_map_d7_texts_remote_image} m JOIN {file_managed} f ON f.fid = m.destid1') as $r) {
          $this->remoteFiles[$r->src] = $this->fileRecord($r);
        }
      }
    }
    return $this->remoteFiles[$src] ?? NULL;
  }

  /**
   * One file row from D11, as the media pass wants it.
   */
  protected function d11File(string $sql, array $args): ?array {
    $db = \Drupal::database();
    if (!$db->schema()->tableExists('migrate_map_d7_texts_file')) {
      return NULL;
    }
    $r = $db->query($sql, $args)->fetchObject();
    return $r ? $this->fileRecord($r) : NULL;
  }

  /**
   * Url, uuid, mime and filename of a file row.
   */
  protected function fileRecord(object $r): array {
    return [
      'url' => \Drupal::service('file_url_generator')->generateString($r->uri),
      'uuid' => $r->uuid,
      'mime' => $r->filemime,
      'filename' => $r->filename,
    ];
  }

  /**
   * The D11 book id of a D7 node, through d7_texts_book's id map.
   */
  protected function d11BookId(int $d7nid): ?int {
    $bid = \Drupal::database()->query(
      'SELECT b.bid FROM {migrate_map_d7_texts_book} m JOIN {book} b ON b.nid = m.destid1 WHERE m.sourceid1 = :s',
      [':s' => $d7nid]
    )->fetchField();
    return $bid === FALSE ? NULL : (int) $bid;
  }

  /**
   * A book's pages in outline order: D7 nid => D7 field_book_content.
   *
   * Order is Book's own: by parent, then 50000 + weight, title, nid (the key
   * WholeBookController used in Spike 13). Pages with no D7 counterpart (made
   * in D11 by the splitter) are left out.
   */
  public function bookPages(int $bid): array {
    $rows = \Drupal::database()->query(
      'SELECT b.nid, b.pid, b.weight, n.title, m.sourceid1 AS d7
       FROM {book} b
       JOIN {node_field_data} n ON n.nid = b.nid
       LEFT JOIN {migrate_map_d7_texts_book} m ON m.destid1 = b.nid
       WHERE b.bid = :b',
      [':b' => $bid]
    )->fetchAllAssoc('nid');
    $children = [];
    foreach ($rows as $nid => $r) {
      $children[(int) $r->pid][sprintf('%06d', 50000 + (int) $r->weight) . ' ' . $r->title . ' ' . sprintf('%010d', $nid)] = (int) $nid;
    }
    $ordered = [];
    $walk = function (int $pid) use (&$walk, &$children, &$ordered, $rows) {
      if (empty($children[$pid])) {
        return;
      }
      ksort($children[$pid], SORT_STRING);
      foreach ($children[$pid] as $nid) {
        if ($rows[$nid]->d7) {
          $ordered[] = (int) $rows[$nid]->d7;
        }
        $walk($nid);
      }
    };
    $walk(0);
    if (!$ordered) {
      return [];
    }

    $texts = $this->select('field_data_field_book_content', 'c')
      ->fields('c', ['entity_id', 'field_book_content_value'])
      ->condition('c.entity_type', 'node')
      ->condition('c.entity_id', $ordered, 'IN')
      ->condition('c.deleted', 0)
      ->condition('c.delta', 0)
      ->execute()
      ->fetchAllKeyed();
    $pages = [];
    foreach ($ordered as $d7) {
      $pages[$d7] = (string) ($texts[$d7] ?? '');
    }
    return $pages;
  }

}
