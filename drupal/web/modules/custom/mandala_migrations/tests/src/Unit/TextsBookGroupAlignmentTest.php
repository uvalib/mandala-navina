<?php

namespace Drupal\Tests\mandala_migrations\Unit;

use Drupal\mandala_migrations\TextsBookGroupAlignment;
use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \Drupal\mandala_migrations\TextsBookGroupAlignment
 * @group mandala_migrations
 */
class TextsBookGroupAlignmentTest extends TestCase {

  /**
   * One book per D7 case on the 2026-11-20 dump, plus the no-op cases.
   */
  public function testPlan(): void {
    $roots = [
      // Aligned book: nothing to do.
      10 => 10, 11 => 10,
      // Group-less page under a grouped root (the 34).
      20 => 20, 21 => 20, 22 => 20,
      // Page in another group than its root (58666 in its book's parent).
      30 => 30, 31 => 30, 32 => 30,
      // Group-less root, pages agree on one group (62276).
      40 => 40, 41 => 40, 42 => 40,
      // Group-less root, pages disagree: left for the sweep.
      50 => 50, 51 => 50, 52 => 50,
      // Group-less book: left for the sweep.
      60 => 60, 61 => 60,
    ];
    $memberships = [
      ['id' => 1, 'etid' => 10, 'gid' => 100],
      ['id' => 2, 'etid' => 11, 'gid' => 100],
      ['id' => 3, 'etid' => 20, 'gid' => 200],
      ['id' => 4, 'etid' => 21, 'gid' => 200],
      ['id' => 5, 'etid' => 30, 'gid' => 301],
      ['id' => 6, 'etid' => 31, 'gid' => 300],
      ['id' => 7, 'etid' => 32, 'gid' => 301],
      ['id' => 8, 'etid' => 41, 'gid' => 400],
      ['id' => 9, 'etid' => 42, 'gid' => 400],
      ['id' => 10, 'etid' => 51, 'gid' => 500],
      ['id' => 11, 'etid' => 52, 'gid' => 501],
    ];

    $plan = TextsBookGroupAlignment::plan($roots, $memberships);

    $this->assertSame([
      ['nid' => 22, 'gid' => 200],
      ['nid' => 31, 'gid' => 301],
      ['nid' => 40, 'gid' => 400],
    ], $plan['add']);
    $this->assertSame([6], $plan['drop']);
  }

  /**
   * A root in two groups: every page gets both, extra groups are dropped.
   */
  public function testMultiGroupRoot(): void {
    $plan = TextsBookGroupAlignment::plan(
      [1 => 1, 2 => 1],
      [
        ['id' => 1, 'etid' => 1, 'gid' => 10],
        ['id' => 2, 'etid' => 1, 'gid' => 11],
        ['id' => 3, 'etid' => 2, 'gid' => 11],
        ['id' => 4, 'etid' => 2, 'gid' => 12],
      ],
    );
    $this->assertSame([['nid' => 2, 'gid' => 10]], $plan['add']);
    $this->assertSame([4], $plan['drop']);
  }

}
