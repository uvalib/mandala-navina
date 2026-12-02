<?php

namespace Drupal\mandala_migrations;

/**
 * One book, one set of groups: aligns D7 Texts book pages with their book.
 *
 * A book renders as one scroll (ADR 021), so mixed access inside a book has no
 * sensible display. Each book therefore gets a single target set of
 * collection/subcollection groups, and every node in the book is made to
 * belong to exactly that set (TX7 part B; decided by Than 2026-11-16 for the
 * group-less pages and 2026-12-02 for the two other cases):
 *
 * - The target set is the root's groups.
 * - If the root has no group, but every page that has a group has the same
 *   set, the root (and any group-less page) takes that set. D7 book 62276.
 * - If neither applies, the target set is empty and the book is left as D7 has
 *   it (group-less books go to the orphan sweep, TX4).
 *
 * Against the target set, a node's missing groups are added and its other
 * groups are dropped. 2026-11-20 dump: 34 group-less pages plus page 58666
 * and root 62276 added (36 rows); page 58666's membership in its book's
 * parent collection dropped (1 row).
 *
 * Pure logic, no database: the two source plugins feed it D7 rows.
 */
final class TextsBookGroupAlignment {

  /**
   * Computes the memberships to add and the og_membership rows to drop.
   *
   * @param int[] $roots
   *   Book root nid keyed by book node nid, for every node in a book
   *   (roots map to themselves). Root is the menu-link root (p1), as in TX11.
   * @param array[] $memberships
   *   D7 og_membership rows of book nodes in collection/subcollection groups,
   *   each with keys 'id', 'etid' and 'gid'.
   *
   * @return array
   *   'add': list of ['nid' => int, 'gid' => int], sorted;
   *   'drop': sorted list of og_membership ids not in their book's set.
   */
  public static function plan(array $roots, array $memberships): array {
    $gids = [];
    foreach ($memberships as $m) {
      $gids[(int) $m['etid']][(int) $m['gid']] = (int) $m['gid'];
    }

    $books = [];
    foreach ($roots as $nid => $root) {
      $books[(int) $root][] = (int) $nid;
    }

    $target = [];
    foreach ($books as $root => $nids) {
      $target[$root] = self::targetSet($root, $nids, $gids);
    }

    $add = [];
    foreach ($roots as $nid => $root) {
      foreach ($target[(int) $root] as $gid) {
        if (!isset($gids[(int) $nid][$gid])) {
          $add[] = ['nid' => (int) $nid, 'gid' => $gid];
        }
      }
    }

    $drop = [];
    foreach ($memberships as $m) {
      $root = $roots[(int) $m['etid']] ?? NULL;
      if ($root !== NULL && $target[(int) $root] && !isset($target[(int) $root][(int) $m['gid']])) {
        $drop[] = (int) $m['id'];
      }
    }

    usort($add, fn($a, $b) => [$a['nid'], $a['gid']] <=> [$b['nid'], $b['gid']]);
    sort($drop);
    return ['add' => $add, 'drop' => $drop];
  }

  /**
   * The book's target group set, keyed and valued by gid.
   */
  private static function targetSet(int $root, array $nids, array $gids): array {
    if (!empty($gids[$root])) {
      return $gids[$root];
    }
    $sets = [];
    foreach ($nids as $nid) {
      if (!empty($gids[$nid])) {
        $set = $gids[$nid];
        ksort($set);
        $sets[implode(',', $set)] = $set;
      }
    }
    return count($sets) === 1 ? reset($sets) : [];
  }

}
