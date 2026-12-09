<?php

namespace Drupal\Tests\mandala_migrations\Unit;

use Drupal\mandala_migrations\Plugin\migrate\source\D7TextsRemoteImage;
use Drupal\mandala_migrations\Texts\D7TextsMediaTransformer;
use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \Drupal\mandala_migrations\Texts\D7TextsMediaTransformer
 * @group mandala_migrations
 */
class D7TextsMediaTransformerTest extends TestCase {

  /**
   * D11 copies of D7 files, by D7 fid.
   */
  protected function files(): array {
    return [
      89 => ['url' => '/sites/default/files/texts/gam-pa.png', 'uuid' => 'u-89', 'mime' => 'image/png', 'filename' => 'gam-pa.png'],
      441 => ['url' => '/sites/default/files/texts/Kye%20Cham.jpg', 'uuid' => 'u-441', 'mime' => 'image/jpeg', 'filename' => 'Kye Cham.jpg'],
      2001 => ['url' => '/sites/default/files/texts/TextsReview.pptx', 'uuid' => 'u-2001', 'mime' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'filename' => 'TextsReview.pptx'],
    ];
  }

  /**
   * Runs the transform with fixture lookups.
   */
  protected function transform(string $html): array {
    $files = $this->files();
    return D7TextsMediaTransformer::transformPage(
      $html,
      fn(int $fid) => $files[$fid] ?? NULL,
      function (string $src) {
        if (parse_url($src, PHP_URL_HOST) !== 'texts.thlib.org') {
          return FALSE;
        }
        return $src === 'http://texts.thlib.org/essays/c/cabezon/types-1.jpg'
          ? ['url' => '/sites/default/files/texts/thlib/essays/c/cabezon/types-1.jpg', 'uuid' => 'u-thl', 'mime' => 'image/jpeg', 'filename' => 'types-1.jpg']
          : NULL;
      },
      fn(int $id) => "https://mandala.example.edu/places/$id/overview",
      '/modules/custom/mandala_texts/images/place-icon.svg',
      fn(string $src) => str_ends_with($src, 'data/json/6065') ? 'u-video' : NULL,
    );
  }

  /**
   * A Visuals video iframe becomes <drupal-media>; wrapper and caption stay.
   *
   * @covers ::transformPage
   */
  public function testVisualsIframe(): void {
    $iframe = '<iframe frameborder="0" height="338" id="shivaViewFrame" scrolling="no" src="//visuals.shanti.virginia.edu/sites/all/libraries/SHIVA/go.htm?m=//visuals.shanti.virginia.edu/data/json/6065" style="overflow: hidden;" width="600"></iframe>';
    $r = $this->transform('<div class="visualplayer assetplayer" data-mandala-id="visuals-6065">' . $iframe . '<p class="viscaption caption">Talk</p></div>');
    $this->assertSame('<div class="visualplayer assetplayer" data-mandala-id="visuals-6065"><drupal-media data-entity-type="media" data-entity-uuid="u-video"></drupal-media><p class="viscaption caption">Talk</p></div>', $r['html']);
    $this->assertSame(1, $r['stats']['visuals']);
    $this->assertSame(0, $r['stats']['visuals_unresolved']);

    // Unresolved (dead video, a chart) stays byte for byte, and is counted.
    $dead = str_replace('6065', '5761', $iframe);
    $r = $this->transform('<div>' . $dead . '</div>');
    $this->assertSame('<div>' . $dead . '</div>', $r['html']);
    $this->assertSame(1, $r['stats']['visuals_unresolved']);

    // Other iframes are not Visuals.
    $r = $this->transform('<p><iframe src="https://www.youtube.com/embed/E_ZelOXjPXE"></iframe></p>');
    $this->assertSame(0, $r['stats']['visuals']);
  }

  /**
   * A D7 Media tag (D7 13156 and 46641 shapes) becomes a D11 image.
   *
   * @covers ::transformPage
   */
  public function testMediaTagImage(): void {
    $r = $this->transform('<div class="span4">[[{"fid":"89","view_mode":"default","type":"media","attributes":{"class":"media-element file-default center-block","height":"75","width":"150"},"link_text":null}]]</div>');
    $this->assertSame('<div class="span4"><img src="/sites/default/files/texts/gam-pa.png" data-entity-type="file" data-entity-uuid="u-89" alt="" width="150" height="75" class="media-element file-default center-block"></div>', $r['html']);
    $this->assertSame(1, $r['stats']['media_tags']);

    // Alignment from the fields, and alt/title from the file fields.
    $r = $this->transform('<p>[[{"fid":"441","view_mode":"default","fields":{"format":"default","alignment":"center","field_file_image_alt_text[und][0][value]":"Kye Cham","field_file_image_title_text[und][0][value]":false},"type":"media","attributes":{"class":"media-element file-default media-wysiwyg-align-center","data-delta":"1"}}]]</p>');
    $this->assertStringContainsString('alt="Kye Cham"', $r['html']);
    $this->assertStringContainsString('class="media-element file-default media-wysiwyg-align-center"', $r['html']);
    $this->assertStringNotContainsString('data-align', $r['html']);
    $this->assertStringNotContainsString('title=', $r['html']);
    $this->assertStringNotContainsString('[[{', $r['html']);
  }

  /**
   * D7's alignment field without its class gains the class.
   *
   * @covers ::transformPage
   */
  public function testAlignmentFieldAddsClass(): void {
    $r = $this->transform('[[{"fid":"89","fields":{"alignment":"right"},"type":"media","attributes":{"class":"media-element file-default"}}]]');
    $this->assertStringContainsString('class="media-element file-default media-wysiwyg-align-right"', $r['html']);
  }

  /**
   * A non-image file becomes a link with its link text; an unknown fid stays.
   *
   * @covers ::transformPage
   */
  public function testMediaTagLinkAndUnresolved(): void {
    $r = $this->transform('[[{"fid":"2001","view_mode":"default","type":"media","link_text":"TextsReview.pptx","attributes":{"class":"media-element file-default"}}]]');
    $this->assertSame('<a href="/sites/default/files/texts/TextsReview.pptx" data-entity-type="file" data-entity-uuid="u-2001">TextsReview.pptx</a>', $r['html']);

    $tag = '[[{"fid":"999","view_mode":"default","type":"media","attributes":{}}]]';
    $r = $this->transform("<p>$tag</p>");
    $this->assertSame("<p>$tag</p>", $r['html']);
    $this->assertSame(1, $r['stats']['media_tags_unresolved']);
  }

  /**
   * A rendered D7 media image (D7 38806 shape) is repointed.
   *
   * @covers ::transformPage
   */
  public function testDataFidImage(): void {
    $r = $this->transform('<p><img alt="" class="media-element file-default media-wysiwyg-align-center" data-delta="1" data-fid="441" data-media-element="1" height="324" src="https://texts.shanti.virginia.edu/sites/texts/files/styles/large/public/x.jpg?itok=w" title="Kye Cham" width="480" /></p>');
    $this->assertStringContainsString('src="/sites/default/files/texts/Kye%20Cham.jpg"', $r['html']);
    $this->assertStringContainsString('data-entity-uuid="u-441"', $r['html']);
    $this->assertStringContainsString('media-wysiwyg-align-center', $r['html']);
    $this->assertStringNotContainsString('data-align', $r['html']);
    $this->assertStringContainsString('title="Kye Cham"', $r['html']);
    foreach (['data-fid', 'data-delta', 'data-media-element', 'texts.shanti'] as $gone) {
      $this->assertStringNotContainsString($gone, $r['html']);
    }
  }

  /**
   * Copied remote images are repointed; other remote images are not touched.
   *
   * @covers ::transformPage
   */
  public function testRemoteImages(): void {
    $r = $this->transform('<div><img id="img1" src="http://texts.thlib.org/essays/c/cabezon/types-1.jpg" title="Deer"/></div>');
    $this->assertStringContainsString('src="/sites/default/files/texts/thlib/essays/c/cabezon/types-1.jpg"', $r['html']);
    $this->assertStringContainsString('data-entity-uuid="u-thl"', $r['html']);
    $this->assertSame(1, $r['stats']['remote_imgs']);

    // A copied host, image not copied: counted, left.
    $r = $this->transform('<img src="http://texts.thlib.org/missing.jpg">');
    $this->assertStringContainsString('http://texts.thlib.org/missing.jpg', $r['html']);
    $this->assertSame(1, $r['stats']['remote_imgs_unresolved']);

    // Dead media is left as D7 has it, byte for byte.
    $dead = '<p><img alt="" src="https://lh3.googleusercontent.com/abc" style="width:360px"></p>';
    $this->assertSame($dead, $this->transform($dead)['html']);
  }

  /**
   * Images on the retired IIIF host move to the current one (D7 15984 shape).
   *
   * @covers ::transformPage
   */
  public function testIiifMoved(): void {
    $r = $this->transform('<p><img alt="" src="https://cicada.shanti.virginia.edu/images/mandala/shanti-image-666436/full/!1200,1200/0/default.jpg" style="width:300px"></p>');
    $this->assertStringContainsString('src="https://iiif.lib.virginia.edu/mandala/shanti-image-666436/full/!1200,1200/0/default.jpg"', $r['html']);
    $this->assertStringContainsString('style="width:300px"', $r['html']);
    $this->assertSame(1, $r['stats']['iiif_moved']);
  }

  /**
   * A THL Place Dictionary pair (D7 13881 shape).
   *
   * @covers ::transformPage
   */
  public function testPlaceLinks(): void {
    $html = '<div><a title="View in THL\'s Place Dictionary" href="#iframe=http://places.thlib.org/features/16971"><img onmouseout="$(this).attr(\'src\',\'/global/images/world-grid-icon.png\')" onmouseover="$(this).attr(\'src\',\'/global/images/world-grid-icon-blue.png\')" src="/global/images/world-grid-icon.png" class="placeIcon"/></a> <a title="View in THL\'s Place Dictionary" href="#iframe=http://places.thlib.org/features/16971">ས་མིང་ཚིག་མཛོད་མིག་བཤར།</a></div>';
    $r = $this->transform($html);
    $this->assertSame(2, substr_count($r['html'], 'href="https://mandala.example.edu/places/16971/overview"'));
    $this->assertStringContainsString('src="/modules/custom/mandala_texts/images/place-icon.svg"', $r['html']);
    $this->assertStringNotContainsString('onmouse', $r['html']);
    $this->assertStringNotContainsString('world-grid', $r['html']);
    $this->assertStringContainsString('ས་མིང་ཚིག་མཛོད་མིག་བཤར།', $r['html']);
    $this->assertSame(['place_links' => 2, 'place_icons' => 1], array_intersect_key($r['stats'], ['place_links' => 0, 'place_icons' => 0]));
  }

  /**
   * A page with nothing to do comes back byte for byte.
   *
   * @covers ::transformPage
   */
  public function testNoOp(): void {
    $html = "<p>Text with <a href=\"http://www.thlib.org/x\">a link</a> and <iframe src=\"//visuals.shanti.virginia.edu/sites/all/libraries/SHIVA/go.htm?m=//visuals.shanti.virginia.edu/data/json/235\"></iframe></p>\r\n<p>&nbsp;</p>";
    $r = $this->transform($html);
    $this->assertSame($html, $r['html']);
    // The Visuals chart (config 235) is counted as unresolved, not changed.
    $this->assertSame(['visuals' => 1, 'visuals_unresolved' => 1], array_filter($r['stats']));
  }

  /**
   * @covers \Drupal\mandala_migrations\Plugin\migrate\source\D7TextsRemoteImage::extractImageUrls
   * @covers \Drupal\mandala_migrations\Plugin\migrate\source\D7TextsRemoteImage::destinationUri
   */
  public function testRemoteImageHelpers(): void {
    $html = "<img id=\"img2\" \t\tsrc=\"http://texts.thlib.org/books/lho-kha-gnas-yig/lho-kha-front-img.png\" title=\"\" /><img src='http://TEXTS.thlib.org/a.jpg'><img src=\"//mms.thlib.org/images/1.jpg\"><img src=\"http://texts.thlib.org/books/lho-kha-gnas-yig/lho-kha-front-img.png\">";
    $this->assertSame([
      'http://texts.thlib.org/books/lho-kha-gnas-yig/lho-kha-front-img.png',
      'http://TEXTS.thlib.org/a.jpg',
    ], D7TextsRemoteImage::extractImageUrls($html, ['texts.thlib.org']));
    $this->assertSame(
      'public://texts/thlib/essays/c/cabezon/types-1.jpg',
      D7TextsRemoteImage::destinationUri('http://texts.thlib.org/essays/c/cabezon/types-1.jpg', 'thlib'),
    );
    $this->assertSame(
      'public://texts/thlib/a b.jpg',
      D7TextsRemoteImage::destinationUri('http://texts.thlib.org/a%20b.jpg', '/thlib/'),
    );
  }

}
