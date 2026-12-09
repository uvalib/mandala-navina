<?php

namespace Drupal\mandala_migrations\Texts;

/**
 * Visuals (SHIVA) embeds in D7 Texts bodies (Spike 14).
 *
 * D7 Texts bodies embed SHIVA content from the retired Visuals site as
 * `<iframe src="//visuals…/sites/all/libraries/SHIVA/go.htm?m=//visuals…/data/json/N">`.
 * Each config is JSONP (`shivaDataWrapper({...})`) at
 * https://visuals.mandala.library.virginia.edu/data/json/N. A few iframes
 * reference `json/N-<key>`: those configs are private on Visuals and load only
 * by the full path, so a config is always fetched by the path the iframe has.
 *
 * Videos (`shivaGroup` Video, YouTube or Vimeo) become D11 remote_video media
 * (d7_texts_visuals_video), placed in the body with `<drupal-media>` by
 * D7TextsMediaTransformer. Anything else is left as D7 has it.
 *
 * Fetched configs are kept in the key/value store, so the media migration and
 * the body migration fetch each one once, and the body migration keeps working
 * after Visuals is gone, as long as the video migration ran first.
 *
 * The pure functions (configPath, parseConfig, videoUrl) carry no state and
 * are unit tested; config() does the fetching.
 */
class VisualsEmbeds {

  /**
   * Where configs are fetched from (the old visuals.shanti host redirects here).
   */
  const CONFIG_BASE = 'https://visuals.mandala.library.virginia.edu/';

  /**
   * Key/value collection holding fetched configs, keyed by config path.
   */
  const KV_COLLECTION = 'mandala_migrations.visuals_config';

  /**
   * Seconds to wait before each real fetch (the configs are small).
   */
  const FETCH_DELAY = 1.0;

  /**
   * The config path of a Visuals iframe `src`, e.g. `data/json/6065`.
   *
   * NULL when the src is not a SHIVA go.htm embed on a Visuals host. The key
   * of a private config (`json/N-<key>`) is kept, since only the full path
   * loads it.
   */
  public static function configPath(string $src): ?string {
    $src = html_entity_decode(trim($src), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (!preg_match('#^(?:https?:)?//visuals\.(?:shanti\.virginia\.edu|mandala\.library\.virginia\.edu)/sites/all/libraries/SHIVA/go\.htm\?m=(?:https?:)?//visuals\.(?:shanti\.virginia\.edu|mandala\.library\.virginia\.edu)/(data/json/\d+(?:-[A-Za-z0-9]+)?)$#', $src, $m)) {
      return NULL;
    }
    return $m[1];
  }

  /**
   * Decodes a JSONP config; NULL when it is not one (or is private).
   */
  public static function parseConfig(string $body): ?array {
    $body = trim($body);
    if (!preg_match('/^shivaDataWrapper\((.*)\)\s*;?$/s', $body, $m)) {
      return NULL;
    }
    $config = json_decode($m[1], TRUE);
    return is_array($config) && empty($config['private']) ? $config : NULL;
  }

  /**
   * The canonical YouTube or Vimeo URL a video config plays.
   *
   * dataSourceUrl comes in four forms: a full YouTube URL (watch?v=, youtu.be/,
   * embed/, with or without time_continue), a bare 11-character YouTube id
   * (one with a `&t=1s` tail), a `v=ID` fragment, or a bare number, which is a Vimeo id.
   *
   * @return string|null
   *   https://www.youtube.com/watch?v=ID or https://vimeo.com/ID, or NULL when
   *   the config is not a video or its source is neither provider.
   */
  public static function videoUrl(array $config): ?string {
    if (($config['shivaGroup'] ?? '') !== 'Video') {
      return NULL;
    }
    $source = trim((string) ($config['dataSourceUrl'] ?? ''));
    if ($source === '') {
      return NULL;
    }
    if (preg_match('/^\d+$/', $source)) {
      return 'https://vimeo.com/' . $source;
    }
    if (preg_match('#^(?:https?:)?//(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d+)#i', $source, $m)) {
      return 'https://vimeo.com/' . $m[1];
    }
    // A bare id, possibly with a query tail (config 5856: `ID&t=1s`).
    if (preg_match('/^([A-Za-z0-9_-]{11})(?:[&?#].*)?$/', $source, $m)) {
      return 'https://www.youtube.com/watch?v=' . $m[1];
    }
    if (preg_match('#youtu\.be/([A-Za-z0-9_-]{11})#i', $source, $m)
      || preg_match('#youtube(?:-nocookie)?\.com/(?:embed|v)/([A-Za-z0-9_-]{11})#i', $source, $m)
      || preg_match('#(?:^|[?&\#])v=([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])#', $source, $m)) {
      return 'https://www.youtube.com/watch?v=' . $m[1];
    }
    return NULL;
  }

  /**
   * The config at a path, fetched once and then kept.
   *
   * @return array|null
   *   The decoded config, or NULL when it could not be fetched or decoded
   *   (nothing is stored then, so a later run tries again).
   */
  public static function config(string $path): ?array {
    $store = \Drupal::keyValue(self::KV_COLLECTION);
    $body = $store->get($path);
    if ($body === NULL) {
      usleep((int) round(self::FETCH_DELAY * 1000000));
      try {
        $response = \Drupal::httpClient()->get(self::CONFIG_BASE . $path, ['timeout' => 30, 'http_errors' => FALSE]);
      }
      catch (\Exception $e) {
        return NULL;
      }
      if ($response->getStatusCode() !== 200) {
        return NULL;
      }
      $body = (string) $response->getBody();
      if (self::parseConfig($body) === NULL) {
        return NULL;
      }
      $store->set($path, $body);
    }
    return self::parseConfig($body);
  }

  /**
   * The src of every Visuals iframe in a body, entity-decoded, in order.
   *
   * @return string[]
   */
  public static function iframeSrcs(string $html): array {
    if (stripos($html, 'visuals.') === FALSE || !preg_match_all('/<iframe\b[^>]*?\bsrc\s*=\s*(["\'])(.*?)\1/is', $html, $m)) {
      return [];
    }
    return array_values(array_filter($m[2], fn($src) => self::configPath($src) !== NULL));
  }

}
