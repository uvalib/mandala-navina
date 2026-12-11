<?php

declare(strict_types=1);

namespace Drupal\mandala_av_transcripts\Index;

/**
 * Builds the `mandala-av-transcripts` Solr document for one transcript unit.
 *
 * A pure function of plain values: no entity loads, no database, no Solr. The
 * callers (the sink, the event subscriber, the bulk indexer; T4 phases 2-3)
 * fetch the rows and decide what to index; soft-deleted units and transcripts
 * never reach this class.
 *
 * The output keeps the shape of the D7 `mandala-av` unit documents the React
 * client reads (`kmaps-app/src/legacy/audiovideo.js`): is_trid, fts_start,
 * fts_end, fts_duration, ss_language, ss_speaker_bod and the tier fields.
 * Checked field by field against the live D7 core for nine transcripts and
 * three single units (T4 phases 0 and 1; fixtures in
 * tests/fixtures/t4-d7-mandala-av). D7's Drupal ApacheSolr fields (site, hash,
 * url, content, teaser, ...) are not carried; nothing reads them. See
 * docs/planning/t4-transcript-core-indexing-plan.md.
 *
 * Tier and speaker names are written as Solr field names exactly as stored
 * (the T5 migration kept D7's names, e.g. `content_bod`, `ts_content_eng`,
 * `ss_speaker_bod`), so a name that is not a tier or speaker field is rejected
 * rather than written into an arbitrary field.
 */
final class TranscriptDocBuilder {

  /**
   * Solr `id` prefix: `tcu-11-{unit id}`, the kmassets pattern (Spike 11 Q6).
   */
  public const ID_PREFIX = 'tcu-11-';

  /**
   * The `ss_language` value written on every unit.
   *
   * D7 wrote `und` on all 245,159 of its units (checked 2026-12-02) and the
   * client copies it into each segment.
   */
  public const LANGUAGE = 'und';

  /**
   * Tier field names: `ts_*` or `*_bod`.
   *
   * The schema's dynamic fields and their explicit overrides. Lower-case
   * letters and underscores only.
   */
  private const TIER_NAME = '/^(ts_[a-z][a-z_]*|[a-z][a-z_]*_bod)$/';

  /**
   * Speaker field names: `ss_speaker`, `ss_speaker_{lang}`, `speaker_bod`.
   *
   * `speaker_bod` is on 1,249 units in 21 transcripts (trids 8906-9326, found
   * 2026-12-11). D7 indexed it under that name, a Tibetan text field, so the
   * React client (which reads only `ss_speaker_bod`) never showed those
   * speakers. It is kept as D7 had it; renaming it to `ss_speaker_bod` would
   * change what the client shows and is a content decision, not indexing.
   */
  private const SPEAKER_NAME = '/^(ss_speaker(_[a-z]+)?|speaker_bod)$/';

  /**
   * Builds the document for one unit.
   *
   * @param int $transcriptId
   *   The transcript id (D7 trid): `is_trid`, joined to kmassets `trid_i`.
   * @param int|null $nodeId
   *   The AV node; omitted from the document when NULL.
   * @param string[] $transcriptTiers
   *   The transcript's tier list (`av_transcript.tiers`). Written to every
   *   unit as `sm_has_tier`, the "Transcript Languages" facet (T4 decision 1).
   * @param array{id: int|string, start: float|int|string, end: float|int|string|null, tiers?: array<string, string>, speakers?: array<string, string>} $unit
   *   A unit row in TranscriptRead's unit shape (or the same keys as strings,
   *   as the database returns them).
   *
   * @return array<string, mixed>
   *   The Solr document.
   *
   * @throws \InvalidArgumentException
   *   If a timecode is not a number or a tier/speaker name is not a field name.
   */
  public function build(int $transcriptId, ?int $nodeId, array $transcriptTiers, array $unit): array {
    $unitId = (int) $unit['id'];
    $startMs = self::milliseconds($unit['start'], 'start', $unitId);
    // A missing end is indexed as 0, as D7 did for its 66 "last unit, no end"
    // units (stored as 0.000 by T5). No D11 unit has a NULL end today; this
    // keeps the convention if an editor ever produces one.
    $endMs = $unit['end'] === NULL ? 0 : self::milliseconds($unit['end'], 'end', $unitId);

    $doc = [
      'id' => self::ID_PREFIX . $unitId,
      'entity_id' => $unitId,
      'is_trid' => $transcriptId,
    ];
    if ($nodeId !== NULL) {
      $doc['nid'] = $nodeId;
    }
    // Computed in whole milliseconds so the duration is exact; negative for
    // inverted units and units with no end, as in D7.
    $doc['fts_start'] = $startMs / 1000;
    $doc['fts_end'] = $endMs / 1000;
    $doc['fts_duration'] = ($endMs - $startMs) / 1000;
    $doc['ss_language'] = self::LANGUAGE;

    // Empty values are written as empty strings: D7 indexed them that way
    // (e.g. unit 101467, content_bod '').
    foreach ($unit['tiers'] ?? [] as $name => $text) {
      $doc[self::fieldName((string) $name, self::TIER_NAME, 'tier', $unitId)] = (string) $text;
    }
    foreach ($unit['speakers'] ?? [] as $name => $value) {
      $doc[self::fieldName((string) $name, self::SPEAKER_NAME, 'speaker', $unitId)] = (string) $value;
    }

    $languages = [];
    foreach ($transcriptTiers as $tier) {
      $languages[self::fieldName((string) $tier, self::TIER_NAME, 'transcript tier', $unitId)] = TRUE;
    }
    if ($languages) {
      $doc['sm_has_tier'] = array_keys($languages);
    }

    return $doc;
  }

  /**
   * Builds the documents for every unit of a transcript.
   *
   * @param int $transcriptId
   *   The transcript id, as for build().
   * @param int|null $nodeId
   *   The AV node, as for build().
   * @param string[] $transcriptTiers
   *   The transcript's tier list, as for build().
   * @param array<int, array<string, mixed>> $units
   *   Unit rows, as for build().
   *
   * @return array<int, array<string, mixed>>
   *   One document per unit, in the order given.
   */
  public function buildAll(int $transcriptId, ?int $nodeId, array $transcriptTiers, array $units): array {
    return array_map(fn(array $unit): array => $this->build($transcriptId, $nodeId, $transcriptTiers, $unit), $units);
  }

  /**
   * The Solr `id` of a unit's document.
   */
  public static function documentId(int $unitId): string {
    return self::ID_PREFIX . $unitId;
  }

  /**
   * A timecode in whole milliseconds. Stored values are DECIMAL(10,3).
   */
  private static function milliseconds(float|int|string $value, string $which, int $unitId): int {
    if (is_string($value) && !is_numeric($value)) {
      throw new \InvalidArgumentException(sprintf('Unit %d: %s is not a number: "%s".', $unitId, $which, $value));
    }
    return (int) round(((float) $value) * 1000);
  }

  /**
   * Returns the name if it is a valid field name of the given kind.
   */
  private static function fieldName(string $name, string $pattern, string $kind, int $unitId): string {
    if (!preg_match($pattern, $name)) {
      throw new \InvalidArgumentException(sprintf('Unit %d: "%s" is not a valid %s field name.', $unitId, $name, $kind));
    }
    return $name;
  }

}
