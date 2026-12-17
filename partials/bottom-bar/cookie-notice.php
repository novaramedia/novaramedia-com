<?php
$copy = IGV_get_option( '_igv_privacy_notice' );

if ( empty( $copy ) ) {
  $copy = sprintf(
    '<strong>Please can we use cookies?</strong> They help us see which of our work people find and support, and let us show posts and audio from sites like SoundCloud and X. If you reject, we still count visits without cookies. <a href="%s">Privacy policy</a>',
    esc_url( site_url( 'privacy-policy/' ) )
  );
}
?>
<div id="cookie-notice" class="cookie-notice background-black" role="region" aria-label="Cookie choice" data-testid="cookie-bar" hidden>
  <div class="container pt-2 pb-2">
    <div class="grid-row">
      <div class="grid-item is-s-24 is-xxl-18 font-color-white font-size-8 text-links-underlined">
        <p class="text-wrap-balance">
          <?php
          echo wp_kses(
            $copy,
            array(
              'a' => array(
                'href'   => array(),
                'title'  => array(),
                'target' => array(),
                'rel'    => array(),
              ),
              'strong' => array(),
              'em'     => array(),
            )
          );
          ?>
        </p>
      </div>
      <div class="grid-item is-s-24 is-xxl-6 cookie-notice__actions">
        <button type="button" class="cookie-notice__reject ui-button ui-button--white ui-button--small" data-testid="cookie-bar-reject">Reject</button>
        <button type="button" class="cookie-notice__accept ui-button ui-button--white ui-button--small" data-testid="cookie-bar-accept">Accept</button>
      </div>
    </div>
  </div>
</div>
