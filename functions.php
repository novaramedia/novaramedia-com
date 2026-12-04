<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Long-form date display format (e.g. "12 June 2010") used across event,
 * post and archive templates. Single source of truth — see issue #499.
 *
 * Part of the Novara styleguide — https://github.com/novaramedia/styleguide-novara-io
 */
define( 'NM_DATE_FORMAT_LONG', 'j F Y' );

/**
 * Merch shop URL. External site: novaramedia.com/shop redirects here
 * (lib/functions-rewrites.php) and search suggests it
 * (lib/functions-search.php). Change it here only.
 */
define( 'NM_SHOP_URL', 'https://shop.novaramedia.com' );

/**
 * Enqueues the compiled main.js and main.css files with localized WordPress data.
 *
 * Registers and enqueues the theme's main JavaScript file with a global WP object
 * containing site configuration and dynamic data. Also enqueues the main stylesheet
 * and conditionally loads dashicons for admin users.
 *
 * @return void
 */
function scripts_and_styles_method() {
  $site_js = get_template_directory_uri() . '/dist/main.js';

  $current_theme = wp_get_theme();
  $theme_version = $current_theme->get( 'Version' );

  wp_register_script(
    'site-js',
    $site_js,
    array(),
    nm_asset_version_for_environment( '/dist/main.js', $theme_version ),
    array(
      'in_footer' => true,
    )
  );

  $global_javascript_variables = array(
    'siteUrl'                  => home_url(),
    'themeUrl'                 => get_template_directory_uri(),
    'isAdmin'                  => current_user_can( 'manage_options' ) ? 1 : 0,
    'supportSectionAutovalues' => nm_get_support_autovalues(),
    'liveCheckerData'          => nm_get_livechecker_data(),
    'supportSectionCopy'       => nm_get_support_heading_text_data(),
    'isDebug'                  => defined( 'WP_DEBUG' ) && WP_DEBUG ? 1 : 0,
  );

  wp_localize_script( 'site-js', 'WP', $global_javascript_variables );
  wp_enqueue_script( 'site-js' ); // Version and footer placement come from the registration above.

  wp_enqueue_style( 'site', get_template_directory_uri() . '/dist/main.css', null, nm_asset_version_for_environment( '/dist/main.css', $theme_version ) );

  wp_enqueue_style( 'typekit-font', 'https://use.typekit.net/aki7elm.css', array(), null );

  if ( is_admin() ) {
    wp_enqueue_style( 'dashicons' );
  }
}
add_action( 'wp_enqueue_scripts', 'scripts_and_styles_method' );

/**
 * Adds custom metadata to GTM4WP plugin's dataLayer content.
 *
 * Uses GTM4WP's own filter system to add custom data to the dataLayer
 * before the plugin outputs it, ensuring proper integration timing.
 *
 * @param array $data_layer The existing dataLayer content from GTM4WP.
 * @return array Modified dataLayer content with custom metadata.
 */
function nm_add_custom_gtm_datalayer_data( $data_layer ) {
  if ( function_exists( 'nm_get_custom_metadata_for_datalayer' ) ) {
    $custom_data = nm_get_custom_metadata_for_datalayer();
    if ( ! empty( $custom_data ) ) {
      $data_layer = array_merge( $data_layer, $custom_data );
    }
  }
  return $data_layer;
}
add_filter( 'gtm4wp_compile_datalayer', 'nm_add_custom_gtm_datalayer_data' );

// Theme supports

if ( function_exists( 'add_theme_support' ) ) {
  add_theme_support( 'title-tag' );
  add_theme_support( 'post-thumbnails' );
  add_theme_support( 'html5', array( 'comment-list', 'comment-form', 'search-form', 'gallery', 'caption', 'style', 'script' ) );
}

// Set max width of main content area for oembed etc

if ( ! isset( $content_width ) ) {
  $content_width = 644;
}

// Declare thumbnail sizes

get_template_part( 'lib/thumbnail-sizes' );

/**
 * Register Nav Menus
 */
function nm_register_menus() {
  register_nav_menus(
    array(
      'header-general'        => __( 'Header: General' ),
      'header-shows'          => __( 'Header: Shows' ),
      'header-series'         => __( 'Header: Series' ),
      'header-submenu'        => __( 'Header: Submenu' ),
      'footer-general'        => __( 'Footer: General' ),
      'manage-donation'       => __( 'Header + Footer: Manage Donation' ),
      'footer-legal'          => __( 'Footer: Legal' ),
      'footer-podcasts'       => __( 'Footer: Podcasts' ),
      'footer-focuses'        => __( 'Footer: Focuses' ),
      'footer-articles'       => __( 'Header + Footer: Articles' ),
      'footer-shows'          => __( 'Footer: Shows' ),
      'footer-social-media'   => __( 'Footer: Social Media' ),
      'articles-archive-menu' => __( 'Articles archive' ),
      'audio-archive-menu'    => __( 'Audio archive' ),
      'video-archive-menu'    => __( 'Video archive' ),
    )
  );
}
add_action( 'init', 'nm_register_menus' );

get_template_part( 'lib/custom-gallery' );

get_template_part( 'lib/post-types' );
get_template_part( 'lib/taxonomies' );

get_template_part( 'lib/admin/post-resolve' );
get_template_part( 'lib/admin/atf-preview' );

get_template_part( 'lib/meta/meta-boxes-instructions' );
get_template_part( 'lib/meta/meta-boxes' );
get_template_part( 'lib/meta/meta-validation' );
// Skip the fork if a plugin already ships the class it was forked from. The
// check lives here, not in the file: PHP declares a top-level class before any
// guard inside that file can run.
if ( ! class_exists( 'CMB2_Post_Search_field' ) ) {
  get_template_part( 'lib/meta/cmb2-post-search-field' );
}
get_template_part( 'lib/meta/meta-boxes-seo' );
get_template_part( 'lib/meta/meta-boxes-post' );
get_template_part( 'lib/meta/meta-boxes-page' );
get_template_part( 'lib/meta/meta-boxes-page-about' );
get_template_part( 'lib/meta/meta-boxes-page-support' );
get_template_part( 'lib/meta/meta-boxes-page-how-we-are-funded' );
get_template_part( 'lib/meta/meta-boxes-text-copy-page-template' );
get_template_part( 'lib/meta/meta-boxes-taxonomy' );
get_template_part( 'lib/meta/meta-boxes-category-novara-live' );
get_template_part( 'lib/meta/meta-boxes-category-tyskysour' );
get_template_part( 'lib/meta/meta-boxes-post-dyor' );
get_template_part( 'lib/meta/meta-boxes-post-episode' );
get_template_part( 'lib/meta/meta-boxes-posttype-contributor' );
get_template_part( 'lib/meta/meta-boxes-posttype-job' );
get_template_part( 'lib/meta/meta-boxes-posttype-newsletter' );
get_template_part( 'lib/meta/meta-boxes-posttype-event' );

get_template_part( 'lib/theme-options/theme-options' );
get_template_part( 'lib/theme-options/options-front-page' );
get_template_part( 'lib/theme-options/options-fundraising' );
get_template_part( 'lib/theme-options/options-products' );

/**
 * Initialize CMB2 meta boxes.
 */
function cmb_initialize_cmb_meta_boxes() {
  if ( ! class_exists( 'cmb2_bootstrap_202' ) ) {
    require_once 'vendor/cmb2/cmb2/init.php';
  }
}
add_action( 'init', 'cmb_initialize_cmb_meta_boxes', 11 );

/**
 * Autoloads Composer dependencies.
 */
function composer_autoload() {
  require_once 'vendor/autoload.php';
}
add_action( 'init', 'composer_autoload', 10 );

/**
 * Register shortcodes
 */
function nm_register_shortcodes() {
  /**
   * Shortcode to display video caption.
   *
   * @param array $atts Shortcode attributes.
   * @param string|null $content Shortcode content.
   * @return string HTML output for the video caption.
   */
  function nm_caption_shortcode( $atts, $content = null ) {
    return '<div class="video-caption wp-caption">' . $content . '</div>';
  }
  add_shortcode( 'video-caption', 'nm_caption_shortcode' );
}
add_action( 'init', 'nm_register_shortcodes' );

// Add custom functions

get_template_part( 'lib/blocks' );
get_template_part( 'lib/renderers' );
get_template_part( 'lib/functions-rewrites' );
get_template_part( 'lib/functions-misc' );
get_template_part( 'lib/functions-custom' );
get_template_part( 'lib/functions-menu-fallbacks' );
get_template_part( 'lib/functions-filters' );
get_template_part( 'lib/functions-search' );
get_template_part( 'lib/functions-hooks' );
get_template_part( 'lib/functions-cache-purge' );
get_template_part( 'lib/functions-utility' );
get_template_part( 'lib/functions-seo' );
