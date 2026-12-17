<?php
/**
 * Include custom post types in front-end search results.
 *
 * WP main query defaults to post_type='post' for search even when CPTs are
 * registered with exclude_from_search=false. This hook makes the intent explicit.
 * notice is excluded (registered with exclude_from_search=true; no standalone value).
 *
 * @param WP_Query $query The current query.
 */
function nm_search_include_cpts( WP_Query $query ) {
  if ( $query->is_search() && $query->is_main_query() && ! is_admin() ) {
    $existing = $query->get( 'post_type' );
    if ( empty( $existing ) ) {
      $query->set( 'post_type', array( 'post', 'contributor', 'event', 'job' ) );
    }
  }
}
add_action( 'pre_get_posts', 'nm_search_include_cpts' );

/**
 * Add classes to pagination links
 *
 * @param string $attributes Existing link attributes.
 * @return string The modified string of attributes.
 */
function pagination_posts_link_attributes( $attributes ) {
  $attributes .= ' class="ui-action-link"';

  return $attributes;
}
add_filter( 'previous_posts_link_attributes', 'pagination_posts_link_attributes' );
add_filter( 'next_posts_link_attributes', 'pagination_posts_link_attributes' );

/**
 * Filters the admin columns.
 *
 * This function is responsible for modifying the columns displayed in the admin area. It removes the author and comments columns.
 *
 * @param array $columns An array of column names.
 * @return array The modified array of column names.
 */
function nm_filter_admin_columns( $columns ) {
  unset( $columns['author'] );
  unset( $columns['comments'] );

  return $columns;
}
add_filter( 'manage_posts_columns', 'nm_filter_admin_columns' );
add_filter( 'manage_pages_columns', 'nm_filter_admin_columns' );

/**
 * Change the return values when oembedding one of our articles.
 * Main reason here is to edit the author value to not be the WP editor
 */
function nm_edit_oembed_response_data( $data ) {
    /**
    * This could get the true author/contrib and link correctly.
    * But this is an edge case only seen on Discord, so for now this fixes the error.
    */
    unset( $data['author_url'] );
    $data['author_name'] = 'Novara Media';

    return $data;
}
add_filter( 'oembed_response_data', 'nm_edit_oembed_response_data' );

/**
 * Register custom query variables for custom PHP logic
 */
function nm_query_vars( $vars ) {
  $vars[] = 'is_full_archive';
  return $vars;
}
add_filter( 'query_vars', 'nm_query_vars' );

/**
 * Look for custom template in /specials folder when loading Focus archive template
 */
function tax_focus_specials_template_path( $template ) {
  if ( is_tax( 'focus' ) ) {
    $term = get_query_var( 'term' );
    $new_template = locate_template( array( 'specials/taxonomy-focus-' . $term . '.php' ) );

    if ( $new_template !== '' ) {
      return $new_template;
    }
  }

  return $template;
}
add_filter( 'template_include', 'tax_focus_specials_template_path', 99 );

/**
 * Add category nicenames to body classes for single posts.
 *
 * Loops through all categories assigned to the current post and adds
 * a 'category-{nicename}' class for each to the body_class array.
 *
 * @param array $classes Array of existing body classes.
 * @return array Modified array of body classes with category nicenames added.
 */
function nm_category_id_class( $classes ) {
  if ( is_single() ) {
    global $post;
    foreach ( ( get_the_category( $post->ID ) ) as $category ) {
      $classes[] = 'category-' . $category->category_nicename;
    }
  }

  return $classes;
}

add_filter( 'body_class', 'nm_category_id_class' );

/**
 * Holds embed HTML back until the visitor loads it or accepts cookies.
 *
 * Returns the HTML untouched in feeds, so feed readers get working embeds, and
 * while an excerpt is generated, so placeholder text stays out of it.
 *
 * @param string  $html       The embed HTML to gate.
 * @param string  $platform   Human-readable platform name shown in the placeholder.
 * @param boolean $compact    True for a single-line placeholder, for small players.
 * @param string  $quote_html Text of the embedded post, shown while it is held back. Escaped by the caller.
 * @return string Consent gate wrapper HTML, or raw $html where gating does not apply.
 */
function nm_consent_gate_wrap( $html, $platform, $compact = false, $quote_html = '' ) {
  if ( is_feed() || doing_filter( 'get_the_excerpt' ) ) {
    return $html;
  }

  // Embed HTML is placed inside <template> — an inert element whose content is
  // browser-parsed but never rendered or executed until explicitly cloned by JS.
  // Neutralise any </template sequences so adversarial oEmbed output cannot
  // prematurely close the wrapper and execute without consent.
  $html_safe = preg_replace( '/<\/\s*template\b/i', '&lt;/template', $html );
  if ( $html_safe === null ) {
    // PCRE failure (e.g. invalid UTF-8) — fail closed: placeholder without embed.
    $html_safe = '';
  }

  $privacy_url  = get_privacy_policy_url();
  $privacy_link = $privacy_url ? sprintf( ' <a href="%s">Privacy</a>', esc_url( $privacy_url ) ) : '';

  // Single line: this runs before wpautop on classic-editor content, which would
  // otherwise inject <br>/<p> around the newlines in the gate markup.
  return sprintf(
    '<div class="embed-consent-gate%1$s" data-testid="embed-consent-gate"><template class="embed-consent-gate__template">%2$s</template><div class="embed-consent-gate__placeholder" data-testid="embed-consent-placeholder">%3$s<button type="button" class="embed-consent-gate__load ui-button ui-button--black %4$s" data-testid="embed-consent-load">Load %5$s</button><div class="embed-consent-gate__note font-size-8">%5$s may set cookies. Or <button type="button" class="embed-consent-gate__allow-all ui-text-button" data-testid="embed-consent-allow-all">allow all cookies</button> to always show these.%6$s</div></div></div>',
    $compact ? ' embed-consent-gate--compact' : '',
    $html_safe,
    $quote_html === '' ? '' : '<div class="embed-consent-gate__quote">' . $quote_html . '</div>',
    $compact ? 'ui-button--slimline' : 'ui-button--small',
    esc_html( $platform ),
    $privacy_link
  );
}

/**
 * Maps embed HTML to a human-readable platform name.
 *
 * @param string $html Embed HTML.
 * @return string Platform name, or 'third-party content' if unrecognised.
 */
function nm_detect_embed_platform( $html ) {
  // x.com needs a host-boundary check: str_contains('x.com') also matches box.com,
  // and a bare slash before x.com would match path segments like /x.com/ too.
  // Match //x.com (bare domain after protocol) and .x.com (any subdomain like www/platform).
  if ( preg_match( '/(\/\/|\.)x\.com/', $html ) ) {
    return 'Twitter/X';
  }

  $platforms = array(
    'soundcloud.com' => 'SoundCloud',
    'twitter.com'    => 'Twitter/X',
    'vimeo.com'      => 'Vimeo',
    'spotify.com'    => 'Spotify',
    'instagram.com'  => 'Instagram',
    'facebook.com'   => 'Facebook',
    'tiktok.com'     => 'TikTok',
  );
  foreach ( $platforms as $domain => $name ) {
    if ( str_contains( $html, $domain ) ) {
      return $name;
    }
  }
  return 'third-party content';
}

/**
 * Returns true if HTML contains an iframe or script tag.
 * Used to avoid gating plain-text oEmbed responses (e.g. link cards).
 *
 * @param string $html Embed HTML.
 * @return bool
 */
function nm_html_has_iframe_or_script( $html ) {
  return str_contains( $html, '<iframe' ) || str_contains( $html, '<script' );
}

/**
 * True when a URL's host is YouTube: youtube.com, any of its subdomains, or youtu.be.
 *
 * Host-parsed rather than substring-matched because the result decides whether
 * the embed skips the consent gate: a URL that merely carries "youtube.com/" in
 * its path or query (https://evil.example/youtube.com/item) must not qualify.
 *
 * @param string $url The URL that was embedded.
 * @return bool
 */
function nm_is_youtube_url( $url ) {
  $host = wp_parse_url( $url, PHP_URL_HOST );
  if ( ! is_string( $host ) || $host === '' ) {
    return false;
  }
  $host = strtolower( $host );

  return $host === 'youtube.com'
    || str_ends_with( $host, '.youtube.com' )
    || $host === 'youtu.be'
    || str_ends_with( $host, '.youtu.be' );
}

/**
 * Add wrapper classes to oEmbed elements and use privacy-enhanced YouTube embeds.
 *
 * YouTube oEmbed returns iframes with youtube.com/embed URLs regardless of whether
 * the original URL was youtube.com or youtu.be. The str_replace works for both
 * because it operates on the returned iframe HTML, not the original URL.
 *
 * Covers both classic-editor URLs and core/embed blocks: block embeds store a bare
 * URL that WP_Embed::autoembed() (the_content priority 8, before do_blocks at 9)
 * converts through this same filter, so no separate render_block gating is needed —
 * a render_block wrap here would double-gate. Raw iframes pasted into core/html
 * blocks bypass oEmbed entirely and are NOT gated (known gap, see PR #523).
 *
 * @param string $html    The oEmbed HTML.
 * @param string $url     The original URL that was embedded.
 * @param array  $attr    Embed attributes.
 * @param int    $post_id The post ID.
 * @return string Modified HTML with wrapper classes and privacy-enhanced URLs.
 */
function nm_embed_oembed_html( $html, $url, $attr, $post_id ) {
  if ( is_admin() ) {
    return $html;
  }

  if ( nm_is_youtube_url( $url ) ) {
    // Replace youtube.com with youtube-nocookie.com in iframe src for reduced tracking
    $html = str_replace( 'youtube.com/embed', 'youtube-nocookie.com/embed', $html );
    return '<div class="oembed-element"><div class="ui-embed-container">' . $html . '</div></div>';
  }

  if ( str_contains( $url, 'vimeo.com/' ) ) {
    $wrapped = '<div class="oembed-element"><div class="ui-embed-container">' . $html . '</div></div>';
    return nm_consent_gate_wrap( $wrapped, 'Vimeo' );
  }

  if ( nm_html_has_iframe_or_script( $html ) ) {
    return nm_consent_gate_wrap( $html, nm_detect_embed_platform( $html ) );
  }

  return $html;
}
add_filter( 'embed_oembed_html', 'nm_embed_oembed_html', 99, 4 );

/**
 * True when a URL's host is one of the given domains or a subdomain of one.
 *
 * @param string   $url     Absolute or protocol-relative URL.
 * @param string[] $domains Domains without a leading dot.
 * @return bool
 */
function nm_url_host_matches( $url, $domains ) {
  $host = wp_parse_url( html_entity_decode( $url ), PHP_URL_HOST );
  if ( ! is_string( $host ) || $host === '' ) {
    return false;
  }
  $host = strtolower( $host );

  foreach ( $domains as $domain ) {
    if ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) {
      return true;
    }
  }

  return false;
}

/**
 * Gate third-party embeds pasted into content as HTML.
 *
 * URLs go through nm_embed_oembed_html(). Posts also hold embed code
 * pasted directly: mostly X posts, plus Instagram, TikTok, SoundCloud and
 * others. Runs before WP_Embed::autoembed() (priority 8) and wpautop (10), so it
 * sees only pasted markup and its output is treated like any other gate.
 *
 * Left alone: our own hosts, and chart hosts measured to set no cookies.
 * Pasted YouTube players switch to the no-cookie domain, as oEmbeds do.
 *
 * @param string $content Post content.
 * @return string
 */
function nm_gate_pasted_embeds( $content ) {
  if ( is_admin() || is_feed() || ! preg_match( '/<(?:iframe|script|blockquote)\b/i', $content ) ) {
    return $content;
  }

  // Content rendered earlier can already hold gates. Skip what they contain.
  $parts = preg_split( '/(<template\b.*?<\/template>)/is', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
  if ( $parts === false ) {
    return $content;
  }

  foreach ( $parts as $index => $part ) {
    if ( $index % 2 === 0 ) {
      $gated = preg_replace_callback(
        '/<blockquote\b[^>]*\bclass=["\'][^"\']*\b(?<type>twitter-tweet|twitter-video|instagram-media|tiktok-embed)\b[^>]*>(?<text>.*?)<\/blockquote>|<iframe\b[^>]*>.*?<\/iframe>|<script\b[^>]*\bsrc=[^>]*>.*?<\/script>/is',
        'nm_gate_pasted_embed_match',
        $part
      );
      $parts[ $index ] = $gated === null ? $part : $gated;
    }
  }

  return implode( '', $parts );
}
add_filter( 'the_content', 'nm_gate_pasted_embeds', 7 );

/**
 * Replacement for one embed found by nm_gate_pasted_embeds().
 *
 * @param array $matches Regex match, with `type` and `text` set for social posts.
 * @return string
 */
function nm_gate_pasted_embed_match( $matches ) {
  $html = $matches[0];

  $platforms = array(
    'twitter-tweet'   => array( 'Twitter/X', 'https://platform.twitter.com/widgets.js' ),
    'twitter-video'   => array( 'Twitter/X', 'https://platform.twitter.com/widgets.js' ),
    'instagram-media' => array( 'Instagram', 'https://www.instagram.com/embed.js' ),
    'tiktok-embed'    => array( 'TikTok', 'https://www.tiktok.com/embed.js' ),
  );

  if ( ! empty( $matches['type'] ) ) {
    list( $platform, $script ) = $platforms[ strtolower( $matches['type'] ) ];

    // Each gate carries its own script: pasted code often has one script for
    // several posts, and each has to load alone.
    $html .= '<script async src="' . $script . '"></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- held in an inert template.

    // Keep a quoted X post readable without loading X.
    $quote = $platform === 'Twitter/X'
      ? wp_kses(
        $matches['text'],
        array(
          'a'  => array( 'href' => array() ),
          'br' => array(),
          'p'  => array(),
        )
      )
      : '';

    return nm_consent_gate_wrap( nm_collapse_newlines( $html ), $platform, false, nm_collapse_newlines( $quote ) );
  }

  if ( ! preg_match( '/\ssrc=["\']?([^"\'\s>]+)/i', $html, $src ) ) {
    return $html;
  }
  $url = $src[1];

  if ( nm_url_host_matches( $url, array( 'youtube.com' ) ) && stripos( $html, '<iframe' ) === 0 ) {
    return preg_replace( '/(?:www\.)?youtube\.com\/embed/i', 'www.youtube-nocookie.com/embed', $html );
  }

  $ungated = array(
    'youtube-nocookie.com',
    // Charts: no cookies or storage when measured on 2026-12-17.
    'flourish.studio',
    'flo.uri.sh',
    'datawrapper.dwcdn.net',
    // Our own.
    'novaramedia.com',
    (string) wp_parse_url( home_url(), PHP_URL_HOST ),
  );

  if ( ! wp_parse_url( $url, PHP_URL_HOST ) || nm_url_host_matches( $url, $ungated ) ) {
    return $html;
  }

  // The scripts of social posts are added to each post's own gate above.
  if ( stripos( $html, '<script' ) === 0 ) {
    foreach ( $platforms as $platform ) {
      if ( wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( $platform[1], PHP_URL_HOST ) ) {
        return '';
      }
    }
  }

  return nm_consent_gate_wrap( nm_collapse_newlines( $html ), nm_detect_embed_platform( $url ) );
}

/**
 * Put HTML on one line, so wpautop adds no <p> or <br> inside it.
 *
 * @param string $html
 * @return string
 */
function nm_collapse_newlines( $html ) {
  return trim( preg_replace( '/\s*[\r\n]+\s*/', ' ', $html ) );
}

/**
 * Modify image attributes to enable lazy loading via lazysizes library.
 *
 * Converts standard src/srcset attributes to data-src/data-srcset for lazy loading,
 * adds the 'lazyload' class, and sets a placeholder image. Images with the
 * data-no-lazysizes attribute are excluded from this transformation.
 *
 * @param array $attr Array of image attributes.
 * @return array Modified array of image attributes with lazysizes data attributes.
 */
function add_lazysize_on_srcset( $attr ) {

  if ( ! is_admin() ) {

    // if image has data-no-lazysizes attribute dont add lazysizes classes
    if ( isset( $attr['data-no-lazysizes'] ) ) {
      unset( $attr['data-no-lazysizes'] );
      return $attr;
    }

    // Add lazysize class
    $attr['class'] .= ' lazyload';

    if ( isset( $attr['srcset'] ) ) {
      // Add lazysize data-srcset
      $attr['data-srcset'] = $attr['srcset'];
      // Remove default srcset
      unset( $attr['srcset'] );
    } else {
      // Add lazysize data-src
      $attr['data-src'] = $attr['src'];
    }

    // Set default to white blank
    $attr['src'] = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAQAAAABCAQAAABTNcdGAAAAC0lEQVR42mNkgAIAABIAAmXG3J8AAAAASUVORK5CYII=';

  }

  return $attr;
}
add_filter( 'wp_get_attachment_image_attributes', 'add_lazysize_on_srcset' );

/**
 * Add featured image to RSS feed content.
 *
 * Prepends the post's featured image (if it exists) to the RSS feed content.
 * The image uses the 'large' thumbnail size and includes the data-no-lazysizes
 * attribute to prevent lazy loading in feed readers.
 *
 * @see https://wordpress.org/plugins/add-featured-image-to-rss-feed/#developers
 *
 * @param string $content The RSS feed content.
 * @return string Content with featured image prepended if available.
 */
function add_featured_image_to_feed( $content ) {
  global $post;

  if ( isset( $post->ID ) && has_post_thumbnail( $post->ID ) ) {
    return get_the_post_thumbnail( $post->ID, apply_filters( 'rss_featured_image_thumbnail_size', 'large' ), array( 'data-no-lazysizes' => 'true' ) ) . $content;
  }
  return $content;
}

add_filter( 'the_excerpt_rss', 'add_featured_image_to_feed', 1000, 1 );
add_filter( 'the_content_feed', 'add_featured_image_to_feed', 1000, 1 );

/**
 * Override author name in RSS feeds with contributor data
 *
 * Uses nm_get_post_authors() to fetch author names from contributor posts
 * or legacy _cmb_author meta field, with fallback to 'Novara Media'.
 *
 * @since 4.3.0
 *
 * @param string $name Default author name.
 * @return string Author name for feed.
 */
function feed_author( $name ) {
  if ( is_feed() ) {
    $author = nm_get_post_authors( get_the_ID(), 'text' );
    return $author !== false ? $author : 'Novara Media';
  }
  return $name;
}
add_filter( 'the_author', 'feed_author' );

/**
 * Add font-size-8 class to all WordPress caption elements.
 * Ensures consistent styling for captions across all media blocks.
 *
 * @param string $block_content The block content.
 * @param array  $block         The full block, including name and attributes.
 * @return string Modified block content with font-size-8 class added to captions.
 */
function nm_add_caption_class( $block_content, $block ) {
  // Only process if block content is not empty
  if ( empty( $block_content ) ) {
    return $block_content;
  }

  // Add font-size-8 to wp-element-caption (modern WordPress captions)
  // Check font-size-8 doesn't already exist anywhere in content to avoid duplicates
  if ( strpos( $block_content, 'wp-element-caption' ) !== false
       && strpos( $block_content, 'font-size-8' ) === false ) {
    // Handle both single and double quotes, preserve quote style with backreference
    $block_content = preg_replace(
      '/class=(["\'])([^"\']*?)wp-element-caption([^"\']*?)\1/i',
      'class=$1$2wp-element-caption font-size-8$3$1',
      $block_content
    );
  }

  // Also handle legacy wp-caption-text if present
  if ( strpos( $block_content, 'wp-caption-text' ) !== false
       && strpos( $block_content, 'font-size-8' ) === false ) {
    $block_content = preg_replace(
      '/class=(["\'])([^"\']*?)wp-caption-text([^"\']*?)\1/i',
      'class=$1$2wp-caption-text font-size-8$3$1',
      $block_content
    );
  }

  return $block_content;
}
add_filter( 'render_block', 'nm_add_caption_class', 10, 2 );

/**
 * Strip empty paragraphs from post content and excerpts on save.
 *
 * Runs on every save path (classic editor, block editor, quick edit, imports)
 * for any post type that uses the editor, so new post types are covered
 * without a list. Core's oEmbed cache and customizer changesets don't support
 * the editor and are left alone; global styles and templates do, which is
 * harmless as their JSON and block markup hold no blank lines to strip.
 *
 * $data is slashed here. The patterns in nm_strip_empty_paragraphs() never
 * match quotes or backslashes, so working on the slashed string is safe.
 *
 * @param array $data Slashed, sanitised post data about to be saved.
 *
 * @return array The post data with empty paragraphs removed.
 */
function nm_strip_empty_paragraphs_on_post_save( $data ) {
  if ( ! post_type_supports( $data['post_type'], 'editor' ) ) {
    return $data;
  }

  $data['post_content'] = nm_strip_empty_paragraphs( $data['post_content'] );
  $data['post_excerpt'] = nm_strip_empty_paragraphs( $data['post_excerpt'] );

  return $data;
}
add_filter( 'wp_insert_post_data', 'nm_strip_empty_paragraphs_on_post_save' );

/**
 * Strip empty paragraphs from CMB2 text fields on save.
 *
 * Covers post meta, term meta, options pages and group sub-fields alike, as
 * CMB2 sanitises every field through this filter. Returning a value from
 * cmb2_sanitize_{$type} replaces CMB2's own sanitiser, so this runs that
 * default first and strips its result. An override another filter already
 * returned is passed through untouched.
 *
 * textarea_code is left out: it holds embed code that must be saved as typed.
 *
 * CMB2 drops empty repeatable entries before sanitising, so an entry that
 * only becomes empty here (e.g. a row holding just &nbsp;) would be stored
 * as '' and render as an empty element. Those entries are dropped with the
 * same rule CMB2 uses (0 and '0' are kept) and the list is reindexed.
 *
 * @param mixed          $override_value Override from an earlier filter, or null.
 * @param mixed          $value          Unsanitised value.
 * @param int            $object_id      Object being saved.
 * @param array          $field_args     The field's arguments.
 * @param CMB2_Sanitize  $sanitizer      CMB2's sanitiser for this field.
 *
 * @return mixed The sanitised value without empty paragraphs.
 */
function nm_cmb2_strip_empty_paragraphs( $override_value, $value, $object_id, $field_args, $sanitizer ) {
  if ( null !== $override_value ) {
    return $override_value;
  }

  $stripped = nm_strip_empty_paragraphs_deep( $sanitizer->{ $field_args['type'] }() );

  if ( ! empty( $field_args['repeatable'] ) && is_array( $stripped ) ) {
    $stripped = array_values(
      array_filter(
        $stripped,
        function ( $entry ) {
          return null !== $entry && '' !== $entry && false !== $entry && array() !== $entry;
        }
      )
    );
  }

  return $stripped;
}

foreach ( array( 'text', 'text_small', 'textarea', 'textarea_small', 'wysiwyg' ) as $nm_cmb2_type ) {
  add_filter( "cmb2_sanitize_{$nm_cmb2_type}", 'nm_cmb2_strip_empty_paragraphs', 10, 5 );
}

/**
 * Apply nm_strip_empty_paragraphs() to every string in a value, at any depth.
 *
 * Repeatable fields arrive as arrays; anything that isn't a string is kept.
 *
 * @param mixed $value String, array or other value.
 *
 * @return mixed The value with every string stripped.
 */
function nm_strip_empty_paragraphs_deep( $value ) {
  if ( is_array( $value ) ) {
    return array_map( 'nm_strip_empty_paragraphs_deep', $value );
  }

  return is_string( $value ) ? nm_strip_empty_paragraphs( $value ) : $value;
}
