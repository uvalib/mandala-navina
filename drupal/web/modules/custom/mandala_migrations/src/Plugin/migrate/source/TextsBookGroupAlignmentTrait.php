<?php

namespace Drupal\mandala_migrations\Plugin\migrate\source;

use Drupal\mandala_migrations\TextsBookGroupAlignment;

/**
 * Loads the D7 rows for TextsBookGroupAlignment and caches its plan.
 *
 * For SqlBase sources on the D7 Texts database.
 */
trait TextsBookGroupAlignmentTrait {

  /**
   * The alignment plan, built on first use.
   */
  protected ?array $bookGroupPlan = NULL;

  /**
   * Returns TextsBookGroupAlignment::plan() for the D7 source.
   */
  protected function bookGroupPlan(): array {
    if ($this->bookGroupPlan !== NULL) {
      return $this->bookGroupPlan;
    }

    // Book root = node of the menu link's root (p1), as in D7TextsBookOutline.
    $query = $this->select('book', 'b');
    $query->join('menu_links', 'ml', '[ml].[mlid] = [b].[mlid]');
    $query->join('book', 'root', '[root].[mlid] = [ml].[p1]');
    $query->addField('b', 'nid');
    $query->addField('root', 'nid', 'root_nid');
    $roots = $query->execute()->fetchAllKeyed();

    $query = $this->select('og_membership', 'ogm')
      ->fields('ogm', ['id', 'etid', 'gid'])
      ->condition('ogm.entity_type', 'node')
      ->condition('ogm.group_type', 'node');
    $query->join('node', 'member', '[member].[nid] = [ogm].[etid]');
    $query->condition('member.type', 'book');
    $query->join('node', 'grp', '[grp].[nid] = [ogm].[gid]');
    $query->condition('grp.type', ['collection', 'subcollection'], 'IN');
    $memberships = $query->execute()->fetchAll(\PDO::FETCH_ASSOC);

    return $this->bookGroupPlan = TextsBookGroupAlignment::plan($roots, $memberships);
  }

}
