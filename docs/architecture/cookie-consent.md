# Cookie consent

One choice, Accept or Reject, covers Google Analytics and third-party embeds. It applies to novaramedia.com and donate.novaramedia.com.

## The choice

- Cookie: `cookie-choice`, `accepted` or `rejected`, on `.novaramedia.com` for 182 days. Other hosts (local, staging) keep a host-only cookie.
- Read and write it only through `src/js/functions/cookieChoice.js`. Writing also updates Google tags and dispatches `cookie-choice-made`.
- Pages are cached for everyone (`page-cache.md`), so never read the cookie in PHP.
- `cookie-approval` belonged to the old accept-only notice. It is deleted on every page load, so everyone is asked again.
- The notice wording is in `partials/bottom-bar/cookie-notice.php`, so it only changes with a release. Keep it in step with the privacy policy.

## Google Analytics

`partials/header/cookie-consent.php` sets the consent default before `wp_head()` prints Tag Manager. It must stay above `wp_head()`.

| Choice | Analytics cookies | Sent to Google |
| --- | --- | --- |
| None yet, or rejected | None; leftover `_ga` cookies are deleted | Cookieless signals (`gcs=G100`) with a new random ID on each page |
| Accepted | `_ga`, `_ga_*` | Normal hits (`gcs=G101`) |

Advertising storage is always denied.

## Embeds

`nm_consent_gate_wrap()` puts embed HTML in an inert `<template>` with a placeholder. `EmbedConsent.js` loads it. The placeholder offers:

- **Load [platform]**: loads that embed only. Stores nothing.
- **allow all cookies**: the same as Accept on the notice.

| Source | Handled by |
| --- | --- |
| oEmbed URLs, classic and block editor | `nm_embed_oembed_html()` |
| SoundCloud players in templates | `render_soundcloud_embed_iframe()` |
| Embed code pasted into content | `nm_gate_pasted_embeds()` |

Not gated: YouTube, which uses `youtube-nocookie.com`, and Flourish and Datawrapper charts. The charts set no cookies or storage when measured on 2026-12-17. Measure in a clean browser before adding a host to the list in `nm_gate_pasted_embed_match()`.

YouTube's no-cookie player set no cookies on load or play, but stores player preferences in its own local storage.

## Limits

- Tag Manager can set cookies this code does not control. Its YouTube video trigger loads `youtube.com/iframe_api`, which sets YouTube cookies whatever the visitor chose. That has to be removed in Tag Manager.
- Embeds already loaded stay until the next page when someone changes from Accept to Reject.
- REST `content.rendered` includes gate markup, with no script to load it.
