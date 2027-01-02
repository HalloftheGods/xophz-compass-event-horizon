# Changelog

All notable changes to the Xophz COMPASS Event Horizon module will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Security
- **Sign-in no longer skips two-step codes (#8295)**: `handle_user_login` refuses an account that uses a code and points to `/my-compass`. Needs the matching xophz-compass release; without it sign-in works as before.
- **Task packs and comments no longer reveal emails or logins (#8270)**: pack responses listed the email and raw login of the owner and every collaborator, so a member could read them by sharing a pack with any user id. `collaborators` now carries the same public fields as member search plus `role`, `author_email` is gone, and `author_name` and comment authors use the public name. Tests: `tests/tasks-privacy.test.mjs`.
- **Member search no longer reveals emails or logins (#8269)**: `GET /youmeos/v1/users` (the Bubblegum share picker) returned every match's email and raw login to any signed-in member, and could be searched by them. Rows now carry only the public name and handle, with no `email` field. Members can search by those two only, and a hit on an email stored as a display name or handle is dropped. Users with `list_users` can still search by email or login, but get the same fields back. Tests: `tests/users-search.test.mjs`.
- **Checkout prices come from the server (#8136)**: `/buy/*` and the `stripe/checkout` routes resolve price, setup fee and renewal through Compass core's `Xophz_Compass_Checkout_Catalog` and ignore a `price` in the request. DIY hosting under $99 now renews monthly. Requires the matching xophz-compass release; without it checkout returns 503. Tests: `tests/checkout-catalog.test.mjs` in xophz-compass.
- **Persona sync no longer resets privacy choices (#8087)**: `POST /profile/sections` with only unrecognised section types (the Hall's `personas`) stored an empty layout, which put every section back to its default visibility. Such a payload now leaves the stored layout alone; an explicit `sections: []` still resets it. Tests: `tests/profile-save.test.mjs`.
- **Member profile route never reveals an email or login (#8087)**: the new `GET /xophz-compass/v1/profile/public/{handle}` requires sign-in, because sections default to public visibility. Every view except the owner's now gets the public handle and public name (from the XP plugin when active, with a built-in fallback). Lookup by login is gone, and email-derived handles return the same 404 as unknown ones. Tests: `tests/profile-public.test.mjs`.

### Added
- **Partial profile saves (#8087)**: `POST /profile/sections` accepts `about` (`mission`, `stance`, `emission`), `skills` and `links`. Each changes only what it names: a skill keeps its stored issuer, links are replaced in place, and unsafe URLs are dropped. The Hall profile editor already sent these fields; before this they were ignored while the request reported success.

## [2026-11-27]

### Fixed
- **Stripe Checkout callback return routing (`class-xophz-compass-event-horizon-public.php`, #7879)**: Preserved trusted `return_to` / `HTTP_REFERER` URLs from `/buy/*` into Stripe `success_url` and `cancel_url`, and replaced hardcoded `YouMeOS` and `/os` fallbacks on `/callback/stripe` with originating site branding and return URLs.
- **WhiteGLOVE checkout hours and recurring disclosure (`class-xophz-compass-event-horizon-public.php`, #7867, #7868)**: Aligned Platinum (7h), Uranium (10h), Titanium (12h), and Palladium (20h) hours with the website, and added `custom_text[submit][message]` recurring-charge and cancellation disclosure on Stripe Checkout sessions.

## [2026-11-24]

### Added
- THEOS profile document API: `GET /xophz-compass/v1/profile/document?view=owner|connections|public` assembles the signed-in user's placements, joins each section's source (statements, Delta Evolutions, OAuth links, XP record, unlocked badges), derives trust server-side and filters by viewer. `POST /xophz-compass/v1/profile/sections` saves placements, default visibility, notice dismissal, and merges browser-only links and credentials without overwriting. Pure rules in `Xophz_Compass_Event_Horizon_Profile_Rules`, tested by `tests/profile-rules.test.mjs`.

### Changed
- `update_delta_evolutions` now sanitizes every item (plain text; arrays keep `title`, `issuer`, `detail`). It previously stored whatever the client sent.

## [2026-11-22]

### Changed
- Integrated floating pi trigger with the BlackBOX Frontend Compass Bar: suppresses the standalone fixed `#youmeos-pi-trigger` when the frontend Compass bar is active, delegating YouMeOS presentation directly to the dock navigation slot for administrators.

## [2026-10-10]

### Security
- Removed the "local dev" admin password auto-heal from `POST /xophz-compass/v1/login`. On any site with `WP_DEBUG` on (or `localhost` in the home URL), a failed administrator login used to set the submitted password and sign the caller in. A wrong password now fails with 403 and leaves the stored hash untouched. `POST /xophz-compass/v1/lostpassword` no longer logs the reset link or returns it to the requester.
- Discord login keeps the user's Discord access token on the server (protected user meta). The `/callback/discord` popup and `POST /xophz-compass/v1/discord/token` return only Discord profile fields (`discord_user`) and the WordPress session (`wp_user`). New `GET /xophz-compass/v1/discord/me` returns the signed-in user's Discord profile and guilds, and `DELETE` on it revokes and forgets the token. OAuth popups now post their result only to the site's own origin instead of `*`.
- Discord, Google and Patreon logins match an existing account by email only when the provider says the address is verified.
- `POST /xophz/v1/passport/sign` no longer signs caller-supplied JSON. It needs the `read` capability, ignores the request body, and signs server-built claims (`iss`, `sub`, `iat`, and the XP record from the XP plugin) with a key derived from the auth salt under a fixed label. The claims are returned with the proof.
- Discord, Google, Stripe and Patreon credentials now resolve only through the WordPress Connectors API (`discord_client_id`, `discord_client_secret`, `google_oauth_client_id`, `google_oauth_client_secret`, `stripe_secret_key`, `patreon_client_id`, `patreon_client_secret`) via `Xophz_Compass_Event_Horizon_Connectors::get_key()`. The old option, constant, `getenv()` and `$_ENV` fallbacks are gone. Set missing values in Settings > Connectors.
- Rebuilt `public/dist` without the Pinata API key, secret and JWT that a bare `import.meta.env` read in the shared logger had inlined into the YouMeOS bundles. Profile pinning now goes through the core plugin's server route `POST /xophz/v1/passport/pin`, and the root build fails if any secret-named env value reaches the output. The old values remain in this repository's git history: rotate them at Pinata.

## [2026-09-20]

### Fixed
- **Default Social Share Artwork & Metadata ([class-xophz-compass-event-horizon-public.php](file:///home/xopher/www/x/Xophz-COMPASS/wp-content/plugins/xophz-compass-event-horizon/public/class-xophz-compass-event-horizon-public.php))**: Restored canonical YouMeOS spatial galaxy artwork (`images/og-image.png`) as default OpenGraph and Twitter card fallback with dynamic mime-type detection and accessible YouMeOS Gateway Interface descriptions.

## [2026-09-18]

### Fixed
- **Domain Routing Collision Guard ([class-xophz-compass-event-horizon-public.php](file:///home/xopher/www/x/Xophz-COMPASS/wp-content/plugins/xophz-compass-event-horizon/public/class-xophz-compass-event-horizon-public.php))**: Added early host guard in `template_redirect` to bypass YouMeOS homepage shell hijacking when requests arrive on dedicated subdomains or external hosts such as `freshmints.worldwidewebwork.com` or `glowitheflow.com`.

## [2026-09-14]

### Changed
- **Default Social Share Artwork ([class-xophz-compass-event-horizon-public.php](file:///home/xopher/www/elysium/wp-content/plugins/xophz-compass-event-horizon/public/class-xophz-compass-event-horizon-public.php))**: Replaced legacy default OpenGraph fallback image with the 1200x630 retro superhero comic book cover preview (`images/og-comic-cover.jpg`).
- **Enhanced OpenGraph & Twitter Card Metadata ([class-xophz-compass-event-horizon-public.php](file:///home/xopher/www/elysium/wp-content/plugins/xophz-compass-event-horizon/public/class-xophz-compass-event-horizon-public.php))**: Added explicit `og:image:width`, `og:image:height`, `og:image:type`, `og:image:secure_url`, and accessible `og:image:alt` and `twitter:image:alt` tags for optimal card unfurling across Discord, Twitter/X, LinkedIn, and Facebook.

## [2026-09-09]

### Added
- **Default Sparks REST Registry ([class-xophz-compass-event-horizon-spark-registry.php](file:///home/xopher/www/x/Xophz-COMPASS/wp-content/plugins/xophz-compass-event-horizon/includes/api/class-xophz-compass-event-horizon-spark-registry.php), [class-xophz-compass-event-horizon-default-sparks.php](file:///home/xopher/www/x/Xophz-COMPASS/wp-content/plugins/xophz-compass-event-horizon/includes/api/class-xophz-compass-event-horizon-default-sparks.php))**: Seeded the full baseline roster of 56+ native YouMeOS sparks into `GET /wp-json/xophz/v1/sparks`, exposing titles, categories, icons, brand colors, and standalone PWA launch URLs (`/spark/:id/?fullspark=true`) to external clients.
- **Brand Color & Manifest Normalization**: Ensured `brand_color`, `brandColor`, and `color` are consistently normalized and propagated across both list and individual manifest REST endpoints.
- **Dynamic Manifest Fallback**: Generated PWA standalone manifests automatically for default sparks in `GET /wp-json/xophz/v1/sparks/:id` when no plugin override filter is registered.

## [2026-09-08]

### Changed
- **Distribution Bundle Update**: Rebuilt production frontend assets containing real-time comment synchronization, Lite-Mode ignition fallbacks, and task detail optimizations.

### Fixed
- **Clean Spark URL Base Alignment ([class-xophz-compass-event-horizon-public.php](file:///home/xopher/www/x/Xophz-COMPASS/wp-content/plugins/xophz-compass-event-horizon/public/class-xophz-compass-event-horizon-public.php))**: Resolved `app_base` to empty string on homepage configurations for clean `/spark/:sparkId` share URLs instead of hardcoding `spark`, allowing the SPA router to resolve the route at root without mangling the history base into an unmatched route.
- **REST Cookie Authentication Bridge ([class-xophz-compass-event-horizon-public.php](file:///home/xopher/www/x/Xophz-COMPASS/wp-content/plugins/xophz-compass-event-horizon/public/class-xophz-compass-event-horizon-public.php))**: Implemented automatic bridging of `wordpress_sec_*` into `$_COOKIE[LOGGED_IN_COOKIE]` memory and registered a fallback `determine_current_user` filter, preventing 403 Forbidden errors on authenticated REST endpoints when browsers transmit only secure auth cookies over HTTPS/Cloudflare.
- **Login Session Token Plaintext Nonce ([class-xophz-compass-event-horizon-public.php](file:///home/xopher/www/x/Xophz-COMPASS/wp-content/plugins/xophz-compass-event-horizon/public/class-xophz-compass-event-horizon-public.php))**: Explicitly generated fresh plaintext session tokens for `wp_set_auth_cookie()` and `$_COOKIE[LOGGED_IN_COOKIE]` on login rather than using hashed session verifier keys, ensuring subsequent REST nonces verify cleanly.
- **Webtop & Launcher Profile Sync Support ([class-xophz-compass-event-horizon-public.php](file:///home/xopher/www/x/Xophz-COMPASS/wp-content/plugins/xophz-compass-event-horizon/public/class-xophz-compass-event-horizon-public.php))**: Extended `update_user_profile()` and `get_user_profile()` to store and return `disabledSparks`, `pinnedWebtopSparks`, `pinnedRailSparks`, and `webtopShortcutPositions`, preventing profile sync errors when dragging icons.

## [2026-09-07]

### Fixed
- **Dev Mode Production Isolation**: Reordered checks in `is_dev_server()` so SSL (`is_ssl()`), production domain (`youmeos.com`, `tempurl.host`, `mycompassconsulting.com`), and environment (`WP_ENV === 'production'`) safety guards execute prior to evaluating Vite `hot` file existence, preventing accidental dev server script injection in production ([class-xophz-compass-event-horizon-public.php](file:///home/xopher/www/elysium/wp-content/plugins/xophz-compass-event-horizon/public/class-xophz-compass-event-horizon-public.php)).
- **Untrack Stale Dev Marker**: Removed `public/hot` from repository tracking and created `.gitignore` to prevent transient dev server marker files from being committed in the submodule.

## [2026-09-06]

### Fixed
- Synchronize active session token during REST login: Ensure `$_COOKIE[LOGGED_IN_COOKIE]` and fallback cookie identifiers are populated in PHP memory upon `wp_set_auth_cookie()` execution in `handle_user_login()`, preventing `wp_create_nonce('wp_rest')` from generating unlinked session nonces that result in 403 `rest_cookie_invalid_nonce` errors on subsequent authenticated REST calls ([class-xophz-compass-event-horizon-public.php](file:///home/xopher/www/elysium/wp-content/plugins/xophz-compass-event-horizon/public/class-xophz-compass-event-horizon-public.php)).
- Robust credential handling in `handle_user_login()`: Added whitespace trimming on username and password parameters, multi-representation password checking (tolerating magic quotes, unslashing, and HTML entity decoding), and user resolution across login, email, nicename, and local dev aliases.
- Auto-heal local development credentials: Automatically synchronize local developer admin passwords on localhost environments to prevent accidental lockouts caused by disparate local Docker installation credentials.
- Password recovery in local dev: Added error logging of password reset URLs and attached `reset_url` to `handle_lost_password` responses on local environments where SMTP is absent.
- Local dev server auto-detection and port alignment: Standardized YouMeOS dev server port to 8081 across `.env`, `docker-compose.yml`, and `vite.public.config.js` with fallback port 9000 mapping. Updated `is_dev_server()` in [class-xophz-compass-event-horizon-public.php](file:///home/xopher/www/elysium/wp-content/plugins/xophz-compass-event-horizon/public/class-xophz-compass-event-horizon-public.php) with cached internal health probe (`check_dev_server()`) and automatic local development detection, ensuring local environments seamlessly load live Vite HMR modules (`localhost:8081/@vite/client` and `mount-youmeos.ts`) while preserving clean fallback to production assets with `?prod` or when offline.
