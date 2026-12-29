<?php
/**
 * Tests for lib/admin/title-style.php: which post types get the Headline
 * style meta box.
 */

namespace NM\Tests\Lib;

use Brain\Monkey\Functions;
use NM\Tests\TestCase;

final class TitleStyleTest extends TestCase {

  public static function setUpBeforeClass(): void {
    self::requireThemeFile( 'lib/admin/title-style.php' );
  }

  protected function setUp(): void {
    parent::setUp();
    Functions\when( 'post_type_supports' )->alias( fn( $type ) => 'untitled' !== $type );
  }

  public function test_headline_post_types_get_the_meta_box(): void {
    Functions\expect( 'add_meta_box' )->twice();
    nm_title_style_add_meta_box( 'post' );
    nm_title_style_add_meta_box( 'newsletter' );
    $this->assertTrue( nm_title_style_applies_to( 'post' ) );
  }

  public function test_names_files_and_untitled_types_do_not(): void {
    Functions\expect( 'add_meta_box' )->never();
    foreach ( array( 'contributor', 'attachment', 'untitled' ) as $type ) {
      nm_title_style_add_meta_box( $type );
      $this->assertFalse( nm_title_style_applies_to( $type ) );
    }
  }
}
