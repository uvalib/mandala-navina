<?php

namespace Drupal\Tests\mandala_migrations\Unit;

use Drupal\Component\Utility\Html;
use Drupal\mandala_migrations\Texts\D7TextsBodyTransformer;
use Drupal\Tests\UnitTestCase;

/**
 * @coversDefaultClass \Drupal\mandala_migrations\Texts\D7TextsBodyTransformer
 * @group mandala_migrations
 */
class D7TextsBodyTransformerTest extends UnitTestCase {

  /**
   * Citations of a page: [citation id, note id, data-value, data-text].
   *
   * The stored tag carries only data-value and data-text; the ids come from
   * the transformer's 'links' (what the page script must reproduce).
   */
  protected function cites(array $result, int $nid): array {
    $xp = new \DOMXPath(Html::load($result['pages'][$nid]));
    $out = [];
    foreach ($xp->query('//footnotes') as $i => $fn) {
      $names = array_map(fn($attr) => $attr->name, iterator_to_array($fn->attributes));
      sort($names);
      $this->assertSame(['data-text', 'data-value'], $names, 'Only the attributes CKEditor 5 keeps.');
      $this->assertNotSame('span', $fn->parentNode->nodeName, 'No wrapper around the citation: CKEditor 5 would drop it.');
      [$cid, $nid2] = $result['links'][$nid][$i];
      $out[] = [$cid, $nid2, $fn->getAttribute('data-value'), $fn->getAttribute('data-text')];
    }
    return $out;
  }

  /**
   * Notes of a page: note id => back-link href (NULL when uncited).
   */
  protected function notes(string $html): array {
    $xp = new \DOMXPath(Html::load($html));
    $out = [];
    foreach ($xp->query('//*[contains(concat(" ", @class, " "), " tx-fn-note ")]') as $el) {
      $back = $xp->query('.//*[@class="tx-fn-backlink"]', $el)->item(0);
      $out[$el->getAttribute('id')] = $back && $back->hasAttribute('href') ? $back->getAttribute('href') : NULL;
    }
    return $out;
  }

  public function testD7SchemeAcrossPages(): void {
    $r = D7TextsBodyTransformer::transformBook([
      10 => '<p>Text<a href="#n1" name="nb1" class="note">1</a> more<a href="#n2" name="nb2" class="note">2</a>.</p>',
      11 => '<hr class="footnote-divider"/><div class="footnote"><a name="n1"></a><a href="#nb1" class="note">[1]</a> First note.</div>'
        . '<div class="footnote"><a name="n2"></a><a href="#nb2" class="note">[2]</a> Second <i>note</i>.</div>',
    ]);
    $this->assertSame([
      ['txc-10-1', 'txn-11-1', '1', 'First note.'],
      ['txc-10-2', 'txn-11-2', '2', 'Second <i>note</i>.'],
    ], $this->cites($r, 10));
    $this->assertSame(['txn-11-1' => '#txc-10-1', 'txn-11-2' => '#txc-10-2'], $this->notes($r['pages'][11]));
    $this->assertSame(['citations' => 2, 'resolved' => 2, 'unresolved' => 0, 'definitions' => 0, 'uncited' => 0], $r['stats'][10]);
  }

  /**
   * Anthology chapters restart numbering: resolve forward, not book-wide.
   */
  public function testPerChapterResolution(): void {
    $note = fn(string $k, string $t) => '<div class="footnote"><a name="n' . $k . '"></a><a href="#nb' . $k . '">[' . $k . ']</a> ' . $t . '</div>';
    $r = D7TextsBodyTransformer::transformBook([
      1 => '<p>A<a href="#n1" name="nb1">1</a></p>',
      2 => $note('1', 'Chapter one note.'),
      3 => '<p>B<a href="#n1" name="nb1">1</a></p>',
      4 => $note('1', 'Chapter two note.'),
    ]);
    $this->assertSame('txn-2-1', $this->cites($r, 1)[0][1]);
    $this->assertSame('txn-4-1', $this->cites($r, 3)[0][1]);
    $this->assertSame('Chapter two note.', $this->cites($r, 3)[0][3]);
  }

  /**
   * <a name="nN"/> is not self-closing in HTML: the text lands inside it.
   */
  public function testOpenDefinitionAnchorKeepsText(): void {
    $r = D7TextsBodyTransformer::transformBook([
      1 => '<p>A<a href="#n7" name="nb7">7</a></p><div class="footnote"><a name="n7"/><a href="#nb7">[7]</a> Kept text.</div>',
    ]);
    $this->assertSame('Kept text.', $this->cites($r, 1)[0][3]);
    $this->assertStringContainsString('Kept text.', $r['pages'][1]);
  }

  public function testStringKeys(): void {
    $r = D7TextsBodyTransformer::transformBook([
      1 => '<p>A<a href="#n-b7-1" name="nb-b7-1">1</a></p><div class="footnote"><a name="n-b7-1"></a><a href="#nb-b7-1">[1]</a> Prefixed.</div>',
    ]);
    $this->assertSame([['txc-1-b7-1', 'txn-1-b7-1', '1', 'Prefixed.']], $this->cites($r, 1));
  }

  public function testWordScheme(): void {
    $r = D7TextsBodyTransformer::transformBook([
      5 => '<p>Claim.<a href="#_ftn1" name="_ftnref1" title="">[1]</a> End<a href="#_edn1" name="_ednref1">[i]</a>.</p>',
      6 => '<div><hr align="left" size="1" width="33%" /><div id="ftn1"><p><a href="#_ftnref1" name="_ftn1" title="">[1]</a> Word note.</p></div>'
        . '<div id="edn1"><p><a href="#_ednref1" name="_edn1">[i]</a> Endnote.</p></div></div>',
    ]);
    $this->assertSame([
      ['txc-5-ftn1', 'txn-6-ftn1', '1', '<p>Word note.</p>'],
      ['txc-5-edn1', 'txn-6-edn1', 'i', '<p>Endnote.</p>'],
    ], $this->cites($r, 5));
    $this->assertSame(['txn-6-ftn1' => '#txc-5-ftn1', 'txn-6-edn1' => '#txc-5-edn1'], $this->notes($r['pages'][6]));
  }

  public function testLibreOfficeSchemeDropsWrappingSup(): void {
    $r = D7TextsBodyTransformer::transformBook([
      1 => '<p>Tengyur.<sup><a class="sdfootnoteanc" href="#sdfootnote1sym" name="sdfootnote1anc">1</a></sup> Next.</p>'
        . '<div id="sdfootnote1"><p><a class="sdfootnotesym" href="#sdfootnote1anc" name="sdfootnote1sym">1</a>Rough count.</p></div>',
    ]);
    $this->assertSame([['txc-1-sdfootnote1', 'txn-1-sdfootnote1', '1', '<p>Rough count.</p>']], $this->cites($r, 1));
    $this->assertStringNotContainsString('<sup>', $r['pages'][1]);
  }

  public function testUnresolvedCitationLeftAsIs(): void {
    $html = '<p>A<a href="#n3" name="nb3" class="note">3</a></p>';
    $r = D7TextsBodyTransformer::transformBook([1 => $html]);
    $this->assertSame([], $this->cites($r, 1));
    $this->assertStringContainsString('name="nb3"', $r['pages'][1]);
    $this->assertSame(1, $r['stats'][1]['unresolved']);
  }

  public function testUncitedDefinitionGetsIdWithoutBacklink(): void {
    $r = D7TextsBodyTransformer::transformBook([
      1 => '<div class="footnote"><a name="n253"></a><a href="#nb253">[253]</a> Introduction.</div>',
    ]);
    $this->assertSame(['txn-1-253' => NULL], $this->notes($r['pages'][1]));
    $this->assertSame(1, $r['stats'][1]['uncited']);
  }

  public function testRepeatedKeyOnOnePageGetsUniqueIds(): void {
    $r = D7TextsBodyTransformer::transformBook([
      1 => '<p>A<a href="#_ftn1" name="_ftnref1">[1]</a></p><div id="ftn1"><p><a href="#_ftnref1" name="_ftn1">[1]</a> One.</p></div>',
      2 => '<p>B<a href="#_ftn1" name="_ftnref1">[1]</a> C<a href="#_ftn1">[1]</a></p><div id="ftn1"><p><a href="#_ftnref1" name="_ftn1">[1]</a> Two.</p></div>',
    ]);
    $this->assertSame(['txc-2-ftn1', 'txc-2-ftn1-2'], array_column($this->cites($r, 2), 0));
    $this->assertSame(['txn-2-ftn1', 'txn-2-ftn1'], array_column($this->cites($r, 2), 1));
  }

  /**
   * Word endnotes stored with unclosed divs nest inside each other.
   */
  public function testNestedEndnotesKeepOwnText(): void {
    $r = D7TextsBodyTransformer::transformBook([
      1 => '<p>A<a href="#_edn1" name="_ednref1">[i]</a> B<a href="#_edn2" name="_ednref2">[ii]</a></p>'
        . '<p><div class="endnote" id="edn1"><a href="#_ednref1" name="_edn1">[i]</a> First.</p>'
        . '<p><div class="endnote" id="edn2"><a href="#_ednref2" name="_edn2">[ii]</a> Second.</p>',
    ]);
    $this->assertSame(['First.', 'Second.'], array_map(fn($c) => strip_tags($c[3]), $this->cites($r, 1)));
  }

  /**
   * D7 49446: endnotes 1-3 sit in div#edn1-3 but are all labeled _edn4.
   */
  public function testMislabeledWordNotesTakeTheirDivKey(): void {
    $r = D7TextsBodyTransformer::transformBook([
      1 => '<p>A<a href="#_edn1" name="_ednref1">[1]</a> B<a href="#_edn2" name="_ednref2">[2]</a> D<a href="#_edn4" name="_ednref4">[4]</a></p>'
        . '<div id="edn1"><h2>Footnotes</h2><p><a href="#_ednref4" name="_edn4">[4]</a> One.</p></div>'
        . '<div id="edn2"><p><a href="#_ednref4" name="_edn4">[4]</a> Two.</p></div>'
        . '<div id="edn4"><p><a href="#_ednref4" name="_edn4">[4]</a> Four.</p></div>',
    ]);
    $this->assertSame(['One.', 'Two.', 'Four.'], array_map(fn($c) => trim(strip_tags($c[3])), $this->cites($r, 1)));
    $this->assertSame(['citations' => 3, 'resolved' => 3, 'unresolved' => 0, 'definitions' => 3, 'uncited' => 0], $r['stats'][1]);
  }

  /**
   * D7 49621: note 1 is bare (no div), labeled _edn4, before the real note 4.
   */
  public function testBareMislabeledNoteIsNotLinked(): void {
    $r = D7TextsBodyTransformer::transformBook([
      1 => '<p>A<a href="#_edn1" name="_ednref1">[1]</a> B<a href="#_edn2" name="_ednref2">[2]</a> D<a href="#_edn4" name="_ednref4">[4]</a></p>',
      2 => '<p><a href="#_ednref4" name="_edn4">[4]</a> One.</p>'
        . '<div id="edn2"><p><a href="#_ednref4" name="_edn4">[4]</a> Two.</p></div>'
        . '<div id="edn4"><p><a href="#_ednref4" name="_edn4">[4]</a> Four.</p></div>',
    ]);
    $this->assertSame(['Two.', 'Four.'], array_map(fn($c) => trim(strip_tags($c[3])), $this->cites($r, 1)));
    $this->assertStringContainsString('name="_ednref1"', $r['pages'][1], 'Citation 1 stays as D7 has it.');
    $this->assertSame(1, $r['stats'][2]['uncited']);
  }

  /**
   * D7 53946 numbers its citations 1-8 for the book's notes 48-55.
   */
  public function testCitationKeyOffset(): void {
    $r = D7TextsBodyTransformer::transformBook([
      53871 => '<p>A<a href="#_ftn1" name="_ftnref1">[1]</a></p>',
      53946 => '<p>B<a href="#_ftn1" name="_ftnref1">[1]</a></p>',
      53941 => '<div id="ftn1"><p><a href="#_ftnref1" name="_ftn1">[1]</a> Darwin.</p></div>'
        . '<div id="ftn48"><p><a href="#_ftnref48" name="_ftn48">[48]</a> Weng.</p></div>',
    ]);
    $this->assertSame([['txc-53871-ftn1', 'txn-53941-ftn1', '1', '<p>Darwin.</p>']], $this->cites($r, 53871));
    $this->assertSame([['txc-53946-ftn48', 'txn-53941-ftn48', '1', '<p>Weng.</p>']], $this->cites($r, 53946));
  }

  public function testXhtmlWrapperStripped(): void {
    $r = D7TextsBodyTransformer::transformBook([1 => '<html xmlns="http://www.w3.org/1999/xhtml"><head><title/></head><body><p>Body.</p>']);
    $this->assertSame('<p>Body.</p>', $r['pages'][1]);
  }

  public function testPageWithoutFootnotesOnlyNormalized(): void {
    // "e" + combining acute (NFD) becomes "é" (NFC); markup is not reserialized.
    $html = "<P class=x>cafe\u{0301}<br></P>";
    $r = D7TextsBodyTransformer::transformBook([1 => $html]);
    $this->assertSame("<P class=x>caf\u{00E9}<br></P>", $r['pages'][1]);
    $this->assertSame([], $r['stats']);
  }

}
