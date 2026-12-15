<?php

declare(strict_types=1);

namespace Drupal\mandala_av_transcripts\Index;

use Drupal\Core\Config\ConfigFactoryInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Writes unit documents to the `mandala-av-transcripts` Solr master.
 *
 * Modelled on KmassetDirectSink, with its own core URL
 * (mandala_av_transcripts.settings:solr_master_url; Spike 11 question 6).
 * Synchronous; failures throw and the caller decides what to do (phase 4 adds
 * a retry queue). An empty URL means indexing is off: isConfigured() is FALSE
 * and every write throws, so a drush run cannot silently do nothing. DDEV
 * blanks the URL unless MANDALA_DDEV_TRANSCRIPTS_SOLR_URL is set (see
 * settings.php).
 *
 * The core autoCommits with openSearcher=false, so nothing written here is
 * visible to readers until a commit: pass $commitWithin, or call commit().
 */
class TranscriptSolrSink {

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Whether a core URL is configured.
   */
  public function isConfigured(): bool {
    return $this->coreUrl(FALSE) !== '';
  }

  /**
   * Replaces a transcript's documents with the given ones, in one request.
   *
   * The delete (by is_trid) and the adds travel in a single update request, so
   * Solr applies them in order and no commit can land between them: a reader
   * never sees the transcript empty. An empty $docs just deletes.
   *
   * @param int $transcriptId
   *   The transcript id (is_trid).
   * @param array<int, array<string, mixed>> $docs
   *   Its unit documents (TranscriptDocBuilder output).
   * @param int|null $commitWithin
   *   Milliseconds within which Solr should make the change visible, or NULL
   *   to leave that to a later commit (bulk runs).
   *
   * @throws \RuntimeException
   *   On an HTTP error, or a Solr error response.
   */
  public function replaceTranscript(int $transcriptId, array $docs, ?int $commitWithin = NULL): void {
    $this->update(self::replacePayload([$transcriptId], $docs), $commitWithin);
  }

  /**
   * Replaces several transcripts' documents in one request (bulk runs).
   *
   * @param int[] $transcriptIds
   *   Every transcript whose documents are being replaced, including those
   *   that now have none.
   * @param array<int, array<string, mixed>> $docs
   *   The documents of all of them.
   * @param int|null $commitWithin
   *   As for replaceTranscript().
   *
   * @throws \RuntimeException
   *   On an HTTP error, or a Solr error response.
   */
  public function replaceTranscripts(array $transcriptIds, array $docs, ?int $commitWithin = NULL): void {
    $this->update(self::replacePayload($transcriptIds, $docs), $commitWithin);
  }

  /**
   * Deletes a transcript's documents.
   *
   * @throws \RuntimeException
   *   On an HTTP error, or a Solr error response.
   */
  public function deleteTranscript(int $transcriptId, ?int $commitWithin = NULL): void {
    $this->update(self::replacePayload([$transcriptId], []), $commitWithin);
  }

  /**
   * Adds (or overwrites, by `id`) the given documents.
   *
   * For a single unit edit (the event subscriber). Whole transcripts go
   * through replaceTranscript(), which also clears units that are gone.
   *
   * @param array<int, array<string, mixed>> $docs
   *   Unit documents (TranscriptDocBuilder output).
   * @param int|null $commitWithin
   *   As for replaceTranscript().
   *
   * @throws \RuntimeException
   *   On an HTTP error, or a Solr error response.
   */
  public function addDocuments(array $docs, ?int $commitWithin = NULL): void {
    if ($docs) {
      $this->update(self::replacePayload([], $docs), $commitWithin);
    }
  }

  /**
   * Deletes documents by `id` (for a single unit that was deleted).
   *
   * @param string[] $ids
   *   Solr document ids (`tcu-11-{unit id}`).
   * @param int|null $commitWithin
   *   As for replaceTranscript().
   *
   * @throws \RuntimeException
   *   On an HTTP error, or a Solr error response.
   */
  public function deleteDocuments(array $ids, ?int $commitWithin = NULL): void {
    if ($ids) {
      $this->update(json_encode(['delete' => array_values($ids)], JSON_THROW_ON_ERROR), $commitWithin);
    }
  }

  /**
   * Deletes every document in the core.
   *
   * @throws \RuntimeException
   *   On an HTTP error, or a Solr error response.
   */
  public function deleteAll(?int $commitWithin = NULL): void {
    $this->update(json_encode(['delete' => ['query' => '*:*']], JSON_THROW_ON_ERROR), $commitWithin);
  }

  /**
   * Hard commit that opens a new searcher, making all writes visible.
   *
   * @throws \RuntimeException
   *   On an HTTP error, or a Solr error response.
   */
  public function commit(): void {
    $this->update(json_encode(['commit' => new \stdClass()], JSON_THROW_ON_ERROR), NULL);
  }

  /**
   * Runs a select against the master core and returns the decoded response.
   *
   * @param array<string, mixed> $params
   *   Solr parameters; wt=json is forced.
   *
   * @throws \RuntimeException
   *   On an HTTP error.
   */
  public function select(array $params): array {
    try {
      $response = $this->httpClient->request('GET', $this->coreUrl() . '/select', [
        'query' => ['wt' => 'json'] + $params,
      ]);
    }
    catch (GuzzleException $e) {
      throw new \RuntimeException('Transcript core query failed: ' . $e->getMessage(), 0, $e);
    }
    return json_decode((string) $response->getBody(), TRUE) ?? [];
  }

  /**
   * Counts the core's documents, per transcript (for the audit).
   *
   * One facet query on `is_trid`. Documents without an `is_trid` are counted
   * in `total` only, so `total` minus the sum of `counts` is how many there
   * are.
   *
   * @return array{total: int, counts: array<int, int>}
   *   The core's document count, and transcript id => its document count.
   *
   * @throws \RuntimeException
   *   On an HTTP error.
   */
  public function transcriptCounts(): array {
    $response = $this->select([
      'q' => '*:*',
      'rows' => 0,
      'facet' => 'true',
      'facet.field' => 'is_trid',
      'facet.limit' => -1,
      'facet.mincount' => 1,
      'json.nl' => 'map',
    ]);
    if (!isset($response['response']['numFound'])) {
      throw new \RuntimeException('Transcript core count query returned no result.');
    }
    $counts = [];
    foreach ($response['facet_counts']['facet_fields']['is_trid'] ?? [] as $trid => $n) {
      $counts[(int) $trid] = (int) $n;
    }
    return ['total' => (int) $response['response']['numFound'], 'counts' => $counts];
  }

  /**
   * Pages through every document in the core, sorted by `id` (for the audit).
   *
   * Uses cursorMark, which is stable while the core changes underneath.
   *
   * @param string[] $fields
   *   Stored fields to return.
   * @param int $rows
   *   Documents per request.
   *
   * @return \Generator<array<string, mixed>>
   *   Each document.
   *
   * @throws \RuntimeException
   *   On an HTTP error.
   */
  public function documentCursor(array $fields, int $rows = 5000): \Generator {
    $cursor = '*';
    do {
      $response = $this->select([
        'q' => '*:*',
        'fl' => implode(',', $fields),
        'rows' => $rows,
        'sort' => 'id asc',
        'cursorMark' => $cursor,
      ]);
      if (!isset($response['nextCursorMark'])) {
        throw new \RuntimeException('Transcript core cursor query returned no cursor.');
      }
      foreach ($response['response']['docs'] ?? [] as $doc) {
        yield $doc;
      }
      $done = $response['nextCursorMark'] === $cursor;
      $cursor = $response['nextCursorMark'];
    } while (!$done);
  }

  /**
   * Deletes documents that carry no `is_trid` (for the audit's repair).
   *
   * @throws \RuntimeException
   *   On an HTTP error, or a Solr error response.
   */
  public function deleteUnattached(?int $commitWithin = NULL): void {
    $this->update(json_encode(['delete' => ['query' => '*:* -is_trid:[* TO *]']], JSON_THROW_ON_ERROR), $commitWithin);
  }

  /**
   * The JSON body for "delete these transcripts, then add these documents".
   *
   * Solr's JSON update format allows a command name to repeat inside one
   * object ({"delete":…,"add":…,"add":…}) and applies the commands in order;
   * json_encode() cannot write repeated keys, so the body is assembled from
   * encoded parts.
   *
   * @param int[] $transcriptIds
   *   Transcripts to clear first.
   * @param array<int, array<string, mixed>> $docs
   *   Documents to add after.
   */
  public static function replacePayload(array $transcriptIds, array $docs): string {
    $parts = [];
    $ids = array_values(array_unique(array_map('intval', $transcriptIds)));
    if ($ids) {
      $query = 'is_trid:(' . implode(' OR ', $ids) . ')';
      $parts[] = '"delete":' . json_encode(['query' => $query], JSON_THROW_ON_ERROR);
    }
    foreach ($docs as $doc) {
      $parts[] = '"add":' . json_encode(['doc' => $doc], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }
    return '{' . implode(',', $parts) . '}';
  }

  /**
   * POSTs a JSON update body.
   */
  private function update(string $body, ?int $commitWithin): void {
    $query = $commitWithin === NULL ? [] : ['commitWithin' => $commitWithin];
    try {
      $response = $this->httpClient->request('POST', $this->coreUrl() . '/update', [
        'query' => $query,
        'body' => $body,
        'headers' => ['Content-Type' => 'application/json'],
        'http_errors' => FALSE,
      ]);
    }
    catch (GuzzleException $e) {
      throw new \RuntimeException('Transcript core request failed: ' . $e->getMessage(), 0, $e);
    }
    $decoded = json_decode((string) $response->getBody(), TRUE);
    if ($response->getStatusCode() !== 200 || ($decoded['responseHeader']['status'] ?? -1) !== 0) {
      $error = $decoded['error']['msg'] ?? substr((string) $response->getBody(), 0, 500);
      throw new \RuntimeException(sprintf('Transcript core update failed (HTTP %d): %s', $response->getStatusCode(), $error));
    }
  }

  /**
   * The configured core URL, without a trailing slash.
   *
   * @throws \RuntimeException
   *   If $required and no URL is configured.
   */
  private function coreUrl(bool $required = TRUE): string {
    $url = rtrim((string) $this->configFactory->get('mandala_av_transcripts.settings')->get('solr_master_url'), '/');
    if ($url === '' && $required) {
      throw new \RuntimeException('mandala_av_transcripts.settings:solr_master_url is not set; transcript indexing is off here.');
    }
    return $url;
  }

}
