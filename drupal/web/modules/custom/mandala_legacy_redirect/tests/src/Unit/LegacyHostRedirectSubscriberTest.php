<?php

namespace Drupal\Tests\mandala_legacy_redirect\Unit;

use Drupal\mandala_legacy_redirect\EventSubscriber\LegacyHostRedirectSubscriber as S;
use Drupal\Tests\UnitTestCase;

/**
 * @group mandala_legacy_redirect
 */
class LegacyHostRedirectSubscriberTest extends UnitTestCase {

  /**
   * @dataProvider paths
   */
  public function testLegacyNid(string $path, ?string $expected): void {
    $this->assertSame($expected, S::legacyNid($path));
  }

  public static function paths(): array {
    return [
      ['/node/1631632', '1631632'],
      ['/node/1631632/', '1631632'],
      ['/node/0', NULL],
      ['/node/012', NULL],
      ['/node/12/edit', NULL],
      ['/image/village-and-houses-2', NULL],
      ['/nodes/12', NULL],
      ['/', NULL],
      // Site-scoped shapes are not bare nids.
      ['/shanti_texts/node_json/12', NULL],
    ];
  }

  /**
   * @dataProvider shapes
   */
  public function testMatch(string $path, ?array $expected): void {
    $this->assertSame($expected, S::match($path));
  }

  public static function shapes(): array {
    return [
      ['/node/7', ['7', NULL, NULL]],
      ['/shanti_texts/node_json/12', ['12', 'texts', 'mandala_node_api.node_json']],
      ['/shanti_texts/node_embed/12', ['12', 'texts', 'mandala_texts.embed']],
      ['/shanti_texts/node_ajax/12/', ['12', 'texts', 'mandala_texts.embed']],
      ['/shanti_texts/node_ajax_text/12', ['12', 'texts', 'mandala_texts.text']],
      ['/shanti_texts/voyant/12', ['12', 'texts', 'mandala_texts.voyant']],
      ['/book_pubreader/12', ['12', 'texts', 'mandala_texts.pubreader']],
      ['/shanti_texts/node_thumb/12', ['12', 'texts', 'file:mandala_texts/images/generic-texts-icon.png']],
      ['/shanti_texts/node_json/abc', NULL],
      ['/shanti_texts/node_json/12/extra', NULL],
      ['/book_pubreader', NULL],
    ];
  }

  public function testSiteForHost(): void {
    $hosts = [['host' => 'av.mandala.library.virginia.edu', 'site' => 'audio-video']];
    $this->assertSame('audio-video', S::siteForHost('AV.mandala.library.virginia.edu', $hosts));
    $this->assertNull(S::siteForHost('mandala.library.virginia.edu', $hosts));
    $this->assertNull(S::siteForHost('mandala.ddev.site', $hosts));
  }

}
