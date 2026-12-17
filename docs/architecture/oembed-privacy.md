# YouTube embed privacy

Other third-party embeds wait for consent. See [cookie-consent.md](cookie-consent.md).

## No-cookie embeds

### Overview

YouTube oEmbed URLs are now switched from `youtube.com/embed` to `youtube-nocookie.com/embed` to reduce tracking.

**Note:** `youtube-nocookie.com` still loads from Google servers. It is exempt from the consent gate; see `cookie-consent.md`.

### Implementation Details

**File:** `lib/functions-filters.php`

**Function:** `nm_embed_oembed_html()`

**How it works:**

1. Filter hooks into `embed_oembed_html` at priority 99
2. Checks if original URL contains `youtube.com/` or `youtu.be/`
3. Replaces `youtube.com/embed` with `youtube-nocookie.com/embed` in the iframe HTML
4. Wraps in responsive container divs

**Why youtu.be links work:**

- When WordPress processes a `youtu.be` short URL, it fetches oEmbed data from YouTube's API
- YouTube's oEmbed endpoint always returns iframes with `youtube.com/embed/VIDEO_ID` as the src
- The `str_replace` operates on the returned iframe HTML, not the original URL
- So both `youtube.com/watch?v=XXX` and `youtu.be/XXX` URLs result in the same iframe HTML being modified

**Current code:**

```php
/**
 * Add wrapper classes to oEmbed elements and use privacy-enhanced YouTube embeds.
 *
 * YouTube oEmbed returns iframes with youtube.com/embed URLs regardless of whether
 * the original URL was youtube.com or youtu.be. The str_replace works for both
 * because it operates on the returned iframe HTML, not the original URL.
 */
function nm_embed_oembed_html( $html, $url, $attr, $post_id ) {
  if ( str_contains( $url, 'youtube.com/' ) || str_contains( $url, 'youtu.be/' ) ) {
    // Replace youtube.com with youtube-nocookie.com in iframe src for reduced tracking
    $html = str_replace( 'youtube.com/embed', 'youtube-nocookie.com/embed', $html );
    return '<div class="oembed-element"><div class="u-video-embed-container">' . $html . '</div></div>';
  }

  if ( str_contains( $url, 'vimeo.com/' ) ) {
    return '<div class="oembed-element"><div class="u-video-embed-container">' . $html . '</div></div>';
  }

  return $html;
}
add_filter( 'embed_oembed_html', 'nm_embed_oembed_html', 99, 4 );
```

### Testing

1. Create a test post with YouTube embed block using `youtube.com` URL
2. Create another embed using `youtu.be` short URL
3. Publish and view on frontend
4. Inspect both iframe srcs - should be `youtube-nocookie.com/embed/VIDEO_ID`
5. Verify videos play correctly
6. Check existing posts with YouTube embeds still work

### Acceptance Criteria

- [x] YouTube oEmbed iframes use `youtube-nocookie.com` instead of `youtube.com`
- [ ] Videos play correctly (requires testing)
- [x] Responsive container wrapper still applied
- [ ] No regression on existing YouTube embeds (requires testing)
- [x] Vimeo embeds unaffected
- [x] Works with both youtube.com and youtu.be URLs
