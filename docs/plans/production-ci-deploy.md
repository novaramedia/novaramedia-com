# Production CI Deploy

**Status:** planned, not started.

## Why

Production is deployed by a manual WP Pusher update after the release PR merges
(see [`docs/releases.md`](../releases.md#deploying)). That leaves a gap between
"merged" and "live" that nothing tracks, and it means production and staging are
deployed by two different mechanisms. Staging already deploys from GitHub Actions
over SSH + git; production should work the same way.

## Target

1. **Deploy workflow for production.** A workflow modelled on
   `deploy-staging.yml` — SSH to the Kinsta production environment, fetch, and
   hard-reset the theme checkout to `origin/master` — triggered on push to
   `master` (i.e. when a release PR merges). Own concurrency group, separate from
   `kinsta-staging`. Purge the Kinsta cache afterwards by running
   [`wp kinsta cache purge`](https://kinsta.com/docs/wordpress-hosting/caching/site-caching/)
   (a Kinsta MU plugin command) over the deploy's existing SSH connection. That
   needs no Kinsta API key, so CI holds one less broad-access credential. Not yet
   tried on our servers. The staging workflows have no equivalent step to copy.
2. **Release notification follows the deploy.** `release-notification.yml`
   currently fires on the release PR merge and posts to the private digital team
   channel, which is right while it only reports a merge. Once the deploy runs
   from CI, the notification should run after a successful production deploy
   and post to the **public** digital team channel. The channel is set by the
   incoming webhook, so this needs a new webhook for the public channel stored
   as a repository secret, not a code change to a channel ID.
3. **Retire WP Pusher on production** once the workflow has shipped a release
   cleanly. Remove the plugin and any GitHub webhook pointing at it.
4. **Run `composer install --no-dev` in the deploy and stop committing
   `vendor/`.** Today `vendor/` and `composer.lock` are tracked because git
   pull is the deploy. That is also why the PHPUnit tooling lives in a nested
   Composer project under `tests/unit/` instead of the root `composer.json`
   (see [`docs/testing/testing.md`](../testing/testing.md)). Once the workflow
   installs dependencies on the server for both staging and production, drop
   `vendor/` from git, move PHPUnit and Brain Monkey to root `require-dev`, and
   keep `tests/unit/` for the suite only. Do this after the first clean CI
   deploy, as its own change.

## Open questions

- Production SSH credentials as repository secrets, or scoped to a GitHub
  `production` environment with required reviewers.
- Whether the deploy should wait on the Playwright run for the release PR.
- Rollback path: redeploy a previous tag/SHA via `workflow_dispatch` on the same
  workflow.
- The first run needs the production theme directory to be a git checkout (the
  staging workflow re-clones if `.git` is missing — confirm what WP Pusher leaves
  behind).
- Composer on the Kinsta box: confirm `composer` is on the path over SSH and that
  the CLI PHP version matches the site's, before target 4.

## Housekeeping found while documenting (2026-09-28)

- The repository still has an active push webhook for WP Pusher on the staging
  site, although staging no longer uses WP Pusher. Remove it, and the plugin if it
  is still installed on staging.

Build-system/CI changes need team approval before implementation.
