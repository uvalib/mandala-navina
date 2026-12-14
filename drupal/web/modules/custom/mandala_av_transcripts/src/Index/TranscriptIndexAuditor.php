<?php

declare(strict_types=1);

namespace Drupal\mandala_av_transcripts\Index;

use Drupal\Core\Database\Connection;

/**
 * Compares the `mandala-av-transcripts` core with the database (T4 phase 5).
 *
 * The event subscriber and the retry table keep the core in step, but writes
 * can still be lost: during a migration (the subscriber is off), when a save
 * rolls back after its write, or when a retry gives up. This finds that drift
 * and, with $fix, re-indexes the transcripts concerned from the database.
 *
 * The quick check is one facet query: live unit counts per transcript in the
 * database against document counts per `is_trid` in Solr. It reports:
 *
 *  - missing: a live transcript with live units has no documents.
 *  - extra: documents for a transcript that is soft-deleted or gone.
 *  - mismatched: both sides have the transcript, with different counts.
 *  - unattached: documents with no `is_trid` (counted only; the builder
 *    always sets it).
 *
 * The deep check also pages through every document (`id`, `is_trid`, `nid`)
 * and compares it with the live units, so it finds drift that leaves the
 * counts equal: a unit document missing and another extra, a document under
 * the wrong transcript, or a stale `nid` after a transcript moved node. It
 * reports those transcripts as `differs`. Neither check compares text: a lost
 * edit to a unit's text needs `av-transcripts:index` or `index-all`.
 *
 * The audit reads the database, then Solr, while edits may go on; a
 * transcript edited in between can show as drift. The repair re-indexes from
 * the database, so repairing a false positive is harmless.
 */
class TranscriptIndexAuditor {

  public function __construct(
    private readonly Connection $database,
    private readonly TranscriptIndexer $indexer,
    private readonly TranscriptSolrSink $sink,
    private readonly TranscriptIndexRetry $retry,
  ) {}

  /**
   * Audits the core, and optionally repairs it.
   *
   * @param bool $deep
   *   Also compare every document with the live units.
   * @param bool $fix
   *   Re-index every transcript reported, delete unattached documents, and
   *   clear those transcripts' retry rows.
   *
   * @return array
   *   Keys:
   *   - transcripts, units: live transcripts and live units in the database.
   *   - documents: documents in the core.
   *   - missing: transcript id => live unit count.
   *   - extra: transcript id => document count.
   *   - mismatched: transcript id => ['database' => int, 'solr' => int].
   *   - unattached: number of documents with no `is_trid`.
   *   - differs: transcript id => ['missing_units' => int, 'extra_units' =>
   *     int, 'wrong_node' => int]; empty unless $deep.
   *   - fixed: NULL, or the indexer's totals plus `unattached_deleted`.
   *
   * @throws \RuntimeException
   *   When indexing is not configured, or a Solr request fails.
   */
  public function audit(bool $deep = FALSE, bool $fix = FALSE): array {
    if (!$this->sink->isConfigured()) {
      throw new \RuntimeException('mandala_av_transcripts.settings:solr_master_url is not set; transcript indexing is off here.');
    }

    $expected = $this->database->query(
      'SELECT t.id, COUNT(u.id) AS n FROM {av_transcript} t
       LEFT JOIN {av_tcu} u ON u.transcript = t.id AND u.deleted = 0
       WHERE t.deleted = 0 GROUP BY t.id ORDER BY t.id'
    )->fetchAllKeyed();
    $expected = array_map('intval', $expected);
    $solr = $this->sink->transcriptCounts();

    $report = [
      'transcripts' => count($expected),
      'units' => array_sum($expected),
      'documents' => $solr['total'],
      'missing' => [],
      'extra' => [],
      'mismatched' => [],
      'unattached' => $solr['total'] - array_sum($solr['counts']),
      'differs' => [],
      'fixed' => NULL,
    ];

    foreach ($expected as $trid => $n) {
      $found = $solr['counts'][$trid] ?? 0;
      if ($n > 0 && $found === 0) {
        $report['missing'][$trid] = $n;
      }
      elseif ($found !== $n) {
        $report['mismatched'][$trid] = ['database' => $n, 'solr' => $found];
      }
    }
    foreach ($solr['counts'] as $trid => $found) {
      if (!isset($expected[$trid])) {
        $report['extra'][$trid] = $found;
      }
    }
    ksort($report['extra']);

    if ($deep) {
      $flagged = $report['missing'] + $report['extra'] + $report['mismatched'];
      $report['differs'] = array_diff_key($this->deepCompare(), $flagged);
    }

    if ($fix) {
      $report['fixed'] = $this->repair($report);
    }
    return $report;
  }

  /**
   * Whether a report found anything to repair.
   */
  public static function hasDrift(array $report): bool {
    return $report['missing'] || $report['extra'] || $report['mismatched'] || $report['differs'] || $report['unattached'] > 0;
  }

  /**
   * Compares every document with the live units.
   *
   * Holds two integer maps (unit id => transcript id, transcript id => node
   * id), about 20 MB for the 243,005 units on dev-0.
   *
   * @return array<int, array{missing_units: int, extra_units: int, wrong_node: int}>
   *   Per transcript with any difference. A document whose id does not have
   *   the unit form counts as an extra unit of its `is_trid`.
   */
  private function deepCompare(): array {
    $unitTranscript = [];
    $rows = $this->database->query(
      'SELECT u.id, u.transcript FROM {av_tcu} u
       INNER JOIN {av_transcript} t ON t.id = u.transcript AND t.deleted = 0
       WHERE u.deleted = 0'
    );
    foreach ($rows as $row) {
      $unitTranscript[(int) $row->id] = (int) $row->transcript;
    }
    $transcriptNode = [];
    $rows = $this->database->query('SELECT id, node FROM {av_transcript} WHERE deleted = 0');
    foreach ($rows as $row) {
      $transcriptNode[(int) $row->id] = $row->node === NULL ? NULL : (int) $row->node;
    }

    $differs = [];
    $note = static function (int $trid, string $what) use (&$differs): void {
      $differs[$trid] ??= ['missing_units' => 0, 'extra_units' => 0, 'wrong_node' => 0];
      $differs[$trid][$what]++;
    };
    $prefix = TranscriptDocBuilder::ID_PREFIX;
    foreach ($this->sink->documentCursor(['id', 'is_trid', 'nid']) as $doc) {
      if (!isset($doc['is_trid'])) {
        // Counted as unattached by the quick check.
        continue;
      }
      $trid = (int) $doc['is_trid'];
      $id = (string) ($doc['id'] ?? '');
      $unit = str_starts_with($id, $prefix) ? substr($id, strlen($prefix)) : '';
      if ($unit === '' || !ctype_digit($unit) || !isset($unitTranscript[(int) $unit])) {
        $note($trid, 'extra_units');
        continue;
      }
      $owner = $unitTranscript[(int) $unit];
      unset($unitTranscript[(int) $unit]);
      if ($owner !== $trid) {
        // Filed under the wrong transcript: wrong for both.
        $note($trid, 'extra_units');
        $note($owner, 'missing_units');
        continue;
      }
      $nid = isset($doc['nid']) ? (int) $doc['nid'] : NULL;
      if ($nid !== $transcriptNode[$trid]) {
        $note($trid, 'wrong_node');
      }
    }
    foreach ($unitTranscript as $trid) {
      $note($trid, 'missing_units');
    }
    ksort($differs);
    return $differs;
  }

  /**
   * Re-indexes every transcript a report names, and clears their retry rows.
   *
   * @return array{transcripts: int, units: int, requests: int, unattached_deleted: int}
   *   The indexer's totals, and how many unattached documents were deleted.
   */
  private function repair(array $report): array {
    if ($report['unattached'] > 0) {
      $this->sink->deleteUnattached();
    }
    $ids = array_keys($report['missing'] + $report['extra'] + $report['mismatched'] + $report['differs']);
    $totals = $ids ? $this->indexer->indexTranscripts($ids) : ['transcripts' => 0, 'units' => 0, 'requests' => 0];
    if (!$ids && $report['unattached'] > 0) {
      $this->indexer->commit();
    }
    foreach ($ids as $trid) {
      $this->retry->resolve((int) $trid);
    }
    return $totals + ['unattached_deleted' => $report['unattached']];
  }

}
