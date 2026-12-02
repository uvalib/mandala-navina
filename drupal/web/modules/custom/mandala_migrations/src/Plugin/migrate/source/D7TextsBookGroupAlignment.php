<?php

namespace Drupal\mandala_migrations\Plugin\migrate\source;

use Drupal\migrate\Plugin\migrate\source\SqlBase;

/**
 * Book-node memberships D7 lacks, so each book has one set of groups.
 *
 * One row per (book node, group) that TextsBookGroupAlignment adds: pages
 * with no group take their root's, and so on (see that class). The rows are
 * computed in PHP, so query() only satisfies SqlBase.
 *
 * @MigrateSource(
 *   id = "d7_texts_book_group_alignment",
 *   source_module = "book"
 * )
 */
class D7TextsBookGroupAlignment extends SqlBase {

  use TextsBookGroupAlignmentTrait;

  /**
   * {@inheritdoc}
   */
  public function query() {
    return $this->select('book', 'b')->fields('b', ['nid']);
  }

  /**
   * {@inheritdoc}
   */
  protected function initializeIterator() {
    return new \ArrayIterator($this->bookGroupPlan()['add']);
  }

  /**
   * {@inheritdoc}
   */
  protected function doCount() {
    return count($this->bookGroupPlan()['add']);
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    return [
      'nid' => $this->t('D7 book node nid'),
      'gid' => $this->t('D7 collection or subcollection nid it joins'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getIds() {
    return [
      'nid' => ['type' => 'integer'],
      'gid' => ['type' => 'integer'],
    ];
  }

}
