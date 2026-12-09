<?php

namespace Drupal\Tests\mandala_migrations\Unit;

use Drupal\mandala_migrations\Texts\VisualsEmbeds;
use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \Drupal\mandala_migrations\Texts\VisualsEmbeds
 * @group mandala_migrations
 */
class VisualsEmbedsTest extends TestCase {

  /**
   * Config paths from both Visuals hosts, with and without a key.
   *
   * @covers ::configPath
   */
  public function testConfigPath(): void {
    $this->assertSame('data/json/5916', VisualsEmbeds::configPath('//visuals.shanti.virginia.edu/sites/all/libraries/SHIVA/go.htm?m=//visuals.shanti.virginia.edu/data/json/5916'));
    $this->assertSame('data/json/6065', VisualsEmbeds::configPath('https://visuals.mandala.library.virginia.edu/sites/all/libraries/SHIVA/go.htm?m=//visuals.mandala.library.virginia.edu/data/json/6065'));
    $this->assertSame('data/json/1-abc123', VisualsEmbeds::configPath('//visuals.shanti.virginia.edu/sites/all/libraries/SHIVA/go.htm?m=//visuals.shanti.virginia.edu/data/json/1-abc123'));
    $this->assertNull(VisualsEmbeds::configPath('https://www.youtube.com/embed/E_ZelOXjPXE'));
    $this->assertNull(VisualsEmbeds::configPath('//example.org/sites/all/libraries/SHIVA/go.htm?m=//example.org/data/json/1'));
  }

  /**
   * JSONP decoding; private configs decode to NULL.
   *
   * @covers ::parseConfig
   */
  public function testParseConfig(): void {
    $this->assertSame('Video', VisualsEmbeds::parseConfig('shivaDataWrapper({"dataSourceUrl":"x","shivaGroup":"Video"})')['shivaGroup']);
    $this->assertNull(VisualsEmbeds::parseConfig('shivaDataWrapper({"private" : true})'));
    $this->assertNull(VisualsEmbeds::parseConfig('<html>Not found</html>'));
  }

  /**
   * The four dataSourceUrl forms seen in the corpus, and non-videos.
   *
   * @covers ::videoUrl
   */
  public function testVideoUrl(): void {
    $yt = 'https://www.youtube.com/watch?v=BqrXwKzACQw';
    $cases = [
      'https://www.youtube.com/watch?v=BqrXwKzACQw' => $yt,
      'https://www.youtube.com/watch?time_continue=216&v=BqrXwKzACQw' => $yt,
      'https://youtu.be/BqrXwKzACQw' => $yt,
      'https://www.youtube.com/embed/BqrXwKzACQw' => $yt,
      'BqrXwKzACQw' => $yt,
      'BqrXwKzACQw&t=1s' => $yt,
      'v=BqrXwKzACQw&t=1s' => $yt,
      '52394085' => 'https://vimeo.com/52394085',
      'https://vimeo.com/52394085' => 'https://vimeo.com/52394085',
    ];
    foreach ($cases as $source => $expected) {
      $this->assertSame($expected, VisualsEmbeds::videoUrl(['shivaGroup' => 'Video', 'dataSourceUrl' => $source]), $source);
    }
    $this->assertNull(VisualsEmbeds::videoUrl(['shivaGroup' => 'Visualization', 'dataSourceUrl' => 'https://docs.google.com/spreadsheet/x']));
    $this->assertNull(VisualsEmbeds::videoUrl(['shivaGroup' => 'Video', 'dataSourceUrl' => 'https://example.org/a.mp4']));
  }

  /**
   * Only Visuals iframes are listed.
   *
   * @covers ::iframeSrcs
   */
  public function testIframeSrcs(): void {
    $html = '<iframe src="//visuals.shanti.virginia.edu/sites/all/libraries/SHIVA/go.htm?m=//visuals.shanti.virginia.edu/data/json/5916"></iframe><iframe src="https://www.youtube.com/embed/x"></iframe>';
    $this->assertSame(['//visuals.shanti.virginia.edu/sites/all/libraries/SHIVA/go.htm?m=//visuals.shanti.virginia.edu/data/json/5916'], VisualsEmbeds::iframeSrcs($html));
  }

}
