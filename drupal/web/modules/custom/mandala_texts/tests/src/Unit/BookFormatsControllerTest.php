<?php

namespace Drupal\Tests\mandala_texts\Unit;

use Drupal\mandala_texts\Controller\BookFormatsController;
use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \Drupal\mandala_texts\Controller\BookFormatsController
 * @group mandala_texts
 */
class BookFormatsControllerTest extends TestCase {

  /**
   * D7's raw text: whitespace runs collapse, tags go, words stay apart.
   *
   * @covers ::rawText
   */
  public function testRawText(): void {
    $html = "\n<div class=\"t\">Title</div>\n<div class=\"c\"><p>One  <b>two</b></p>\n\n\n<p>three</p></div>\n<div>Next</div>\n";
    $this->assertSame("Title\nOne two three\nNext", BookFormatsController::rawText($html));
  }

  /**
   * PubReader sections nest by depth and all close.
   *
   * @covers ::nesting
   */
  public function testNesting(): void {
    // 1 > (2 > 3 > 4), (5), 6 at depth 1 again.
    $depths = [1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 2, 6 => 1];
    [$before, $end] = BookFormatsController::nesting($depths);
    $this->assertSame([1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 3, 6 => 2], $before);
    $this->assertSame(1, $end);
    // Every section opened is closed exactly once.
    $this->assertSame(count($depths), array_sum($before) + $end);
  }

  /**
   * A shallower page after a hidden parent's child still balances.
   *
   * @covers ::nesting
   */
  public function testNestingWithGap(): void {
    // Page at depth 3 whose depth-2 parent is hidden.
    [$before, $end] = BookFormatsController::nesting([1 => 1, 3 => 3, 4 => 2]);
    $this->assertSame([1 => 0, 3 => 0, 4 => 1], $before);
    $this->assertSame(2, $end);
  }

}
