<?php
/**
 * Tests for the third-party embed gate in lib/functions-filters.php.
 */

namespace NM\Tests\Lib;

use Brain\Monkey\Functions;
use NM\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class EmbedConsentGateTest extends TestCase {

  public static function setUpBeforeClass(): void {
    self::requireThemeFile( 'lib/functions-filters.php' );
  }

  protected function setUp(): void {
    parent::setUp();
    Functions\when( 'is_admin' )->justReturn( false );
    Functions\when( 'is_feed' )->justReturn( false );
    Functions\when( 'doing_filter' )->justReturn( false );
    Functions\when( 'home_url' )->justReturn( 'https://novaramedia.com' );
    Functions\when( 'get_privacy_policy_url' )->justReturn( 'https://novaramedia.com/privacy-policy/' );
    Functions\when( 'esc_html' )->returnArg();
    Functions\when( 'esc_url' )->returnArg();
    Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
    Functions\when( 'wp_kses' )->alias( fn( $html ) => strip_tags( $html, '<a><br><p>' ) );
  }

  public function test_content_without_embeds_is_unchanged(): void {
    $content = "One.\n\n<blockquote>A plain quote</blockquote>";

    $this->assertSame( $content, nm_gate_pasted_embeds( $content ) );
  }

  public function test_each_x_post_gets_its_own_gate_and_script(): void {
    $post   = "<blockquote class=\"twitter-tweet\" data-lang=\"en\">\n<p>Hello</p>\n— A</blockquote>\n";
    $script = '<script async src="https://platform.twitter.com/widgets.js" charset="utf-8"></script>';

    $result = nm_gate_pasted_embeds( $post . $post . $script );

    $this->assertSame( 2, substr_count( $result, 'data-testid="embed-consent-gate"' ) );
    $this->assertSame( 2, substr_count( $result, 'platform.twitter.com/widgets.js' ) );
    $this->assertStringNotContainsString( '<script', $this->outside_templates( $result ) );
    $this->assertStringContainsString( '<p>Hello</p>', $this->outside_templates( $result ) );
  }

  public function test_a_script_holding_editor_leftovers_is_still_held_back(): void {
    $result = nm_gate_pasted_embeds( '<blockquote class="twitter-tweet"><p>Hi</p></blockquote><script async src="https://platform.twitter.com/widgets.js"><span class="mce_SELRES_start"></span></script>' );

    $this->assertStringNotContainsString( '<script', $this->outside_templates( $result ) );
  }

  public function test_third_party_iframe_is_gated(): void {
    $result = nm_gate_pasted_embeds( '<iframe src="https://w.soundcloud.com/player/?url=x" height="166"></iframe>' );

    $this->assertStringContainsString( 'Load SoundCloud', $result );
    $this->assertStringNotContainsString( '<iframe', $this->outside_templates( $result ) );
  }

  public function test_youtube_iframe_moves_to_the_no_cookie_domain_without_a_gate(): void {
    $this->assertSame(
      '<iframe src="https://www.youtube-nocookie.com/embed/abc"></iframe>',
      nm_gate_pasted_embeds( '<iframe src="https://www.youtube.com/embed/abc"></iframe>' )
    );
  }

  #[DataProvider( 'ungated_embeds' )]
  public function test_cookieless_and_own_embeds_are_left_alone( string $html ): void {
    $this->assertSame( $html, nm_gate_pasted_embeds( $html ) );
  }

  public static function ungated_embeds(): array {
    return array(
      'flourish'   => array( '<div class="flourish-embed" data-src="visualisation/1"><script src="https://public.flourish.studio/resources/embed.js"></script></div>' ),
      'datawrapper' => array( '<iframe src="https://datawrapper.dwcdn.net/a/1/"></iframe>' ),
      'own host'   => array( '<iframe src="https://donate.novaramedia.com/x"></iframe>' ),
      'relative'   => array( '<iframe src="/x"></iframe>' ),
    );
  }

  public function test_a_lookalike_host_is_gated(): void {
    $result = nm_gate_pasted_embeds( '<iframe src="https://evil.example/youtube.com/embed/a"></iframe>' );

    $this->assertStringContainsString( 'embed-consent-gate', $result );
  }

  public function test_existing_gates_are_not_gated_again(): void {
    $gate = nm_consent_gate_wrap( '<iframe src="https://player.vimeo.com/video/1"></iframe>', 'Vimeo' );

    $this->assertSame( $gate, nm_gate_pasted_embeds( $gate ) );
  }

  public function test_feeds_and_excerpts_keep_the_raw_embed(): void {
    $html = '<iframe src="https://player.vimeo.com/video/1"></iframe>';

    Functions\when( 'doing_filter' )->justReturn( true );
    $this->assertSame( $html, nm_gate_pasted_embeds( $html ) );

    Functions\when( 'doing_filter' )->justReturn( false );
    Functions\when( 'is_feed' )->justReturn( true );
    $this->assertSame( $html, nm_gate_pasted_embeds( $html ) );
  }

  public function test_embed_html_cannot_close_the_template(): void {
    $result = nm_consent_gate_wrap( '</template><script>bad()</script>', 'X' );

    $this->assertSame( 1, substr_count( $result, '</template>' ) );
    $this->assertStringNotContainsString( 'bad()', $this->outside_templates( $result ) );
  }

  /** What the browser renders or runs before the visitor does anything. */
  private function outside_templates( string $html ): string {
    return preg_replace( '/<template\b.*?<\/template>/s', '', $html );
  }
}
