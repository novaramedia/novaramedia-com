<?php
/**
 * Makes two-factor login compulsory when the Two-Factor plugin is active.
 *
 * The plugin leaves two-factor optional for each user. Does nothing if the plugin is inactive.
 */

/**
 * Turn on emailed codes for anyone without a working two-factor method.
 *
 * Backup codes alone do not count: once they run out, the plugin would let the user in
 * with only a password.
 *
 * @param string[] $enabled Provider keys the user has enabled.
 * @param int      $user_id User ID.
 * @return string[]
 */
function nm_require_two_factor( $enabled, $user_id ) {
  if ( ! class_exists( 'Two_Factor_Core' ) ) {
    return $enabled;
  }

  $user      = get_userdata( $user_id );
  $providers = Two_Factor_Core::get_supported_providers_for_user( $user );

  foreach ( $enabled as $key ) {
    if ( $key !== 'Two_Factor_Backup_Codes' && isset( $providers[ $key ] ) && $providers[ $key ]->is_available_for_user( $user ) ) {
      return $enabled;
    }
  }

  $enabled[] = 'Two_Factor_Email';
  return array_values( array_unique( $enabled ) );
}
add_filter( 'two_factor_enabled_providers_for_user', 'nm_require_two_factor', 10, 2 );

/**
 * Keep emailed codes switched on, whatever is chosen in Settings > Two-Factor.
 *
 * Without them, nm_require_two_factor() has nothing to fall back to and the plugin would let
 * anyone without an authenticator app in with only a password.
 *
 * @param mixed $enabled Provider keys enabled for the site.
 * @return mixed
 */
function nm_keep_two_factor_email( $enabled ) {
  if ( is_array( $enabled ) && ! in_array( 'Two_Factor_Email', $enabled, true ) ) {
    $enabled[] = 'Two_Factor_Email';
  }

  return $enabled;
}
add_filter( 'option_two_factor_enabled_providers', 'nm_keep_two_factor_email' );
