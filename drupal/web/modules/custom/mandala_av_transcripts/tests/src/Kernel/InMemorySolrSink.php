<?php

declare(strict_types=1);

namespace Drupal\Tests\mandala_av_transcripts\Kernel;

use Drupal\mandala_av_transcripts\Index\TranscriptSolrSink;

/**
 * A transcript-core sink backed by an array, for the audit's Kernel test.
 *
 * Writes change $docs (keyed by `id`) as Solr would, with no commit step, and
 * the audit's two reads answer from it. Static, because the container builds
 * the instance.
 */
class InMemorySolrSink extends TranscriptSolrSink {

  /**
   * The "core": document id => document.
   *
   * @var array<string, array<string, mixed>>
   */
  public static array $docs = [];

  /**
   * Number of commit() calls.
   */
  public static int $commits = 0;

  /**
   * {@inheritdoc}
   */
  public function isConfigured(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function replaceTranscript(int $transcriptId, array $docs, ?int $commitWithin = NULL): void {
    $this->replaceTranscripts([$transcriptId], $docs, $commitWithin);
  }

  /**
   * {@inheritdoc}
   */
  public function replaceTranscripts(array $transcriptIds, array $docs, ?int $commitWithin = NULL): void {
    self::$docs = array_filter(self::$docs, static fn(array $doc): bool => !in_array($doc['is_trid'] ?? NULL, $transcriptIds, TRUE));
    $this->addDocuments($docs, $commitWithin);
  }

  /**
   * {@inheritdoc}
   */
  public function addDocuments(array $docs, ?int $commitWithin = NULL): void {
    foreach ($docs as $doc) {
      self::$docs[$doc['id']] = $doc;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function deleteDocuments(array $ids, ?int $commitWithin = NULL): void {
    foreach ($ids as $id) {
      unset(self::$docs[$id]);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function deleteTranscript(int $transcriptId, ?int $commitWithin = NULL): void {
    $this->replaceTranscripts([$transcriptId], [], $commitWithin);
  }

  /**
   * {@inheritdoc}
   */
  public function deleteAll(?int $commitWithin = NULL): void {
    self::$docs = [];
  }

  /**
   * {@inheritdoc}
   */
  public function deleteUnattached(?int $commitWithin = NULL): void {
    self::$docs = array_filter(self::$docs, static fn(array $doc): bool => isset($doc['is_trid']));
  }

  /**
   * {@inheritdoc}
   */
  public function commit(): void {
    self::$commits++;
  }

  /**
   * {@inheritdoc}
   */
  public function transcriptCounts(): array {
    $counts = [];
    foreach (self::$docs as $doc) {
      if (isset($doc['is_trid'])) {
        $counts[$doc['is_trid']] = ($counts[$doc['is_trid']] ?? 0) + 1;
      }
    }
    return ['total' => count(self::$docs), 'counts' => $counts];
  }

  /**
   * {@inheritdoc}
   */
  public function documentCursor(array $fields, int $rows = 5000): \Generator {
    $docs = self::$docs;
    ksort($docs, SORT_STRING);
    foreach ($docs as $doc) {
      yield array_intersect_key($doc, array_flip($fields));
    }
  }

  /**
   * Empties the core.
   */
  public static function reset(): void {
    self::$docs = [];
    self::$commits = 0;
  }

}
