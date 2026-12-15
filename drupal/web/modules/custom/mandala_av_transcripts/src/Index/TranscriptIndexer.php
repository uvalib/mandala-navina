<?php

declare(strict_types=1);

namespace Drupal\mandala_av_transcripts\Index;

use Drupal\Core\Database\Connection;

/**
 * Keeps the `mandala-av-transcripts` core in step with the database.
 *
 * Reads rows directly, with no access check: indexing covers every transcript
 * that is not soft-deleted, whatever its node's status, and the proxy's join to
 * kmassets decides who sees what (T4 decision 3). Soft-deleted transcripts and
 * units are never indexed (ADR 019); indexing one removes its documents.
 *
 * Whole transcripts are the unit of work: the event subscriber (phase 3), the
 * retry queue (phase 4) and the drush commands all call indexTranscript() or
 * indexAll(). The database is the source of truth; a failed write throws and
 * is the caller's to log or queue.
 */
class TranscriptIndexer {

  /**
   * Units per update request in a bulk run (open question 1: tune in phase 6).
   */
  public const BATCH_SIZE = 500;

  public function __construct(
    private readonly Connection $database,
    private readonly TranscriptDocBuilder $builder,
    private readonly TranscriptSolrSink $sink,
  ) {}

  /**
   * Whether indexing is configured in this environment.
   */
  public function isConfigured(): bool {
    return $this->sink->isConfigured();
  }

  /**
   * Re-indexes one transcript: its documents end up matching the database.
   *
   * @param int $transcriptId
   *   The transcript.
   * @param int|null $commitWithin
   *   As for TranscriptSolrSink::replaceTranscript().
   *
   * @return int
   *   The number of documents written (0 if the transcript is soft-deleted or
   *   gone, in which case its documents are deleted).
   *
   * @throws \RuntimeException
   *   When the Solr write fails.
   */
  public function indexTranscript(int $transcriptId, ?int $commitWithin = NULL): int {
    $docs = $this->documents([$transcriptId]);
    $this->sink->replaceTranscript($transcriptId, $docs, $commitWithin);
    return count($docs);
  }

  /**
   * Re-indexes one unit: its document ends up matching the database.
   *
   * The unit's document is written if the unit and its transcript are live,
   * and deleted otherwise (soft-deleted, gone, or its transcript is).
   *
   * @param int $unitId
   *   The unit.
   * @param int|null $commitWithin
   *   As for TranscriptSolrSink::replaceTranscript().
   *
   * @return int
   *   1 if a document was written, 0 if it was deleted.
   *
   * @throws \RuntimeException
   *   When the Solr write fails.
   */
  public function indexUnit(int $unitId, ?int $commitWithin = NULL): int {
    $trid = $this->database->select('av_tcu', 'u')
      ->fields('u', ['transcript'])
      ->condition('u.id', $unitId)
      ->execute()
      ->fetchField();
    $docs = ($trid === FALSE || $trid === NULL) ? [] : $this->documents([(int) $trid], [$unitId]);
    if ($docs) {
      $this->sink->addDocuments($docs, $commitWithin);
      return 1;
    }
    $this->sink->deleteDocuments([TranscriptDocBuilder::ID_PREFIX . $unitId], $commitWithin);
    return 0;
  }

  /**
   * Re-indexes every live transcript, then commits once.
   *
   * Transcripts are packed into update requests of about $batchSize units;
   * each request replaces its transcripts in full, so a transcript is never
   * split across requests. Documents of transcripts that are now soft-deleted
   * or gone are not touched here: run with $clear, or the audit (phase 5).
   *
   * @param int $batchSize
   *   Units per request (a single larger transcript goes alone).
   * @param bool $clear
   *   Delete every document in the core first.
   * @param callable|null $progress
   *   Called after each request with the running totals: transcripts, units.
   *
   * @return array{transcripts: int, units: int, requests: int}
   *   Totals.
   *
   * @throws \RuntimeException
   *   When a Solr write fails. Requests already sent stay written but are not
   *   committed by this call.
   */
  public function indexAll(int $batchSize = self::BATCH_SIZE, bool $clear = FALSE, ?callable $progress = NULL): array {
    if ($clear) {
      $this->sink->deleteAll();
    }
    $counts = $this->database->query(
      'SELECT t.id, COUNT(u.id) AS n FROM {av_transcript} t
       LEFT JOIN {av_tcu} u ON u.transcript = t.id AND u.deleted = 0
       WHERE t.deleted = 0 GROUP BY t.id ORDER BY t.id'
    )->fetchAllKeyed();
    $totals = $this->replaceInBatches($counts, $batchSize, $progress);
    $this->sink->commit();
    return $totals;
  }

  /**
   * Re-indexes the given transcripts in batches, then commits once.
   *
   * For the audit's repair: each ends up matching the database, so one that
   * is soft-deleted or gone has its documents deleted.
   *
   * @param int[] $transcriptIds
   *   Transcripts to re-index.
   * @param int $batchSize
   *   As for indexAll().
   * @param callable|null $progress
   *   As for indexAll().
   *
   * @return array{transcripts: int, units: int, requests: int}
   *   Totals; `transcripts` counts every id sent, including deletions.
   *
   * @throws \RuntimeException
   *   As for indexAll().
   */
  public function indexTranscripts(array $transcriptIds, int $batchSize = self::BATCH_SIZE, ?callable $progress = NULL): array {
    $ids = array_values(array_unique(array_map('intval', $transcriptIds)));
    sort($ids);
    if (!$ids) {
      return ['transcripts' => 0, 'units' => 0, 'requests' => 0];
    }
    $counts = array_fill_keys($ids, 0);
    foreach (array_chunk($ids, 1000) as $chunk) {
      $live = $this->database->query(
        'SELECT t.id, COUNT(u.id) AS n FROM {av_transcript} t
         LEFT JOIN {av_tcu} u ON u.transcript = t.id AND u.deleted = 0
         WHERE t.deleted = 0 AND t.id IN (:ids[]) GROUP BY t.id',
        [':ids[]' => $chunk]
      )->fetchAllKeyed();
      foreach ($live as $id => $n) {
        $counts[(int) $id] = (int) $n;
      }
    }
    $totals = $this->replaceInBatches($counts, $batchSize, $progress);
    $this->sink->commit();
    return $totals;
  }

  /**
   * Replaces transcripts in requests of about $batchSize units.
   *
   * A transcript is never split across requests.
   *
   * @param array<int, int> $counts
   *   Transcript id => its live unit count, in the order to send.
   * @param int $batchSize
   *   Units per request.
   * @param callable|null $progress
   *   Called after each request with the running totals: transcripts, units.
   *
   * @return array{transcripts: int, units: int, requests: int}
   *   Totals.
   */
  private function replaceInBatches(array $counts, int $batchSize, ?callable $progress): array {
    $totals = ['transcripts' => 0, 'units' => 0, 'requests' => 0];
    $batch = [];
    $pending = 0;
    $flush = function () use (&$batch, &$pending, &$totals, $progress): void {
      if (!$batch) {
        return;
      }
      $docs = $this->documents($batch);
      $this->sink->replaceTranscripts($batch, $docs);
      $totals['transcripts'] += count($batch);
      $totals['units'] += count($docs);
      $totals['requests']++;
      $batch = [];
      $pending = 0;
      if ($progress) {
        $progress($totals['transcripts'], $totals['units']);
      }
    };
    foreach ($counts as $id => $n) {
      if ($batch && $pending + (int) $n > $batchSize) {
        $flush();
      }
      $batch[] = (int) $id;
      $pending += (int) $n;
    }
    $flush();
    return $totals;
  }

  /**
   * Deletes one transcript's documents.
   *
   * @throws \RuntimeException
   *   When the Solr write fails.
   */
  public function deleteTranscript(int $transcriptId, ?int $commitWithin = NULL): void {
    $this->sink->deleteTranscript($transcriptId, $commitWithin);
  }

  /**
   * Makes everything written so far visible.
   *
   * @throws \RuntimeException
   *   When the Solr request fails.
   */
  public function commit(): void {
    $this->sink->commit();
  }

  /**
   * Builds the documents of the given transcripts' live units.
   *
   * Soft-deleted or missing transcripts contribute none.
   *
   * @param int[] $transcriptIds
   *   Transcripts to read.
   * @param int[]|null $unitIds
   *   Only these units of them, or NULL for all.
   *
   * @return array<int, array<string, mixed>>
   *   Documents, grouped by transcript, units in sequence order.
   */
  public function documents(array $transcriptIds, ?array $unitIds = NULL): array {
    if ($unitIds === []) {
      return [];
    }
    if (!$transcriptIds) {
      return [];
    }
    $transcripts = $this->database->select('av_transcript', 't')
      ->fields('t', ['id', 'node', 'tiers'])
      ->condition('t.id', $transcriptIds, 'IN')
      ->condition('t.deleted', 0)
      ->execute()
      ->fetchAllAssoc('id');
    if (!$transcripts) {
      return [];
    }
    $query = $this->database->select('av_tcu', 'u')
      ->fields('u', ['id', 'transcript', 'start', 'end', 'tiers', 'speakers'])
      ->condition('u.transcript', array_keys($transcripts), 'IN')
      ->condition('u.deleted', 0);
    if ($unitIds !== NULL) {
      $query->condition('u.id', $unitIds, 'IN');
    }
    $rows = $query
      ->orderBy('u.transcript')
      ->orderBy('u.sequence')
      ->orderBy('u.id')
      ->execute();

    $docs = [];
    foreach ($rows as $row) {
      $transcript = $transcripts[$row->transcript];
      $docs[] = $this->builder->build(
        (int) $row->transcript,
        $transcript->node === NULL ? NULL : (int) $transcript->node,
        self::decodeList($transcript->tiers),
        [
          'id' => (int) $row->id,
          'start' => $row->start,
          'end' => $row->end,
          'tiers' => self::decodeMap($row->tiers),
          'speakers' => self::decodeMap($row->speakers),
        ],
      );
    }
    return $docs;
  }

  /**
   * Decodes a JSON object column; NULL, empty or malformed gives [].
   *
   * @return array<string, string>
   *   The map.
   */
  private static function decodeMap(?string $raw): array {
    $decoded = ($raw === NULL || $raw === '') ? NULL : json_decode($raw, TRUE);
    return is_array($decoded) ? $decoded : [];
  }

  /**
   * Decodes a JSON list column; NULL, empty or malformed gives [].
   *
   * @return string[]
   *   The list.
   */
  private static function decodeList(?string $raw): array {
    $decoded = ($raw === NULL || $raw === '') ? NULL : json_decode($raw, TRUE);
    return is_array($decoded) ? array_values($decoded) : [];
  }

}
