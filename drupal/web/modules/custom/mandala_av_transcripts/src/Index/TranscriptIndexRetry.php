<?php

declare(strict_types=1);

namespace Drupal\mandala_av_transcripts\Index;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Statement\FetchAs;
use Psr\Log\LoggerInterface;

/**
 * Transcripts whose Solr write failed, retried with backoff (T4 phase 4).
 *
 * One row per transcript in {mandala_av_transcripts_index_retry}, not Drupal's
 * Queue API: a transcript edited many times during a Solr outage needs one
 * entry, not one per edit; the attempt count has to change on each retry; and
 * entries that gave up have to be listable. A retry always re-indexes the
 * whole transcript (TranscriptIndexer::indexTranscript()), which is idempotent
 * and also covers a failed delete: indexing a soft-deleted or missing
 * transcript removes its documents.
 *
 * Lifecycle of a row:
 * - enqueue() after a failed write: pending, due at once (the next cron).
 * - processDue() (cron, or `drush av-transcripts:queue-run`) retries due rows:
 *   success removes the row; failure counts an attempt and pushes the next one
 *   back (doubling from BACKOFF_BASE, capped at BACKOFF_MAX); after
 *   MAX_ATTEMPTS failures the row is marked failed and is no longer retried.
 * - A failed row stays until someone re-queues it (retry()), or a later write
 *   of the whole transcript succeeds (resolve()), or it fails again from a new
 *   edit (enqueue() puts it back to pending with a fresh count).
 *
 * A run stops at its first failure: if Solr is down, every row would fail the
 * same way, each after an HTTP timeout, inside a cron run. Rows behind it wait
 * for the next run; the one that failed moves back by its backoff.
 *
 * Cron cadence decides the real retry rate: automated_cron runs every 3 hours
 * on dev-0, so with MAX_ATTEMPTS 5 a transcript is marked failed after about
 * 15 hours of failures. See docs/dev-notes/howto-transcript-index-retry.md.
 */
class TranscriptIndexRetry {

  public const TABLE = 'mandala_av_transcripts_index_retry';

  /**
   * Failed retries before a row is marked failed.
   */
  public const MAX_ATTEMPTS = 5;

  /**
   * Delay after the first failed retry, in seconds; doubles after each.
   */
  public const BACKOFF_BASE = 900;

  /**
   * Longest delay between retries, in seconds.
   */
  public const BACKOFF_MAX = 10800;

  /**
   * Rows a cron run processes at most.
   */
  public const CRON_LIMIT = 50;

  /**
   * Longest error message kept, in characters.
   */
  private const ERROR_LENGTH = 1000;

  public function __construct(
    private readonly Connection $database,
    private readonly TranscriptIndexer $indexer,
    private readonly TimeInterface $time,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Records a failed write for a transcript.
   *
   * A new row is due at once. A pending row keeps its attempt count and due
   * time (an outage should not reset the backoff on every edit); a failed row
   * goes back to pending with a fresh count, because a new edit has failed.
   */
  public function enqueue(int $transcriptId, string $error): void {
    $now = $this->time->getCurrentTime();
    $error = mb_substr($error, 0, self::ERROR_LENGTH);
    $row = $this->database->select(self::TABLE, 'r')
      ->fields('r', ['failed'])
      ->condition('r.transcript_id', $transcriptId)
      ->execute()
      ->fetchAssoc();
    if ($row === FALSE) {
      $this->database->insert(self::TABLE)->fields([
        'transcript_id' => $transcriptId,
        'failed' => 0,
        'attempts' => 0,
        'next_attempt' => $now,
        'first_failed' => $now,
        'last_failed' => $now,
        'last_error' => $error,
      ])->execute();
      return;
    }
    $fields = ['last_failed' => $now, 'last_error' => $error];
    if ((int) $row['failed'] === 1) {
      $fields += ['failed' => 0, 'attempts' => 0, 'next_attempt' => $now];
    }
    $this->database->update(self::TABLE)
      ->fields($fields)
      ->condition('transcript_id', $transcriptId)
      ->execute();
  }

  /**
   * Drops a transcript's row: its documents are now current.
   */
  public function resolve(int $transcriptId): void {
    $this->database->delete(self::TABLE)
      ->condition('transcript_id', $transcriptId)
      ->execute();
  }

  /**
   * Retries the rows that are due, oldest due first.
   *
   * Does nothing when no core URL is set (the rows wait; nothing is counted).
   *
   * @param int $limit
   *   Rows to try at most.
   *
   * @return array{tried: int, succeeded: int, gave_up: int, stopped: bool}
   *   What happened; `stopped` is TRUE when a failure ended the run early.
   */
  public function processDue(int $limit = self::CRON_LIMIT): array {
    $result = ['tried' => 0, 'succeeded' => 0, 'gave_up' => 0, 'stopped' => FALSE];
    if (!$this->indexer->isConfigured()) {
      return $result;
    }
    $now = $this->time->getCurrentTime();
    $rows = $this->database->select(self::TABLE, 'r')
      ->fields('r', ['transcript_id', 'attempts'])
      ->condition('r.failed', 0)
      ->condition('r.next_attempt', $now, '<=')
      ->orderBy('r.next_attempt')
      ->orderBy('r.transcript_id')
      ->range(0, max(1, $limit))
      ->execute()
      ->fetchAllKeyed();
    foreach ($rows as $trid => $attempts) {
      $result['tried']++;
      try {
        $this->indexer->indexTranscript((int) $trid, TranscriptIndexSubscriber::COMMIT_WITHIN);
        $this->resolve((int) $trid);
        $result['succeeded']++;
      }
      catch (\Throwable $e) {
        if ($this->recordFailure((int) $trid, (int) $attempts + 1, $e->getMessage())) {
          $result['gave_up']++;
        }
        $result['stopped'] = TRUE;
        break;
      }
    }
    return $result;
  }

  /**
   * Puts transcripts back in line, due at once with a fresh attempt count.
   *
   * @param int[]|null $transcriptIds
   *   Transcripts to re-queue (added if they have no row, e.g. to repair one
   *   the audit found); NULL for every failed row.
   *
   * @return int
   *   Rows re-queued or added.
   */
  public function retry(?array $transcriptIds = NULL): int {
    $now = $this->time->getCurrentTime();
    $reset = ['failed' => 0, 'attempts' => 0, 'next_attempt' => $now];
    if ($transcriptIds === NULL) {
      return (int) $this->database->update(self::TABLE)
        ->fields($reset)
        ->condition('failed', 1)
        ->execute();
    }
    $count = 0;
    foreach (array_unique(array_map('intval', $transcriptIds)) as $trid) {
      $this->database->merge(self::TABLE)
        ->key('transcript_id', $trid)
        ->insertFields($reset + [
          'transcript_id' => $trid,
          'first_failed' => $now,
          'last_failed' => $now,
          'last_error' => 'Queued by hand.',
        ])
        ->updateFields($reset)
        ->execute();
      $count++;
    }
    return $count;
  }

  /**
   * Counts for a status line.
   *
   * @return array{pending: int, due: int, failed: int, oldest: ?int}
   *   Pending rows, how many of them are due now, failed rows, and the
   *   earliest first-failure time of any row (NULL when empty).
   */
  public function summary(): array {
    $now = $this->time->getCurrentTime();
    $row = $this->database->query(
      'SELECT SUM(failed = 0) AS pending, SUM(failed = 0 AND next_attempt <= :now) AS due,
         SUM(failed = 1) AS failed, MIN(first_failed) AS oldest
       FROM {' . self::TABLE . '}',
      [':now' => $now]
    )->fetchAssoc();
    return [
      'pending' => (int) ($row['pending'] ?? 0),
      'due' => (int) ($row['due'] ?? 0),
      'failed' => (int) ($row['failed'] ?? 0),
      'oldest' => isset($row['oldest']) ? (int) $row['oldest'] : NULL,
    ];
  }

  /**
   * Rows for a listing: failed first, then by due time.
   *
   * @return array<int, array<string, mixed>>
   *   Rows with every column.
   */
  public function rows(int $limit = 100): array {
    return $this->database->select(self::TABLE, 'r')
      ->fields('r')
      ->orderBy('r.failed', 'DESC')
      ->orderBy('r.next_attempt')
      ->orderBy('r.transcript_id')
      ->range(0, max(1, $limit))
      ->execute()
      ->fetchAll(FetchAs::Associative);
  }

  /**
   * Seconds to wait after the given number of failed retries.
   */
  public static function delay(int $attempts): int {
    return (int) min(self::BACKOFF_MAX, self::BACKOFF_BASE * (2 ** max(0, $attempts - 1)));
  }

  /**
   * Counts a failed retry; returns TRUE if the row is now marked failed.
   */
  private function recordFailure(int $transcriptId, int $attempts, string $error): bool {
    $now = $this->time->getCurrentTime();
    $gaveUp = $attempts >= self::MAX_ATTEMPTS;
    $this->database->update(self::TABLE)
      ->fields([
        'attempts' => $attempts,
        'failed' => $gaveUp ? 1 : 0,
        'next_attempt' => $now + self::delay($attempts),
        'last_failed' => $now,
        'last_error' => mb_substr($error, 0, self::ERROR_LENGTH),
      ])
      ->condition('transcript_id', $transcriptId)
      ->execute();
    if ($gaveUp) {
      $this->logger->error('Transcript core: gave up re-indexing transcript @trid after @n failed retries: @message. See drush av-transcripts:queue-status.', [
        '@trid' => $transcriptId,
        '@n' => $attempts,
        '@message' => $error,
      ]);
    }
    else {
      $this->logger->warning('Transcript core: retry @n of transcript @trid failed: @message. Next try in @delay s.', [
        '@trid' => $transcriptId,
        '@n' => $attempts,
        '@message' => $error,
        '@delay' => self::delay($attempts),
      ]);
    }
    return $gaveUp;
  }

}
