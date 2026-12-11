<?php

namespace Drupal\Tests\mandala_texts\Unit;

use Drupal\mandala_texts\BookPage;
use Drupal\mandala_texts\BookRenderer;
use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \Drupal\mandala_texts\BookRenderer
 * @group mandala_texts
 */
class BookRendererTest extends TestCase {

  /**
   * Depth-first; siblings by weight, then title; children follow parents.
   *
   * @covers ::order
   */
  public function testOrder(): void {
    $rows = [
      1 => ['pid' => 0, 'weight' => 0, 'depth' => 1],
      // Inserted out of order on purpose.
      5 => ['pid' => 1, 'weight' => 2, 'depth' => 2],
      3 => ['pid' => 1, 'weight' => -1, 'depth' => 2],
      4 => ['pid' => 1, 'weight' => 0, 'depth' => 2],
      2 => ['pid' => 1, 'weight' => 0, 'depth' => 2],
      6 => ['pid' => 3, 'weight' => 0, 'depth' => 3],
      // Parent 99 is not in the book: unreachable, left out as Book does.
      7 => ['pid' => 99, 'weight' => 0, 'depth' => 2],
    ];
    $titles = [1 => 'Root', 2 => 'Beta', 3 => 'Intro', 4 => 'Alpha', 5 => 'End', 6 => 'Sub', 7 => 'Stray'];
    $this->assertSame(
      [1 => 1, 3 => 2, 6 => 3, 4 => 2, 2 => 2, 5 => 2],
      BookRenderer::order($rows, $titles),
    );
  }

  /**
   * A page whose parent is not shown moves to the top level (views_tree).
   *
   * @covers ::contents
   */
  public function testContentsHiddenParent(): void {
    // Page 3 (child of hidden page 2) and page 4 (child of shown page 5).
    $toc = [
      3 => ['anchor' => '103', 'pid' => 2, 'title' => 'Orphaned'],
      5 => ['anchor' => '105', 'pid' => 1, 'title' => 'Chapter'],
      4 => ['anchor' => '104', 'pid' => 5, 'title' => 'Section <b>'],
    ];
    $this->assertSame(
      '<div id="shanti-texts-toc">'
      . '<div class="shanti-texts-toc-root"><a href="#shanti-texts-101">Root &amp; co</a></div>'
      . '<ul>'
      . '<li><a href="#shanti-texts-103" id="shanti-texts-toc-103">Orphaned</a></li>'
      . '<li><a href="#shanti-texts-105" id="shanti-texts-toc-105">Chapter</a>'
      . '<ul><li><a href="#shanti-texts-104" id="shanti-texts-toc-104">Section &lt;b&gt;</a></li></ul>'
      . '</li></ul></div>',
      BookRenderer::contents($toc, ['anchor' => '101', 'title' => 'Root & co']),
    );
  }

  /**
   * A hidden root gives no root link; an empty book gives an empty list.
   *
   * @covers ::contents
   */
  public function testContentsHiddenRoot(): void {
    $this->assertSame('<div id="shanti-texts-toc"></div>', BookRenderer::contents([], NULL));
  }

  /**
   * The book page's list: each link carries lang; controls follow the link.
   *
   * @covers ::contentsList
   */
  public function testContentsListLangAndControls(): void {
    $toc = [
      5 => ['anchor' => '105', 'pid' => 1, 'title' => 'Chapter', 'lang' => 'bo'],
      4 => ['anchor' => '104', 'pid' => 5, 'title' => 'Section', 'lang' => 'en'],
    ];
    $this->assertSame(
      '<ul><li><a lang="bo" href="#shanti-texts-105" id="shanti-texts-toc-105">Chapter</a><span>C5</span>'
      . '<ul><li><a lang="en" href="#shanti-texts-104" id="shanti-texts-toc-104">Section</a></li></ul>'
      . '</li></ul>',
      BookRenderer::contentsList($toc, [5 => '<span>C5</span>']),
    );
  }

  /**
   * D7's __x__ italics in titles; the rest stays escaped.
   *
   * @covers \Drupal\mandala_texts\BookPage::titleMarkup
   */
  public function testTitleMarkup(): void {
    $this->assertSame('A study of <em>Bon</em> &amp; more', BookPage::titleMarkup('A study of __Bon__ & more'));
    $this->assertSame('Plain &lt;b&gt;', BookPage::titleMarkup('Plain <b>'));
  }

}
