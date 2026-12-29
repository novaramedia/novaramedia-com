<?php
/**
 * Keeps account usernames private from logged-out visitors.
 *
 * Usernames are half of what a password guessing or password reset attack
 * needs. Author archives are handled by nm_disable_author_page() in
 * lib/functions-hooks.php.
 */

/**
 * Refuse the REST users routes to logged-out visitors.
 *
 * Also covers users embedded in other responses (?_embed), which are fetched
 * with an internal request. The editor is unaffected, as its requests are logged in.
 *
 * @param mixed           $response Current response, or an error from an earlier check.
 * @param array           $handler  Matched route handler.
 * @param WP_REST_Request $request  Request being handled.
 * @return mixed
 */
function nm_restrict_rest_users( $response, $handler, $request ) {
  if ( is_wp_error( $response ) || is_user_logged_in() ) {
    return $response;
  }

  // WordPress matches routes case-insensitively, so this check has to as well.
  if ( ! preg_match( '#^/wp/v2/users(/|$)#i', $request->get_route() ) ) {
    return $response;
  }

  return new WP_Error( 'rest_user_cannot_view', 'Sorry, you are not allowed to list users.', array( 'status' => 401 ) );
}
add_filter( 'rest_request_before_callbacks', 'nm_restrict_rest_users', 10, 3 );

/**
 * Leave the users sitemap out of the WordPress sitemaps.
 *
 * @param mixed  $provider Sitemap provider.
 * @param string $name     Provider name.
 * @return mixed
 */
function nm_remove_users_sitemap( $provider, $name ) {
  return $name === 'users' ? false : $provider;
}
add_filter( 'wp_sitemaps_add_provider', 'nm_remove_users_sitemap', 10, 2 );

/**
 * Give the same login error whether the username or the password was wrong.
 *
 * Reuses the core 'incorrect_password' code because the login form behaves
 * differently per code (it refills the username field for that one only).
 *
 * @param null|WP_User|WP_Error $user Result of the earlier authentication checks.
 * @return null|WP_User|WP_Error
 */
function nm_uniform_login_error( $user ) {
  if ( ! is_wp_error( $user ) ) {
    return $user;
  }

  if ( ! in_array( $user->get_error_code(), array( 'invalid_username', 'invalid_email', 'incorrect_password' ), true ) ) {
    return $user;
  }

  return new WP_Error(
    'incorrect_password',
    '<strong>Error:</strong> The username or password is incorrect. <a href="' . esc_url( wp_lostpassword_url() ) . '">Lost your password?</a>'
  );
}
add_filter( 'authenticate', 'nm_uniform_login_error', 100 );

/**
 * Give the same REST error whether an application password's username or password was wrong.
 *
 * Core checks application passwords without running the 'authenticate' filter, so
 * nm_uniform_login_error() does not cover them. Runs after core sets the error (priority 90).
 *
 * @param null|bool|WP_Error $result Result of the earlier REST authentication checks.
 * @return null|bool|WP_Error
 */
function nm_uniform_rest_login_error( $result ) {
  $codes = array(
    'invalid_username',
    'invalid_email',
    'incorrect_password',
    'application_passwords_disabled',
    'application_passwords_disabled_for_user',
  );

  if ( ! is_wp_error( $result ) || ! in_array( $result->get_error_code(), $codes, true ) ) {
    return $result;
  }

  return new WP_Error( 'incorrect_password', 'The username or application password is incorrect.', array( 'status' => 401 ) );
}
add_filter( 'rest_authentication_errors', 'nm_uniform_rest_login_error', 95 );

/**
 * Whether lost password errors only say that the account does not exist.
 *
 * @param mixed $errors Errors from the lost password request.
 * @return bool
 */
function nm_is_unknown_account_error( $errors ) {
  return is_wp_error( $errors ) && in_array( $errors->get_error_code(), array( 'invalid_email', 'invalidcombo' ), true );
}

/**
 * Answer a reset request for an unknown account the way a successful one is answered.
 *
 * The redirect matches the one in wp-login.php after a reset email is sent.
 *
 * @param mixed $errors Errors from the lost password request.
 */
function nm_uniform_lost_password_response( $errors ) {
  if ( ! nm_is_unknown_account_error( $errors ) ) {
    return;
  }

  // Same expression as wp-login.php: cleaning the value here would make the two answers differ.
  // wp_safe_redirect() sanitises and validates it, and core's lost password form has no nonce.
  // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
  $redirect_to = ! empty( $_REQUEST['redirect_to'] ) ? $_REQUEST['redirect_to'] : 'wp-login.php?checkemail=confirm';
  wp_safe_redirect( $redirect_to );
  exit;
}
add_action( 'lost_password', 'nm_uniform_lost_password_response' );

/**
 * Word the "check your email" notice so it is true whether or not the account exists.
 *
 * @param WP_Error $errors Messages shown on the login page.
 * @return WP_Error
 */
function nm_lost_password_notice( $errors ) {
  if ( in_array( 'confirm', $errors->get_error_codes(), true ) ) {
    $errors->remove( 'confirm' );
    $errors->add( 'confirm', 'If that account exists, we have emailed it a link to reset the password. If nothing arrives, check the username or email address and try again.', 'message' );
  }

  return $errors;
}
add_filter( 'wp_login_errors', 'nm_lost_password_notice' );
