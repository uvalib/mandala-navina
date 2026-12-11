<?php

namespace Drupal\Tests\mandala_texts\Unit;

use Drupal\mandala_texts\BookJson;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * @coversDefaultClass \Drupal\mandala_texts\BookJson
 * @group mandala_texts
 */
class BookJsonTest extends TestCase {

  /**
   * Plain JSON without a callback; callback or json_wrf (D7's two names).
   *
   * @covers ::callback
   */
  public function testCallbackNames(): void {
    $this->assertNull(BookJson::callback(Request::create('/api/json/1')));
    $this->assertSame('cb', BookJson::callback(Request::create('/api/json/1?callback=cb')));
    $this->assertSame('jQuery123_456', BookJson::callback(Request::create('/api/json/1?callback=jQuery123_456')));
    $this->assertSame('a.b.$c', BookJson::callback(Request::create('/api/json/1?json_wrf=a.b.$c')));
  }

  /**
   * Anything but a dotted identifier is refused, so no script can be injected.
   *
   * @covers ::callback
   * @dataProvider badCallbacks
   */
  public function testBadCallback(string $callback): void {
    $this->expectException(BadRequestHttpException::class);
    BookJson::callback(Request::create('/api/json/1?callback=' . rawurlencode($callback)));
  }

  public static function badCallbacks(): array {
    return [
      'call' => ['alert(1)'],
      'statement' => ['a;b'],
      'html' => ['<script>'],
      'leading digit' => ['1abc'],
      'trailing dot' => ['a.'],
      'too long' => [str_repeat('a', 129)],
    ];
  }

}
