<?php

namespace Drupal\mandala_migrations\Texts;

use Drupal\Component\Utility\Html;

/**
 * Migration-time inline-media transform for one D7 Texts page (TX15 part B).
 *
 * Runs after D7TextsBodyTransformer (footnotes, wrapper, NFC). Per page:
 *
 * 1. D7 Media tags `[[{"fid":"75",...}]]` become an `<img>` (image files) or
 *    a link (anything else, e.g. one .pptx) to the D11 copy made by
 *    d7_texts_file, with `data-entity-type="file"` and `data-entity-uuid`, so
 *    core's editor module records file usage and CKEditor 5 treats it as its
 *    own image. D7's class, style, width, height, alt and title are kept.
 *    D7's alignment stays as its class (media-wysiwyg-align-left/right/
 *    center), not `data-align`: these images sit inside paragraphs, so
 *    CKEditor 5 loads them as inline images and drops `data-align` on the
 *    first save (checked 2026-12-08), while the class survives. Styling the
 *    class is book display work (TX20).
 * 2. `<img data-fid="441" src="…/styles/large/…">` (the rendered Media image
 *    WYSIWYG left in some bodies) gets the same treatment; the D7-only
 *    data-fid, data-delta and data-media-element go.
 * 3. `<img>`s hotlinked from a copied remote host (texts.thlib.org, copied by
 *    d7_texts_remote_image) point at the D11 copy.
 * 4. Mandala Images IIIF images on the retired host cicada.shanti.virginia.edu
 *    move to iiif.lib.virginia.edu, which serves the same paths (4 images,
 *    all checked 200 on 2026-12-08).
 * 5. THL Place Dictionary links, `href="#iframe=http://places.thlib.org/
 *    features/N"` (a D7 page script opened them in an overlay), point at the
 *    Mandala place page; the icon inside the first link of each pair (D7's
 *    /global/images/world-grid-icon.png, gone from every server) becomes the
 *    icon mandala_texts ships, and its jQuery mouseover handlers go.
 * 6. Visuals (SHIVA) iframes that play a video migrated by
 *    d7_texts_visuals_video become `<drupal-media>` elements placing that
 *    remote_video item (Spike 14, Than 2026-12-08). Only the iframe is
 *    replaced: D7's wrapper div and caption paragraph stay. Visuals iframes
 *    that do not resolve (dead videos, the two test books' chart and word
 *    cloud) stay as D7 has them and are counted.
 *
 * Everything else is left as D7 has it (Than, 2026-12-07: dead media is left
 * and listed).
 * A reference that does not resolve is left as it is and counted.
 *
 * A page with none of this markup is returned unchanged, byte for byte.
 */
class D7TextsMediaTransformer {

  /**
   * Host and path of the THL Place Dictionary links.
   */
  const PLACE_LINK = '#^\#iframe=https?://places\.thlib\.org/features/(\d+)\b#';

  /**
   * Retired IIIF host prefix => current prefix.
   */
  const IIIF_MOVED = [
    'https://cicada.shanti.virginia.edu/images/mandala/' => 'https://iiif.lib.virginia.edu/mandala/',
  ];

  /**
   * Transforms one page.
   *
   * @param string $html
   *   The page body, after D7TextsBodyTransformer.
   * @param callable $fileByFid
   *   fn(int $d7fid): ?array{url: string, uuid: string, mime: string, filename: string}
   *   The D11 copy of a D7 file, or NULL when it was not migrated.
   * @param callable $fileByUrl
   *   fn(string $src): array{url: string, uuid: string}|null|false
   *   The D11 copy of a remote image; NULL when its host is a copied one but
   *   this image was not copied; FALSE when its host is not copied at all.
   * @param callable $placeUrl
   *   fn(int $featureId): string, the Mandala place page.
   * @param string $placeIcon
   *   URL of the place icon.
   * @param callable|null $visualsMedia
   *   fn(string $iframeSrc): ?string, the uuid of the remote_video media item
   *   that replaces a Visuals iframe, or NULL to leave it. NULL (no callable)
   *   leaves every Visuals iframe.
   *
   * @return array{html: string, stats: array<string, int>}
   *   The new body, and counts: media_tags, media_tags_unresolved, fid_imgs,
   *   fid_imgs_unresolved, remote_imgs, remote_imgs_unresolved, iiif_moved,
   *   place_links, place_icons, visuals, visuals_unresolved.
   */
  public static function transformPage(string $html, callable $fileByFid, callable $fileByUrl, callable $placeUrl, string $placeIcon, ?callable $visualsMedia = NULL): array {
    $stats = array_fill_keys([
      'media_tags', 'media_tags_unresolved', 'fid_imgs', 'fid_imgs_unresolved',
      'remote_imgs', 'remote_imgs_unresolved', 'iiif_moved', 'place_links', 'place_icons',
      'visuals', 'visuals_unresolved',
    ], 0);

    // 1. Media tags are text, not markup: replace them before parsing.
    if (str_contains($html, '[[{')) {
      $html = preg_replace_callback('/\[\[\{.*?\}\]\]/s', function ($m) use ($fileByFid, &$stats) {
        $tag = json_decode(substr($m[0], 2, -2), TRUE);
        if (!is_array($tag) || !isset($tag['fid'])) {
          return $m[0];
        }
        $stats['media_tags']++;
        $file = $fileByFid((int) $tag['fid']);
        if (!$file) {
          $stats['media_tags_unresolved']++;
          return $m[0];
        }
        return self::mediaTagHtml($tag, $file);
      }, $html);
    }

    // 2-6 need the DOM. Cheap pre-check first.
    if (!preg_match('/data-fid|#iframe=https?:\/\/places\.thlib\.org|<img\b[^>]*\bsrc\s*=\s*["\'](?:https?:)?\/\/|SHIVA\/go\.htm/i', $html)) {
      return ['html' => $html, 'stats' => $stats];
    }
    $dom = Html::load($html);
    $changed = FALSE;

    foreach (iterator_to_array($dom->getElementsByTagName('img')) as $img) {
      /** @var \DOMElement $img */
      if ($img->hasAttribute('data-fid')) {
        $stats['fid_imgs']++;
        $file = $fileByFid((int) $img->getAttribute('data-fid'));
        if (!$file) {
          $stats['fid_imgs_unresolved']++;
          continue;
        }
        $img->setAttribute('src', $file['url']);
        $img->setAttribute('data-entity-type', 'file');
        $img->setAttribute('data-entity-uuid', $file['uuid']);
        foreach (['data-fid', 'data-delta', 'data-media-element'] as $attr) {
          $img->removeAttribute($attr);
        }
        $changed = TRUE;
        continue;
      }
      $src = trim($img->getAttribute('src'));
      foreach (self::IIIF_MOVED as $old => $new) {
        if (str_starts_with($src, $old)) {
          $img->setAttribute('src', $new . substr($src, strlen($old)));
          $stats['iiif_moved']++;
          $changed = TRUE;
          continue 2;
        }
      }
      if (preg_match('#^https?://#i', $src)) {
        $file = $fileByUrl($src);
        if ($file === FALSE) {
          // Not a copied host.
          continue;
        }
        $stats['remote_imgs']++;
        if (!$file) {
          $stats['remote_imgs_unresolved']++;
          continue;
        }
        $img->setAttribute('src', $file['url']);
        $img->setAttribute('data-entity-type', 'file');
        $img->setAttribute('data-entity-uuid', $file['uuid']);
        $changed = TRUE;
      }
    }

    foreach ($dom->getElementsByTagName('a') as $a) {
      /** @var \DOMElement $a */
      if (!preg_match(self::PLACE_LINK, $a->getAttribute('href'), $m)) {
        continue;
      }
      $stats['place_links']++;
      $a->setAttribute('href', $placeUrl((int) $m[1]));
      foreach ($a->getElementsByTagName('img') as $icon) {
        /** @var \DOMElement $icon */
        if (str_contains($icon->getAttribute('src'), 'world-grid-icon')) {
          $stats['place_icons']++;
          $icon->setAttribute('src', $placeIcon);
          $icon->removeAttribute('onmouseover');
          $icon->removeAttribute('onmouseout');
          if (!$icon->hasAttribute('alt')) {
            $icon->setAttribute('alt', '');
          }
        }
      }
      $changed = TRUE;
    }

    foreach (iterator_to_array($dom->getElementsByTagName('iframe')) as $iframe) {
      /** @var \DOMElement $iframe */
      $src = $iframe->getAttribute('src');
      if (VisualsEmbeds::configPath($src) === NULL) {
        continue;
      }
      $stats['visuals']++;
      $uuid = $visualsMedia ? $visualsMedia($src) : NULL;
      if (!$uuid) {
        $stats['visuals_unresolved']++;
        continue;
      }
      $media = $dom->createElement('drupal-media');
      $media->setAttribute('data-entity-type', 'media');
      $media->setAttribute('data-entity-uuid', $uuid);
      $iframe->parentNode->replaceChild($media, $iframe);
      $changed = TRUE;
    }

    return ['html' => $changed ? Html::serialize($dom) : $html, 'stats' => $stats];
  }

  /**
   * The HTML for one resolved D7 Media tag.
   *
   * @param array $tag
   *   The decoded tag.
   * @param array $file
   *   The D11 file: url, uuid, mime, filename.
   */
  protected static function mediaTagHtml(array $tag, array $file): string {
    $attrs = is_array($tag['attributes'] ?? NULL) ? $tag['attributes'] : [];
    $fields = is_array($tag['fields'] ?? NULL) ? $tag['fields'] : [];

    if (!str_starts_with((string) $file['mime'], 'image/')) {
      $text = is_string($tag['link_text'] ?? NULL) && $tag['link_text'] !== '' ? $tag['link_text'] : $file['filename'];
      return '<a href="' . self::e($file['url']) . '" data-entity-type="file" data-entity-uuid="' . self::e($file['uuid']) . '">' . self::e($text) . '</a>';
    }

    $out = [
      'src' => $file['url'],
      'data-entity-type' => 'file',
      'data-entity-uuid' => $file['uuid'],
    ];
    $alt = $attrs['alt'] ?? $fields['field_file_image_alt_text[und][0][value]'] ?? NULL;
    $out['alt'] = is_string($alt) ? $alt : '';
    $title = $attrs['title'] ?? $fields['field_file_image_title_text[und][0][value]'] ?? NULL;
    if (is_string($title) && $title !== '') {
      $out['title'] = $title;
    }
    foreach (['width', 'height', 'class', 'style'] as $name) {
      if (isset($attrs[$name]) && is_scalar($attrs[$name]) && (string) $attrs[$name] !== '') {
        $out[$name] = (string) $attrs[$name];
      }
    }
    // D7's alignment field without the matching class: add the class.
    $align = $fields['alignment'] ?? '';
    if (in_array($align, ['left', 'right', 'center'], TRUE) && !self::alignFromClass($out['class'] ?? '')) {
      $out['class'] = trim(($out['class'] ?? '') . ' media-wysiwyg-align-' . $align);
    }
    $html = '<img';
    foreach ($out as $name => $value) {
      $html .= ' ' . $name . '="' . self::e($value) . '"';
    }
    return $html . '>';
  }

  /**
   * D7 Media's alignment class, as filter_align's value.
   */
  protected static function alignFromClass(string $class): ?string {
    return preg_match('/\bmedia-wysiwyg-align-(left|right|center)\b/', $class, $m) ? $m[1] : NULL;
  }

  /**
   * Attribute/text escaping.
   */
  protected static function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
  }

}
