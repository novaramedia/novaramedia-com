<?php
/**
 * Tests for lib/functions-security.php, which keeps usernames private.
 */

namespace NM\Tests\Lib;

use Brain\Monkey\Functions;
use Mockery;
use NM\Tests\TestCase;

final class FunctionsSecurityTest extends TestCase {

  public static function setUpBeforeClass(): void {
    self::requireThemeFile( 'lib/functions-security.php' );
  }

  protected function setUp(): void {
    parent::setUp();
    Functions\when( 'is_wp_error' )->alias(
      function ( $thing ) {
        return is_object( $thing ) && method_exists( $thing, 'get_error_code' );
      }
    );
  }

  private function request( string $route ) {
    $request = Mockery::mock();
    $request->shouldReceive( 'get_route' )->andReturn( $route );
    return $request;
  }

  private function error( string $code ) {
    return new class( $code ) {
      private $code;

      public function __construct( string $code ) {
        $this->code = $code;
      }

      public function get_error_code(): string {
        return $this->code;
      }
    };
  }

  public function test_other_rest_routes_pass_through_when_logged_out(): void {
    Functions\when( 'is_user_logged_in' )->justReturn( false );

    foreach ( array( '/wp/v2/posts', '/wp/v2/users-guide', '/other/wp/v2/users' ) as $route ) {
      $this->assertNull( nm_restrict_rest_users( null, array(), $this->request( $route ) ), $route );
    }
  }

  public function test_users_route_passes_through_when_logged_in(): void {
    Functions\when( 'is_user_logged_in' )->justReturn( true );

    $this->assertNull( nm_restrict_rest_users( null, array(), $this->request( '/wp/v2/users' ) ) );
  }

  public function test_only_the_users_sitemap_is_removed(): void {
    $this->assertFalse( nm_remove_users_sitemap( 'provider', 'users' ) );
    $this->assertSame( 'provider', nm_remove_users_sitemap( 'provider', 'posts' ) );
  }

  public function test_successful_and_unrelated_login_results_are_untouched(): void {
    $user  = (object) array( 'ID' => 1 );
    $empty = $this->error( 'empty_password' );

    $this->assertSame( $user, nm_uniform_login_error( $user ) );
    $this->assertNull( nm_uniform_login_error( null ) );
    $this->assertSame( $empty, nm_uniform_login_error( $empty ) );
  }

  public function test_successful_and_unrelated_rest_login_results_are_untouched(): void {
    $other = $this->error( 'rest_cookie_invalid_nonce' );

    $this->assertNull( nm_uniform_rest_login_error( null ) );
    $this->assertTrue( nm_uniform_rest_login_error( true ) );
    $this->assertSame( $other, nm_uniform_rest_login_error( $other ) );
  }

  public function test_only_unknown_account_errors_are_hidden(): void {
    $this->assertTrue( nm_is_unknown_account_error( $this->error( 'invalidcombo' ) ) );
    $this->assertTrue( nm_is_unknown_account_error( $this->error( 'invalid_email' ) ) );

    foreach ( array( '', 'empty_username', 'invalidkey', 'expiredkey', 'retrieve_password_email_failure' ) as $code ) {
      $this->assertFalse( nm_is_unknown_account_error( $this->error( $code ) ), $code );
    }
  }
}
