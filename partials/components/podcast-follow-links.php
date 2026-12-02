<?php
/**
 * If I Speak follow links: direct links to the show on Spotify, Apple Podcasts and our
 * own feed. Shared by the category archive hero and the front-page product block.
 *
 * An attempt at a generic podcast follow-links component. Today it only serves If I Speak
 * (links hardcoded, layout tuned to the IIS archive and block). If it can't become generic
 * across shows, fold it back into the If I Speak files rather than keeping it here. It has
 * no stylesheet of its own: layout is utilities, and the front-page block's forced Apple
 * row lives in front-page-product-blocks.styl.
 *
 * Replaces the single "Subscribe to the podcast" button, which pointed at Podfollow
 * via the category's _nm_podcast_url. The IDs are hardcoded here, as on the Committed,
 * Foreign Agent and Death in Westminster archives, until issue #597 moves platform IDs
 * into category term meta. Apple 1731863488 lists the feed below as the show's feed.
 *
 * @param array $args {
 *   @type string $classes        Extra classes for the wrapper (spacing).
 *   @type string $button_classes Extra classes for each button (responsive sizes).
 *   @type string $testid         data-testid for the wrapper.
 * }
 */

$args = wp_parse_args(
  $args,
  array(
    'classes'        => '',
    'button_classes' => '',
    'testid'         => 'if-i-speak-follow-links',
  )
);

// Apple Podcasts first: where the row can't hold all three (the front-page block's narrow
// text column), the long label takes the first row and the two short ones pair below it.
$follow_links = array(
  'Apple Podcasts' => 'https://podcasts.apple.com/podcast/id1731863488',
  'Spotify'        => 'https://open.spotify.com/show/45yPBsgN4aNKDYX05uiCnF',
  'RSS'            => 'https://feeds.novaramedia.com/podcasts/if-i-speak',
);
?>
<?php // Buttons are inline-flex, so they wrap on their own; no whitespace between them so mr-1 is the only gap. ?>
<nav class="<?php echo esc_attr( trim( 'podcast-follow-links ' . $args['classes'] ) ); ?>" aria-label="Subscribe to If I Speak" data-testid="<?php echo esc_attr( $args['testid'] ); ?>">
  <?php foreach ( $follow_links as $label => $url ) { ?><a class="<?php echo esc_attr( trim( 'ui-button ui-button--red ui-button--auto-height mr-1 mb-1 ' . $args['button_classes'] ) ); ?>" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $label ); ?></a><?php } ?>
</nav>
