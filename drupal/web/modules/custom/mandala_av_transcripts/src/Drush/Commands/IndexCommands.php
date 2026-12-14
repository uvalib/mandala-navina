<?php

declare(strict_types=1);

namespace Drupal\mandala_av_transcripts\Drush\Commands;

use Drupal\mandala_av_transcripts\Index\TranscriptIndexAuditor;
use Drupal\mandala_av_transcripts\Index\TranscriptIndexer;
use Drupal\mandala_av_transcripts\Index\TranscriptIndexRetry;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;

/**
 * Writes transcripts to the `mandala-av-transcripts` Solr core (Sprint 4 T4).
 *
 * Targets mandala_av_transcripts.settings:solr_master_url. On DDEV that is
 * blank unless MANDALA_DDEV_TRANSCRIPTS_SOLR_URL is set, and these commands
 * then fail instead of writing anywhere (see settings.php).
 */
class IndexCommands extends DrushCommands {

  use AutowireTrait;

  public function __construct(
    private readonly TranscriptIndexer $indexer,
    private readonly TranscriptIndexRetry $retry,
    private readonly TranscriptIndexAuditor $auditor,
  ) {
    parent::__construct();
  }

  /**
   * Re-index one transcript (or remove it, if it is soft-deleted or gone).
   */
  #[CLI\Command(name: 'av-transcripts:index', aliases: ['avt-index'])]
  #[CLI\Argument(name: 'trid', description: 'Transcript id (D7 trid).')]
  #[CLI\Usage(name: 'drush av-transcripts:index 2375', description: 'Re-index 2375 and commit.')]
  public function index(int $trid): void {
    $this->requireConfigured();
    $count = $this->indexer->indexTranscript($trid);
    $this->indexer->commit();
    $this->logger()->success(dt('Transcript @trid: @count unit documents written and committed.', [
      '@trid' => $trid,
      '@count' => $count,
    ]));
  }

  /**
   * Re-index every live transcript, then commit once.
   */
  #[CLI\Command(name: 'av-transcripts:index-all', aliases: ['avt-index-all'])]
  #[CLI\Option(name: 'batch-size', description: 'Units per update request.')]
  #[CLI\Option(name: 'clear', description: 'Delete every document in the core first.')]
  #[CLI\Usage(name: 'drush av-transcripts:index-all', description: 'Index all live transcripts.')]
  #[CLI\Usage(name: 'drush av-transcripts:index-all --clear', description: 'Empty the core, then index all.')]
  public function indexAll(array $options = ['batch-size' => TranscriptIndexer::BATCH_SIZE, 'clear' => FALSE]): void {
    $this->requireConfigured();
    $batchSize = max(1, (int) $options['batch-size']);
    $started = microtime(TRUE);
    $lastReport = 0;
    $totals = $this->indexer->indexAll($batchSize, (bool) $options['clear'], function (int $transcripts, int $units) use (&$lastReport, $started): void {
      if ($units - $lastReport >= 10000) {
        $lastReport = $units;
        $this->logger()->notice(dt('@t transcripts, @u units (@s s)', [
          '@t' => $transcripts,
          '@u' => $units,
          '@s' => round(microtime(TRUE) - $started),
        ]));
      }
    });
    $this->logger()->success(dt('Indexed @t transcripts, @u units in @r requests, committed (@s s).', [
      '@t' => $totals['transcripts'],
      '@u' => $totals['units'],
      '@r' => $totals['requests'],
      '@s' => round(microtime(TRUE) - $started, 1),
    ]));
  }

  /**
   * Remove one transcript's documents from the core.
   */
  #[CLI\Command(name: 'av-transcripts:delete', aliases: ['avt-delete'])]
  #[CLI\Argument(name: 'trid', description: 'Transcript id (D7 trid).')]
  #[CLI\Usage(name: 'drush av-transcripts:delete 2375', description: 'Delete transcript 2375\'s documents and commit.')]
  public function delete(int $trid): void {
    $this->requireConfigured();
    $this->indexer->deleteTranscript($trid);
    $this->indexer->commit();
    $this->logger()->success(dt('Transcript @trid: documents deleted and committed.', ['@trid' => $trid]));
  }

  /**
   * Show the retry table: counts, then the rows (failed first).
   */
  #[CLI\Command(name: 'av-transcripts:queue-status', aliases: ['avt-queue'])]
  #[CLI\Option(name: 'limit', description: 'Rows to list.')]
  #[CLI\Usage(name: 'drush av-transcripts:queue-status', description: 'Depth, oldest entry, and each row with its last error.')]
  public function queueStatus(array $options = ['limit' => 50]): void {
    $summary = $this->retry->summary();
    $this->output()->writeln(dt('Pending: @p (@d due now). Failed (gave up): @f. Oldest entry: @o.', [
      '@p' => $summary['pending'],
      '@d' => $summary['due'],
      '@f' => $summary['failed'],
      '@o' => $summary['oldest'] === NULL ? dt('none') : self::when($summary['oldest']),
    ]));
    $rows = [];
    foreach ($this->retry->rows(max(1, (int) $options['limit'])) as $row) {
      $rows[] = [
        $row['transcript_id'],
        $row['failed'] ? 'FAILED' : 'pending',
        $row['attempts'] . '/' . TranscriptIndexRetry::MAX_ATTEMPTS,
        $row['failed'] ? '-' : self::when((int) $row['next_attempt']),
        self::when((int) $row['first_failed']),
        mb_strimwidth((string) $row['last_error'], 0, 120, '...'),
      ];
    }
    if ($rows) {
      $this->io()->table(['Transcript', 'State', 'Attempts', 'Next try', 'First failed', 'Last error'], $rows);
    }
  }

  /**
   * Retry the due rows now, as cron would.
   */
  #[CLI\Command(name: 'av-transcripts:queue-run', aliases: ['avt-queue-run'])]
  #[CLI\Option(name: 'limit', description: 'Rows to try at most.')]
  #[CLI\Usage(name: 'drush av-transcripts:queue-run', description: 'Retry due rows; stops at the first failure.')]
  public function queueRun(array $options = ['limit' => TranscriptIndexRetry::CRON_LIMIT]): void {
    $this->requireConfigured();
    $result = $this->retry->processDue(max(1, (int) $options['limit']));
    $message = dt('Tried @t, succeeded @s, gave up @g.', [
      '@t' => $result['tried'],
      '@s' => $result['succeeded'],
      '@g' => $result['gave_up'],
    ]);
    if ($result['stopped']) {
      $this->logger()->warning($message . ' ' . dt('Stopped at a failure; see av-transcripts:queue-status.'));
      return;
    }
    $this->logger()->success($message);
  }

  /**
   * Put transcripts back in line: given ids, or every failed row.
   */
  #[CLI\Command(name: 'av-transcripts:queue-retry', aliases: ['avt-queue-retry'])]
  #[CLI\Argument(name: 'trids', description: 'Transcript ids, comma-separated (added if not queued).')]
  #[CLI\Option(name: 'all-failed', description: 'Re-queue every row that gave up.')]
  #[CLI\Usage(name: 'drush av-transcripts:queue-retry --all-failed', description: 'Give every failed row a fresh set of attempts.')]
  #[CLI\Usage(name: 'drush av-transcripts:queue-retry 2375,2380', description: 'Queue these two for the next run.')]
  public function queueRetry(string $trids = '', array $options = ['all-failed' => FALSE]): void {
    $ids = array_values(array_filter(array_map('intval', explode(',', $trids))));
    if ((bool) $options['all-failed'] === (bool) $ids) {
      throw new \InvalidArgumentException(dt('Give either transcript ids or --all-failed.'));
    }
    $count = $this->retry->retry($options['all-failed'] ? NULL : $ids);
    $this->logger()->success(dt('@n transcripts queued; they run on the next cron or av-transcripts:queue-run.', ['@n' => $count]));
  }

  /**
   * Compare the core with the database; with --fix, repair what differs.
   *
   * Exits nonzero when drift is found and not fixed.
   */
  #[CLI\Command(name: 'av-transcripts:audit', aliases: ['avt-audit'])]
  #[CLI\Option(name: 'deep', description: 'Also compare every document id, transcript and node with the live units (pages through the whole core).')]
  #[CLI\Option(name: 'fix', description: 'Re-index every transcript reported, delete documents with no is_trid, and clear those transcripts\' retry rows.')]
  #[CLI\Option(name: 'limit', description: 'Transcripts to list per class.')]
  #[CLI\Usage(name: 'drush av-transcripts:audit', description: 'Compare unit counts per transcript (one query each side).')]
  #[CLI\Usage(name: 'drush av-transcripts:audit --deep', description: 'Also find wrong units and stale node ids where counts agree.')]
  #[CLI\Usage(name: 'drush av-transcripts:audit --deep --fix', description: 'Report, then re-index what differs, and commit.')]
  public function audit(array $options = ['deep' => FALSE, 'fix' => FALSE, 'limit' => 20]): int {
    $this->requireConfigured();
    $started = microtime(TRUE);
    $deep = (bool) $options['deep'];
    $fix = (bool) $options['fix'];
    $limit = max(1, (int) $options['limit']);
    $report = $this->auditor->audit($deep, $fix);

    $this->output()->writeln(dt('Database: @t live transcripts, @u live units. Core: @d documents. (@s s)', [
      '@t' => $report['transcripts'],
      '@u' => $report['units'],
      '@d' => $report['documents'],
      '@s' => round(microtime(TRUE) - $started, 1),
    ]));
    $this->reportClass(dt('Missing (live, no documents)'), $report['missing'], $limit, static fn(int $n): string => dt('@n units', ['@n' => $n]));
    $this->reportClass(dt('Extra (soft-deleted or gone, still indexed)'), $report['extra'], $limit, static fn(int $n): string => dt('@n documents', ['@n' => $n]));
    $this->reportClass(dt('Mismatched (unit counts differ)'), $report['mismatched'], $limit, static fn(array $c): string => dt('database @d, core @s', [
      '@d' => $c['database'],
      '@s' => $c['solr'],
    ]));
    if ($deep) {
      $this->reportClass(dt('Differs (counts agree, documents do not)'), $report['differs'], $limit, static fn(array $c): string => dt('@m missing, @e extra, @w with a stale node id', [
        '@m' => $c['missing_units'],
        '@e' => $c['extra_units'],
        '@w' => $c['wrong_node'],
      ]));
    }
    if ($report['unattached'] > 0) {
      $this->logger()->warning(dt('Documents with no is_trid: @n.', ['@n' => $report['unattached']]));
    }

    if (!TranscriptIndexAuditor::hasDrift($report)) {
      $this->logger()->success($deep ? dt('In step (deep check).') : dt('In step (counts). The deep check (--deep) also compares each document.'));
      return self::EXIT_SUCCESS;
    }
    if ($report['fixed'] !== NULL) {
      $this->logger()->success(dt('Repaired: @t transcripts re-indexed (@u unit documents, @r requests), @x unattached documents deleted, committed.', [
        '@t' => $report['fixed']['transcripts'],
        '@u' => $report['fixed']['units'],
        '@r' => $report['fixed']['requests'],
        '@x' => $report['fixed']['unattached_deleted'],
      ]));
      return self::EXIT_SUCCESS;
    }
    $this->logger()->warning(dt('Drift found. Re-run with --fix to re-index those transcripts.'));
    return self::EXIT_FAILURE;
  }

  /**
   * Prints one audit class: its count, then up to $limit transcripts.
   *
   * @param string $label
   *   The class.
   * @param array<int, mixed> $items
   *   Transcript id => detail.
   * @param int $limit
   *   Transcripts to list.
   * @param callable $describe
   *   Turns a detail into text.
   */
  private function reportClass(string $label, array $items, int $limit, callable $describe): void {
    $this->output()->writeln(sprintf('%s: %d', $label, count($items)));
    foreach (array_slice($items, 0, $limit, TRUE) as $trid => $detail) {
      $this->output()->writeln(sprintf('  %d  %s', $trid, $describe($detail)));
    }
    if (count($items) > $limit) {
      $this->output()->writeln('  ' . dt('... @n more (--limit)', ['@n' => count($items) - $limit]));
    }
  }

  /**
   * A Unix time as local date and time.
   */
  private static function when(int $timestamp): string {
    return date('Y-m-d H:i:s', $timestamp);
  }

  /**
   * Stops with a clear message when no core URL is set.
   */
  private function requireConfigured(): void {
    if (!$this->indexer->isConfigured()) {
      throw new \RuntimeException(dt('mandala_av_transcripts.settings:solr_master_url is not set here, so transcript indexing is off. On DDEV, set MANDALA_DDEV_TRANSCRIPTS_SOLR_URL to a local Solr.'));
    }
  }

}
