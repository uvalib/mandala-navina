<?php

declare(strict_types=1);

namespace Drupal\mandala_av_transcripts\Index;

use Drupal\mandala_av_transcripts\Event\TranscriptEvent;
use Drupal\mandala_av_transcripts\Event\TranscriptEvents;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Keeps the `mandala-av-transcripts` core current as transcripts change.
 *
 * T4 phase 3 (docs/planning/t4-transcript-core-indexing-plan.md):
 * - UNIT_SAVED and UNIT_DELETED re-index that one unit: its document is
 *   written if the unit and its transcript are live, deleted otherwise.
 * - TRANSCRIPT_SAVED and UNITS_REPLACED re-index the whole transcript (one
 *   request: delete by `is_trid`, then the live units). That covers a tier-list
 *   change, a move to another node (the documents carry `nid`), a restore, and
 *   any bulk unit operation.
 * - TRANSCRIPT_DELETED deletes the transcript's documents (soft or hard).
 *
 * Each handler reads the database rather than trusting the event, so a late or
 * repeated event writes the right thing. Writes carry commitWithin, so an edit
 * shows within about a second.
 *
 * It does nothing when the core URL is blank (DDEV, CI), and nothing while a
 * migration import or rollback runs in this process: a migration re-writes
 * thousands of transcripts, and the sanctioned way to index after one is
 * `drush av-transcripts:index-all` (then the audit, phase 5), as for kmassets.
 * That includes the one UNITS_REPLACED per transcript that the T5 migration
 * subscriber releases on POST_IMPORT: suppression starts before any other
 * PRE_* handler and ends after every other POST_* handler.
 *
 * A failed write never reaches the save that caused it: the transcript goes
 * onto the retry table (TranscriptIndexRetry, T4 phase 4), which cron retries
 * as a whole-transcript re-index. A whole-transcript write that succeeds clears
 * the transcript's retry row, since its documents are then current.
 *
 * Migrate events are named by string, not MigrateEvents::*, so this module does
 * not need the migrate module (Kernel tests run without it).
 */
class TranscriptIndexSubscriber implements EventSubscriberInterface {

  /**
   * Solr commitWithin for event-driven writes, in ms (plan open question 1).
   */
  public const COMMIT_WITHIN = 1000;

  /**
   * Migrations running in this process (import or rollback).
   *
   * A count, not a flag, so overlapping runs (a migration that triggers
   * another) only resume indexing when the last one ends. Process scoped: a run
   * that dies before its POST_* event takes the count with it.
   */
  private int $migrations = 0;

  public function __construct(
    private readonly TranscriptIndexer $indexer,
    private readonly TranscriptIndexRetry $retry,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      TranscriptEvents::UNIT_SAVED => 'onUnit',
      TranscriptEvents::UNIT_DELETED => 'onUnit',
      TranscriptEvents::TRANSCRIPT_SAVED => 'onTranscript',
      TranscriptEvents::UNITS_REPLACED => 'onTranscript',
      TranscriptEvents::TRANSCRIPT_DELETED => 'onTranscriptDeleted',
      'migrate.pre_import' => ['migrationStarted', 1000],
      'migrate.pre_rollback' => ['migrationStarted', 1000],
      'migrate.post_import' => ['migrationEnded', -1000],
      'migrate.post_rollback' => ['migrationEnded', -1000],
    ];
  }

  /**
   * Re-indexes the unit an event names.
   */
  public function onUnit(TranscriptEvent $event): void {
    if ($event->unitId === NULL || !$this->active()) {
      return;
    }
    $this->attempt($event, 'unit ' . $event->unitId, fn () => $this->indexer->indexUnit($event->unitId, self::COMMIT_WITHIN));
  }

  /**
   * Re-indexes the whole transcript an event names.
   */
  public function onTranscript(TranscriptEvent $event): void {
    if (!$this->active()) {
      return;
    }
    $this->attempt($event, 'transcript', fn () => $this->indexer->indexTranscript($event->transcriptId, self::COMMIT_WITHIN), TRUE);
  }

  /**
   * Deletes the documents of the transcript an event names.
   */
  public function onTranscriptDeleted(TranscriptEvent $event): void {
    if (!$this->active()) {
      return;
    }
    $this->attempt($event, 'transcript delete', fn () => $this->indexer->deleteTranscript($event->transcriptId, self::COMMIT_WITHIN), TRUE);
  }

  /**
   * A migration import or rollback began (migrate PRE_* events).
   */
  public function migrationStarted(): void {
    $this->migrations++;
  }

  /**
   * A migration import or rollback ended (migrate POST_* events).
   */
  public function migrationEnded(): void {
    $this->migrations = max(0, $this->migrations - 1);
  }

  /**
   * Whether a migration is running in this process.
   */
  public function isSuppressed(): bool {
    return $this->migrations > 0;
  }

  /**
   * Whether event-driven indexing should run now.
   */
  private function active(): bool {
    return $this->migrations === 0 && $this->indexer->isConfigured();
  }

  /**
   * Runs one write; a failure is queued for retry, never thrown.
   *
   * The events come from postSave()/postDelete() inside the storage
   * transaction, so the retry row is written in the same transaction as the
   * save: if the save rolls back, so does the row, and there is nothing to
   * retry. The notifier already catches what escapes; catching here as well
   * means the failure is queued and the log names the transcript.
   *
   * @param \Drupal\mandala_av_transcripts\Event\TranscriptEvent $event
   *   The event being handled.
   * @param string $what
   *   What was written, for the log.
   * @param callable $write
   *   The write.
   * @param bool $wholeTranscript
   *   Whether the write covered the whole transcript, so success makes any
   *   pending retry of it unnecessary.
   */
  private function attempt(TranscriptEvent $event, string $what, callable $write, bool $wholeTranscript = FALSE): void {
    try {
      $write();
    }
    catch (\Throwable $e) {
      $this->logger->warning('Transcript core write failed (@what) for transcript @trid: @message. Queued for retry.', [
        '@what' => $what,
        '@trid' => $event->transcriptId,
        '@message' => $e->getMessage(),
      ]);
      $this->queue($event->transcriptId, $e->getMessage());
      return;
    }
    if ($wholeTranscript) {
      $this->forget($event->transcriptId);
    }
  }

  /**
   * Queues a transcript for retry; if even that fails, logs the repair command.
   */
  private function queue(int $transcriptId, string $error): void {
    try {
      $this->retry->enqueue($transcriptId, $error);
    }
    catch (\Throwable $e) {
      $this->logger->error('Could not queue transcript @trid for a transcript-core retry: @message. Repair with: drush av-transcripts:index @trid', [
        '@trid' => $transcriptId,
        '@message' => $e->getMessage(),
      ]);
    }
  }

  /**
   * Drops a transcript's retry row after a successful whole-transcript write.
   */
  private function forget(int $transcriptId): void {
    try {
      $this->retry->resolve($transcriptId);
    }
    catch (\Throwable $e) {
      // Harmless: the retry re-indexes the same documents later.
      $this->logger->notice('Could not clear the transcript-core retry row for transcript @trid: @message', [
        '@trid' => $transcriptId,
        '@message' => $e->getMessage(),
      ]);
    }
  }

}
