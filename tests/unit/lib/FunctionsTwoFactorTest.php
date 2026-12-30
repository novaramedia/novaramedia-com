<?php
/**
 * Tests for lib/functions-two-factor.php, which makes two-factor login compulsory.
 */

namespace NM\Tests\Lib;

use Brain\Monkey\Functions;
use Mockery;
use NM\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

final class FunctionsTwoFactorTest extends TestCase {

  public static function setUpBeforeClass(): void {
    self::requireThemeFile( 'lib/functions-two-factor.php' );
  }

  /**
   * @param array<string, bool> $providers Provider key => whether it is set up for the user.
   */
  private function supported( array $providers ): void {
    Functions\when( 'get_userdata' )->justReturn( (object) array( 'ID' => 7 ) );

    $supported = array();
    foreach ( $providers as $key => $available ) {
      $supported[ $key ] = Mockery::mock();
      $supported[ $key ]->shouldReceive( 'is_available_for_user' )->andReturn( $available );
    }

    Mockery::mock( 'alias:Two_Factor_Core' )->shouldReceive( 'get_supported_providers_for_user' )->andReturn( $supported );
  }

  #[DataProvider( 'cases' )]
  #[RunInSeparateProcess]
  #[PreserveGlobalState( false )]
  public function test_everyone_has_a_working_method( array $enabled, bool $app_ready, array $expected ): void {
    self::requireThemeFile( 'lib/functions-two-factor.php' );
    $this->supported(
      array(
        'Two_Factor_Email'        => true,
        'Two_Factor_Totp'         => $app_ready,
        'Two_Factor_Backup_Codes' => true,
      )
    );

    $this->assertSame( $expected, nm_require_two_factor( $enabled, 7 ) );
  }

  public function test_does_nothing_without_the_plugin(): void {
    $this->assertFalse( class_exists( 'Two_Factor_Core' ) );
    $this->assertSame( array(), nm_require_two_factor( array(), 7 ) );
  }

  public function test_email_cannot_be_switched_off_for_the_site(): void {
    $this->assertSame( array( 'Two_Factor_Totp', 'Two_Factor_Email' ), nm_keep_two_factor_email( array( 'Two_Factor_Totp' ) ) );
    $this->assertSame( array( 'Two_Factor_Email' ), nm_keep_two_factor_email( array() ) );
    $this->assertSame( array( 'Two_Factor_Email' ), nm_keep_two_factor_email( array( 'Two_Factor_Email' ) ) );
    $this->assertFalse( nm_keep_two_factor_email( false ) );
  }

  public static function cases(): array {
    return array(
      'nothing set up'         => array( array(), false, array( 'Two_Factor_Email' ) ),
      'app set up'             => array( array( 'Two_Factor_Totp' ), true, array( 'Two_Factor_Totp' ) ),
      'app enabled, no secret' => array( array( 'Two_Factor_Totp' ), false, array( 'Two_Factor_Totp', 'Two_Factor_Email' ) ),
      'backup codes only'      => array( array( 'Two_Factor_Backup_Codes' ), false, array( 'Two_Factor_Backup_Codes', 'Two_Factor_Email' ) ),
      'email chosen'           => array( array( 'Two_Factor_Email' ), false, array( 'Two_Factor_Email' ) ),
      'removed method'         => array( array( 'Two_Factor_FIDO_U2F' ), false, array( 'Two_Factor_FIDO_U2F', 'Two_Factor_Email' ) ),
    );
  }
}
