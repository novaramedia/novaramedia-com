<?php
/**
 * Headline style in the classic editor.
 *
 * Puts a headline into house style once, when it is first entered, then shows
 * in a meta box whether the headline still matches, with a button to fix it.
 * Editors can leave an exception in place: nothing here blocks saving.
 *
 * The JS lives in src/admin/title-style/ and builds to dist/admin/. The
 * capitalisation rules come from the nm-title-style package. Replaces the
 * novaramedia-title-tool plugin, which must not be active alongside this.
 */

/**
 * Whether titles of this post type are headlines. Contributor titles are
 * people's names and attachment titles are file names.
 *
 * @param string $post_type Post type name.
 * @return bool
 */
function nm_title_style_applies_to( $post_type ) {
  return post_type_supports( $post_type, 'title' )
    && ! in_array( $post_type, array( 'contributor', 'attachment' ), true );
}

/**
 * Add the meta box. __back_compat_meta_box keeps it out of the block editor,
 * where there is no #title field for it to act on.
 *
 * @param string $post_type Post type being edited.
 */
function nm_title_style_add_meta_box( $post_type ) {
  if ( ! nm_title_style_applies_to( $post_type ) ) {
    return;
  }

  add_meta_box(
    'nm-title-style',
    'Headline style',
    'nm_title_style_render_meta_box',
    $post_type,
    'side',
    'high',
    array( '__back_compat_meta_box' => true )
  );
}
add_action( 'add_meta_boxes', 'nm_title_style_add_meta_box' );

/**
 * Meta box shell; the script fills it in.
 */
function nm_title_style_render_meta_box() {
  ?>
  <p class="nm-title-style__message" aria-live="polite"></p>
  <p class="nm-title-style__suggestion" hidden></p>
  <button type="button" class="button nm-title-style__apply" hidden>Apply house style</button>
  <?php
}

/**
 * Enqueue the script on classic edit screens that have the meta box.
 *
 * @param string $hook Current admin page.
 */
function nm_title_style_enqueue( $hook ) {
  if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
    return;
  }

  $screen = get_current_screen();

  if ( ! $screen || $screen->is_block_editor() || ! nm_title_style_applies_to( $screen->post_type ) ) {
    return;
  }

  $asset_path = get_template_directory() . '/dist/admin/title-style-classic.asset.php';

  if ( ! file_exists( $asset_path ) ) {
    return;
  }

  $asset = require $asset_path;

  wp_enqueue_script(
    'nm-title-style',
    get_template_directory_uri() . '/dist/admin/title-style-classic.js',
    $asset['dependencies'],
    $asset['version'],
    true
  );
}
add_action( 'admin_enqueue_scripts', 'nm_title_style_enqueue' );
