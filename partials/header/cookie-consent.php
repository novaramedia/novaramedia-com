<?php
/**
 * Consent state for Google tags, set before Tag Manager loads.
 *
 * Must stay above wp_head(), which prints the Tag Manager loader. Analytics
 * storage is denied unless the visitor has accepted, so Google Analytics sends
 * cookieless signals until then. Pages are cached, so the choice is read here in
 * the browser and never in PHP.
 *
 * The cookie is written by src/js/functions/cookieChoice.js and shared with
 * donate.novaramedia.com. See docs/architecture/cookie-consent.md.
 */

?>
<script>
(function () {
  window.dataLayer = window.dataLayer || [];
  window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };

  var expire = function (name, domain) {
    document.cookie = name + '=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT' + (domain ? '; domain=' + domain : '');
  };

  // Google Analytics cookies may sit on this host or any parent domain.
  window.nmClearAnalyticsCookies = function () {
    var labels = window.location.hostname.split('.');
    document.cookie.split('; ').forEach(function (pair) {
      var name = pair.split('=')[0];
      if (!/^(_ga(_.+)?|FPLC)$/.test(name)) { return; }
      expire(name);
      for (var i = 0; i < labels.length - 1; i++) {
        expire(name, '.' + labels.slice(i).join('.'));
      }
    });
  };

  var accepted = /(^|; )cookie-choice=accepted(;|$)/.test(document.cookie);

  window.gtag('consent', 'default', {
    analytics_storage: accepted ? 'granted' : 'denied',
    ad_storage: 'denied',
    ad_user_data: 'denied',
    ad_personalization: 'denied'
  });

  if (!accepted) { window.nmClearAnalyticsCookies(); }

  // Written by the previous accept-only notice, which offered no choice.
  expire('cookie-approval');
})();
</script>
