<?php
/**
 * Tests for lib/functions-search.php.
 */

namespace NM\Tests\Lib;

use Brain\Monkey\Functions;
use NM\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class FunctionsSearchTest extends TestCase {

  public static function setUpBeforeClass(): void {
    self::requireThemeFile( 'lib/functions-search.php' );
  }

  /**
   * Queries that should suggest the destination, as [ lowercased query, keywords ].
   */
  public static function matching_queries(): array {
    return array(
      'exact name'                   => array( 'novara live', array( 'Novara Live' ) ),
      'name inside a longer query'   => array( 'novara live gaza', array( 'Novara Live' ) ),
      'start of a name'              => array( 'nov', array( 'Novara Live' ) ),
      'start of a later word'        => array( 'cort', array( 'The Cortado' ) ),
      'name typed with filler word'  => array( 'the cort', array( 'The Cortado' ) ),
      'filler word as a whole name'  => array( 'the cortado', array( 'The Cortado' ) ),
      'misspelt, letter added'       => array( 'cortardo', array( 'The Cortado' ) ),
      'misspelt, letter swapped'     => array( 'corrado', array( 'The Cortado' ) ),
      'misspelt, letter missing'     => array( 'novra live', array( 'Novara Live' ) ),
      'misspelt name'                => array( 'aaron bastanni', array( 'Aaron Bastani' ) ),
      'two letters off, long word'   => array( 'downstraem', array( 'Downstream' ) ),
      'name joined to a prefix'      => array( 'bastani', array( 'IMOBastani' ) ),
      'alias'                        => array( 'dyor', array( 'Do Your Own Research', 'dyor' ) ),
      'plural of the name'           => array( 'interviews', array( 'Interview' ) ),
      'keyword with words around it' => array( 'novara merch shop', array( 'shop', 'merch' ) ),
    );
  }

  /**
   * Queries that only contain a keyword inside a longer word.
   */
  public static function non_matching_queries(): array {
    return array(
      'event inside prevent'         => array( 'prevent', array( 'event', 'events' ) ),
      'shop inside bishop'           => array( 'bishop of london', array( 'shop' ) ),
      'shop inside workshop'         => array( 'workshop', array( 'shop' ) ),
      'merch inside merchant'        => array( 'merchant navy', array( 'merch' ) ),
      'letters inside newsletters'   => array( 'newsletters', array( 'Letters' ) ),
      'news inside newsletters'      => array( 'newsletters', array( 'News' ) ),
      'feature inside featured'      => array( 'featured', array( 'Feature' ) ),
      'report inside reporter'       => array( 'reporter', array( 'Report' ) ),
      'subscribe inside unsubscribe' => array( 'unsubscribe', array( 'subscribe' ) ),
      'lone filler word'             => array( 'the', array( 'The Cortado', 'The Bastani Factor' ) ),
      'short query mid-word'         => array( 'port', array( 'Report', 'Support Us' ) ),
      'short word one letter off'    => array( 'love', array( 'Novara Live' ) ),
      'one misspelt word, one wrong' => array( 'novra gaza', array( 'Novara Live' ) ),
      'longer real word'             => array( 'interviewer', array( 'Interview' ) ),
      'filler word one letter off'   => array( 'tho', array( 'The Cortado' ) ),
    );
  }

  /**
   * Queries checked against a person's name, as [ lowercased query, name, expected ].
   *
   * Real searches from GA4: topic words one letter off a surname must not
   * suggest the person; a misspelt name next to a correct word must.
   */
  public static function name_queries(): array {
    return array(
      'misspelt surname, first name right' => array( 'ash sakar', 'Ash Sarkar', true ),
      'misspelt first name, surname right' => array( 'jeremy corbin', 'Jeremy Corbyn', true ),
      'misspelt surname, doubled letter'   => array( 'aaron bastanni', 'Aaron Bastani', true ),
      'whole surname'                      => array( 'bastani', 'Aaron Bastani', true ),
      'first name alone'                   => array( 'ash', 'Ash Sarkar', true ),
      'name inside a longer query'         => array( 'ash sarkar brexit', 'Ash Sarkar', true ),
      'start of a name, half typed'        => array( 'sark', 'Ash Sarkar', false ),
      'topic is the start of a surname'    => array( 'green', 'Tommy Greene', false ),
      'topic one letter off a surname'     => array( 'trump', 'James Crump', false ),
      'colour one letter off a surname'    => array( 'green', 'Ian Greer', false ),
      'place one letter off a surname'     => array( 'london', 'Aurelien Mondon', false ),
      'country one letter off a name'      => array( 'sudan', 'Susan Abulhawa', false ),
      'every word misspelt'                => array( 'jermy corbin', 'Jeremy Corbyn', false ),
      'filler word is not a correct word'  => array( 'the trump', 'The James Crump', false ),
    );
  }

  #[DataProvider( 'name_queries' )]
  public function test_name_matches_whole_words_and_anchored_misspellings( string $query, string $name, bool $expected ): void {
    $this->assertSame( $expected, nm_search_query_matches_keywords( $query, array( $name ), true ) );
  }

  #[DataProvider( 'matching_queries' )]
  public function test_query_matches_a_whole_keyword_or_part_of_one( string $query, array $keywords ): void {
    $this->assertTrue( nm_search_query_matches_keywords( $query, $keywords ) );
  }

  #[DataProvider( 'non_matching_queries' )]
  public function test_query_does_not_match_a_keyword_hidden_inside_another_word( string $query, array $keywords ): void {
    $this->assertFalse( nm_search_query_matches_keywords( $query, $keywords ) );
  }

  public function test_category_with_a_logo_uses_the_logo_tile(): void {
    Functions\when( 'get_term_meta' )->alias(
      fn( $id, $key ) => $key === '_nm_category_logo_id' ? '11' : ''
    );
    Functions\when( 'wp_get_attachment_url' )->justReturn( 'https://example.com/logo.png' );

    $this->assertSame(
      array(
        'kind'          => 'logo',
        'attachment_id' => 11,
      ),
      nm_get_search_destination_image( $this->category() )
    );
  }

  public function test_category_with_a_deleted_logo_falls_back_to_its_share_image(): void {
    Functions\when( 'get_term_meta' )->alias(
      fn( $id, $key ) => array(
        '_nm_category_logo_id'     => '11',
        '_nm_category_og_image_id' => '22',
      )[ $key ] ?? ''
    );
    Functions\when( 'wp_get_attachment_url' )->alias(
      fn( $id ) => $id === 22 ? 'https://example.com/share.jpg' : false
    );

    $this->assertSame(
      array(
        'kind'          => 'image',
        'attachment_id' => 22,
      ),
      nm_get_search_destination_image( $this->category() )
    );
  }

  public function test_category_whose_images_are_all_deleted_falls_back_to_the_brand_tile(): void {
    Functions\when( 'get_term_meta' )->justReturn( '33' );
    Functions\when( 'wp_get_attachment_url' )->justReturn( false );

    $this->assertSame( 'tile', nm_get_search_destination_image( $this->category() )['kind'] );
  }

  public function test_newsletter_with_a_deleted_featured_image_falls_back_to_the_brand_tile(): void {
    Functions\when( 'get_post_thumbnail_id' )->justReturn( 44 );
    Functions\when( 'wp_get_attachment_url' )->justReturn( false );

    $destination = array(
      'type'      => 'newsletter',
      'object_id' => 5,
    );

    $this->assertSame( 'tile', nm_get_search_destination_image( $destination )['kind'] );
  }

  public function test_menu_links_become_candidates_once_each_without_categories(): void {
    $link = fn( $title, $url, $type = 'post_type', $object = 'page' ) => (object) array(
      'title'  => $title,
      'url'    => $url,
      'type'   => $type,
      'object' => $object,
    );

    Functions\when( 'get_nav_menu_locations' )->justReturn(
      array(
        'header-general' => 3,
        'footer-general' => 4,
        'footer-legal'   => 0,
      )
    );
    Functions\when( 'wp_get_nav_menu_items' )->alias(
      fn( $menu_id ) => array(
        3 => array(
          $link( 'About', 'https://example.com/about/' ),
          $link( 'Novara Live', 'https://example.com/category/video/novara-live/', 'taxonomy', 'category' ),
          $link( 'Breaking Britain', 'https://example.com/focus/breaking-britain/', 'taxonomy', 'focus' ),
        ),
        4 => array(
          $link( 'About', 'https://example.com/about/' ),
          $link( 'How We Are Funded', 'https://example.com/about/how-we-are-funded/' ),
          $link( 'Jump', '#top', 'custom', 'custom' ),
        ),
      )[ $menu_id ] ?? false
    );
    Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
    Functions\when( 'sanitize_title' )->alias( fn( $title ) => strtolower( str_replace( ' ', '-', $title ) ) );

    $this->assertSame(
      array( 'About', 'Breaking Britain', 'How We Are Funded' ),
      array_column( nm_get_search_menu_candidates(), 'label' )
    );
  }

  private function category(): array {
    return array(
      'type'      => 'category',
      'object_id' => 7,
    );
  }
}
