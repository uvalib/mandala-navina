<?php

namespace Drupal\Tests\mandala_migrations\Unit;

use Drupal\mandala_migrations\Plugin\migrate\source\D7TextsFile;
use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \Drupal\mandala_migrations\Plugin\migrate\source\D7TextsFile
 * @group mandala_migrations
 */
class D7TextsFileTest extends TestCase {

  /**
   * Both D7 embed forms, as they appear in the 2026-11-20 dump.
   *
   * @covers ::extractBodyFids
   */
  public function testExtractBodyFids(): void {
    // D7 13156: a media tag inside Bootstrap columns.
    $media = '<div class="span4">[[{"fid":"89","view_mode":"default","type":"media","attributes":{"class":"media-element file-default center-block"},"link_text":null}]]</div>';
    // D7 38806: a rendered media image left in the body.
    $img = '<p><img alt="" class="media-element file-default" data-delta="1" data-fid="441" data-media-element="1" src="https://texts.shanti.virginia.edu/sites/texts/files/styles/large/public/x.jpg?itok=w" /></p>';
    // Not embeds: a fid in prose, a non-img data-fid, an external image.
    $noise = '<p>"fid":"7"</p><div data-fid="8"></div><img src="http://texts.thlib.org/essays/c/cabezon/types-1.jpg"/>';

    $this->assertSame([89, 441], D7TextsFile::extractBodyFids($media . $img . $noise));
    // Repeats collapse, first appearance wins the order.
    $this->assertSame([441, 89], D7TextsFile::extractBodyFids($img . $media . $img));
    $this->assertSame([], D7TextsFile::extractBodyFids($noise));
    // Media tags spanning lines and with CRs (D7 bodies carry bare \r).
    $this->assertSame([1906], D7TextsFile::extractBodyFids("x\r[[{\"fid\":\"1906\",\r\n\"view_mode\":\"default\"}]]"));
  }

  /**
   * @covers ::fetchUrl
   */
  public function testFetchUrl(): void {
    $base = 'https://texts.example.edu/sites/mandala-texts.lib.virginia.edu/files/';
    $this->assertSame(
      'https://texts.example.edu/sites/mandala-texts.lib.virginia.edu/files/feature-image-book/Picture1_0.jpg',
      D7TextsFile::fetchUrl($base, 'public://feature-image-book/Picture1_0.jpg'),
    );
    // Spaces, brackets, commas: encoded per segment, slashes kept.
    $this->assertSame(
      'https://texts.example.edu/sites/mandala-texts.lib.virginia.edu/files/1984%200910%20%5B192%5D%20Kye%20Cham%2C%20Pente.jpg',
      D7TextsFile::fetchUrl($base, 'public://1984 0910 [192] Kye Cham, Pente.jpg'),
    );
    // A literal ? or # must not become a query string or fragment.
    $this->assertSame(
      'https://texts.example.edu/sites/mandala-texts.lib.virginia.edu/files/a%3Fb%23c.pdf',
      D7TextsFile::fetchUrl($base, 'public://a?b#c.pdf'),
    );
    // Tibetan.
    $this->assertSame(
      'https://texts.example.edu/sites/mandala-texts.lib.virginia.edu/files/' . rawurlencode('ཚེ་ལོ་ཐར།.pdf'),
      D7TextsFile::fetchUrl($base, 'public://ཚེ་ལོ་ཐར།.pdf'),
    );
  }

}
