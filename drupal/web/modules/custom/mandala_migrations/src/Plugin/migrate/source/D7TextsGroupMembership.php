<?php

namespace Drupal\mandala_migrations\Plugin\migrate\source;

/**
 * D7 Texts OG memberships, less those outside their book's group set.
 *
 * d7_image_group_membership, minus each book node's og_membership rows whose
 * group is not in its book's target set (TextsBookGroupAlignment). The
 * missing memberships are added by d7_texts_book_group_alignment.
 *
 * @MigrateSource(
 *   id = "d7_texts_group_membership",
 *   source_module = "og"
 * )
 */
class D7TextsGroupMembership extends D7ImageGroupMembership {

  use TextsBookGroupAlignmentTrait;

  /**
   * {@inheritdoc}
   */
  public function query() {
    $query = parent::query();
    $drop = $this->bookGroupPlan()['drop'];
    if ($drop) {
      $query->condition('ogm.id', $drop, 'NOT IN');
    }
    return $query;
  }

}
