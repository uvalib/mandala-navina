<?php

declare(strict_types=1);

namespace Drupal\Tests\mandala_av_transcripts\Unit;

use Drupal\mandala_av_transcripts\Index\TranscriptDocBuilder;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Checks the transcript-core documents against the live D7 `mandala-av` core.
 *
 * The fixtures (T4 phase 0, 2026-12-02) pair each unit's D11 row from dev-0
 * with the document D7 indexed for it, fetched with the React client's own
 * query. Every field the client reads must come out the same.
 */
#[CoversClass(TranscriptDocBuilder::class)]
#[Group('mandala_av_transcripts')]
class TranscriptDocBuilderTest extends UnitTestCase {

  private const FIXTURES = __DIR__ . '/../../fixtures/t4-d7-mandala-av';

  /**
   * Any node id: the D7 documents carry none (nid is ours).
   */
  private const NID = 4242;

  /**
   * A minimal unit row.
   */
  private const UNIT = ['id' => 1, 'start' => 0, 'end' => 1];

  /**
   * One case per fixture transcript.
   */
  public static function transcripts(): array {
    $cases = [];
    foreach (glob(self::FIXTURES . '/trid-*.json') as $file) {
      $fixture = json_decode(file_get_contents($file), TRUE, 512, JSON_THROW_ON_ERROR);
      $cases['trid ' . $fixture['transcript']['id'] . ' (' . $fixture['transcript']['source_format'] . ')'] = [$fixture];
    }
    return $cases;
  }

  /**
   * Each unit's document matches D7's, field for field.
   */
  #[DataProvider('transcripts')]
  public function testMatchesD7(array $fixture): void {
    $trid = $fixture['transcript']['id'];
    $docs = (new TranscriptDocBuilder())->buildAll($trid, self::NID, $fixture['transcript']['tiers'], $fixture['units']);
    $d7 = array_column($fixture['d7_docs'], NULL, 'entity_id');

    $this->assertCount(count($d7), $docs, 'one document per D7 unit document');
    foreach ($docs as $doc) {
      $this->assertArrayHasKey($doc['entity_id'], $d7, "unit {$doc['entity_id']} has a D7 document");
      $this->assertMatchesD7Doc($d7[$doc['entity_id']], $doc);
    }
  }

  /**
   * The language facet reproduces D7's node-level `sm_has_tier`.
   */
  #[DataProvider('transcripts')]
  public function testLanguageFacetMatchesD7(array $fixture): void {
    $doc = (new TranscriptDocBuilder())->build($fixture['transcript']['id'], self::NID, $fixture['transcript']['tiers'], $fixture['units'][0]);
    $expected = $fixture['d7_node_sm_has_tier'];
    $actual = $doc['sm_has_tier'];
    sort($expected);
    sort($actual);
    $this->assertSame($expected, $actual);
  }

  /**
   * Single units with a shape the sample transcripts do not have.
   *
   * The fixture empty-tier-values.json has empty tier values, indexed as empty
   * strings as D7 did; legacy-speaker-bod.json has a speaker stored as
   * `speaker_bod`, indexed under that name as D7 did.
   */
  public static function singleUnits(): array {
    $cases = [];
    foreach (['empty-tier-values', 'legacy-speaker-bod'] as $name) {
      $fixture = json_decode(file_get_contents(self::FIXTURES . "/$name.json"), TRUE, 512, JSON_THROW_ON_ERROR);
      foreach ($fixture['cases'] as $case) {
        $cases["$name: unit {$case['unit']['id']}"] = [$case];
      }
    }
    return $cases;
  }

  /**
   * Each single unit's document matches D7's.
   */
  #[DataProvider('singleUnits')]
  public function testSingleUnitMatchesD7(array $case): void {
    $unit = $case['unit'];
    $doc = (new TranscriptDocBuilder())->build($unit['transcript'], self::NID, $case['transcript_tiers'], $unit);
    $this->assertMatchesD7Doc($case['d7_doc'], $doc);
  }

  /**
   * An empty tier value stays an empty string field.
   */
  public function testEmptyValueIsAnEmptyString(): void {
    $doc = self::buildUnit(['tiers' => ['content_bod' => '']]);
    $this->assertSame('', $doc['content_bod']);
  }

  /**
   * The legacy `speaker_bod` name is kept, not renamed.
   */
  public function testLegacySpeakerName(): void {
    $doc = self::buildUnit(['speakers' => ['speaker_bod' => 'x']]);
    $this->assertSame('x', $doc['speaker_bod']);
    $this->assertArrayNotHasKey('ss_speaker_bod', $doc);
  }

  /**
   * Ids follow Spike 11 question 6.
   */
  public function testIdentity(): void {
    $unit = ['id' => '155618', 'start' => '1.000', 'end' => '2.000'];
    $doc = (new TranscriptDocBuilder())->build(2562, 77, ['content_bod'], $unit);
    $this->assertSame('tcu-11-155618', $doc['id']);
    $this->assertSame(TranscriptDocBuilder::documentId(155618), $doc['id']);
    $this->assertSame(155618, $doc['entity_id']);
    $this->assertSame(2562, $doc['is_trid']);
    $this->assertSame(77, $doc['nid']);
  }

  /**
   * A NULL node id leaves `nid` out rather than writing null.
   */
  public function testNoNode(): void {
    $doc = (new TranscriptDocBuilder())->build(1, NULL, [], self::UNIT);
    $this->assertArrayNotHasKey('nid', $doc);
    $this->assertArrayNotHasKey('sm_has_tier', $doc);
  }

  /**
   * Timecodes as stored, including the bad ones; duration is end minus start.
   */
  public static function timecodes(): array {
    return [
      'ok' => ['375.905', '378.399', 375.905, 378.399, 2.494],
      'inverted' => ['12.500', '10.000', 12.5, 10.0, -2.5],
      'no end, stored as 0' => ['55.230', '0.000', 55.23, 0.0, -55.23],
      'NULL end indexes as 0' => ['55.230', NULL, 55.23, 0.0, -55.23],
      'negative start (tcu 142269)' => ['-0.125', '3.000', -0.125, 3.0, 3.125],
      'floats from TranscriptReader' => [66465.6, 66468.2, 66465.6, 66468.2, 2.6],
    ];
  }

  /**
   * Each timecode case produces the expected start, end and duration.
   */
  #[DataProvider('timecodes')]
  public function testTimecodes(float|string $start, float|string|null $end, float $ftsStart, float $ftsEnd, float $ftsDuration): void {
    $doc = self::buildUnit(['start' => $start, 'end' => $end]);
    $this->assertEqualsWithDelta($ftsStart, $doc['fts_start'], 1e-9);
    $this->assertEqualsWithDelta($ftsEnd, $doc['fts_end'], 1e-9);
    $this->assertEqualsWithDelta($ftsDuration, $doc['fts_duration'], 1e-9);
  }

  /**
   * A name that is not a tier or speaker field is refused.
   */
  public static function badNames(): array {
    return [
      'tier named like a core field' => [['is_trid' => 'x'], []],
      'tier with a space' => [['ts content' => 'x'], []],
      'speaker outside ss_speaker' => [[], ['ss_language' => 'x']],
      'speaker upper case' => [[], ['ss_speaker_BOD' => 'x']],
    ];
  }

  /**
   * Each bad name throws.
   */
  #[DataProvider('badNames')]
  public function testRejectsBadFieldNames(array $tiers, array $speakers): void {
    $this->expectException(\InvalidArgumentException::class);
    self::buildUnit(['tiers' => $tiers, 'speakers' => $speakers]);
  }

  /**
   * A timecode that is not a number throws.
   */
  public function testRejectsNonNumericTimecode(): void {
    $this->expectException(\InvalidArgumentException::class);
    self::buildUnit(['start' => 'abc']);
  }

  /**
   * Builds a document for a minimal unit with the given keys overridden.
   */
  private static function buildUnit(array $overrides): array {
    return (new TranscriptDocBuilder())->build(1, 1, [], $overrides + self::UNIT);
  }

  /**
   * Compares the fields the React client reads, plus the ids.
   *
   * Timecodes are compared at float32 precision (Solr's `float`), so 66465.6
   * matches D7's stored 66465.6; text is compared after NFC normalisation of
   * D7's value, because T5 normalised tier text on purpose.
   */
  private function assertMatchesD7Doc(array $d7, array $doc): void {
    $unit = $d7['entity_id'];
    $this->assertSame($d7['entity_id'], $doc['entity_id']);
    $this->assertSame($d7['is_trid'], $doc['is_trid']);
    $this->assertSame($d7['ss_language'], $doc['ss_language']);
    foreach (['fts_start', 'fts_end', 'fts_duration'] as $field) {
      $this->assertSame(self::float32($d7[$field]), self::float32($doc[$field]), "unit $unit $field");
    }

    $textFields = static fn(array $d): array => array_filter(
      $d,
      static fn(string $k): bool => str_starts_with($k, 'ts_') || str_ends_with($k, '_bod') || str_starts_with($k, 'ss_speaker'),
      ARRAY_FILTER_USE_KEY,
    );
    $expected = array_map(static fn(string $v): string => \Normalizer::normalize($v, \Normalizer::FORM_C), $textFields($d7));
    $actual = $textFields($doc);
    ksort($expected);
    ksort($actual);
    $this->assertSame($expected, $actual, "unit $unit tier and speaker fields");
  }

  /**
   * The value as Solr's single-precision `float` stores it.
   */
  private static function float32(float|int $value): float {
    return unpack('g', pack('g', (float) $value))[1];
  }

}
