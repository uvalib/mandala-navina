<?php

namespace Drupal\Tests\mandala_texts\Unit;

use Drupal\mandala_texts\NotesList;
use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \Drupal\mandala_texts\NotesList
 * @group mandala_texts
 */
class NotesListTest extends TestCase {

  /**
   * Builds with a marker filter, to show every text goes through it.
   */
  protected function build(string $html): string {
    return NotesList::build($html, 'd11-7', fn(string $t) => "[$t]");
  }

  /**
   * Auto numbers in document order; one item per citation, same text too.
   *
   * @covers ::build
   */
  public function testAutoNumbering(): void {
    $out = $this->build('<p>A<footnotes data-value="" data-text="First &lt;em&gt;note&lt;/em&gt;"></footnotes> B<footnotes data-value="" data-text="Ibid."></footnotes></p><p>C<footnotes data-value="" data-text="Ibid."></footnotes></p>');
    $this->assertSame(
      '<ul class="footnotes tx-fn-list">'
      . '<li class="footnotes__item-wrapper tx-fn-note" id="txn-d11-7-1"><span class="footnotes__item-backlinks"><a class="footnotes__item-backlink tx-fn-backlink" href="#txc-d11-7-1">1</a></span> <span class="footnotes__item-text">[First <em>note</em>]</span></li>'
      . '<li class="footnotes__item-wrapper tx-fn-note" id="txn-d11-7-2"><span class="footnotes__item-backlinks"><a class="footnotes__item-backlink tx-fn-backlink" href="#txc-d11-7-2">2</a></span> <span class="footnotes__item-text">[Ibid.]</span></li>'
      . '<li class="footnotes__item-wrapper tx-fn-note" id="txn-d11-7-3"><span class="footnotes__item-backlinks"><a class="footnotes__item-backlink tx-fn-backlink" href="#txc-d11-7-3">3</a></span> <span class="footnotes__item-text">[Ibid.]</span></li>'
      . '</ul>',
      $out
    );
  }

  /**
   * Explicit values are kept, and auto numbers continue after a numeric one,
   * as the Footnotes filter numbers the citations.
   *
   * @covers ::build
   */
  public function testExplicitValues(): void {
    $out = $this->build('<p><footnotes data-value="5" data-text="x"></footnotes><footnotes data-value="" data-text="y"></footnotes><footnotes data-value="a" data-text="z"></footnotes></p>');
    preg_match_all('/tx-fn-backlink" href="[^"]*">([^<]*)</', $out, $m);
    $this->assertSame(['5', '6', 'a'], $m[1]);
  }

  /**
   * Text inside the tag (no data-text) is used, as the Footnotes filter does.
   *
   * @covers ::build
   */
  public function testInnerText(): void {
    $this->assertStringContainsString('[Test <b>reference</b>]', $this->build('<p><footnotes data-value="">Test <b>reference</b></footnotes></p>'));
  }

  /**
   * No citations, no list.
   *
   * @covers ::build
   */
  public function testNone(): void {
    $this->assertSame('', $this->build('<p>No notes here.</p>'));
  }

}
