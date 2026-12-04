<?php

namespace Drupal\mandala_migrations\Plugin\migrate\source;

use Drupal\mandala_migrations\Texts\D7TextsBodyTransformer;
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
      $row->setSourceProperty('body_transformed', $result['pages'][$d7nid]);
      return TRUE;
    }
    if ($bid !== $this->cachedBid) {
      $this->cached = D7TextsBodyTransformer::transformBook($this->bookPages($bid))['pages'];
      $this->cachedBid = $bid;
    }
    $row->setSourceProperty('body_transformed', $this->cached[$d7nid] ?? $own);
    return TRUE;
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
