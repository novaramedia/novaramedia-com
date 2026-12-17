    <footer id="footer" role="contentinfo" aria-label="Footer" class="background-black font-color-white pt-5 pb-8 text-uppercase ui-hover-links-inside" data-testid="site-footer">
      <div class="container">
        <div class="grid-row">
          <div class="grid-item is-s-12 is-xxl-6 mb-5">
            <h6 class="mb-4">NM</h6>
            <?php
              wp_nav_menu(
                array(
                  'theme_location' => 'footer-general',
                  'container'      => false,
                  'fallback_cb'    => 'nm_footer_general_fallback',
                  'menu_class'     => 'font-weight-bold mb-4',
                )
              );
              ?>
            <?php
              wp_nav_menu(
                array(
                  'theme_location' => 'manage-donation',
                  'menu_id'        => 'menu-manage-donation-footer',
                  'container'      => false,
                  'fallback_cb'    => 'nm_manage_donation_fallback',
                  'menu_class'     => 'font-weight-bold mb-4',
                )
              );
              ?>
            <?php
              wp_nav_menu(
                array(
                  'theme_location' => 'footer-legal',
                  'container'      => false,
                  'fallback_cb'    => 'nm_footer_legal_fallback',
                  'menu_class'     => 'font-weight-bold',
                )
              );
              ?>
            <button type="button" class="js-cookie-settings ui-text-button font-weight-bold text-uppercase" data-testid="cookie-settings">Cookie settings</button>
            <a href="<?php echo esc_url( site_url( 'complaints-and-corrections/' ) ); ?>" class="u-display-block mt-4" style="max-width: 50px;" aria-label="Complaints"><?php echo nm_get_file( '/dist/img/impress-footer-mark.svg' ); ?></a>
          </div>
          <div class="grid-item is-s-12 is-xxl-6 mb-5">
            <h6 class="mb-4">Podcasts</h6>
            <?php
              wp_nav_menu(
                array(
                  'theme_location' => 'footer-podcasts',
                  'fallback_cb'    => false,
                  'menu_class'     => 'font-weight-bold mb-4',
                )
              );
              ?>
            <h6 class="mb-4">Focuses</h6>
            <?php
              wp_nav_menu(
                array(
                  'theme_location' => 'footer-focuses',
                  'fallback_cb'    => false,
                  'menu_class'     => 'font-weight-bold',
                )
              );
              ?>
          </div>
          <div class="grid-item is-s-12 is-xxl-6 mb-5">
            <h6 class="mb-4">Articles</h6>
            <?php
              wp_nav_menu(
                array(
                  'theme_location' => 'footer-articles',
                  'fallback_cb'    => false,
                  'menu_class'     => 'font-weight-bold mb-4',
                )
              );
              ?>
            <h6 class="mb-4">Shows</h6>
            <?php
              wp_nav_menu(
                array(
                  'theme_location' => 'footer-shows',
                  'fallback_cb'    => false,
                  'menu_class'     => 'font-weight-bold',
                )
              );
              ?>
          </div>
          <div class="grid-item is-s-12 is-xxl-6 mb-5">
            <h6 class="mb-4">Social Media</h6>
            <?php
              wp_nav_menu(
                array(
                  'theme_location' => 'footer-social-media',
                  'fallback_cb'    => false,
                  'menu_class'     => 'font-weight-bold',
                )
              );
              ?>
          </div>
        </div>
      </div>
    </footer>

  </section>

  <?php
    get_template_part( 'partials/bottom-bar/bottom-bar' );
    get_template_part( 'partials/scripts' );
    get_template_part( 'partials/schema-org' );
  ?>

  </body>
</html>
