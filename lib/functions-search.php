<?php
/**
 * Site search: query scope and destinations.
 *
 * Destinations are places a search can point at that WP search itself never
 * returns: category archives (terms, not posts), newsletters, every link in
 * the site's menus, and fixed sections of the site such as the shop or the
 * events archive. They render as "Suggested" cards above the post results
 * on the search page via
 * partials/search-destinations.
 */

/**
 * Include custom post types in front-end search results.
 *
 * WP main query defaults to post_type='post' for search even when CPTs are
 * registered with exclude_from_search=false. This hook makes the intent explicit.
 * notice is excluded (registered with exclude_from_search=true; no standalone value).
 * newsletter is excluded here because newsletters surface as search destinations instead.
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
 * Minimum search query length before destinations are matched.
 *
 * Keeps one- and two-letter queries from matching most of the category list.
 */
const NM_SEARCH_DESTINATIONS_MIN_LENGTH = 3;

/**
 * Query length from which a partial match may sit anywhere in a name, not
 * only at the start of a word.
 */
const NM_SEARCH_PARTIAL_ANYWHERE_MIN_LENGTH = 5;

/**
 * Common words that are partial matches for many names ("the" is in The
 * Cortado, The Bastani Factor, ...). A query made of only one of these
 * gets no partial matches.
 */
const NM_SEARCH_FILLER_WORDS = array( 'the', 'and', 'for', 'with', 'from', 'your', 'our', 'own', 'you' );

/**
 * Maximum number of destinations shown as Suggested above search results.
 */
const NM_SEARCH_DESTINATIONS_LIMIT = 6;

/**
 * Typo tolerance: a typed word of this many letters or more may be one
 * letter off a word in a name. Shorter words must match exactly, so "love"
 * does not suggest Novara Live.
 */
const NM_SEARCH_TYPO_MIN_LENGTH = 5;

/**
 * Typo tolerance: from this many letters a typed word may be two letters off.
 */
const NM_SEARCH_TYPO_TWO_EDITS_MIN_LENGTH = 9;

/**
 * Fixed site sections that can be matched by keyword.
 *
 * Each entry is an array with 'label', 'url' and 'keywords'. Matching rules
 * are in nm_search_query_matches_keywords().
 *
 * @since 4.12.0
 *
 * @return array[] List of destinations.
 */
function nm_get_search_destinations() {
  return array(
    array(
      'label'    => 'Merch Shop',
      'url'      => NM_SHOP_URL,
      'keywords' => array( 'shop', 'merch', 'merchandise', 't-shirt', 'tshirt', 'tote', 'clothing' ),
    ),
    array(
      'label'    => 'Events',
      'url'      => get_post_type_archive_link( 'event' ),
      'keywords' => array( 'event', 'events', 'tickets', 'live show' ),
    ),
    array(
      'label'    => 'Newsletters',
      'url'      => get_post_type_archive_link( 'newsletter' ),
      'keywords' => array( 'newsletter', 'newsletters', 'email' ),
    ),
    array(
      'label'    => 'Jobs',
      'url'      => home_url( '/about/jobs/' ),
      'keywords' => array( 'job', 'jobs', 'careers', 'vacancies', 'work for us' ),
    ),
    array(
      'label'    => 'Support Us',
      'url'      => home_url( '/support/' ),
      'keywords' => array( 'support', 'donate', 'donation', 'subscribe', 'membership' ),
    ),
    // No contact page: contact details are on the About page.
    array(
      'label'    => 'Contact',
      'url'      => home_url( '/about/' ),
      'keywords' => array( 'contact', 'email', 'get in touch', 'press' ),
    ),
  );
}

/**
 * Extra search keywords for categories and newsletters, keyed by slug.
 *
 * Short names and aliases a reader might type that are not in the name.
 * Add new aliases here.
 *
 * @since 4.12.0
 *
 * @return array<string, string[]> Slug => keywords.
 */
function nm_get_search_destination_keywords() {
  return array(
    'do-your-own-research' => array( 'dyor' ),
  );
}

/**
 * Whether a query matches any keyword.
 *
 * Three ways to match:
 * - The query contains the keyword as whole words, optionally plural:
 *   "novara live gaza" matches "Novara Live", "interviews" matches
 *   "Interview". A keyword inside a longer word does not count, so
 *   "prevent" does not match "event" and "workshop" does not match "shop".
 * - The keyword contains the query, for a reader still typing a name or
 *   typing part of one. The query must start a word in the keyword ("nov"
 *   matches "Novara Live", "cort" matches "The Cortado") or be at least
 *   NM_SEARCH_PARTIAL_ANYWHERE_MIN_LENGTH characters long ("bastani"
 *   matches "IMOBastani", "port" does not match "Report"). A query that is
 *   only a filler word ("the", "your") never matches this way, so it does
 *   not suggest every name that contains it.
 * - Every typed word is close to a word in the keyword, for a reader who
 *   misspells a name: "cortardo" and "corrado" match "The Cortado",
 *   "novra live" matches "Novara Live". See nm_search_word_is_close().
 *
 * People's names ($is_name) are stricter, because common words are often
 * part of a name or one letter off one. Part of a name only counts as whole
 * words ("bastani" and "ash sarkar" match, "green" does not match "Tommy
 * Greene"), and a misspelling only counts beside a correctly spelt word of
 * the name ("ash sakar" matches "Ash Sarkar", "trump" does not match "James
 * Crump").
 *
 * @param string   $query    Lowercased search query.
 * @param string[] $keywords Keywords.
 * @param bool     $is_name  Optional. Whether the keywords are a person's
 *                           name. Default false.
 * @return bool
 */
function nm_search_query_matches_keywords( $query, $keywords, $is_name = false ) {
  $allow_partial = ! in_array( $query, NM_SEARCH_FILLER_WORDS, true );

  foreach ( $keywords as $keyword ) {
    $keyword = mb_strtolower( $keyword );

    if ( $allow_partial && str_contains( $keyword, $query ) ) {
      // A name must hold the query as whole words, so "green" skips "Greene".
      $word_end = $is_name ? '(?![\p{L}\p{N}])' : '';

      if ( ! $is_name && mb_strlen( $query ) >= NM_SEARCH_PARTIAL_ANYWHERE_MIN_LENGTH ) {
        return true;
      }

      if ( preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $query, '/' ) . $word_end . '/u', $keyword ) ) {
        return true;
      }
    }

    // Letters and digits on either side mean the keyword sits inside another word.
    if ( preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $keyword, '/' ) . 's?(?![\p{L}\p{N}])/u', $query ) ) {
      return true;
    }

    if ( $allow_partial && nm_search_query_is_close_to_keyword( $query, $keyword, $is_name ) ) {
      return true;
    }
  }

  return false;
}

/**
 * Whether every word of a query is close to some word of a keyword.
 *
 * Common words are often one letter off a surname ("trump" and "Crump",
 * "green" and "Greer"), so for names a lone misspelt word is not enough.
 *
 * @param string $query            Lowercased search query.
 * @param string $keyword          Lowercased keyword.
 * @param bool   $needs_exact_word Optional. Whether at least one query word,
 *                                 other than a filler word, must match a
 *                                 keyword word exactly. Default false.
 * @return bool
 */
function nm_search_query_is_close_to_keyword( $query, $keyword, $needs_exact_word = false ) {
  $query_words   = preg_split( '/[^\p{L}\p{N}]+/u', $query, -1, PREG_SPLIT_NO_EMPTY );
  $keyword_words = preg_split( '/[^\p{L}\p{N}]+/u', $keyword, -1, PREG_SPLIT_NO_EMPTY );

  if ( empty( $query_words ) || empty( $keyword_words ) ) {
    return false;
  }

  $has_exact_word = false;

  foreach ( $query_words as $query_word ) {
    $close = false;

    foreach ( $keyword_words as $keyword_word ) {
      if ( nm_search_word_is_close( $query_word, $keyword_word ) ) {
        $close = true;
        break;
      }
    }

    if ( ! $close ) {
      return false;
    }

    if ( in_array( $query_word, $keyword_words, true ) && ! in_array( $query_word, NM_SEARCH_FILLER_WORDS, true ) ) {
      $has_exact_word = true;
    }
  }

  return $has_exact_word || ! $needs_exact_word;
}

/**
 * Whether a typed word is the same as a word in a name, or a likely
 * misspelling of it.
 *
 * Counts single-letter insertions, deletions and substitutions (Levenshtein
 * distance). Words shorter than NM_SEARCH_TYPO_MIN_LENGTH must match
 * exactly; longer ones may be one letter off, and from
 * NM_SEARCH_TYPO_TWO_EDITS_MIN_LENGTH two letters off.
 *
 * @param string $typed Lowercased typed word.
 * @param string $word  Lowercased word from a name.
 * @return bool
 */
function nm_search_word_is_close( $typed, $word ) {
  if ( $typed === $word ) {
    return true;
  }

  $length = mb_strlen( $typed );

  if ( $length < NM_SEARCH_TYPO_MIN_LENGTH ) {
    return false;
  }

  $allowed = $length >= NM_SEARCH_TYPO_TWO_EDITS_MIN_LENGTH ? 2 : 1;

  // levenshtein() counts bytes; a quick length check skips most words.
  if ( abs( $length - mb_strlen( $word ) ) > $allowed ) {
    return false;
  }

  // One word inside the other is a different word, not a typo: "featured"
  // is not a misspelling of "feature", nor "unsubscribe" of "subscribe".
  if ( str_contains( $typed, $word ) || str_contains( $word, $typed ) ) {
    return false;
  }

  return levenshtein( $typed, $word ) <= $allowed;
}

/**
 * Rank how closely a label matches the query. Lower is closer.
 *
 * @param string $label Destination label.
 * @param string $query Lowercased search query.
 * @return int 0 exact, 1 label contains query, 2 other match.
 */
function nm_search_destination_rank( $label, $query ) {
  $label = mb_strtolower( $label );

  if ( $label === $query ) {
    return 0;
  }

  if ( str_contains( $label, $query ) ) {
    return 1;
  }

  return 2;
}

/**
 * Transient holding the candidates for search destinations. Cleared by
 * nm_flush_search_destination_candidates(). Bump the version suffix whenever
 * the candidates' sources or shape change, so a deploy does not keep serving
 * a list cached by the previous code for up to a day.
 */
const NM_SEARCH_DESTINATION_CANDIDATES_TRANSIENT = 'nm_search_destination_candidates_v2';

/**
 * Categories and newsletters that a search can suggest, before matching.
 *
 * Categories, newsletters, contributors and menu links. They are read on
 * every first page of search results, so they are cached and rebuilt when a
 * category, its post count, a newsletter, a contributor, a page or a menu
 * changes.
 *
 * @return array[] Each with 'label', 'url', 'type'
 *                 (category|newsletter|contributor|destination), 'object_id',
 *                 'description' and 'slug'.
 */
function nm_get_search_destination_candidates() {
  $candidates = get_transient( NM_SEARCH_DESTINATION_CANDIDATES_TRANSIENT );

  if ( is_array( $candidates ) ) {
    return $candidates;
  }

  $candidates = array();

  $terms = get_terms(
    array(
      'taxonomy'   => 'category',
      'hide_empty' => true,
      'exclude'    => array( (int) get_option( 'default_category' ) ),
    )
  );

  if ( ! is_wp_error( $terms ) ) {
    foreach ( $terms as $term ) {
      $url = get_term_link( $term );

      if ( is_wp_error( $url ) ) {
        continue;
      }

      $candidates[] = array(
        'label'       => $term->name,
        'url'         => $url,
        'type'        => 'category',
        'object_id'   => $term->term_id,
        'description' => wp_strip_all_tags( $term->description ),
        'slug'        => $term->slug,
      );
    }
  }

  $newsletters = get_posts(
    array(
      'post_type'      => 'newsletter',
      'posts_per_page' => -1,
      'no_found_rows'  => true,
    )
  );

  foreach ( $newsletters as $newsletter ) {
    $candidates[] = array(
      'label'       => get_the_title( $newsletter ),
      'url'         => get_permalink( $newsletter ),
      'type'        => 'newsletter',
      'object_id'   => $newsletter->ID,
      'description' => wp_strip_all_tags( get_the_excerpt( $newsletter ) ),
      'slug'        => $newsletter->post_name,
    );
  }

  $contributors = get_posts(
    array(
      'post_type'      => 'contributor',
      'posts_per_page' => -1,
      'no_found_rows'  => true,
    )
  );

  foreach ( $contributors as $contributor ) {
    $candidates[] = array(
      'label'       => get_the_title( $contributor ),
      'url'         => get_permalink( $contributor ),
      'type'        => 'contributor',
      'object_id'   => $contributor->ID,
      'description' => wp_strip_all_tags( get_the_excerpt( $contributor ) ),
      'slug'        => $contributor->post_name,
    );
  }

  $candidates = array_merge( $candidates, nm_get_search_menu_candidates() );

  set_transient( NM_SEARCH_DESTINATION_CANDIDATES_TRANSIENT, $candidates, DAY_IN_SECONDS );

  return $candidates;
}

/**
 * Links from every assigned nav menu, so anything a reader can reach from
 * the header or footer can also be found by searching its name: About,
 * Support, How We Are Funded, focus series and so on.
 *
 * Category links are skipped because categories are already candidates,
 * with their logos and descriptions. The same link in several menus is
 * listed once.
 *
 * @return array[] Candidates shaped like nm_get_search_destination_candidates().
 */
function nm_get_search_menu_candidates() {
  $candidates = array();

  foreach ( array_unique( array_filter( get_nav_menu_locations() ) ) as $menu_id ) {
    $items = wp_get_nav_menu_items( $menu_id );

    if ( ! is_array( $items ) ) {
      continue;
    }

    foreach ( $items as $item ) {
      if ( $item->type === 'taxonomy' && $item->object === 'category' ) {
        continue;
      }

      $label = trim( html_entity_decode( wp_strip_all_tags( $item->title ), ENT_QUOTES, 'UTF-8' ) );
      $url   = (string) $item->url;

      if ( $label === '' || $url === '' || str_starts_with( $url, '#' ) || isset( $candidates[ $url ] ) ) {
        continue;
      }

      $candidates[ $url ] = array(
        'label'       => $label,
        'url'         => $url,
        'type'        => 'destination',
        'object_id'   => 0,
        'description' => '',
        'slug'        => sanitize_title( $label ),
      );
    }
  }

  return array_values( $candidates );
}

/**
 * Clear the cached search destination candidates.
 */
function nm_flush_search_destination_candidates() {
  delete_transient( NM_SEARCH_DESTINATION_CANDIDATES_TRANSIENT );
}
add_action( 'created_category', 'nm_flush_search_destination_candidates' );
add_action( 'edited_category', 'nm_flush_search_destination_candidates' );
add_action( 'delete_category', 'nm_flush_search_destination_candidates' );
add_action( 'save_post_newsletter', 'nm_flush_search_destination_candidates' );
add_action( 'save_post_contributor', 'nm_flush_search_destination_candidates' );
add_action( 'save_post_page', 'nm_flush_search_destination_candidates' );
add_action( 'wp_update_nav_menu', 'nm_flush_search_destination_candidates' );
add_action( 'wp_delete_nav_menu', 'nm_flush_search_destination_candidates' );

/**
 * Clear the cached candidates when menus are assigned to different
 * locations. Locations live in the theme_mods_{theme} option.
 *
 * @param string $option Option name.
 */
function nm_flush_search_destination_candidates_on_theme_mods( $option ) {
  if ( str_starts_with( $option, 'theme_mods_' ) ) {
    nm_flush_search_destination_candidates();
  }
}
add_action( 'updated_option', 'nm_flush_search_destination_candidates_on_theme_mods' );

/**
 * Clear the cached candidates when a category's post count changes, so a
 * category is suggested once it has posts and dropped once it has none.
 *
 * @param int    $tt_id    Term taxonomy ID.
 * @param string $taxonomy Taxonomy slug.
 */
function nm_flush_search_destination_candidates_on_count( $tt_id, $taxonomy ) {
  if ( $taxonomy === 'category' ) {
    nm_flush_search_destination_candidates();
  }
}
add_action( 'edited_term_taxonomy', 'nm_flush_search_destination_candidates_on_count', 10, 2 );

/**
 * Clear the cached candidates when a newsletter or contributor is deleted.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post being deleted.
 */
function nm_flush_search_destination_candidates_on_delete( $post_id, $post ) {
  if ( $post instanceof WP_Post && in_array( $post->post_type, array( 'newsletter', 'contributor' ), true ) ) {
    nm_flush_search_destination_candidates();
  }
}
add_action( 'deleted_post', 'nm_flush_search_destination_candidates_on_delete', 10, 2 );

/**
 * Collect destinations matching a search query.
 *
 * Combines category archives, newsletters, contributors, menu links and
 * keyword-matched site sections, ranked closest match first and
 * de-duplicated by where each link lands.
 *
 * @since 4.12.0
 *
 * @param string $query Raw search query.
 * @return array[] Matches, each with 'label', 'url', 'type'
 *                 (category|newsletter|contributor|destination), 'object_id' and
 *                 'description'.
 */
function nm_get_search_destination_matches( $query ) {
  $query = mb_strtolower( trim( $query ) );

  if ( mb_strlen( $query ) < NM_SEARCH_DESTINATIONS_MIN_LENGTH ) {
    return array();
  }

  $matches  = array();
  $keywords = nm_get_search_destination_keywords();

  // Matched in PHP rather than with get_terms( 'search' ) so keywords work.
  foreach ( nm_get_search_destination_candidates() as $candidate ) {
    $candidate_keywords = array_merge( array( $candidate['label'] ), $keywords[ $candidate['slug'] ] ?? array() );

    // Topic words are often part of a surname or one letter off one.
    if ( ! nm_search_query_matches_keywords( $query, $candidate_keywords, $candidate['type'] === 'contributor' ) ) {
      continue;
    }

    // Newsletters often share a name with their category, so say which is which.
    if ( $candidate['type'] === 'newsletter' && ! str_contains( mb_strtolower( $candidate['label'] ), 'newsletter' ) ) {
      $candidate['label'] .= ' newsletter';
    }

    unset( $candidate['slug'] );
    $matches[] = $candidate;
  }

  foreach ( nm_get_search_destinations() as $destination ) {
    if ( empty( $destination['url'] ) ) {
      continue;
    }

    if ( ! nm_search_query_matches_keywords( $query, array_merge( array( $destination['label'] ), $destination['keywords'] ) ) ) {
      continue;
    }

    $matches[] = array(
      'label'       => $destination['label'],
      'url'         => $destination['url'],
      'type'        => 'destination',
      'object_id'   => 0,
      'description' => '',
    );
  }

  // Stable sort: closest label match first, source order otherwise. Rank and
  // index are unique together, so the match arrays are never compared.
  $ranked = array();
  foreach ( $matches as $index => $match ) {
    $ranked[] = array( nm_search_destination_rank( $match['label'], $query ), $index, $match );
  }
  sort( $ranked );

  // De-duplicate by where the link really lands. When two matches resolve to
  // the same place, keep the one that already lives there (the category, not
  // a newsletter that redirects to it), so its name and image describe it.
  $results = array();
  foreach ( $ranked as $entry ) {
    $match = $entry[2];

    if ( is_wp_error( $match['url'] ) ) {
      continue;
    }

    $canonical = nm_resolve_canonical_url( $match['url'] );

    if ( isset( $results[ $canonical ] ) && ( $results[ $canonical ]['url'] === $canonical || $match['url'] !== $canonical ) ) {
      continue;
    }

    $results[ $canonical ] = $match;
  }

  return array_slice( array_values( $results ), 0, NM_SEARCH_DESTINATIONS_LIMIT );
}

/**
 * Whether an attachment ID saved in meta still points at a file.
 *
 * Term and post meta keep the ID after the attachment is deleted, which
 * would render an empty tile.
 *
 * @param int $attachment_id Attachment ID, 0 when unset.
 * @return bool
 */
function nm_search_destination_attachment_exists( $attachment_id ) {
  return $attachment_id > 0 && (bool) wp_get_attachment_url( $attachment_id );
}

/**
 * Pick the image for a search suggestion card.
 *
 * Product logo tile, then the item's own image, then a branded tile. Missing
 * attachments are skipped. The
 * newest post's thumbnail is deliberately not used: it reads as an advert
 * for that post, not as the destination.
 *
 * @since 4.12.0
 *
 * @param array $destination Destination match from nm_get_search_destination_matches().
 * @return array 'kind' (logo|image|tile) and 'attachment_id'.
 */
function nm_get_search_destination_image( $destination ) {
  $id = (int) $destination['object_id'];

  if ( $destination['type'] === 'category' ) {
    $logo_id = (int) get_term_meta( $id, '_nm_category_logo_id', true );
    if ( nm_search_destination_attachment_exists( $logo_id ) ) {
      return array(
        'kind'          => 'logo',
        'attachment_id' => $logo_id,
      );
    }

    $og_id = (int) get_term_meta( $id, '_nm_category_og_image_id', true );
    if ( nm_search_destination_attachment_exists( $og_id ) ) {
      return array(
        'kind'          => 'image',
        'attachment_id' => $og_id,
      );
    }
  }

  // Headshots are portrait: show them whole in the tile rather than crop to 16:9.
  if ( $destination['type'] === 'contributor' ) {
    $thumb_id = (int) get_post_thumbnail_id( $id );
    if ( nm_search_destination_attachment_exists( $thumb_id ) ) {
      return array(
        'kind'          => 'logo',
        'attachment_id' => $thumb_id,
      );
    }
  }

  if ( $destination['type'] === 'newsletter' ) {
    $thumb_id = (int) get_post_thumbnail_id( $id );
    if ( nm_search_destination_attachment_exists( $thumb_id ) ) {
      return array(
        'kind'          => 'image',
        'attachment_id' => $thumb_id,
      );
    }
  }

  return array(
    'kind'          => 'tile',
    'attachment_id' => 0,
  );
}

/**
 * Corner tag for a search suggestion card.
 *
 * Categories show their top-level category (Video, Audio, Articles), the same
 * vocabulary post cards use, so a reader knows what kind of archive they are
 * going to. A top-level category shows its own name.
 *
 * @since 4.12.0
 *
 * @param array $destination Destination match from nm_get_search_destination_matches().
 * @return string
 */
function nm_get_search_destination_tag( $destination ) {
  if ( $destination['type'] === 'category' ) {
    $ancestors = get_ancestors( (int) $destination['object_id'], 'category', 'taxonomy' );
    $top_level = $ancestors ? get_category( end( $ancestors ) ) : null;

    return ( $top_level && ! is_wp_error( $top_level ) ) ? $top_level->name : $destination['label'];
  }

  if ( $destination['type'] === 'newsletter' ) {
    return 'Newsletter';
  }

  if ( $destination['type'] === 'contributor' ) {
    return 'Contributor';
  }

  return 'Section';
}
