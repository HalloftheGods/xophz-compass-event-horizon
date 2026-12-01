<?php

class Xophz_Compass_Event_Horizon_Public {

	private $plugin_name;
	private $version;

	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version = $version;
		add_filter( 'validate_current_theme', '__return_false' );
	}

	public function register_shortcodes() {
		add_shortcode( 'youmeos', array( $this, 'render_shortcode' ) );
	}

	public function register_endpoints() {
		add_rewrite_rule( '^youmeos(/.*)?$', 'index.php?youmeos=1', 'top' );
		add_rewrite_rule( '^os(/.*)?$', 'index.php?os=1', 'top' );
		add_rewrite_rule( '^u(/.*)?$', 'index.php?u=1', 'top' );
		add_rewrite_rule( '^youniverse(/.*)?$', 'index.php?youniverse=1', 'top' );

		$loadMode = $this->get_load_mode();
		$custom_slug = get_option( 'youmeos_custom_slug', '' );
		if ( $loadMode === 'custom_slug' && ! empty( $custom_slug ) ) {
			add_rewrite_rule( '^' . preg_quote( $custom_slug, '/' ) . '(/.*)?$', 'index.php?youmeos=1', 'top' );
		}
	}

	public function register_query_vars( $vars ) {
		$vars[] = 'youmeos';
		$vars[] = 'os';
		$vars[] = 'u';
		$vars[] = 'youniverse';
		return $vars;
	}

	public function expose_menus_to_rest( $args, $taxonomy_name ) {
		if ( 'nav_menu' === $taxonomy_name ) {
			$args['show_in_rest'] = true;
		}
		return $args;
	}

	public function expose_menu_items_to_rest( $args, $post_type ) {
		if ( 'nav_menu_item' === $post_type ) {
			$args['show_in_rest'] = true;
		}
		return $args;
	}

	public function allow_rest_menu_read_access( $has_access, $request = null ) {
		return true;
	}

	public function filter_robots_txt( $output, $public ) {
		$sitemap_url = esc_url( home_url( '/sitemap.xml' ) );
		return "User-agent: *\nAllow: /\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n\nSitemap: {$sitemap_url}\n";
	}

	/**
	 * Whether the request is an OAuth/payment return page this plugin renders itself.
	 */
	private function is_callback_request(): bool {
		$path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );

		return 1 === preg_match( '#/callback/(discord|google|stripe)/?$#', $path );
	}

	/**
	 * WordPress runs redirect_canonical on template_redirect before template_redirect() below. For an
	 * unknown path like /callback/discord it guesses a post with a similar slug (a `discord`
	 * yellow_link) and 301s there with the OAuth ?code= attached, so the callback page never renders.
	 * Leave these return URLs alone.
	 *
	 * @param string|false $redirect_url  Proposed canonical redirect.
	 * @param string       $requested_url Requested URL.
	 * @return string|false
	 */
	public function skip_canonical_redirect_for_callbacks( $redirect_url, $requested_url = '' ) {
		return $this->is_callback_request() ? false : $redirect_url;
	}

	/**
	 * Stops WordPress guessing a post for a 404 on a callback path (see above).
	 *
	 * @param bool $do_guess Whether to guess the permalink.
	 * @return bool
	 */
	public function skip_404_guess_for_callbacks( $do_guess ) {
		return $this->is_callback_request() ? false : $do_guess;
	}

	public function template_redirect() {
		global $wp_query;

		// Do not intercept WordPress admin, login, REST API, or AJAX routes.
		$request_uri = $_SERVER['REQUEST_URI'] ?? '';
		if ( 
			strpos( $request_uri, '/wp-admin' ) === 0 || 
			strpos( $request_uri, '/wp-login.php' ) === 0 ||
			strpos( $request_uri, '/wp-json' ) !== false ||
			strpos( $request_uri, 'rest_route=' ) !== false ||
			( defined( 'REST_REQUEST' ) && REST_REQUEST ) ||
			! empty( $wp_query->query_vars['rest_route'] )
		) {
			return;
		}

		$request_host = strtolower( $_SERVER['HTTP_HOST'] ?? '' );
		if ( strpos( $request_host, 'freshmints' ) !== false || strpos( $request_host, 'glowitheflow' ) !== false ) {
			return;
		}

		$path_only = parse_url( $request_uri, PHP_URL_PATH ) ?: '';

		// Handle robots.txt
		if ( preg_match( '#^/robots\.txt$#i', $path_only ) ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo "User-agent: *\n";
			echo "Allow: /\n";
			echo "Disallow: /wp-admin/\n";
			echo "Allow: /wp-admin/admin-ajax.php\n\n";
			echo "Sitemap: " . esc_url( home_url( '/sitemap.xml' ) ) . "\n";
			exit;
		}

		// Handle sitemap.xml
		if ( preg_match( '#^/sitemap\.xml$#i', $path_only ) ) {
			status_header( 200 );
			header( 'Content-Type: application/xml; charset=utf-8' );
			$home = esc_url( home_url( '/' ) );
			$today = date( 'Y-m-d' );
			echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
			echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
			echo "  <url>\n    <loc>" . $home . "</loc>\n    <lastmod>" . $today . "</lastmod>\n    <changefreq>daily</changefreq>\n    <priority>1.0</priority>\n  </url>\n";
			echo "  <url>\n    <loc>" . esc_url( home_url( '/youmeos' ) ) . "</loc>\n    <lastmod>" . $today . "</lastmod>\n    <changefreq>daily</changefreq>\n    <priority>0.9</priority>\n  </url>\n";
			echo "  <url>\n    <loc>" . esc_url( home_url( '/os' ) ) . "</loc>\n    <lastmod>" . $today . "</lastmod>\n    <changefreq>daily</changefreq>\n    <priority>0.9</priority>\n  </url>\n";
			echo "  <url>\n    <loc>" . esc_url( home_url( '/spark/tesseract' ) ) . "</loc>\n    <lastmod>" . $today . "</lastmod>\n    <changefreq>weekly</changefreq>\n    <priority>0.9</priority>\n  </url>\n";
			echo "  <url>\n    <loc>" . esc_url( home_url( '/spark/midnight-nerd' ) ) . "</loc>\n    <lastmod>" . $today . "</lastmod>\n    <changefreq>weekly</changefreq>\n    <priority>0.9</priority>\n  </url>\n";
			echo "  <url>\n    <loc>" . esc_url( home_url( '/spark/yellow-links' ) ) . "</loc>\n    <lastmod>" . $today . "</lastmod>\n    <changefreq>weekly</changefreq>\n    <priority>0.8</priority>\n  </url>\n";
			echo "  <url>\n    <loc>" . esc_url( home_url( '/spark/author-note' ) ) . "</loc>\n    <lastmod>" . $today . "</lastmod>\n    <changefreq>weekly</changefreq>\n    <priority>0.8</priority>\n  </url>\n";
			echo "  <url>\n    <loc>" . esc_url( home_url( '/spark/solitaire' ) ) . "</loc>\n    <lastmod>" . $today . "</lastmod>\n    <changefreq>weekly</changefreq>\n    <priority>0.8</priority>\n  </url>\n";
			echo "  <url>\n    <loc>" . esc_url( home_url( '/login' ) ) . "</loc>\n    <lastmod>" . $today . "</lastmod>\n    <changefreq>weekly</changefreq>\n    <priority>0.8</priority>\n  </url>\n";
			echo "  <url>\n    <loc>" . esc_url( home_url( '/u' ) ) . "</loc>\n    <lastmod>" . $today . "</lastmod>\n    <changefreq>daily</changefreq>\n    <priority>0.8</priority>\n  </url>\n";
			echo "  <url>\n    <loc>" . esc_url( home_url( '/youniverse' ) ) . "</loc>\n    <lastmod>" . $today . "</lastmod>\n    <changefreq>daily</changefreq>\n    <priority>0.8</priority>\n  </url>\n";
			echo "  <url>\n    <loc>" . esc_url( home_url( '/flow' ) ) . "</loc>\n    <lastmod>" . $today . "</lastmod>\n    <changefreq>weekly</changefreq>\n    <priority>0.7</priority>\n  </url>\n";
			echo "</urlset>\n";
			exit;
		}

		// Handle static asset requests for youmeos/legacy and youmeos/data
		
		// Handle Clean Spark Share URLs (e.g., /spark/solitaire or /spark/solitaire/800/600)
		if ( preg_match( '#^/spark/([a-zA-Z0-9_-]+)(?:/(\d+)/(\d+))?#', $request_uri, $matches ) ) {
			status_header( 200 );
			global $wp_query;
			$wp_query->is_404 = false;
			
			if (isset($matches[2]) && isset($matches[3])) {
				$_GET['width'] = $matches[2];
				$_GET['height'] = $matches[3];
			}
			
			$app_base = $this->get_load_mode() === 'homepage' ? '' : $this->resolve_app_base( $wp_query, false );
			$this->render_youmeos_shell( $app_base );
			exit;
		}
		
		// Handle Discord OAuth Callback
		if ( strpos( $request_uri, '/callback/discord' ) !== false ) {
			$this->render_discord_callback_page();
			exit;
		}

		// Handle Google OAuth Callback
		if ( strpos( $request_uri, '/callback/google' ) !== false ) {
			$this->render_google_callback_page();
			exit;
		}

		// Handle Clean Buy / Direct Checkout Redirects (e.g., /buy/quantum, /buy/bronze/whiteglove, /buy/bronze/diy, or /buy./bronze)
		if ( preg_match( '#^/(?:buy|checkout)\.?/([a-zA-Z0-9_-]+)\.?(?:/([a-zA-Z0-9_-]+)\.?)?/?$#', $request_uri, $matches ) ) {
			$tier_slug = strtolower( $matches[1] );
			if ( ! in_array( $tier_slug, array( 'success', 'cancel', 'verify' ), true ) ) {
				$plan_slug = ! empty( $matches[2] ) ? strtolower( $matches[2] ) : 'whiteglove';
				$return_to = isset( $_GET['return_to'] )
					? sanitize_text_field( wp_unslash( $_GET['return_to'] ) )
					: ( isset( $_SERVER['HTTP_REFERER'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '' );
				$req = new WP_REST_Request( 'GET', '/xophz/v1/stripe/checkout' );
				$req->set_param( 'tier', $tier_slug );
				$req->set_param( 'plan', $plan_slug );
				if ( '' !== $return_to ) {
					$req->set_param( 'return_to', $return_to );
				}
				$this->handle_stripe_checkout( $req );
				exit;
			}
		}

		// Handle Stripe Checkout Callback / Wormhole Return / Mock Checkout
		if ( 
			strpos( $request_uri, '/callback/stripe' ) !== false || 
			strpos( $request_uri, '/checkout/success' ) !== false || 
			strpos( $request_uri, '/checkout/cancel' ) !== false ||
			isset( $_GET['mock_checkout'] )
		) {
			$this->render_stripe_callback_page();
			exit;
		}

		if ( 
			strpos( $request_uri, 'youmeos_legacy/' ) !== false || 
			strpos( $request_uri, 'youmeos/legacy/' ) !== false ||
			strpos( $request_uri, 'youmeos/data/' ) !== false ||
			strpos( $request_uri, '/data/' ) !== false
		) {
			$this->serve_static_asset( $request_uri );
		}

		$menus = wp_get_nav_menus();
		$blocks = get_posts(['post_type' => 'wp_navigation', 'posts_per_page' => -1]);
		file_put_contents('/tmp/wp_menus_dump.json', json_encode(['traditional' => $menus, 'blocks' => $blocks]));
        
		$isRouteMatch = isset( $wp_query->query_vars['youmeos'] ) || isset( $wp_query->query_vars['os'] ) || isset( $wp_query->query_vars['u'] ) || isset( $wp_query->query_vars['youniverse'] );
		$isConfiguredPageMatch = $this->is_configured_page();

		// Intercept 404s when in homepage mode so we can route SPA sub-paths.
		$loadMode = $this->get_load_mode();
		$isHomepage404Fallback = ( $loadMode === 'homepage' && is_404() );

		if ( $isRouteMatch || $isConfiguredPageMatch || $isHomepage404Fallback ) {
			status_header( 200 );
			$wp_query->is_404 = false;

			$share_spark = isset($_GET['share_spark']) ? sanitize_text_field($_GET['share_spark']) : '';
			if (!empty($share_spark)) {
				$this->render_share_spark_interceptor($share_spark);
				exit;
			}

			$app_base = $this->resolve_app_base( $wp_query, $isRouteMatch );
			$this->render_youmeos_shell( $app_base );
			exit;
		}
	}

	private function render_discord_callback_page() {
		$code = $_GET['code'] ?? '';
		$error = $_GET['error'] ?? '';

		$status = 'processing';
		$message = 'Authenticating with Discord...';
		$payload = [];

		if ( $error ) {
			$status = 'error';
			$message = 'Discord Auth Error: ' . esc_html( $error );
		} elseif ( ! $code ) {
			$status = 'error';
			$message = 'No authorization code provided.';
		} else {
			// Discord credentials resolve through the Connectors API, and the user's Discord
			// access token stays server-side. The opener gets profile fields and the WP session.
			$result = Xophz_Compass_Event_Horizon_Discord::complete_login( (string) $code );
			if ( is_wp_error( $result ) ) {
				$status = 'error';
				$message = $result->get_error_message();
			} else {
				$payload = $result;
				$status = 'success';
				$message = 'Login successful! Closing window...';
			}
		}

		?>
		<!DOCTYPE html>
		<html lang="en">
		<head>
			<meta charset="UTF-8">
			<meta name="viewport" content="width=device-width, initial-scale=1.0">
			<title>Discord Authentication</title>
			<style>
				body {
					font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
					background-color: #121212;
					color: #ffffff;
					display: flex;
					align-items: center;
					justify-content: center;
					height: 100vh;
					margin: 0;
					text-align: center;
				}
				.container {
					background: #1e1e1e;
					padding: 2rem;
					border-radius: 12px;
					box-shadow: 0 4px 20px rgba(0,0,0,0.5);
					max-width: 400px;
					width: 100%;
				}
				.status-icon {
					font-size: 48px;
					margin-bottom: 1rem;
				}
				.success { color: #43b581; }
				.error { color: #f04747; }
				.processing { color: #7289da; animation: pulse 1.5s infinite; }
				
				@keyframes pulse {
					0% { opacity: 0.5; transform: scale(0.95); }
					50% { opacity: 1; transform: scale(1); }
					100% { opacity: 0.5; transform: scale(0.95); }
				}
			</style>
		</head>
		<body>
			<div class="container">
				<?php if ( $status === 'success' ): ?>
					<div class="status-icon success">✓</div>
				<?php elseif ( $status === 'error' ): ?>
					<div class="status-icon error">✗</div>
				<?php else: ?>
					<div class="status-icon processing">↻</div>
				<?php endif; ?>
				
				<h2>Discord Authentication</h2>
				<p><?php echo esc_html( $message ); ?></p>
				
				<script>
					// Send the result back to the opener, and only if the opener is this site.
					// No Discord token is sent: it stays on the server.
					const payload = <?php echo wp_json_encode( $payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>;
					const status = '<?php echo esc_js( $status ); ?>';
					const targetOrigin = window.location.origin;

					if (window.opener) {
						if (status === 'success') {
							window.opener.postMessage({
								type: 'DISCORD_AUTH_SUCCESS',
								discord_user: payload.discord_user,
								wp_user: payload.wp_user
							}, targetOrigin);
						} else if (status === 'error') {
							window.opener.postMessage({
								type: 'DISCORD_AUTH_ERROR',
								message: '<?php echo esc_js( $message ); ?>'
							}, targetOrigin);
						}
						
						// Close popup after a short delay
						setTimeout(() => {
							window.close();
						}, 2000);
					} else {
						// Not opened as a popup, maybe redirect?
						setTimeout(() => {
							window.location.href = '/';
						}, 3000);
					}
				</script>
			</div>
		</body>
		</html>
		<?php
	}

	/**
	 * The Google OAuth redirect URI is public configuration, not a credential.
	 */
	private static function google_redirect_uri(): string {
		if ( defined( 'GOOGLE_REDIRECT_URI' ) ) {
			return (string) GOOGLE_REDIRECT_URI;
		}

		return (string) ( $_ENV['GOOGLE_REDIRECT_URI'] ?? get_option( 'google_redirect_uri', '' ) );
	}

	private function render_google_callback_page() {
		$code = $_GET['code'] ?? '';
		$error = $_GET['error'] ?? '';

		$status = 'processing';
		$message = 'Authenticating with Google...';
		$payload = [];

		if ( $error ) {
			$status = 'error';
			$message = 'Google Auth Error: ' . esc_html( $error );
		} elseif ( ! $code ) {
			$status = 'error';
			$message = 'No authorization code provided.';
		} else {
			$client_id     = Xophz_Compass_Event_Horizon_Connectors::get_key( 'google_oauth_client_id' );
			$client_secret = Xophz_Compass_Event_Horizon_Connectors::get_key( 'google_oauth_client_secret' );
			$redirect_uri  = self::google_redirect_uri();

			if ( ! $client_id || ! $client_secret || ! $redirect_uri ) {
				$status = 'error';
				$message = 'Google API configuration is missing.';
			} else {
				$response = wp_remote_post( 'https://oauth2.googleapis.com/token', array(
					'body' => array(
						'client_id' => $client_id,
						'client_secret' => $client_secret,
						'grant_type' => 'authorization_code',
						'code' => $code,
						'redirect_uri' => $redirect_uri,
					),
				) );

				if ( is_wp_error( $response ) ) {
					$status = 'error';
					$message = 'Failed to exchange Google code: ' . $response->get_error_message();
				} else {
					$body = json_decode( wp_remote_retrieve_body( $response ), true );
					if ( isset( $body['error'] ) ) {
						$status = 'error';
						$message = 'Google API Error: ' . ( $body['error_description'] ?? $body['error'] );
					} else {
						$access_token = $body['access_token'];
						$payload['token'] = $access_token;

						// Fetch user and auto-login
						$user_response = wp_remote_get( 'https://www.googleapis.com/oauth2/v2/userinfo', array(
							'headers' => array(
								'Authorization' => 'Bearer ' . $access_token,
							),
						) );

						if ( is_wp_error( $user_response ) ) {
							$status = 'error';
							$message = 'Failed to fetch Google profile: ' . $user_response->get_error_message();
						} else {
							$google_user = json_decode( wp_remote_retrieve_body( $user_response ), true );
							
							if ( ! isset( $google_user['id'] ) ) {
								$status = 'error';
								$message = 'No Google ID associated with this account.';
							} elseif ( ! isset( $google_user['email'] ) ) {
								$status = 'error';
								$message = 'No email associated with this Google account.';
							} else {
								$user = null;
								$google_id = $google_user['id'];
								
								if ( is_user_logged_in() ) {
									$user = wp_get_current_user();
								} else {
									// 1. Try to find by strong link (Google ID)
									$users = get_users( array(
										'meta_key' => 'google_oauth_id',
										'meta_value' => $google_id,
										'number' => 1
									) );
									
									if ( ! empty( $users ) ) {
										$user = $users[0];
									} else {
										// 2. Fall back to email matching, only for an address Google has verified.
										// An unverified address would let anyone sign in as the member who owns it.
										$user = ! empty( $google_user['verified_email'] ) ? get_user_by( 'email', $google_user['email'] ) : null;
									}
								}

								if ( ! $user ) {
									$age_valid = class_exists( 'Xophz_Compass_Event_Horizon_Discord' )
										? Xophz_Compass_Event_Horizon_Discord::has_verified_age_cookie()
										: ( class_exists( 'Xophz_Compass_Age_Gate' ) && isset( $_COOKIE['xophz_eh_age_token'] ) && Xophz_Compass_Age_Gate::verify_token( (string) $_COOKIE['xophz_eh_age_token'] ) );
									if ( ! $age_valid ) {
										wp_redirect( site_url( '/?error=age_gate_required' ) );
										exit;
									}
									$email_parts = explode( '@', $google_user['email'] );
									$username = $email_parts[0];
									if ( username_exists( $username ) ) {
										$username = $username . '_' . wp_generate_password( 4, false );
									}
									$password = wp_generate_password();
									$user_id = wp_create_user( $username, $password, $google_user['email'] );
									if ( ! is_wp_error( $user_id ) ) {
										if ( class_exists( 'Xophz_Compass_Age_Gate' ) ) {
											Xophz_Compass_Age_Gate::record_verification( (int) $user_id );
										} else {
											update_user_meta( $user_id, '_xophz_age_verified_at', gmdate( 'c' ) );
											update_user_meta( $user_id, '_xophz_age_verified_min', 13 );
										}
									}
									
									if ( is_wp_error( $user_id ) ) {
										$status = 'error';
										$message = 'Failed to create user account: ' . $user_id->get_error_message();
									} else {
										$user = get_user_by( 'id', $user_id );
										wp_update_user( array(
											'ID' => $user_id,
											'display_name' => $google_user['name'] ?? $username
										) );
									}
								}

								if ( $user && ! is_wp_error( $user ) ) {
									// 3. Always ensure the Google ID is saved/updated for strong linking
									update_user_meta( $user->ID, 'google_oauth_id', $google_id );
									
									wp_set_current_user( $user->ID );
									wp_set_auth_cookie( $user->ID, true );
									
									$payload['wp_user'] = array(
										'user_id' => $user->ID,
										'user_email' => $user->user_email,
										'user_nicename' => $user->user_nicename,
										'user_display_name' => $user->display_name,
										'user_roles' => $user->roles,
										'nonce' => wp_create_nonce( 'wp_rest' ),
										'token' => wp_create_nonce( 'wp_rest' )
									);
									$status = 'success';
									$message = 'Login successful! Closing window...';
								} elseif ( $status !== 'error' ) {
									$status = 'error';
									$message = 'Unexpected authentication failure.';
								}
							}
						}
					}
				}
			}
		}

		?>
		<!DOCTYPE html>
		<html lang="en">
		<head>
			<meta charset="UTF-8">
			<meta name="viewport" content="width=device-width, initial-scale=1.0">
			<title>Google Authentication</title>
			<style>
				body {
					font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
					background-color: #121212;
					color: #ffffff;
					display: flex;
					align-items: center;
					justify-content: center;
					height: 100vh;
					margin: 0;
					text-align: center;
				}
				.container {
					background: #1e1e1e;
					padding: 2rem;
					border-radius: 12px;
					box-shadow: 0 4px 20px rgba(0,0,0,0.5);
					max-width: 400px;
					width: 100%;
				}
				.status-icon {
					font-size: 48px;
					margin-bottom: 1rem;
				}
				.success { color: #43b581; }
				.error { color: #f04747; }
				.processing { color: #7289da; animation: pulse 1.5s infinite; }
				
				@keyframes pulse {
					0% { opacity: 0.5; transform: scale(0.95); }
					50% { opacity: 1; transform: scale(1); }
					100% { opacity: 0.5; transform: scale(0.95); }
				}
			</style>
		</head>
		<body>
			<div class="container">
				<?php if ( $status === 'success' ): ?>
					<div class="status-icon success">✓</div>
				<?php elseif ( $status === 'error' ): ?>
					<div class="status-icon error">✗</div>
				<?php else: ?>
					<div class="status-icon processing">↻</div>
				<?php endif; ?>
				
				<h2>Google Authentication</h2>
				<p><?php echo esc_html( $message ); ?></p>
				
				<script>
					const payload = <?php echo json_encode( $payload ); ?>;
					const status = '<?php echo esc_js( $status ); ?>';
					
					if (window.opener) {
						if (status === 'success') {
							window.opener.postMessage({
								type: 'GOOGLE_AUTH_SUCCESS',
								token: payload.token,
								wp_user: payload.wp_user
							}, window.location.origin);
						} else if (status === 'error') {
							window.opener.postMessage({
								type: 'GOOGLE_AUTH_ERROR',
								message: '<?php echo esc_js( $message ); ?>'
							}, window.location.origin);
						}
						
						setTimeout(() => {
							window.close();
						}, 2000);
					} else {
						setTimeout(() => {
							window.location.href = '/';
						}, 3000);
					}
				</script>
			</div>
		</body>
		</html>
		<?php
	}

	private function render_stripe_callback_page() {
		// 1. Check if this is a Mock Checkout Simulation
		if ( isset( $_GET['mock_checkout'] ) ) {
			$price        = isset( $_GET['price'] ) ? intval( $_GET['price'] ) : 0;
			$license      = isset( $_GET['license'] ) ? sanitize_text_field( urldecode( $_GET['license'] ) ) : 'Tesseract White Glove Service';
			$product_name = isset( $_GET['product_name'] ) ? sanitize_text_field( urldecode( $_GET['product_name'] ) ) : $license;
			$success_url  = isset( $_GET['success_url'] ) ? esc_url_raw( urldecode( $_GET['success_url'] ) ) : home_url( '/callback/stripe?status=success' );
			$cancel_url   = isset( $_GET['cancel_url'] ) ? esc_url_raw( urldecode( $_GET['cancel_url'] ) ) : home_url( '/callback/stripe?status=cancel' );
			?>
			<!DOCTYPE html>
			<html lang="en">
			<head>
				<meta charset="UTF-8">
				<meta name="viewport" content="width=device-width, initial-scale=1.0">
				<title>Stripe Checkout Simulator (Test Mode) | YouMeOS</title>
				<link rel="stylesheet" href="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'css/local-fonts.css' ); ?>">
				<style>
					body {
						margin: 0; padding: 0; background: #0c0e14; color: #fff;
						font-family: 'Outfit', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
						display: flex; align-items: center; justify-content: center; min-height: 100vh;
						background-image: radial-gradient(circle at 50% 10%, rgba(98, 201, 255, 0.15), transparent 60%);
					}
					.checkout-card {
						background: rgba(20, 24, 35, 0.85); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px);
						border: 1px solid rgba(255, 255, 255, 0.12); border-radius: 16px; padding: 32px;
						max-width: 480px; width: 90%; box-shadow: 0 20px 50px rgba(0, 0, 0, 0.8), 0 0 30px rgba(98, 201, 255, 0.15);
					}
					.badge-test {
						background: rgba(255, 215, 0, 0.15); color: #ffd700; border: 1px solid rgba(255, 215, 0, 0.3);
						font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 6px; text-transform: uppercase;
						letter-spacing: 1px; display: inline-block; margin-bottom: 12px;
					}
					.price-tag {
						font-size: 32px; font-weight: 700; color: #62c9ff; margin: 12px 0 20px;
					}
					.details-box {
						background: rgba(255, 255, 255, 0.04); border: 1px solid rgba(255, 255, 255, 0.08);
						border-radius: 10px; padding: 16px; margin-bottom: 24px; font-size: 14px; line-height: 1.6;
					}
					.btn-group {
						display: flex; justify-content: space-between; align-items: center; gap: 12px;
					}
					.btn {
						padding: 12px 24px; border-radius: 8px; font-weight: 600; font-size: 14px; cursor: pointer;
						transition: all 0.2s ease; text-decoration: none; display: inline-flex; align-items: center; justify-content: center;
					}
					.btn-primary {
						background: linear-gradient(135deg, #62c9ff, #2962ff); color: #000; border: none; flex-grow: 1;
						box-shadow: 0 4px 15px rgba(98, 201, 255, 0.4);
					}
					.btn-primary:hover {
						opacity: 0.92; transform: translateY(-1px);
					}
					.btn-secondary {
						background: transparent; color: rgba(255, 255, 255, 0.7); border: 1px solid rgba(255, 255, 255, 0.2);
					}
					.btn-secondary:hover {
						background: rgba(255, 255, 255, 0.05); color: #fff;
					}
				</style>
			</head>
			<body>
				<div class="checkout-card">
					<span class="badge-test">Test Mode Simulator</span>
					<h2 style="margin: 0 0 6px; font-size: 20px; font-weight: 600;"><?php echo esc_html( $product_name ); ?></h2>
					<div class="price-tag">$<?php echo esc_html( number_format( $price ) ); ?> <span style="font-size: 14px; font-weight: 400; color: rgba(255,255,255,0.6);">USD</span></div>
					
					<div class="details-box">
						<div style="opacity: 0.7; margin-bottom: 4px;">License / Scope:</div>
						<div style="font-weight: 500; margin-bottom: 12px;"><?php echo esc_html( $license ); ?></div>

						<div style="margin-bottom: 10px;">
							<label style="font-size: 12px; opacity: 0.8; display: block; margin-bottom: 4px;">Phone Number (Concierge Onboarding):</label>
							<input type="tel" id="mock-phone" placeholder="+1 (555) 000-0000" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.2); border-radius: 6px; padding: 8px; color: #fff; font-family: inherit; font-size: 13px;" value="+1 (555) 019-2834" />
						</div>

						<div>
							<label style="font-size: 12px; opacity: 0.8; display: block; margin-bottom: 4px;">Current Website or Target Domain:</label>
							<input type="text" id="mock-domain" placeholder="https://example.com" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.2); border-radius: 6px; padding: 8px; color: #fff; font-family: inherit; font-size: 13px;" value="https://mybrand.com" />
						</div>
					</div>

					<div class="btn-group">
						<a href="<?php echo esc_url( $cancel_url ); ?>" class="btn btn-secondary">Cancel</a>
						<a href="<?php echo esc_url( $success_url ); ?>" class="btn btn-primary">Simulate Payment</a>
					</div>
				</div>
			</body>
			</html>
			<?php
			return;
		}

		// 2. Standard Stripe Callback / Wormhole Return
		$status       = isset( $_GET['status'] ) ? sanitize_text_field( $_GET['status'] ) : ( strpos( $_SERVER['REQUEST_URI'] ?? '', 'cancel' ) !== false ? 'cancel' : 'success' );
		$tier_id      = isset( $_GET['tier'] ) ? sanitize_text_field( $_GET['tier'] ) : 'tesseract';
		$session_id   = isset( $_GET['session_id'] ) ? sanitize_text_field( $_GET['session_id'] ) : '';
		$raw_return   = isset( $_GET['return_to'] )
			? sanitize_text_field( wp_unslash( $_GET['return_to'] ) )
			: ( isset( $_SERVER['HTTP_REFERER'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '' );
		$safe_return  = $this->resolve_trusted_return_url( $raw_return );
		$return_path  = '' !== $safe_return ? (string) wp_parse_url( $safe_return, PHP_URL_PATH ) : '';
		$is_youmeos_context = ( '' !== $safe_return && strpos( $return_path, '/os' ) === 0 )
			|| ( isset( $_GET['context'] ) && 'youmeos' === sanitize_text_field( wp_unslash( $_GET['context'] ) ) );

		if ( '' !== $safe_return ) {
			$fallback_url = $safe_return;
		} elseif ( $is_youmeos_context ) {
			$fallback_url = esc_url_raw( add_query_arg( array( 'sparks' => wp_json_encode( array( array( 'tesseract', $tier_id ) ) ) ), home_url( '/os' ) ) );
		} else {
			$fallback_url = esc_url_raw( home_url( '/' ) );
		}

		$site_label = $is_youmeos_context ? 'YouMeOS' : $this->resolve_site_label_for_url( $fallback_url );
		?>
		<!DOCTYPE html>
		<html lang="en">
		<head>
			<meta charset="UTF-8">
			<meta name="viewport" content="width=device-width, initial-scale=1, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0">
			<title><?php echo $status === 'success' ? 'Checkout Successful' : 'Checkout Cancelled'; ?> | <?php echo esc_html( $site_label ); ?></title>
			<?php wp_site_icon(); ?>
			<script src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'js/vendor/three.min.js' ); ?>"></script>
			<link rel="stylesheet" href="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'css/local-fonts.css' ); ?>">
			<style>
				body, html {
					margin: 0; padding: 0; width: 100%; height: 100%;
					background: #000; color: #fff;
					font-family: 'Outfit', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
					display: flex; align-items: center; justify-content: center;
					overflow: hidden;
				}
				#bg-container {
					position: absolute; top: 0; left: 0; width: 100%; height: 100%; z-index: 1;
				}
				.wormhole-overlay {
					position: relative; z-index: 5; text-align: center; max-width: 520px; padding: 32px;
					background: rgba(12, 14, 20, 0.85); backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px);
					border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 20px;
					box-shadow: 0 20px 60px rgba(0, 0, 0, 0.9), 0 0 30px rgba(98, 201, 255, 0.2);
				}
				.status-badge {
					display: inline-block; padding: 4px 12px; border-radius: 999px; font-size: 12px; font-weight: 700;
					letter-spacing: 1.5px; text-transform: uppercase; margin-bottom: 16px;
				}
				.badge-success {
					background: rgba(67, 181, 129, 0.15); color: #43b581; border: 1px solid rgba(67, 181, 129, 0.4);
					box-shadow: 0 0 12px rgba(67, 181, 129, 0.3);
				}
				.badge-cancel {
					background: rgba(240, 71, 71, 0.15); color: #f04747; border: 1px solid rgba(240, 71, 71, 0.4);
				}
				.wormhole-title {
					font-size: 24px; font-weight: 700; margin: 0 0 10px; color: #fff;
				}
				.wormhole-desc {
					font-family: 'Source Sans Pro', sans-serif; font-size: 16px; font-weight: 300;
					color: rgba(255, 255, 255, 0.85); line-height: 1.5; margin-bottom: 20px;
				}
				.wormhole-quote {
					font-size: 12px; opacity: 0.6; font-style: italic; letter-spacing: 1px; margin-top: 16px;
				}
				.btn-return {
					display: inline-flex; align-items: center; justify-content: center; padding: 12px 28px; border-radius: 8px; font-size: 14px; font-weight: 600;
					background: rgba(98, 201, 255, 0.15); color: #62c9ff; border: 1px solid rgba(98, 201, 255, 0.3);
					text-decoration: none; transition: all 0.2s ease; cursor: pointer;
				}
				.btn-return:hover {
					background: rgba(98, 201, 255, 0.3); color: #fff; transform: translateY(-1px);
				}
			</style>
		</head>
		<body>
			<div id="bg-container"></div>
			
			<div class="wormhole-overlay">
				<div style="margin-bottom: 16px;">
					<img src="<?php echo esc_url( plugins_url( 'dist/omega-logox300.png', __FILE__ ) ); ?>" alt="Omega Logo" style="width: 72px; height: 72px; display: block; margin: 0 auto;">
				</div>
				
				<?php if ( $status === 'success' ) : ?>
					<div class="status-badge badge-success">&#10003; Transaction Confirmed</div>
					<?php if ( strpos( $tier_id, 'card-vault' ) !== false || strpos( $tier_id, 'single' ) !== false || strpos( $tier_id, 'team' ) !== false || strpos( $tier_id, 'node' ) !== false || strpos( $tier_id, 'turnkey' ) !== false ) : ?>
						<h1 class="wormhole-title">Card Vault License Activated</h1>
						<div class="wormhole-desc">
							Your Card Vault commercial license is confirmed and active.<br>
							Unlimited scans, POS terminal access, and consignor ledger tools are now unlocked.
						</div>
					<?php elseif ( strpos( $tier_id, 'chemical-x' ) !== false ) : ?>
						<h1 class="wormhole-title">Chemical X License Activated</h1>
						<div class="wormhole-desc">
							Your Chemical X developer license is confirmed and ready.<br>
							All developer tools, component presets, and power features are now active.
						</div>
					<?php else : ?>
						<h1 class="wormhole-title">White Glove Concierge Initialized</h1>
						<div class="wormhole-desc">
							Space &amp; Time fold coarse... A Wormhole Opens Source.<br>
							We have received your deployment order and our engineering team will be in contact with you directly via phone and email to coordinate onboarding.
						</div>
					<?php endif; ?>
				<?php else : ?>
					<div class="status-badge badge-cancel">&#10007; Checkout Cancelled</div>
					<h1 class="wormhole-title">Checkout Cancelled</h1>
					<div class="wormhole-desc">
						No charge was made. You can return to <?php echo esc_html( $site_label ); ?> anytime.
					</div>
				<?php endif; ?>

				<div style="display: flex; justify-content: center; margin-top: 20px;">
					<button onclick="closeOrReturn();" class="btn-return" id="return-btn">Return to <?php echo esc_html( $site_label ); ?></button>
				</div>

				<?php if ( $is_youmeos_context ) : ?>
				<div class="wormhole-quote">
					"It's a 'Wormhole' OS!" 2006 ~X
				</div>
				<?php endif; ?>
			</div>

			<script>
				// Exact X-Wormhole-Canvas Engine from src/components/primitives/x-wormhole-canvas.vue
				function initWormhole() {
					const container = document.getElementById('bg-container');
					if (!window.THREE || !container) return;

					const scene = new THREE.Scene();
					scene.fog = new THREE.FogExp2(0x000000, 0.0015);

					const camera = new THREE.PerspectiveCamera(85, window.innerWidth / window.innerHeight, 0.1, 4000);
					camera.position.z = 0;

					const renderer = new THREE.WebGLRenderer({ alpha: true, antialias: true });
					renderer.setSize(window.innerWidth, window.innerHeight);
					renderer.setPixelRatio(window.devicePixelRatio);
					container.appendChild(renderer.domElement);

					const particleCount = 15000;
					const particles = new THREE.BufferGeometry();
					const posArray = new Float32Array(particleCount * 3);
					const colorsArray = new Float32Array(particleCount * 3);
					const dataArray = [];
					const numArms = 18;
					const color = new THREE.Color();

					for (let i = 0; i < particleCount; i++) {
						const z = -500 - Math.random() * 4500;
						const arm = Math.floor(Math.random() * numArms);
						const angle = ((Math.PI * 2) / numArms) * arm + z * 0.005 + (Math.random() - 0.5) * 0.4;

						let radius;
						if (Math.random() > 0.2) {
							radius = 70 + Math.random() * 15;
						} else {
							radius = 85 + Math.random() * 80;
						}

						dataArray.push({ angle, radius, z, speedOffset: Math.random() });

						const hue = Math.random();
						color.setHSL(hue, 0.9, 0.6);

						colorsArray[i * 3] = color.r;
						colorsArray[i * 3 + 1] = color.g;
						colorsArray[i * 3 + 2] = color.b;
					}

					particles.setAttribute('position', new THREE.BufferAttribute(posArray, 3));
					particles.setAttribute('color', new THREE.BufferAttribute(colorsArray, 3));

					const canvasObj = document.createElement('canvas');
					canvasObj.width = 32;
					canvasObj.height = 32;
					const context = canvasObj.getContext('2d');
					if (context) {
						const gradient = context.createRadialGradient(16, 16, 0, 16, 16, 16);
						gradient.addColorStop(0, 'rgba(255,255,255,1)');
						gradient.addColorStop(0.2, 'rgba(255,255,255,0.8)');
						gradient.addColorStop(0.5, 'rgba(255,255,255,0.2)');
						gradient.addColorStop(1, 'rgba(0,0,0,0)');
						context.fillStyle = gradient;
						context.fillRect(0, 0, 32, 32);
					}
					const texture = new THREE.CanvasTexture(canvasObj);

					const particleMaterial = new THREE.PointsMaterial({
						size: 3.0,
						vertexColors: true,
						transparent: true,
						opacity: 0.9,
						map: texture,
						blending: THREE.AdditiveBlending,
						depthWrite: false
					});

					const particleMesh = new THREE.Points(particles, particleMaterial);
					scene.add(particleMesh);

					window.addEventListener('resize', () => {
						camera.aspect = window.innerWidth / window.innerHeight;
						camera.updateProjectionMatrix();
						renderer.setSize(window.innerWidth, window.innerHeight);
					});

					const getPath = (z, time) => {
						const x = Math.sin(z * 0.002 + time * 0.4) * 350 + Math.sin(z * 0.0008 - time * 0.2) * 450;
						const y = Math.cos(z * 0.0025 + time * 0.3) * 350 + Math.cos(z * 0.0006 + time * 0.25) * 450;
						return { x, y };
					};

					let timeState = 0;
					const speed = 1.5;

					function animate() {
						requestAnimationFrame(animate);
						timeState += 0.002;
						const positions = particleMesh.geometry.attributes.position.array;

						for (let i = 0; i < particleCount; i++) {
							const p = dataArray[i];
							p.z += speed + p.speedOffset * 0.5;
							if (p.z > 100) {
								p.z -= 4500;
							}
							p.angle -= 0.001;

							const path = getPath(p.z, timeState);
							positions[i * 3] = Math.cos(p.angle) * p.radius + path.x;
							positions[i * 3 + 1] = Math.sin(p.angle) * p.radius + path.y;
							positions[i * 3 + 2] = p.z;
						}

						particleMesh.geometry.attributes.position.needsUpdate = true;
						renderer.render(scene, camera);
					}
					animate();
				}
				initWormhole();

				// PostMessage handshake to opener tab
				const status = '<?php echo esc_js( $status ); ?>';
				const tierId = '<?php echo esc_js( $tier_id ); ?>';
				const sessionId = '<?php echo esc_js( $session_id ); ?>';
				const fallbackUrl = '<?php echo esc_url( $fallback_url ); ?>';

				if (window.opener) {
					if (status === 'success') {
						window.opener.postMessage({
							type: 'STRIPE_CHECKOUT_SUCCESS',
							tier_id: tierId,
							session_id: sessionId
						}, '*');
					} else {
						window.opener.postMessage({
							type: 'STRIPE_CHECKOUT_CANCEL',
							tier_id: tierId
						}, '*');
					}
				}

				function closeOrReturn() {
					if (window.opener) {
						window.close();
					} else {
						window.location.href = fallbackUrl;
					}
				}
			</script>
		</body>
		</html>
		<?php
	}

	private function serve_static_asset( $request_uri ) {
		$plugin_public_path = plugin_dir_path( __FILE__ ); // This is in public/ folder already
		
		// Remove query strings
		$clean_uri = explode( '?', $request_uri )[0];

		$relative_path = '';
		if ( strpos( $clean_uri, 'youmeos_legacy/' ) !== false ) {
			$relative_path = 'youmeos_legacy/' . explode( 'youmeos_legacy/', $clean_uri )[1];
		} elseif ( strpos( $clean_uri, 'youmeos/legacy/' ) !== false ) {
			$relative_path = 'youmeos_legacy/' . explode( 'youmeos/legacy/', $clean_uri )[1];
		} elseif ( strpos( $clean_uri, 'youmeos/data/' ) !== false ) {
			$relative_path = 'data/' . explode( 'youmeos/data/', $clean_uri )[1];
		} elseif ( strpos( $clean_uri, '/data/' ) !== false ) {
			$relative_path = 'data/' . explode( '/data/', $clean_uri )[1];
		}

		if ( empty( $relative_path ) ) {
			return;
		}

		$file_path = $plugin_public_path . $relative_path;

		// Fallback for critical data
		$is_manifest = strpos( $relative_path, 'manifest.json' ) !== false;
		
		if ( ! file_exists( $file_path ) || $is_manifest ) {
			// Check if we have a version in data/
			$filename = basename( $file_path );
			$data_fallback = $plugin_public_path . 'data/' . $filename;
			
			if ( file_exists( $data_fallback ) ) {
				$file_path = $data_fallback;
			}
		}

		if ( file_exists( $file_path ) && ! is_dir( $file_path ) ) {
			$extension = strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) );
			$mime_types = [
				'js'   => 'application/javascript',
				'css'  => 'text/css',
				'json' => 'application/json',
				'png'  => 'image/png',
				'jpg'  => 'image/jpeg',
				'jpeg' => 'image/jpeg',
				'gif'  => 'image/gif',
				'svg'  => 'image/svg+xml',
				'fsh'  => 'text/plain',
				'vsh'  => 'text/plain',
				'ogg'  => 'audio/ogg',
				'webp' => 'image/webp',
				'woff' => 'font/woff',
				'woff2'=> 'font/woff2',
				'ttf'  => 'font/ttf',
				'eot'  => 'application/vnd.ms-fontobject',
			];

			$content_type = $mime_types[ $extension ] ?? 'application/octet-stream';
			
			header( "Content-Type: $content_type" );
			header( "Cache-Control: public, max-age=31536000" );
			readfile( $file_path );
			exit;
		}
	}

	private function get_youmeos_base_url( $path = '' ) {
		$loadMode = $this->get_load_mode();
		$custom_slug = get_option( 'youmeos_custom_slug', '' );
		$default_path = ( $loadMode === 'custom_slug' && ! empty( $custom_slug ) ) ? '/' . $custom_slug . '/' : '/youmeos/';
		$base_url = home_url( $default_path );

		if ( $loadMode === 'homepage' ) {
			$base_url = home_url( '/' );
		} elseif ( $loadMode === 'specific_page' ) {
			$page_id = get_option( 'youmeos_load_page_id', 0 );
			if ( $page_id ) {
				$base_url = trailingslashit( get_permalink( $page_id ) );
			}
		}

		return $base_url . ltrim( $path, '/' );
	}

	public function inject_pi_trigger() {
		$is_enabled = get_option( 'youmeos_enable_pi_trigger', true );
		if ( ! $is_enabled ) {
			return;
		}

		// When the frontend compass bar is active, YouMeOS registers directly on the bar for admins
		if ( class_exists( '\BlackBOX\PublicFace\Frontend_Compass_Bar' ) && current_user_can( 'manage_options' ) ) {
			$bar_enabled = get_option( 'blackbox_bedrock_frontend_compass_bar', '1' );
			$is_native   = isset( $_GET['native_bar'] ) && $_GET['native_bar'] === '1';
			if ( ( $bar_enabled === '1' || $bar_enabled === 1 || $bar_enabled === true ) && ! $is_native ) {
				return;
			}
		}

		global $wp_query;
		$isRouteMatch = isset( $wp_query->query_vars['youmeos'] ) || isset( $wp_query->query_vars['os'] );
		
		if ( $isRouteMatch || $this->is_configured_page() ) {
			return;
		}

		$current_url = home_url( $_SERVER['REQUEST_URI'] ?? '' );
		$base_url = rtrim( $this->get_youmeos_base_url(), '/' );
		$separator = ( parse_url( $base_url, PHP_URL_QUERY ) == null ) ? '?' : '&';
		$target_url = $base_url . $separator . 'sparks=u-logos&skip_restore=true&fullscreen=true&logos_target=' . urlencode( $current_url );
		?>
		<style>
			#youmeos-pi-trigger {
				position: fixed;
				bottom: 12px;
				left: 18px;
				font-size: 24px;
				color: rgba(98, 201, 255, 0.4);
				text-decoration: none;
				z-index: 999999;
				cursor: pointer;
				font-family: monospace;
				display: flex;
				align-items: center;
				justify-content: center;
				padding: 8px;
				line-height: 1;
				user-select: none;
				filter: drop-shadow(0 1px 3px rgba(0, 0, 0, 0.15));
			}
			#youmeos-pi-trigger .pi-symbol {
				transition: transform 0.3s ease;
				display: inline-block;
			}
			#youmeos-pi-trigger:hover .pi-symbol,
			#youmeos-pi-trigger:hover .pi-text {
				background: linear-gradient(135deg, #62c9ff 0%, #a78bfa 100%);
				-webkit-background-clip: text;
				background-clip: text;
				-webkit-text-fill-color: transparent;
				color: transparent;
			}
			#youmeos-pi-trigger:hover .pi-symbol {
				transform: rotate(180deg);
			}
			#youmeos-pi-trigger .pi-text {
				max-width: 0;
				overflow: hidden;
				opacity: 0;
				white-space: nowrap;
				transition: max-width 0.3s ease, opacity 0.3s ease;
				font-size: 18px;
				display: inline-block;
				margin-top: 3px;
			}
			#youmeos-pi-trigger:hover .pi-text {
				max-width: 80px;
				opacity: 1;
			}
			#youmeos-pi-trigger::before {
				content: attr(data-tooltip);
				position: absolute;
				left: 100%;
				top: 50%;
				transform: translateY(-50%) translateX(15px);
				margin-left: 8px;
				opacity: 0;
				pointer-events: none;
				background: rgba(10, 15, 25, 0.85);
				backdrop-filter: blur(12px);
				-webkit-backdrop-filter: blur(12px);
				color: #e2f2ff;
				padding: 8px 14px;
				border-radius: 8px;
				font-size: 13px;
				font-family: var(--mh-font-body, system-ui, sans-serif);
				font-weight: 500;
				letter-spacing: 0.5px;
				white-space: nowrap;
				border: 1px solid rgba(98, 201, 255, 0.25);
				box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3), 0 0 12px rgba(98, 201, 255, 0.15);
				transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
			}

			#youmeos-pi-trigger:hover::before {
				opacity: 1;
				transform: translateY(-50%) translateX(0);
			}
		</style>
		<a id="youmeos-pi-trigger" href="<?php echo esc_url( $target_url ); ?>" data-tooltip="Discover a 4D browsing experience..." target="_blank">
			<span class="pi-symbol">π</span>
			<span class="pi-text">meos</span>
		</a>
		<?php
	}

	private function get_load_mode() {
		if ( defined( 'OS_HOMEPAGE_MODE' ) && OS_HOMEPAGE_MODE !== '' ) {
			return OS_HOMEPAGE_MODE;
		}
		$env_os_mode = getenv( 'OS_HOMEPAGE_MODE' );
		if ( false !== $env_os_mode && '' !== $env_os_mode ) {
			return $env_os_mode;
		}
		if ( defined( 'YOUMEOS_LOAD_MODE' ) && YOUMEOS_LOAD_MODE !== '' ) {
			return YOUMEOS_LOAD_MODE;
		}
		$env_youmeos_mode = getenv( 'YOUMEOS_LOAD_MODE' );
		if ( false !== $env_youmeos_mode && '' !== $env_youmeos_mode ) {
			return $env_youmeos_mode;
		}
		return get_option( 'youmeos_load_mode', 'routes_only' );
	}

	private function is_configured_page() {
		$loadMode = $this->get_load_mode();

		$isHomepageMode = $loadMode === 'homepage' && is_front_page();

		$targetPageId = (int) get_option( 'youmeos_load_page_id', 0 );
		$isSpecificPageMode = $loadMode === 'specific_page' && $targetPageId > 0 && is_page( $targetPageId );

		return $isHomepageMode || $isSpecificPageMode;
	}

	private function resolve_app_base( $wp_query, $isRouteMatch ) {
		if ( $isRouteMatch ) {
			$loadMode = $this->get_load_mode();
			$custom_slug = get_option( 'youmeos_custom_slug', '' );
			$requestPath = trim( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) ?: '', '/' );
			
			if ( $loadMode === 'custom_slug' && ! empty( $custom_slug ) && strpos( $requestPath, $custom_slug ) === 0 ) {
				return $custom_slug;
			}

			if ( isset( $wp_query->query_vars['youmeos'] ) ) return 'youmeos';
			if ( isset( $wp_query->query_vars['u'] ) ) return 'u';
			if ( isset( $wp_query->query_vars['youniverse'] ) ) return 'youniverse';
			return 'os';
		}

		$loadMode = $this->get_load_mode();
		$isHomepage = $loadMode === 'homepage';

		if ( $isHomepage ) {
			return '';
		}

		$requestPath = trim( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) ?: '', '/' );
		return $requestPath;
	}

	private function render_youmeos_shell( $app_base ) {
		show_admin_bar( false );

		$current_user = wp_get_current_user();
		$home_url = home_url();
		$site_path = parse_url( $home_url, PHP_URL_PATH ) ?: '';
		$site_path = rtrim( $site_path, '/' );
		$plugin_rel_path = parse_url( plugin_dir_url( __FILE__ ), PHP_URL_PATH );
		$rest_rel_path = parse_url( get_rest_url(), PHP_URL_PATH );

		$compassVersion = defined('XOPHZ_COMPASS_VERSION') ? XOPHZ_COMPASS_VERSION : '0.0.0';

		$whitelabel = get_option( 'youmeos_whitelabel_settings', [] );
		$visuals = get_option( 'youmeos_visuals_settings', [] );
		$sparks_config = get_option( 'youmeos_sparks_settings', [] );
		$routing = get_option( 'youmeos_routing_settings', [] );
		$audio = get_option( 'youmeos_audio_settings', [] );

		$registered_sparks = apply_filters( 'xophz_register_sparks', array() );
		$registered_sparks = apply_filters( 'youmeos_register_sparks', $registered_sparks );
		if ( ! is_array( $registered_sparks ) ) {
			$registered_sparks = array();
		}
		$sparks_config['registered_sparks'] = $registered_sparks;

		$settings = [
			'currentUser' => [
				'ID' => $current_user->ID,
				'admin_color' => get_user_option( 'admin_color', $current_user->ID ),
				'roles' => $current_user->roles,
				'display_name' => $current_user->display_name,
				'user_email' => $current_user->user_email,
				'user_nicename' => $current_user->user_nicename,
				'registered' => $current_user->user_registered,
				'global_variant' => get_user_meta( $current_user->ID, 'youmeos_global_variant', true ) ?: ( ! empty( $visuals['theme_mode'] ) ? $visuals['theme_mode'] : 'luna' ),
				'global_blur' => get_user_meta( $current_user->ID, 'youmeos_global_blur', true ) ?: ( ! empty( $visuals['wallpaper_blur'] ) ? $visuals['wallpaper_blur'] : 20 ),
			],
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'restUrl' => $rest_rel_path,
			'sitePath' => $site_path,
			'appBase' => $app_base,
			'homeUrl' => $home_url,
			'loadMode' => $this->get_load_mode(),
			'isBlackboxCertified' => !empty( getenv('HOG_BLACKBOX_ACTIVE') ) || !empty( $_ENV['HOG_BLACKBOX_ACTIVE'] ),
			'youmeosBaseUrl' => rtrim( $plugin_rel_path, '/' ),
			'youmeosDataUrl' => rtrim( $plugin_rel_path, '/' ) . '/data',
			'siteName' => !empty($whitelabel['os_title']) ? $whitelabel['os_title'] : get_bloginfo('name'),
			'siteDescription' => !empty($whitelabel['os_tagline']) ? $whitelabel['os_tagline'] : get_bloginfo('description'),
			'siteUrl' => get_bloginfo('url'),
			'compassVersion' => $compassVersion,
			'eventHorizonVersion' => $this->version,
			// OAuth client ids are public (they appear in the authorize URL). Secrets never leave the server.
			'googleClientId' => Xophz_Compass_Event_Horizon_Connectors::get_key( 'google_oauth_client_id' ),
			'googleRedirectUri' => self::google_redirect_uri(),
			'discordClientId' => Xophz_Compass_Event_Horizon_Connectors::get_key( 'discord_client_id' ),
			'discordRedirectUri' => Xophz_Compass_Event_Horizon_Discord::redirect_uri(),
			'whitelabel' => $whitelabel,
			'visuals' => $visuals,
			'sparks' => $sparks_config,
			'registered_sparks' => $registered_sparks,
			'routing' => $routing,
			'audio' => $audio,
		];

		$req_uri = $_SERVER['REQUEST_URI'] ?? '';
		$path_spark_id = '';
		if ( preg_match( '#/(?:os/u/|u/)?spark/([a-zA-Z0-9_-]+)#', $req_uri, $matches ) ) {
			$path_spark_id = sanitize_text_field( $matches[1] );
		}

		$raw_sparks = isset($_GET['sparks']) ? wp_unslash($_GET['sparks']) : '';
		$spark_id = !empty($path_spark_id) ? $path_spark_id : sanitize_text_field($raw_sparks);
		$is_lite = (isset($_GET['fullspark']) && $_GET['fullspark'] === 'true') || !empty($path_spark_id);
		$raw_name = isset($_GET['name']) ? sanitize_text_field(wp_unslash($_GET['name'])) : '';
		$raw_icon = isset($_GET['icon']) ? sanitize_text_field(wp_unslash($_GET['icon'])) : '';
		$raw_color = isset($_GET['color']) ? sanitize_text_field(wp_unslash($_GET['color'])) : '';

		if (!empty($spark_id)) {
			$decoded = json_decode($spark_id, true);
			$s_name = '';
			if (is_array($decoded) && isset($decoded[0][0])) {
				$s_name = $decoded[0][0];
			} elseif (is_array($decoded) && isset($decoded[0]) && is_string($decoded[0])) {
				$s_name = $decoded[0];
			} elseif (!is_array($decoded)) {
				$s_name = $spark_id;
			}
			if (!empty($s_name)) {
				$spark_id = $s_name;
			}
		}

		$site_name = !empty($whitelabel['os_title']) ? $whitelabel['os_title'] : get_bloginfo('name');
		if ( empty( $site_name ) ) {
			$site_name = 'YouMeOS';
		}

		$page_title = '';
		$meta_description = '';

		if ( ! empty( $spark_id ) ) {
			if ( $spark_id === 'midnight-nerd' ) {
				$page_title = 'Support - Contact the Midnight Nerd';
				$meta_description = 'Direct developer support desk, live engineering transmissions, retro terminal devlogs, and dedicated assistance for YouMeOS.';
			} elseif ( $spark_id === 'tesseract' ) {
				$page_title = 'Tesseract Hub - 4D Sovereign Hosting';
				$meta_description = '4D Sovereign Hosting, Infrastructure Provisioning, and Box Node Deployment in YouMeOS.';
			} elseif ( $spark_id === 'yellow-links' ) {
				$page_title = 'Yellow Links - Sovereign Webwork Directory';
				$meta_description = 'Public Webwork Registry, Community Node Directory, and WebSpark discovery index for the YouMeOS ecosystem.';
			} elseif ( $spark_id === 'author-note' ) {
				$page_title = "Author's Note - Vision & Philosophy";
				$meta_description = 'The architectural vision, philosophy, and origin story of the YouMeOS Youniverse by the architect.';
			} elseif ( $spark_id === 'solitaire' ) {
				$page_title = 'Solitaire - Sovereign WebTop Game';
				$meta_description = 'Classic Klondike Solitaire card game engine with algorithmic hint solver and victory cascade physics.';
			} else {
				if ( ! empty( $raw_name ) ) {
					$human_title = $raw_name;
				} else {
					$clean_title = preg_replace( '/^webspark-(?:custom-|yellow-links-)?/i', '', $spark_id );
					$clean_title = preg_replace( '/-[0-9a-z]{5,14}$/i', '', $clean_title );
					$clean_title = preg_replace( '/-app$/i', '', $clean_title );
					$human_title = ucwords( str_replace( '-', ' ', $clean_title ) );
				}
				$page_title = $human_title . ' - ' . $site_name;
				$meta_description = !empty($whitelabel['os_tagline']) ? $whitelabel['os_tagline'] : 'Launch and run sovereign applications inside the YouMeOS spatial computing webtop.';
			}
		}

		if ( empty( $page_title ) ) {
			if ( ! empty( $whitelabel['title'] ) ) {
				$page_title = $whitelabel['title'];
			} elseif ( ! empty( $whitelabel['os_title'] ) && ! empty( $whitelabel['os_tagline'] ) ) {
				$page_title = $whitelabel['os_title'] . ' - ' . $whitelabel['os_tagline'];
			} elseif ( ! empty( $whitelabel['os_title'] ) ) {
				$page_title = $whitelabel['os_title'];
			} else {
				$wp_tagline = get_bloginfo( 'description' );
				if ( stripos( $site_name, 'YouMeOS' ) !== false ) {
					if ( ! empty( $wp_tagline ) && stripos( $wp_tagline, 'YouMeOS' ) === false ) {
						$page_title = 'YouMeOS - ' . $wp_tagline;
					} else {
						$page_title = 'YouMeOS - Sovereign Web Operating System';
					}
				} else {
					$page_title = $site_name . ' - YouMeOS';
				}
			}
		}

		if ( empty( $meta_description ) ) {
			$meta_description = !empty($whitelabel['os_tagline']) ? $whitelabel['os_tagline'] : (!empty($routing['og_description']) ? $routing['og_description'] : 'The Omega Source. Navigate the spatial web, decentralized infrastructure, and your entire digital life from a single God-eye view.');
		}

		$og_title = $page_title;
		$og_desc = $meta_description;
		$og_image = !empty($routing['og_image']) ? $routing['og_image'] : (!empty($whitelabel['splash_image_url']) ? $whitelabel['splash_image_url'] : plugins_url( 'images/og-image.png', __FILE__ ));

		// For the manifest URL, we pass the spark_id, name, icon, and color if present
		$manifest_url = rest_url( 'xophz-compass/v1/spark-manifest' );
		if (!empty($spark_id)) {
			$manifest_url .= '?spark=' . urlencode($spark_id);
			if (!empty($raw_name)) {
				$manifest_url .= '&name=' . urlencode($raw_name);
			}
			if (!empty($raw_icon)) {
				$manifest_url .= '&icon=' . urlencode($raw_icon);
			}
			if (!empty($raw_color)) {
				$manifest_url .= '&color=' . urlencode($raw_color);
			}
		} else {
			if (isset($app_base) && $app_base !== '') {
				$manifest_url .= '?base=' . urlencode($app_base);
			}
		}

		// Check for custom spark icon
		$spark_icon_url = !empty($spark_id) ? $this->resolve_spark_icon_url( $spark_id, $raw_icon, $raw_color ) : '';

		$current_url = home_url( $_SERVER['REQUEST_URI'] ?? '' );

		?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0">
<meta name="google" content="notranslate">
<meta name="description" content="<?php echo esc_attr( $og_desc ); ?>">
<meta name="keywords" content="YouMeOS, youmeos, youme os, YouMe, Compass Gateway, Youniverse, Web OS, Spatial Web, Cloud Operating System, Decentralized Web, Xophz">
<meta name="author" content="Xophz / COMPASS">
<meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
<meta name="googlebot" content="index, follow, max-snippet:-1, max-image-preview:large, max-video-preview:-1">
<meta name="bingbot" content="index, follow, max-snippet:-1, max-image-preview:large, max-video-preview:-1">
<link rel="canonical" href="<?php echo esc_url( $current_url ); ?>">

<!-- Open Graph / Facebook -->
<meta property="og:site_name" content="YouMeOS">
<meta property="og:type" content="website">
<meta property="og:url" content="<?php echo esc_url( $current_url ); ?>">
<meta property="og:title" content="<?php echo esc_attr( $og_title ); ?>">
<meta property="og:description" content="<?php echo esc_attr( $og_desc ); ?>">
<meta property="og:image" content="<?php echo esc_url( $og_image ); ?>">
<meta property="og:image:secure_url" content="<?php echo esc_url( $og_image ); ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:type" content="<?php echo esc_attr( str_ends_with( strtolower( (string) $og_image ), '.png' ) ? 'image/png' : 'image/jpeg' ); ?>">
<meta property="og:image:alt" content="<?php echo esc_attr( !empty($routing['og_image']) ? $og_title : 'YouMeOS Gateway Interface - Spatial Web Operating System' ); ?>">

<!-- Twitter -->
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:url" content="<?php echo esc_url( $current_url ); ?>">
<meta name="twitter:title" content="<?php echo esc_attr( $og_title ); ?>">
<meta name="twitter:description" content="<?php echo esc_attr( $og_desc ); ?>">
<meta name="twitter:image" content="<?php echo esc_url( $og_image ); ?>">
<meta name="twitter:image:alt" content="<?php echo esc_attr( !empty($routing['og_image']) ? $og_title : 'YouMeOS Gateway Interface - Spatial Web Operating System' ); ?>">

<!-- Structured Data (JSON-LD) -->
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@graph": [
    {
      "@type": "WebApplication",
      "@id": "<?php echo esc_url( home_url( '/#app' ) ); ?>",
      "name": "<?php echo esc_js( $og_title ); ?>",
      "alternateName": ["YouMe OS", "youmeos", "YouMe"],
      "url": "<?php echo esc_url( home_url( '/' ) ); ?>",
      "description": "<?php echo esc_js( $og_desc ); ?>",
      "applicationCategory": "BrowserApplication, OperatingSystem",
      "operatingSystem": "All",
      "browserRequirements": "Requires WebGL/WebGPU and modern JavaScript support",
      "offers": {
        "@type": "Offer",
        "price": "0",
        "priceCurrency": "USD"
      },
      "screenshot": "<?php echo esc_url( $og_image ); ?>"
    },
    {
      "@type": "WebSite",
      "@id": "<?php echo esc_url( home_url( '/#website' ) ); ?>",
      "url": "<?php echo esc_url( home_url( '/' ) ); ?>",
      "name": "<?php echo esc_js( $og_title ); ?>",
      "description": "<?php echo esc_js( $og_desc ); ?>",
      "publisher": {
        "@type": "Organization",
        "name": "Xophz / COMPASS",
        "url": "<?php echo esc_url( home_url( '/' ) ); ?>"
      }
    },
    {
      "@type": "ItemList",
      "@id": "<?php echo esc_url( home_url( '/#navigation' ) ); ?>",
      "name": "Featured Sparks & Portals",
      "itemListElement": [
        {
          "@type": "SiteNavigationElement",
          "position": 1,
          "name": "Tesseract Hub",
          "description": "4D Sovereign Hosting, Infrastructure Provisioning, and Box Node Deployment",
          "url": "<?php echo esc_url( home_url( '/spark/tesseract' ) ); ?>"
        },
        {
          "@type": "SiteNavigationElement",
          "position": 2,
          "name": "Support - Contact the Midnight Nerd",
          "description": "Direct developer support desk, live engineering transmissions, and technical assistance",
          "url": "<?php echo esc_url( home_url( '/spark/midnight-nerd' ) ); ?>"
        },
        {
          "@type": "SiteNavigationElement",
          "position": 3,
          "name": "Yellow Links",
          "description": "Public Webwork Registry, Community Node Directory, and WebSpark discovery index",
          "url": "<?php echo esc_url( home_url( '/spark/yellow-links' ) ); ?>"
        },
        {
          "@type": "SiteNavigationElement",
          "position": 4,
          "name": "Author's Note",
          "description": "The architectural vision, philosophy, and origin story of the YouMeOS Youniverse",
          "url": "<?php echo esc_url( home_url( '/spark/author-note' ) ); ?>"
        },
        {
          "@type": "SiteNavigationElement",
          "position": 5,
          "name": "Login to Youniverse",
          "description": "Secure authentication portal for your sovereign 4D WebTop environment",
          "url": "<?php echo esc_url( home_url( '/login' ) ); ?>"
        },
        {
          "@type": "SiteNavigationElement",
          "position": 6,
          "name": "Solitaire",
          "description": "Classic Klondike Solitaire card game engine with hint solver and cascade physics",
          "url": "<?php echo esc_url( home_url( '/spark/solitaire' ) ); ?>"
        }
      ]
    }
  ]
}
</script>

<!-- Google tag (gtag.js) - Consent Mode v2 opt-in gated -->
<script data-xophz-consent="eh-analytics">
  window.dataLayer = window.dataLayer || [];
  window.gtag = window.gtag || function(){dataLayer.push(arguments);};
  window.gtag('consent', 'default', {
    ad_storage: 'denied',
    ad_user_data: 'denied',
    ad_personalization: 'denied',
    analytics_storage: 'denied',
    wait_for_update: 500
  });
  (function() {
    var hasOptIn = function() {
      if (navigator.globalPrivacyControl === true) return false;
      var keys = ['xophz_consent=', 'youmeos_consent='];
      var parts = document.cookie ? document.cookie.split('; ') : [];
      for (var i = 0; i < keys.length; i++) {
        for (var j = 0; j < parts.length; j++) {
          if (parts[j].indexOf(keys[i]) === 0) {
            try {
              var prefs = JSON.parse(decodeURIComponent(parts[j].slice(keys[i].length)));
              var decided = Object.prototype.hasOwnProperty.call(prefs, 'decided') ? Boolean(prefs.decided) : true;
              return decided && prefs.analytics === true;
            } catch (e) { return false; }
          }
        }
      }
      return false;
    };
    window.__xophzLoadAnalytics = window.__xophzLoadAnalytics || function(id) {
      if (!hasOptIn()) return;
      window.gtag('consent', 'update', { analytics_storage: 'granted' });
      if (!document.getElementById('xophz-gtag-js')) {
        var s = document.createElement('script');
        s.id = 'xophz-gtag-js';
        s.async = true;
        s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id);
        document.head.appendChild(s);
        window.gtag('js', new Date());
        window.gtag('config', id);
      }
    };
    window.__xophzLoadAnalytics('G-YHY2WZFMDM');
    window.addEventListener('xophz:consent-updated', function() {
      window.__xophzLoadAnalytics('G-YHY2WZFMDM');
    });
  })();
</script>

<script>
window.__pwaInstallPrompt = null;
window.addEventListener('beforeinstallprompt', function(e) {
  e.preventDefault();
  window.__pwaInstallPrompt = e;
});
</script>
<link rel="manifest" href="<?php echo esc_url( $manifest_url ); ?>">

<title><?php echo esc_html( $page_title ); ?></title>
<?php if ( ! empty( $spark_icon_url ) ) : ?>
<link rel="icon" type="image/svg+xml" href="<?php echo esc_url( $spark_icon_url ); ?>">
<link rel="apple-touch-icon" href="<?php echo esc_url( $spark_icon_url ); ?>">
<?php elseif ( ! empty( $whitelabel['icon_url'] ) ) : ?>
<link rel="icon" href="<?php echo esc_url( $whitelabel['icon_url'] ); ?>">
<link rel="apple-touch-icon" href="<?php echo esc_url( $whitelabel['icon_url'] ); ?>">
<?php else : ?>
<?php wp_site_icon(); ?>
<?php endif; ?>
<style>
    body, html { margin: 0; padding: 0; width: 100%; height: 100%; overflow: hidden; background: #000; }
    #youmeos-container { position: absolute; top: 0; left: 0; width: 100%; height: 100%; }
    .youmeos-crawlable-nav {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }
	<?php if ($is_lite): ?>
	:root {
		--loader-start-bg: #ffffff;
	}
	@media (prefers-color-scheme: dark) {
		:root {
			--loader-start-bg: #121212;
		}
	}
	body {
		background: linear-gradient(135deg, 
			#000 0%, 
			#000 25%, 
			rgba(255,255,255,0.15) 30%, 
			#000 35%, 
			#000 65%, 
			var(--loader-start-bg) 80%, 
			var(--loader-start-bg) 100%
		);
		background-size: 500% 500%;
		background-position: 100% 100%;
		animation: spark-shine 5s cubic-bezier(0.25, 0.1, 0.25, 1) forwards;
	}
	@keyframes spark-shine {
		0% { background-position: 100% 100%; }
		100% { background-position: 0% 0%; }
	}
	<?php endif; ?>
</style>
<script>
  if (typeof self !== 'undefined' && !self.GPUShaderStage) {
    self.GPUShaderStage = { VERTEX: 1, FRAGMENT: 2, COMPUTE: 4 };
  }
  if (typeof window !== 'undefined' && !window.GPUShaderStage) {
    window.GPUShaderStage = { VERTEX: 1, FRAGMENT: 2, COMPUTE: 4 };
  }
  window.xophzCompassSettings = <?php echo json_encode($settings); ?>;
</script>

<?php if ( $this->is_dev_server() ) : 
    $dev_url = $this->get_dev_server_url();
?>
    <script type="module" src="<?php echo esc_url( $dev_url ); ?>/@vite/client"></script>
    <script type="module" src="<?php echo esc_url( $dev_url ); ?>/apps/youmeos/mount-youmeos.ts"></script>
<?php else : 
    $manifest_path = plugin_dir_path( __FILE__ ) . 'dist/.vite/manifest.json';
    $manifest = file_exists($manifest_path) ? json_decode(file_get_contents($manifest_path), true) : null;
    $entry_js = isset($manifest['apps/youmeos/index.html']) ? 'dist/' . $manifest['apps/youmeos/index.html']['file'] : 'dist/js/youmeos.js';
    ?>
    <script type="module" src="<?php echo rtrim( $plugin_rel_path, '/' ) . '/' . $entry_js; ?>"></script>
    <?php if (isset($manifest['apps/youmeos/index.html']['css'])) : 
        foreach ($manifest['apps/youmeos/index.html']['css'] as $css_file) : ?>
            <link rel="stylesheet" href="<?php echo rtrim( $plugin_rel_path, '/' ) . '/dist/' . $css_file; ?>">
        <?php endforeach; 
    endif; ?>
<?php endif; ?>

</head>
<body>
<nav class="youmeos-crawlable-nav" aria-label="Featured Sparks &amp; Portals">
	<h2>Featured Sparks &amp; Portals</h2>
	<ul>
		<li><a href="<?php echo esc_url( home_url( '/spark/tesseract' ) ); ?>">Tesseract Hub - 4D Sovereign Hosting</a></li>
		<li><a href="<?php echo esc_url( home_url( '/spark/midnight-nerd' ) ); ?>">Support - Contact the Midnight Nerd</a></li>
		<li><a href="<?php echo esc_url( home_url( '/spark/yellow-links' ) ); ?>">Yellow Links - Sovereign Webwork Directory</a></li>
		<li><a href="<?php echo esc_url( home_url( '/spark/author-note' ) ); ?>">Author's Note - Vision &amp; Philosophy</a></li>
		<li><a href="<?php echo esc_url( home_url( '/login' ) ); ?>">Login to Youniverse</a></li>
		<li><a href="<?php echo esc_url( home_url( '/spark/solitaire' ) ); ?>">Solitaire - Sovereign WebTop Game</a></li>
	</ul>
</nav>
<div id="youmeos-container"></div>
</body>
</html><?php
	}

	private function render_share_spark_interceptor( $spark_id ) {
		$width = isset($_GET['width']) ? (int)$_GET['width'] : 800;
		$height = isset($_GET['height']) ? (int)$_GET['height'] : 600;
		$spark_icon = isset($_GET['icon']) ? sanitize_text_field($_GET['icon']) : 'fal fa-sparkles';
		$plugin_rel_path = plugin_dir_url( __FILE__ );
		
		$spark_raw_name = isset( $_GET['name'] ) && !empty( $_GET['name'] ) 
			? sanitize_text_field( $_GET['name'] ) 
			: preg_replace( '/^(?:u-|webspark-(?:custom-|yellow-links-)?)|\.vue$/i', '', $spark_id );
		$spark_display_name = trim( str_replace( '-', ' ', preg_replace( '/^u-/i', '', $spark_raw_name ) ) );

		// Build the URL to launch into the actual OS shell, not the interceptor
		$launch_url = esc_url_raw( add_query_arg( [
			'fullspark' => 'true',
		], home_url( '/os/u/spark/' . $spark_id ) ) );
		
		?>
		<!DOCTYPE html>
		<head>
			<!-- Google tag (gtag.js) - Consent Mode v2 opt-in gated -->
			<script data-xophz-consent="eh-analytics-spark">
				window.dataLayer = window.dataLayer || [];
				window.gtag = window.gtag || function(){dataLayer.push(arguments);};
				window.gtag('consent', 'default', {
					ad_storage: 'denied',
					ad_user_data: 'denied',
					ad_personalization: 'denied',
					analytics_storage: 'denied',
					wait_for_update: 500
				});
				(function() {
					var hasOptIn = function() {
						if (navigator.globalPrivacyControl === true) return false;
						var keys = ['xophz_consent=', 'youmeos_consent='];
						var parts = document.cookie ? document.cookie.split('; ') : [];
						for (var i = 0; i < keys.length; i++) {
							for (var j = 0; j < parts.length; j++) {
								if (parts[j].indexOf(keys[i]) === 0) {
									try {
										var prefs = JSON.parse(decodeURIComponent(parts[j].slice(keys[i].length)));
										var decided = Object.prototype.hasOwnProperty.call(prefs, 'decided') ? Boolean(prefs.decided) : true;
										return decided && prefs.analytics === true;
									} catch (e) { return false; }
								}
							}
						}
						return false;
					};
					window.__xophzLoadAnalytics = window.__xophzLoadAnalytics || function(id) {
						if (!hasOptIn()) return;
						window.gtag('consent', 'update', { analytics_storage: 'granted' });
						if (!document.getElementById('xophz-gtag-js')) {
							var s = document.createElement('script');
							s.id = 'xophz-gtag-js';
							s.async = true;
							s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id);
							document.head.appendChild(s);
							window.gtag('js', new Date());
							window.gtag('config', id);
						}
					};
					window.__xophzLoadAnalytics('G-YHY2WZFMDM');
					window.addEventListener('xophz:consent-updated', function() {
						window.__xophzLoadAnalytics('G-YHY2WZFMDM');
					});
				})();
			</script>

			<meta charset="UTF-8">
			<meta name="viewport" content="width=device-width, initial-scale=1, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0">
			<title>Incoming <?php echo esc_html(ucwords($spark_display_name)); ?> | YouMeOS</title>
			<?php wp_site_icon(); ?>
			<script src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'js/vendor/three.min.js' ); ?>"></script>
			<link rel="stylesheet" href="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'css/local-fonts.css' ); ?>">
			
			<?php if ( $this->is_dev_server() ) : 
				$dev_url = $this->get_dev_server_url();
			?>
				<script type="module" src="<?php echo esc_url( $dev_url ); ?>/@vite/client"></script>
				<script type="module" src="<?php echo esc_url( $dev_url ); ?>/apps/youmeos/styles/_vendor.scss"></script>
			<?php else : 
				$manifest_path = plugin_dir_path( __FILE__ ) . 'dist/.vite/manifest.json';
				$manifest = file_exists($manifest_path) ? json_decode(file_get_contents($manifest_path), true) : null;
				if (isset($manifest['apps/youmeos/index.html']['css'])) : 
					foreach ($manifest['apps/youmeos/index.html']['css'] as $css_file) : ?>
						<link rel="stylesheet" href="<?php echo rtrim( $plugin_rel_path, '/' ) . '/dist/' . $css_file; ?>">
					<?php endforeach; 
				endif;
			endif; ?>

			<style>
				@font-face {
					font-family: 'LCD14';
					src: url('<?php echo plugins_url('fonts/LCD14.otf', __FILE__); ?>') format('opentype');
				}
				body, html {
					margin: 0; padding: 0; width: 100%; height: 100%; 
					background: #000; color: #fff;
					font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
					display: flex; align-items: center; justify-content: center;
					overflow: hidden;
				}
				.glass-panel {
					background: rgba(25, 25, 30, 0.6);
					backdrop-filter: blur(20px);
					-webkit-backdrop-filter: blur(20px);
					border: 1px solid rgba(255,255,255,0.1);
					border-radius: 16px;
					padding: 48px;
					text-align: center;
					box-shadow: 0 24px 48px rgba(0,0,0,0.5);
					max-width: 480px;
					width: 90%;
					display: none; /* Hidden by default until we know auto-launch failed */
					position: relative;
					z-index: 10;
				}
				h1 {
					font-weight: 300;
					margin: 0 0 16px 0;
					font-size: 32px;
				}
				p {
					opacity: 0.7;
					line-height: 1.5;
					margin: 0 0 32px 0;
				}
				button {
					background: #62c9ff;
					color: #000;
					border: none;
					padding: 16px 32px;
					font-size: 18px;
					font-weight: bold;
					border-radius: 8px;
					cursor: pointer;
					transition: all 0.2s;
					box-shadow: 0 4px 12px rgba(98, 201, 255, 0.3);
				}
				button:hover {
					background: #7bd4ff;
					transform: translateY(-2px);
					box-shadow: 0 8px 16px rgba(98, 201, 255, 0.4);
				}
				.icon {
					font-size: 64px;
					margin-bottom: 24px;
					color: #62c9ff;
				}
				#bg-container {
					position: absolute;
					top: 0; left: 0;
					width: 100%; height: 100%;
					z-index: 0;
				}
				.glass-panel {
					position: absolute;
					top: 50%; left: 50%;
					transform: translate(-50%, -50%);
					background: rgba(25, 25, 30, 0.6);
					backdrop-filter: blur(20px);
					-webkit-backdrop-filter: blur(20px);
					border: 1px solid rgba(255,255,255,0.1);
					border-radius: 16px;
					padding: 40px;
					text-align: center;
					z-index: 10;
				}
				#nostalgia-text {
					position: absolute;
					top: 50%;
					left: 50%;
					transform: translate(-50%, -50%);
					z-index: 5;
					display: none;
					align-items: center;
					justify-content: center;
					gap: 32px;
					flex-direction: row;
				}
				#nostalgia-quote {
					position: absolute;
					top: calc(50% + 140px);
					left: 50%;
					transform: translateX(-50%);
					z-index: 5;
					display: none;
					color: rgba(255, 255, 255, 0.4);
					font-family: "Outfit", sans-serif;
					font-style: italic;
					font-size: 16px;
					letter-spacing: 1px;
					text-align: center;
				}
				.nostalgia-icon i {
					font-size: 64px;
					background: linear-gradient(135deg, #fceaba 0%, #d9be6f 50%, #88733a 100%);
					-webkit-background-clip: text;
					-webkit-text-fill-color: transparent;
					color: transparent;
				}
				.nostalgia-icon {
					filter: drop-shadow(0 0 15px rgba(217, 190, 111, 0.4));
				}
				.nostalgia-divider {
					width: 1px;
					height: 80px;
					background: linear-gradient(to bottom, rgba(255,255,255,0) 0%, rgba(255,255,255,0.2) 50%, rgba(255,255,255,0) 100%);
				}
				.notice {
					font-size: 24px;
					font-weight: 200;
					opacity: 0.8;
					color: #ffffff;
					letter-spacing: 1px;
					font-family: "Source Sans Pro", -apple-system, sans-serif;
					text-shadow: 0 4px 12px rgba(0,0,0,0.8);
					line-height: 1.5;
					max-width: 400px;
					text-align: left;
				}
				.brand-lockup {
					display: flex;
					flex-direction: row;
					align-items: center;
					justify-content: center;
					margin-bottom: 32px;
				}
				.brand-lockup .brand-y-logo {
					height: 100px;
					width: auto;
					filter: drop-shadow(0 0 20px rgba(61, 238, 152, 0.4));
					margin-right: -10px;
					margin-top: -10px;
				}
				.brand-lockup .brand-title {
					font-family: "Source Sans Pro", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
					font-size: 72px;
					font-weight: 200;
					margin: 0;
					letter-spacing: 4px;
					line-height: 1;
					background: linear-gradient(to right, #d56eff 0%, #ffd700 40%, #00f2fe 75%, #2962ff 100%);
					background-size: 800px 100%;
					background-position: center;
					-webkit-background-clip: text;
					background-clip: text;
					-webkit-text-fill-color: transparent;
					color: transparent;
					filter: drop-shadow(0 0 15px rgba(213, 110, 255, 0.5)) drop-shadow(0 0 30px rgba(41, 98, 255, 0.4));
				}
			</style>
		</head>
		<body>
			<div id="bg-container"></div>
			
			<div id="countdown-text" style="position: absolute; top: calc(50% - 130px); left: 50%; transform: translateX(-50%); z-index: 5; text-align: center; color: white; font-family: 'Source Sans Pro', sans-serif; font-size: 18px; font-weight: 200; opacity: 0.9; letter-spacing: 1px; display: none; width: 100%;">
				Opening wormhole to <span style="color: #d9be6f; font-weight: 400; text-transform: uppercase;"><?php echo esc_html($spark_display_name); ?></span> in <strong id="countdown-timer" style="font-weight: 400; color: #d9be6f;">5</strong>... <a href="#" id="open-now-btn" onclick="launchSpark(); return false;" style="color: #62c9ff; text-decoration: underline; margin-left: 10px; font-size: 16px; font-weight: 400; vertical-align: middle; opacity: 0.8; transition: opacity 0.2s;" onmouseover="this.style.opacity='1'" onmouseout="this.style.opacity='0.8'">(open now)</a>
			</div>

			<div id="nostalgia-text">
				<div class="nostalgia-icon">
					<img src="<?php echo plugins_url( 'dist/omega-logox300.png', __FILE__ ); ?>" alt="Omega Logo" class="omega-spin" style="width: 160px; height: 160px;">
				</div>
				<div class="nostalgia-divider"></div>
				<div class="notice">
					Space &amp; Time fold coarse...<br>
					A Wormhole Opens Source...<br>
					Through this rough G-force...<br>
					<strong style="color: #d9be6f; text-transform: uppercase; font-weight: 400;">
					<?php echo esc_html($spark_display_name); ?></strong>
					... stays the course ...
				</div>
			</div>

			<div id="nostalgia-quote">
				"It's a 'Wormhole' OS!" 2006 ~X
			</div>

			<div id="footer-logo" style="display: none; position: absolute; bottom: 32px; left: 50%; transform: translateX(-50%); z-index: 5; flex-direction: column; align-items: center; text-align: center;">
				<a href="https://www.youmeos.com" target="_blank" class="brand-lockup" style="margin-bottom: 0; text-decoration: none; display: flex; flex-direction: row; align-items: center; justify-content: center;">
					<img src="<?php echo plugins_url('../admin/images/youmeos-logo.png', __FILE__); ?>" alt="Y" class="brand-y-logo" style="height: 60px;">
					<div class="brand-title" style="font-size: 42px;">ouMeOS</div>
				</a>
				<div class="copyright" style="font-size: 12px; opacity: 0.8; margin-top: 8px; letter-spacing: 1px;">
					&copy; <?php echo date('Y'); ?> <a href="https://www.hallofthegods.com" target="_blank" style="color: #d9be6f; text-decoration: none; font-weight: bold; transition: opacity 0.2s;">Hall of the Gods, Inc.</a>
				</div>
				<div class="version" style="font-size: 10px; opacity: 0.5; margin-top: 4px; font-family: 'Outfit', sans-serif; letter-spacing: 2px;">
					v<?php echo defined('XOPHZ_COMPASS_EVENT_HORIZON_VERSION') ? XOPHZ_COMPASS_EVENT_HORIZON_VERSION : '1.0.0'; ?>
				</div>
			</div>

			<script>
				// Use the robust launch URL generated by PHP to prevent looping on clean /spark/ URLs
				const url = '<?php echo $launch_url; ?>';
				
				const width = <?php echo $width; ?>;
				const height = <?php echo $height; ?>;

				// --- Three.js Wormhole Logic ---
				function initWormhole() {
					const container = document.getElementById('bg-container');
					if (!window.THREE) return;

					const scene = new THREE.Scene();
					scene.fog = new THREE.FogExp2(0x000000, 0.0005);

					const camera = new THREE.PerspectiveCamera(85, window.innerWidth / window.innerHeight, 0.1, 4000);
					camera.position.z = 0;

					const renderer = new THREE.WebGLRenderer({ alpha: true, antialias: true });
					renderer.setSize(window.innerWidth, window.innerHeight);
					renderer.setPixelRatio(window.devicePixelRatio);
					container.appendChild(renderer.domElement);

					const particleCount = 15000;
					const particles = new THREE.BufferGeometry();
					const posArray = new Float32Array(particleCount * 3);
					const colorsArray = new Float32Array(particleCount * 3);
					const dataArray = [];

					const numArms = 18; 
					const color = new THREE.Color();

					for (let i = 0; i < particleCount; i++) {
						const z = -500 - (Math.random() * 4500);
						const arm = Math.floor(Math.random() * numArms);
						const angle = ((Math.PI * 2) / numArms) * arm + z * 0.005 + (Math.random() - 0.5) * 0.4;
						
						// Make 80% of stars form a solid, dense inner wall to define the tube shape.
						// The other 20% can be a fuzzy outer atmosphere.
						let radius;
						if (Math.random() > 0.2) {
							radius = 70 + Math.random() * 15; // Dense inner surface
						} else {
							radius = 85 + Math.random() * 80; // Outer glow
						}

						dataArray.push({ angle, radius, z, speedOffset: Math.random() });

						const hue = Math.random();
						color.setHSL(hue, 0.9, 0.6);

						colorsArray[i * 3] = color.r;
						colorsArray[i * 3 + 1] = color.g;
						colorsArray[i * 3 + 2] = color.b;
					}

					particles.setAttribute("position", new THREE.BufferAttribute(posArray, 3));
					particles.setAttribute("color", new THREE.BufferAttribute(colorsArray, 3));

					const canvasObj = document.createElement("canvas");
					canvasObj.width = 32;
					canvasObj.height = 32;
					const context = canvasObj.getContext("2d");
					const gradient = context.createRadialGradient(16, 16, 0, 16, 16, 16);
					gradient.addColorStop(0, "rgba(255,255,255,1)");
					gradient.addColorStop(0.2, "rgba(255,255,255,0.8)");
					gradient.addColorStop(0.5, "rgba(255,255,255,0.2)");
					gradient.addColorStop(1, "rgba(0,0,0,0)");
					context.fillStyle = gradient;
					context.fillRect(0, 0, 32, 32);
					const texture = new THREE.CanvasTexture(canvasObj);

					const particleMaterial = new THREE.PointsMaterial({
						size: 3.0,
						vertexColors: true,
						transparent: true,
						opacity: 0.9,
						map: texture,
						blending: THREE.AdditiveBlending,
						depthWrite: false
					});

					const particleMesh = new THREE.Points(particles, particleMaterial);
					scene.add(particleMesh);

					window.addEventListener('resize', () => {
						camera.aspect = window.innerWidth / window.innerHeight;
						camera.updateProjectionMatrix();
						renderer.setSize(window.innerWidth, window.innerHeight);
					});

					const getPath = (z, time) => {
						// Wilder, more chaotic curves!
						const x = Math.sin(z * 0.002 + time * 0.4) * 350 + Math.sin(z * 0.0008 - time * 0.2) * 450;
						const y = Math.cos(z * 0.0025 + time * 0.3) * 350 + Math.cos(z * 0.0006 + time * 0.25) * 450;
						return { x, y };
					};

					let timeState = 0;
					const animate = () => {
						requestAnimationFrame(animate);
						timeState += 0.002;
						
						const speed = 1.5;

						const positions = particleMesh.geometry.attributes.position.array;

						for (let i = 0; i < particleCount; i++) {
							const p = dataArray[i];
							
							// Move particles toward the camera (prevents infinite camera Z limits)
							p.z += speed + p.speedOffset * 0.5;
							if (p.z > 100) {
								p.z -= 4500;
							}
							
							// Slow twist for the particles on the walls
							p.angle -= 0.001;

							const path = getPath(p.z, timeState);
							positions[i * 3] = Math.cos(p.angle) * p.radius + path.x;
							positions[i * 3 + 1] = Math.sin(p.angle) * p.radius + path.y;
							positions[i * 3 + 2] = p.z;
						}

						particleMesh.geometry.attributes.position.needsUpdate = true;

						const camPath = getPath(0, timeState);
						camera.position.set(camPath.x, camPath.y, 0);

						const lookPath = getPath(-600, timeState);
						
						// Loosely track the hole instead of locking onto it perfectly. 
						// This makes the "center hole" wander all over the edges of the screen!
						const targetX = camPath.x + (lookPath.x - camPath.x) * 0.35;
						const targetY = camPath.y + (lookPath.y - camPath.y) * 0.35;

						// Bank the camera into the curves wildly
						const roll = (camPath.x - lookPath.x) * 0.0015 + Math.sin(timeState * 0.5) * 0.2;
						
						camera.up.set(Math.sin(roll), Math.cos(roll), 0).normalize();
						camera.lookAt(targetX, targetY, -600);

						renderer.render(scene, camera);
					};
					animate();
				}

				initWormhole();
				// ------------------------------
				
				function showInterceptorUI() {
					const nostalgia = document.getElementById('nostalgia-text');
					if (nostalgia) nostalgia.style.display = 'flex';

					const countdownText = document.getElementById('countdown-text');
					if (countdownText) countdownText.style.display = 'block';

					const quote = document.getElementById('nostalgia-quote');
					if (quote) quote.style.display = 'block';

					const footerLogo = document.getElementById('footer-logo');
					if (footerLogo) footerLogo.style.display = 'flex';
				}

				function getCenteredCoordinates(w, h) {
					const dualScreenLeft = window.screenLeft !== undefined ? window.screenLeft : window.screenX;
					const dualScreenTop = window.screenTop !== undefined ? window.screenTop : window.screenY;

					const windowWidth = window.innerWidth ? window.innerWidth : document.documentElement.clientWidth ? document.documentElement.clientWidth : screen.width;
					const windowHeight = window.innerHeight ? window.innerHeight : document.documentElement.clientHeight ? document.documentElement.clientHeight : screen.height;

					const systemZoom = windowWidth / window.screen.availWidth;
					const left = Math.round((windowWidth - w) / 2 / systemZoom + dualScreenLeft);
					const top = Math.round((windowHeight - h) / 2 / systemZoom + dualScreenTop);

					return { left, top };
				}

				let countdownInterval;
				let hasLaunched = false;

				function launchSpark() {
					if (hasLaunched) return;
					hasLaunched = true;
					if (countdownInterval) clearInterval(countdownInterval);

					const { left, top } = getCenteredCoordinates(width, height);
					const popup = window.open(url, '_blank', `width=${width},height=${height},left=${left},top=${top}`);
					
					const countdownText = document.getElementById('countdown-text');

					if (!popup || popup.closed || typeof popup.closed === 'undefined') {
						// Popup blocked
						if (countdownText) {
							countdownText.innerHTML = 'Your browser blocked the automatic launch. <a href="#" onclick="hasLaunched=false; launchSpark(); return false;" style="color: #62c9ff; text-decoration: underline; margin-left: 15px; font-size: 20px; font-weight: 400; vertical-align: middle;">(launch spark)</a>';
						}
					} else {
						// Successfully auto-launched
						if (countdownText) {
							countdownText.innerHTML = `<span style="opacity: 0.7; font-size: 16px; font-weight: 200; letter-spacing: 1px;">
							YouMeOS thanks you for Traversing the ⁴th dimension. Safe Traversals!
							</span><br/><br/>You may now close this wormhole.`;
						}
					}
				}

				window.onload = function() {
					showInterceptorUI();
					
					let timeRemaining = 5;
					const timerEl = document.getElementById('countdown-timer');
					
					countdownInterval = setInterval(() => {
						timeRemaining--;
						if (timeRemaining > 0) {
							if (timerEl) timerEl.innerText = timeRemaining;
						} else {
							launchSpark();
						}
					}, 1000);
				};
			</script>
		</html>
		<?php
	}

	private function check_dev_server() {
		static $is_available = null;
		if ( null !== $is_available ) {
			return $is_available;
		}

		$vite_port = defined( 'VITE_DEV_SERVER_PORT' ) ? VITE_DEV_SERVER_PORT : ( getenv( 'VITE_DEV_SERVER_PORT' ) ?: '8081' );
		$context   = stream_context_create( array(
			'http' => array( 'timeout' => 0.5 ),
		) );
		$internal_host = 'compass';
		$response      = @file_get_contents( "http://{$internal_host}:{$vite_port}/", false, $context );
		if ( empty( $response ) ) {
			$response = @file_get_contents( "http://127.0.0.1:{$vite_port}/", false, $context );
		}
		$is_available = ! empty( $response );
		return $is_available;
	}

	private function is_dev_server() {
		// 1. Explicit production override
		if ( isset( $_GET['prod'] ) ) {
			return false;
		}

		// 2. Safety checks for production environments: prevent insecure dev assets on HTTPS or production domains
		if ( is_ssl() ) {
			return false;
		}
		$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( $_SERVER['HTTP_HOST'] ) : '';
		if ( strpos( $host, 'tempurl.host' ) !== false || strpos( $host, 'youmeos.com' ) !== false || strpos( $host, 'mycompassconsulting.com' ) !== false ) {
			return false;
		}
		if ( defined( 'WP_ENV' ) && in_array( strtolower( (string) WP_ENV ), array( 'production', 'staging' ), true ) ) {
			return false;
		}
		$env_wp = getenv( 'WP_ENV' );
		if ( false !== $env_wp && in_array( strtolower( trim( (string) $env_wp ) ), array( 'production', 'staging' ), true ) ) {
			return false;
		}

		// 3. Explicit dev override via query param
		if ( isset( $_GET['dev'] ) || isset( $_GET['vite'] ) ) {
			return true;
		}

		// 4. Hot file check: only active when Vite dev server is explicitly managing hot file
		$hot_file = plugin_dir_path( __FILE__ ) . 'hot';
		if ( file_exists( $hot_file ) ) {
			return true;
		}

		// 5. Automatic local dev detection: probe dev server when running in local development
		$is_local = ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ||
			( defined( 'WP_ENV' ) && 'development' === WP_ENV ) ||
			strpos( $host, 'localhost' ) !== false ||
			strpos( $host, '127.0.0.1' ) !== false;

		if ( $is_local ) {
			return $this->check_dev_server();
		}

		return false;
	}

	private function get_dev_server_url() {
		if ( isset( $_SERVER['HTTP_HOST'] ) ) {
			$host_parts = explode( ':', $_SERVER['HTTP_HOST'] );
			$wp_host    = $host_parts[0];
		} else {
			$wp_host = wp_parse_url( home_url(), PHP_URL_HOST );
		}
		$vite_port = defined( 'VITE_DEV_SERVER_PORT' ) ? VITE_DEV_SERVER_PORT : ( getenv( 'VITE_DEV_SERVER_PORT' ) ?: ( isset( $_ENV['VITE_DEV_SERVER_PORT'] ) ? $_ENV['VITE_DEV_SERVER_PORT'] : '8081' ) );
		return 'http://' . $wp_host . ':' . $vite_port;
	}

	public function render_shortcode( $atts ) {
		return 'YouMeOS Shortcode not fully implemented for standalone app mode.';
	}

	public function ajax_refresh_nonce() {
		if ( ! is_user_logged_in() ) {
			$uid = wp_validate_auth_cookie( '', 'secure_auth' );
			if ( ! $uid ) {
				$uid = wp_validate_auth_cookie( '', 'auth' );
			}
			if ( $uid ) {
				wp_set_current_user( $uid );
			}
		}
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'User not logged in' ), 401 );
		}
		// Since this is wp_ajax_, the user is implicitly authenticated via cookie.
		// We can generate a new REST API nonce.
		wp_send_json_success( array(
			'nonce' => wp_create_nonce( 'wp_rest' )
		) );
	}

	public function register_api_routes() {
		// Ensure reverse proxy HTTPS headers are recognized so is_ssl() returns true
		if ( ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === strtolower( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) ||
		     ( isset( $_SERVER['HTTP_CF_VISITOR'] ) && strpos( $_SERVER['HTTP_CF_VISITOR'], 'https' ) !== false ) ) {
			$_SERVER['HTTPS'] = 'on';
			$_SERVER['SERVER_PORT'] = '443';
		}

		// Bridge SECURE_AUTH_COOKIE into LOGGED_IN_COOKIE for REST API requests when only secure_auth cookie was sent
		$logged_in_cookie_name = defined( 'LOGGED_IN_COOKIE' ) ? LOGGED_IN_COOKIE : ( defined( 'COOKIEHASH' ) ? 'wordpress_logged_in_' . COOKIEHASH : 'wordpress_logged_in_' );
		$secure_cookie_name    = defined( 'SECURE_AUTH_COOKIE' ) ? SECURE_AUTH_COOKIE : ( defined( 'COOKIEHASH' ) ? 'wordpress_sec_' . COOKIEHASH : 'wordpress_sec_' );

		if ( empty( $_COOKIE[ $logged_in_cookie_name ] ) ) {
			$sec_val = ! empty( $_COOKIE[ $secure_cookie_name ] ) ? $_COOKIE[ $secure_cookie_name ] : null;
			if ( ! $sec_val ) {
				foreach ( $_COOKIE as $c_name => $c_val ) {
					if ( strpos( $c_name, 'wordpress_sec_' ) === 0 && ! empty( $c_val ) ) {
						$sec_val = $c_val;
						break;
					}
				}
			}
			if ( $sec_val ) {
				$parsed = wp_parse_auth_cookie( $sec_val, 'secure_auth' );
				if ( $parsed && ! empty( $parsed['token'] ) && ! empty( $parsed['username'] ) ) {
					$gen_cookie = wp_generate_auth_cookie( $parsed['username'], $parsed['expiration'], 'logged_in', $parsed['token'] );
					$_COOKIE[ $logged_in_cookie_name ] = $gen_cookie;
					$_COOKIE['wordpress_logged_in_']   = $gen_cookie;
					if ( defined( 'COOKIEHASH' ) && COOKIEHASH !== '' ) {
						$_COOKIE[ 'wordpress_logged_in_' . COOKIEHASH ] = $gen_cookie;
					}
				}
			}
		}

		// Fallback user determination for REST requests when logged_in cookie is missing but secure_auth is valid
		add_filter( 'determine_current_user', function( $user_id ) {
			if ( ! empty( $user_id ) ) {
				return $user_id;
			}
			$uid = wp_validate_auth_cookie( '', 'logged_in' );
			if ( $uid ) {
				return $uid;
			}
			$uid = wp_validate_auth_cookie( '', 'secure_auth' );
			if ( $uid ) {
				return $uid;
			}
			return wp_validate_auth_cookie( '', 'auth' );
		}, 15 );

		// Populate $_COOKIE[ LOGGED_IN_COOKIE ] when setting auth cookie so wp_create_nonce() in REST login responses uses the active session token
		add_action( 'set_logged_in_cookie', function( $logged_in_cookie ) {
			if ( defined( 'LOGGED_IN_COOKIE' ) ) {
				$_COOKIE[ LOGGED_IN_COOKIE ] = $logged_in_cookie;
			}
			$_COOKIE['wordpress_logged_in_'] = $logged_in_cookie;
			if ( defined( 'COOKIEHASH' ) && COOKIEHASH !== '' ) {
				$_COOKIE[ 'wordpress_logged_in_' . COOKIEHASH ] = $logged_in_cookie;
			}
		}, 10, 1 );

		// Bypass nonce check and security plugins for authentication endpoints 
		// to prevent 403 Forbidden on login/register/lostpassword when stale cookies are present.
		add_filter( 'rest_authentication_errors', function( $error ) {
			$request_uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
			if ( strpos( $request_uri, '/xophz-compass/v1/login' ) !== false || 
			     strpos( $request_uri, '/xophz-compass/v1/register' ) !== false ||
			     strpos( $request_uri, '/xophz-compass/v1/lostpassword' ) !== false ) {
				return null; // Explicitly treat as logged out and clear any nonce errors
			}
			return $error;
		}, 999 );

		register_rest_route( 'xophz-compass/v1', '/me', array(
			'methods' => 'GET',
			'callback' => array( $this, 'handle_get_me' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( 'xophz-compass/v1', '/register', array(
			'methods' => 'POST',
			'callback' => array( $this, 'handle_user_registration' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( 'xophz-compass/v1', '/login', array(
			'methods' => 'POST',
			'callback' => array( $this, 'handle_user_login' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( 'xophz-compass/v1', '/logout', array(
			'methods' => 'POST',
			'callback' => array( $this, 'handle_user_logout' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( 'xophz-compass/v1', '/lostpassword', array(
			'methods' => 'POST',
			'callback' => array( $this, 'handle_lost_password' ),
			'permission_callback' => '__return_true',
		) );

		// POST /xophz-compass/v1/discord/token lives in Xophz_Compass_Event_Horizon_Discord.

		register_rest_route( 'xophz-compass/v1', '/mission-tags', array(
			'methods' => 'GET',
			'callback' => array( $this, 'get_mission_tags' ),
			'permission_callback' => '__return_true',
		) );
		
		register_rest_route( 'xophz-compass/v1', '/mission-statement', array(
			array(
				'methods' => 'GET',
				'callback' => array( $this, 'get_mission_statement' ),
				'permission_callback' => 'is_user_logged_in',
			),
			array(
				'methods' => 'POST',
				'callback' => array( $this, 'update_mission_statement' ),
				'permission_callback' => 'is_user_logged_in',
			)
		) );
		
		register_rest_route( 'xophz-compass/v1', '/nexos-statement', array(
			array(
				'methods' => 'GET',
				'callback' => array( $this, 'get_nexos_statement' ),
				'permission_callback' => 'is_user_logged_in',
			),
			array(
				'methods' => 'POST',
				'callback' => array( $this, 'update_nexos_statement' ),
				'permission_callback' => 'is_user_logged_in',
			)
		) );

		register_rest_route( 'xophz-compass/v1', '/noosphere-statement', array(
			array(
				'methods' => 'GET',
				'callback' => array( $this, 'get_noosphere_statement' ),
				'permission_callback' => 'is_user_logged_in',
			),
			array(
				'methods' => 'POST',
				'callback' => array( $this, 'update_noosphere_statement' ),
				'permission_callback' => 'is_user_logged_in',
			)
		) );

		register_rest_route( 'xophz-compass/v1', '/rhythm-matrix', array(
			array(
				'methods' => 'GET',
				'callback' => array( $this, 'get_rhythm_matrix' ),
				'permission_callback' => 'is_user_logged_in',
			),
			array(
				'methods' => 'POST',
				'callback' => array( $this, 'update_rhythm_matrix' ),
				'permission_callback' => 'is_user_logged_in',
			)
		) );

		register_rest_route( 'xophz-compass/v1', '/delta-evolutions', array(
			array(
				'methods' => 'GET',
				'callback' => array( $this, 'get_delta_evolutions' ),
				'permission_callback' => 'is_user_logged_in',
			),
			array(
				'methods' => 'POST',
				'callback' => array( $this, 'update_delta_evolutions' ),
				'permission_callback' => 'is_user_logged_in',
			)
		) );
		
		register_rest_route( 'xophz-compass/v1', '/profile', array(
			array(
				'methods' => 'GET',
				'callback' => array( $this, 'get_user_profile' ),
				'permission_callback' => 'is_user_logged_in',
			),
			array(
				'methods' => 'POST',
				'callback' => array( $this, 'update_user_profile' ),
				'permission_callback' => 'is_user_logged_in',
			)
		) );

		register_rest_route( 'xophz-compass/v1', '/nexos-chat', array(
			array(
				'methods' => 'GET',
				'callback' => array( $this, 'get_nexos_chat' ),
				'permission_callback' => 'is_user_logged_in',
			),
			array(
				'methods' => 'POST',
				'callback' => array( $this, 'post_nexos_chat' ),
				'permission_callback' => 'is_user_logged_in',
			)
		) );

		register_rest_route( 'xophz-compass/v1', '/site-navigation', array(
			'methods' => 'GET',
			'callback' => array( $this, 'get_unified_site_menus' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( 'xophz-compass/v1', '/gaea/telemetry', array(
			'methods' => 'GET',
			'callback' => array( $this, 'get_gaea_telemetry_simulation' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( 'xophz-compass/v1', '/spark-manifest', array(
			'methods' => 'GET',
			'callback' => array( $this, 'generate_spark_manifest' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( 'xophz-compass/v1', '/spark-icon', array(
			'methods' => 'GET',
			'callback' => array( $this, 'render_spark_icon' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( 'xophz/v1', '/stripe/checkout', array(
			'methods' => array( 'GET', 'POST' ),
			'callback' => array( $this, 'handle_stripe_checkout' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( 'xophz-compass/v1', '/stripe/checkout', array(
			'methods' => array( 'GET', 'POST' ),
			'callback' => array( $this, 'handle_stripe_checkout' ),
			'permission_callback' => '__return_true',
		) );
	}

	/**
	 * Map of known spark IDs to their official brand colors in YouMeOS.
	 *
	 * @param string $spark_id
	 * @param string $raw_color
	 * @return string Hex color code
	 */
	public function get_spark_brand_color( $spark_id, $raw_color = '' ) {
		if ( ! empty( $raw_color ) ) {
			$raw_color = trim( $raw_color );
			if ( $raw_color === 'transparent' || $raw_color === 'rgba(0,0,0,0)' ) {
				return '#62c9ff';
			}
			if ( preg_match( '/^[0-9a-fA-F]{3,8}$/', $raw_color ) ) {
				return '#' . $raw_color;
			}
			if ( preg_match( '/^#[0-9a-fA-F]{3,8}$/', $raw_color ) ) {
				return $raw_color;
			}
		}

		$clean_id = strtolower( trim( (string) $spark_id ) );
		$clean_id = preg_replace( '/^webspark-(?:custom-|yellow-links-)?/i', '', $clean_id );
		$clean_id = preg_replace( '/-[0-9a-z]{5,14}$/i', '', $clean_id );
		$clean_id = preg_replace( '/-app$/i', '', $clean_id );
		$clean_id = preg_replace( '/^u-/', '', $clean_id );

		$colors = array(
			'suggestion-box'       => '#ffcc00',
			'trophy-case'          => '#ffd700',
			'bugnet'               => '#1e9682',
			'chronos'              => '#ff4081',
			'bubblegum'            => '#FF1493',
			'snake'                => '#00ff66',
			'sys-monitor'          => '#69f0ae',
			'jukebox'              => '#b388ff',
			'tesseract'            => '#00f2fe',
			'vip-club'             => '#00f2fe',
			'yellow-links'         => '#FFCC00',
			'cookie-jar'           => '#ff9800',
			'xophz-lemonade-stand' => '#ffff00',
			'local-produce'        => '#4caf50',
			'trenchess'            => '#ffc107',
			'cafeteria'            => '#ffc107',
			'debug-console'        => '#ff5555',
			'app-launcher'         => '#ff5252',
			'holosweeper'          => '#FF5252',
			'solitaire'            => '#ff0000',
			'calculator'           => '#2196F3',
			'lunch-room'           => '#2196F3',
			'gaea'                 => '#4CAF50',
			'logos'                => '#3dee98',
			'helios'               => '#D9BE6F',
			'noosphere'            => '#b300ff',
			'spark-plugs'          => '#ff9800',
			'nucleos'              => '#ff007a',
			'neon-notes'           => '#FB8C00',
			'xophz-magic-formula'  => '#a78bfa',
			'wizards-tower'        => '#a78bfa',
			'midnight-nerd'        => '#8d105e',
			'social-preview'       => '#42b883',
			'oscar'                => '#10b981',
			'wp-admin'             => '#21759b',
			'notepad'              => '#9E9E9E',
			'enchiridion'          => '#9E9E9E',
			'terminal'             => '#62c9ff',
			'my-compass-suite'     => '#62c9ff',
			'omega-source'         => '#62c9ff',
			'nexus'                => '#62c9ff',
			'my-planner'           => '#62c9ff',
			'author-note'          => '#62c9ff',
			'media-drive'          => '#62c9ff',
			'welcome-u'            => '#ffffff',
			'tourguide'            => '#ffffff',
			'blackjack'            => '#ffffff',
			'blackbox'             => '#ffffff',
			'telescope'            => '#ffffff',
			'swag-shop'            => '#ff9800',
			'paint'                => '#ffcc00',
		);

		return isset( $colors[ $clean_id ] ) ? $colors[ $clean_id ] : '#62c9ff';
	}

	/**
	 * Locates the local icon file on disk for a given spark.
	 *
	 * @param string $spark_id
	 * @param string $raw_icon
	 * @return string Full filepath or empty string
	 */
	public function locate_spark_icon_file( $spark_id, $raw_icon = '' ) {
		$plugin_dir = plugin_dir_path( __FILE__ );
		$icons_dir = $plugin_dir . 'images/spark-icons/';

		$candidates = array();

		// 1. Candidates from spark_id
		if ( ! empty( $spark_id ) ) {
			$clean_id = preg_replace( '/^webspark-(?:custom-|yellow-links-)?/i', '', $spark_id );
			$clean_id = preg_replace( '/-[0-9a-z]{5,14}$/i', '', $clean_id );
			$clean_id = preg_replace( '/-app$/i', '', $clean_id );
			$unprefixed_id = preg_replace( '/^u-/', '', $clean_id );

			$candidates[] = 'spark-' . $spark_id . '.svg';
			$candidates[] = 'spark-' . $clean_id . '.svg';
			$candidates[] = 'spark-' . $unprefixed_id . '.svg';
			$candidates[] = 'spark-u-' . $unprefixed_id . '.svg';
			$candidates[] = $spark_id . '.svg';
			$candidates[] = $clean_id . '.svg';
		}

		// 2. Candidates from $raw_icon
		if ( ! empty( $raw_icon ) ) {
			if ( preg_match( '/^(fas|far|fal|fat|fad|fab)\s+fa-([a-z0-9\-]+)/i', $raw_icon, $matches ) ) {
				$prefix = strtolower( $matches[1] );
				$name = strtolower( $matches[2] );
				$candidates[] = $prefix . '-' . $name . '.svg';
				$candidates[] = 'spark-' . $name . '.svg';
				$candidates[] = 'fal-' . $name . '.svg';
				$candidates[] = 'fad-' . $name . '.svg';
			} elseif ( preg_match( '/^(fas|far|fal|fat|fad|fab)-([a-z0-9\-]+)(?:\.svg)?$/i', $raw_icon, $matches ) ) {
				$prefix = strtolower( $matches[1] );
				$name = strtolower( $matches[2] );
				$candidates[] = $prefix . '-' . $name . '.svg';
				$candidates[] = 'spark-' . $name . '.svg';
			}
		}

		foreach ( array_unique( $candidates ) as $cand ) {
			if ( ! empty( $cand ) && file_exists( $icons_dir . $cand ) ) {
				return $icons_dir . $cand;
			}
		}

		// 3. Ecosystem plugin icon check
		if ( ! empty( $spark_id ) ) {
			$unprefixed = preg_replace( '/^u-/', '', $spark_id );
			$wp_plugins_dir = defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : dirname( dirname( dirname( __FILE__ ) ) );

			$plugin_slugs = array(
				'xophz-compass-' . $unprefixed,
				'xophz-' . $unprefixed,
				$unprefixed,
				'xophz-compass-' . $spark_id,
			);

			foreach ( $plugin_slugs as $slug ) {
				$svg_path = $wp_plugins_dir . '/' . $slug . '/icon.svg';
				if ( file_exists( $svg_path ) ) {
					return $svg_path;
				}
				$png_path = $wp_plugins_dir . '/' . $slug . '/icon.png';
				if ( file_exists( $png_path ) ) {
					return $png_path;
				}
			}
		}

		// 4. Default fallback logo
		$logo_path = dirname( $plugin_dir ) . '/admin/images/youmeos-logo.png';
		if ( file_exists( $logo_path ) ) {
			return $logo_path;
		}

		return '';
	}

	/**
	 * Serves dynamic spark icon with the exact brand color applied.
	 */
	public function render_spark_icon( $request ) {
		$raw_spark = $request->get_param( 'spark' );
		$spark_id = sanitize_text_field( $raw_spark );
		$raw_icon = sanitize_text_field( $request->get_param( 'icon' ) );
		$raw_color = sanitize_text_field( $request->get_param( 'color' ) );

		$brand_color = $this->get_spark_brand_color( $spark_id, $raw_color );
		$file_path = $this->locate_spark_icon_file( $spark_id, $raw_icon );

		if ( ! empty( $file_path ) && file_exists( $file_path ) ) {
			$ext = strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) );
			if ( $ext === 'svg' ) {
				$svg_content = file_get_contents( $file_path );
				// Replace hex colors or insert fill
				if ( strpos( $svg_content, 'fill=' ) === false ) {
					$svg_content = preg_replace( '/<svg([^>]+)>/i', '<svg$1 fill="' . esc_attr( $brand_color ) . '">', $svg_content, 1 );
				} else {
					$svg_content = preg_replace( '/fill="(?:\#[0-9a-fA-F]{3,8}|currentColor)"/i', 'fill="' . esc_attr( $brand_color ) . '"', $svg_content );
				}
				header( 'Content-Type: image/svg+xml; charset=utf-8' );
				header( 'Cache-Control: public, max-age=86400' );
				header( 'Access-Control-Allow-Origin: *' );
				echo $svg_content;
				exit;
			} elseif ( in_array( $ext, array( 'png', 'jpg', 'jpeg', 'webp' ), true ) ) {
				$mime = 'image/' . ( $ext === 'jpg' ? 'jpeg' : $ext );
				header( 'Content-Type: ' . $mime );
				header( 'Cache-Control: public, max-age=86400' );
				header( 'Access-Control-Allow-Origin: *' );
				readfile( $file_path );
				exit;
			}
		}

		// Fallback minimal SVG
		$svg_content = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><rect width="512" height="512" rx="128" fill="' . esc_attr( $brand_color ) . '"/><path fill="#000000" d="M256 128l128 256H128z"/></svg>';
		header( 'Content-Type: image/svg+xml; charset=utf-8' );
		header( 'Cache-Control: public, max-age=86400' );
		header( 'Access-Control-Allow-Origin: *' );
		echo $svg_content;
		exit;
	}

	public function generate_spark_manifest( $request ) {
		$raw_spark = $request->get_param('spark');
		$spark_id = sanitize_text_field( $raw_spark );
		
		if ( !empty($spark_id) ) {
			$decoded = json_decode( $spark_id, true );
			if ( is_array($decoded) && isset($decoded[0][0]) ) {
				$spark_id = sanitize_text_field( $decoded[0][0] );
			} elseif ( is_array($decoded) && isset($decoded[0]) && is_string($decoded[0]) ) {
				$spark_id = sanitize_text_field( $decoded[0] );
			}
		}

		$og_desc = 'The Omega Source. Navigate the spatial web, decentralized infrastructure, and your entire digital life from a single God-eye view.';

		if ( empty($spark_id) || $spark_id === 'welcome-u' ) {
			// Main OS Manifest
			$site_name = get_bloginfo('name');
			if ( stripos( $site_name, 'YouMeOS' ) !== false && strlen( $site_name ) <= 10 ) {
				$spark_name = 'YouMeOS';
			} else {
				$spark_name = 'YouMeOS on ' . $site_name;
			}
			$short_name = 'YouMeOS';
			$description = $og_desc;

			$param_base = sanitize_text_field( $request->get_param('base') );
			if ( !empty($param_base) ) {
				$clean_base = trim($param_base, '/');
				if ( $clean_base !== '' ) {
					$start_url = '/' . $clean_base . '/';
					$scope = '/' . $clean_base . '/';
					$id = '/' . $clean_base . '/';
				} else {
					$start_url = '/';
					$scope = '/';
					$id = '/';
				}
			} else {
				$base_url = $this->get_youmeos_base_url();
				$parsed_path = parse_url( $base_url, PHP_URL_PATH ) ?: '/';
				$clean_path = trim( $parsed_path, '/' );
				if ( $clean_path !== '' ) {
					$start_url = '/' . $clean_path . '/';
					$scope = '/' . $clean_path . '/';
					$id = '/' . $clean_path . '/';
				} else {
					$start_url = '/';
					$scope = '/';
					$id = '/';
				}
			}

			// Clear spark_id so the fallback icons are used below
			$spark_id = '';
			$brand_color = '#62c9ff';
		} else {
			$spark_name_override = sanitize_text_field( $request->get_param('name') );
			$raw_color = sanitize_text_field( $request->get_param('color') );
			$brand_color = $this->get_spark_brand_color( $spark_id, $raw_color );
			
			// Clean up spark_id by stripping internal prefixes, hashes, and redundant suffixes
			$clean_title = preg_replace( '/^webspark-(?:custom-|yellow-links-)?/i', '', $spark_id );
			$clean_title = preg_replace( '/-[0-9a-z]{5,14}$/i', '', $clean_title );
			$clean_title = preg_replace( '/-app$/i', '', $clean_title );
			$derived_title = ucwords( str_replace( '-', ' ', $clean_title ) );

			if ( !empty($spark_name_override) ) {
				$base_name = preg_replace( '/^w⁴\s*/u', '', $spark_name_override );
				$spark_name = 'w⁴ ' . $base_name;
				$short_name = $base_name;
			} else {
				$spark_name = 'w⁴ ' . $derived_title;
				$short_name = $derived_title;
			}

			$description = $spark_name . ' - ' . $og_desc;
			// Dedicated isolated start_url and scope for the individual Spark PWA
			$start_url = '/spark/' . $spark_id . '/?fullspark=true';
			$scope = '/spark/' . $spark_id . '/';
			$id = '/spark/' . $spark_id;
		}

		$raw_icon = $request->get_param('icon');
		$raw_color = sanitize_text_field( $request->get_param('color') );
		$spark_icon_url = !empty($spark_id) ? $this->resolve_spark_icon_url( $spark_id, $raw_icon, $raw_color ) : '';
		
		if ( !empty($spark_id) && !empty($spark_icon_url) ) {
			$is_svg = ( stripos( $spark_icon_url, '.svg' ) !== false || stripos( $spark_icon_url, 'spark-icon' ) !== false );
			$mime_type = $is_svg ? 'image/svg+xml' : 'image/png';
			$icons = array(
				array(
					'src' => $spark_icon_url,
					'sizes' => 'any',
					'type' => $mime_type,
					'purpose' => 'any'
				),
				array(
					'src' => $spark_icon_url,
					'sizes' => '192x192',
					'type' => $mime_type,
					'purpose' => 'any'
				),
				array(
					'src' => $spark_icon_url,
					'sizes' => '512x512',
					'type' => $mime_type,
					'purpose' => 'maskable any'
				)
			);
		} else {
			$logo_url = plugins_url( '../admin/images/youmeos-logo.png', __FILE__ );
			$icons = array(
				array(
					'src' => $logo_url,
					'sizes' => '192x192',
					'type' => 'image/png',
					'purpose' => 'any maskable'
				),
				array(
					'src' => $logo_url,
					'sizes' => '512x512',
					'type' => 'image/png',
					'purpose' => 'any maskable'
				)
			);
		}

		$manifest = array(
			'id' => $id,
			'name' => $spark_name,
			'short_name' => $short_name,
			'description' => $description,
			'start_url' => $start_url,
			'scope' => $scope,
			'display' => 'standalone',
			'display_override' => array( 'window-controls-overlay', 'standalone' ),
			'background_color' => '#000000',
			'theme_color' => ( !empty($brand_color) && $brand_color !== 'transparent' ) ? $brand_color : '#000000',
			'icons' => $icons
		);

		$response = rest_ensure_response($manifest);
		$response->header('Content-Type', 'application/manifest+json');
		return $response;
	}

	/**
	 * Resolves the URL for a given spark's SVG icon.
	 * Returns the dynamic spark-icon endpoint with the brand color applied.
	 *
	 * @param string $spark_id
	 * @param string $raw_icon Optional icon class or URL (e.g., "fal fa-infinity", "fad fa-cube", "/path/icon.svg")
	 * @param string $raw_color Optional hex color override
	 * @return string Full URL to icon, or empty string if not found.
	 */
	public function resolve_spark_icon_url( $spark_id, $raw_icon = '', $raw_color = '' ) {
		// 1. Direct or external/absolute URL passed in $raw_icon
		if ( ! empty( $raw_icon ) ) {
			if ( preg_match( '#^(?:https?:)?//#i', $raw_icon ) || strpos( $raw_icon, '/wp-content/' ) !== false ) {
				return $raw_icon;
			}
		}

		$brand_color = $this->get_spark_brand_color( $spark_id, $raw_color );
		$icon_url = rest_url( 'xophz-compass/v1/spark-icon' );
		$params = array(
			'spark' => $spark_id,
		);
		if ( ! empty( $raw_icon ) ) {
			$params['icon'] = $raw_icon;
		}
		if ( ! empty( $brand_color ) ) {
			$params['color'] = $brand_color;
		}

		return add_query_arg( $params, $icon_url );
	}

	public function get_gaea_telemetry_simulation( $request ) {
		// Simulate Fossil Reserves dropping slowly over time (100% in 1950, 0% in 2070)
		$start_time = strtotime('1950-01-01');
		$end_time = strtotime('2070-01-01');
		$now = time();
		$fossil_percent = 100 - (($now - $start_time) / ($end_time - $start_time)) * 100;
		$fossil_percent = max(0, min(100, $fossil_percent));

		// Simulate Grid Load fluctuating daily between 40% and 95% (Peak at 18:00)
		$hour = (float) date('G') + (float) date('i') / 60;
		$grid_load = 65 + 25 * sin((($hour - 12) / 24) * 2 * M_PI);
		// Add some high-frequency noise
		$grid_load += mt_rand(-200, 200) / 100;
		$grid_load = max(0, min(100, $grid_load));

		// Simulate Core Thermo stability fluctuating slightly around 65%
		$thermo = 65 + 2 * sin($now / 86400) + mt_rand(-50, 50) / 100;

		return rest_ensure_response( array(
			'fossil_reserves' => round($fossil_percent, 2),
			'grid_load' => round($grid_load, 2),
			'core_thermo' => round($thermo, 2),
			'timestamp' => $now
		) );
	}

	public function get_unified_site_menus( $request ) {
		$menus_output = [];

		// 1. Fetch Classic Menus
		$classic_menus = wp_get_nav_menus();
		if ( ! empty( $classic_menus ) && ! is_wp_error( $classic_menus ) ) {
			foreach ( $classic_menus as $menu ) {
				$items = wp_get_nav_menu_items( $menu->term_id );
				$tree = [];
				if ( $items ) {
					$lookup = [];
					foreach ( $items as $item ) {
						$lookup[ $item->ID ] = [
							'id' => $item->ID,
							'title' => $item->title,
							'url' => $item->url,
							'children' => []
						];
					}
					foreach ( $items as $item ) {
						if ( $item->menu_item_parent == 0 ) {
							$tree[] = &$lookup[ $item->ID ];
						} elseif ( isset( $lookup[ $item->menu_item_parent ] ) ) {
							$lookup[ $item->menu_item_parent ]['children'][] = &$lookup[ $item->ID ];
						}
					}
				}
				if ( ! empty( $tree ) ) {
					$menus_output[] = [
						'id' => 'classic-' . $menu->term_id,
						'name' => $menu->name,
						'items' => $tree
					];
				}
			}
		}

		// 2. Fetch FSE Block Menus (wp_navigation)
		$block_menus = get_posts([
			'post_type' => 'wp_navigation',
			'post_status' => 'publish',
			'posts_per_page' => -1
		]);

		if ( ! empty( $block_menus ) ) {
			foreach ( $block_menus as $menu_post ) {
				$blocks = parse_blocks( $menu_post->post_content );
				$tree = $this->parse_navigation_blocks( $blocks );
				if ( ! empty( $tree ) ) {
					$menus_output[] = [
						'id' => 'fse-' . $menu_post->ID,
						'name' => $menu_post->post_title ?: 'Navigation',
						'items' => $tree
					];
				}
			}
		}

		return rest_ensure_response( $menus_output );
	}

	private function parse_navigation_blocks( $blocks ) {
		$items = [];
		foreach ( $blocks as $block ) {
			if ( empty( $block['blockName'] ) ) continue;

			$item = [
				'id' => crc32( wp_json_encode( $block ) . rand() ),
				'title' => '',
				'url' => '',
				'children' => []
			];

			if ( isset( $block['attrs']['label'] ) ) {
				$item['title'] = $block['attrs']['label'];
			}
			if ( isset( $block['attrs']['url'] ) ) {
				$item['url'] = urldecode( $block['attrs']['url'] );
			}

			// Some blocks might use plain inner HTML for titles if label attr isn't set
			if ( empty( $item['title'] ) && ! empty( $block['innerHTML'] ) ) {
				$item['title'] = wp_strip_all_tags( $block['innerHTML'] );
			}

			if ( ! empty( $block['innerBlocks'] ) ) {
				$item['children'] = $this->parse_navigation_blocks( $block['innerBlocks'] );
			}

			if ( ! empty( $item['title'] ) || ! empty( $item['children'] ) ) {
				$items[] = $item;
			}
		}
		return $items;
	}

	public function get_nexos_chat( $request ) {
		$args = array(
			'post_type'      => 'nexos_message',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'orderby'        => 'date',
			'order'          => 'DESC'
		);
		$query = new WP_Query( $args );
		$messages = array();
		
		foreach( $query->posts as $post ) {
			$sender_id = $post->post_author;
			$user = get_userdata( $sender_id );
			$messages[] = array(
				'id' => $post->ID,
				'sender' => $user ? $user->display_name : 'Unknown Node',
				'text' => $post->post_content,
				'timestamp' => get_the_date( 'h:i A', $post ),
				'raw_date' => $post->post_date_gmt,
				'author_id' => $sender_id
			);
		}
		
		// Return chronological order
		return rest_ensure_response( array_reverse( $messages ) );
	}

	public function post_nexos_chat( $request ) {
		$params = $request->get_json_params();
		$text   = sanitize_textarea_field( $params['text'] ?? '' );
		
		if ( empty( $text ) ) {
			return new WP_Error( 'empty_message', 'No message sent', array( 'status' => 400 ) );
		}
		
		$post_id = wp_insert_post( array(
			'post_type'    => 'nexos_message',
			'post_title'   => wp_trim_words( $text, 5 ),
			'post_content' => $text,
			'post_status'  => 'publish',
			'post_author'  => get_current_user_id()
		) );
		
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		
		return rest_ensure_response( array( 'success' => true, 'id' => $post_id ) );
	}

	public function handle_get_me( $request ) {
		$current_user = wp_get_current_user();
		if ( ! $current_user || ! $current_user->exists() ) {
			return rest_ensure_response( array(
				'authenticated' => false,
				'user_id' => 0,
				'user_login' => '',
				'user_email' => '',
				'user_display_name' => 'Anonymous',
				'user_roles' => array(),
				'nonce' => wp_create_nonce( 'wp_rest' )
			) );
		}

		$global_variant = get_user_meta( $current_user->ID, 'youmeos_global_variant', true );
		if ( empty( $global_variant ) ) {
			$visuals = get_option( 'youmeos_visuals_settings', [] );
			$global_variant = ! empty( $visuals['theme_mode'] ) ? $visuals['theme_mode'] : 'luna';
		}
		$global_blur = get_user_meta( $current_user->ID, 'youmeos_global_blur', true );
		if ( empty( $global_blur ) ) {
			$global_blur = 20;
		}
		$display_name = ! empty( $current_user->display_name ) ? $current_user->display_name : ( ! empty( $current_user->user_login ) ? $current_user->user_login : 'Explorer' );
		$user_nicename = ! empty( $current_user->user_nicename ) ? $current_user->user_nicename : $display_name;

		return rest_ensure_response( array(
			'authenticated' => true,
			'user_id' => $current_user->ID,
			'user_login' => $current_user->user_login,
			'user_email' => $current_user->user_email,
			'user_nicename' => $user_nicename,
			'user_display_name' => $display_name,
			'user_roles' => $current_user->roles,
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'global_variant' => $global_variant,
			'global_blur' => $global_blur,
		) );
	}

	private function strip_captcha_filters() {
		remove_filter( 'authenticate', 'wp_authenticate_application_password', 20 );

		global $wp_filter;
		$filters_to_clean = array( 'authenticate', 'wp_authenticate_user', 'wp_authenticate' );
		foreach ( $filters_to_clean as $filter_name ) {
			if ( ! isset( $wp_filter[ $filter_name ] ) ) {
				continue;
			}

			$callbacks_by_priority = $wp_filter[ $filter_name ]->callbacks;
			foreach ( $callbacks_by_priority as $priority => $callbacks ) {
				foreach ( $callbacks as $id => $callback ) {
					$is_captcha = false;
					$func = $callback['function'] ?? null;

					if ( is_array( $func ) ) {
						$class_name  = is_object( $func[0] ) ? get_class( $func[0] ) : ( is_string( $func[0] ) ? $func[0] : '' );
						$method_name = is_string( $func[1] ) ? $func[1] : '';

						if ( preg_match( '/turnstile|captcha|recaptcha|hcaptcha|defender|wordfence|cloudflare/i', $class_name ) ||
						     preg_match( '/turnstile|captcha|recaptcha|hcaptcha|defender/i', $method_name ) ) {
							$is_captcha = true;
						}
					} elseif ( is_string( $func ) ) {
						if ( preg_match( '/turnstile|captcha|recaptcha|hcaptcha|defender|wordfence|cloudflare/i', $func ) ) {
							$is_captcha = true;
						}
					} elseif ( is_object( $func ) && ! ( $func instanceof \Closure ) ) {
						$class_name = get_class( $func );
						if ( preg_match( '/turnstile|captcha|recaptcha|hcaptcha|defender|wordfence|cloudflare/i', $class_name ) ) {
							$is_captcha = true;
						}
					}

					if ( $is_captcha ) {
						remove_filter( $filter_name, $callback['function'], $priority );
					}
				}
			}
		}
	}

	public function handle_user_login( $request ) {
		$raw_username = $request->get_param( 'username' );
		$raw_password = $request->get_param( 'password' );

		$username = trim( (string) $raw_username );
		$password = trim( (string) $raw_password );

		if ( empty( $username ) || empty( $password ) ) {
			return new WP_Error( 'missing_credentials', 'Username/email and password are required.', array( 'status' => 400 ) );
		}

		$this->strip_captcha_filters();

		$user = null;
		if ( is_email( $username ) ) {
			$user = get_user_by( 'email', $username );
		}
		if ( ! $user ) {
			$user = get_user_by( 'login', $username );
		}
		if ( ! $user && ! is_email( $username ) ) {
			$user = get_user_by( 'email', $username );
		}
		if ( ! $user ) {
			$user = get_user_by( 'slug', sanitize_title( $username ) );
		}
		if ( ! $user ) {
			$matched_users = get_users( array(
				'search'         => $username,
				'search_columns' => array( 'user_nicename', 'display_name' ),
				'number'         => 1,
			) );
			if ( ! empty( $matched_users ) ) {
				$user = $matched_users[0];
			}
		}

		// Local dev alias resolution for primary admin
		$is_local_dev = strpos( home_url(), 'localhost' ) !== false || strpos( home_url(), '127.0.0.1' ) !== false || ( defined( 'WP_DEBUG' ) && WP_DEBUG );
		if ( ! $user && $is_local_dev && ( strtolower( $username ) === 'xopher' || strtolower( $username ) === 'chromebook' ) ) {
			$user = get_user_by( 'id', 1 );
		}

		if ( ! $user ) {
			do_action( 'wp_login_failed', $username, new WP_Error( 'invalid_user', 'Invalid credentials.' ) );
			return new WP_Error( 'invalid_credentials', 'Invalid credentials. Please check your username and password.', array( 'status' => 403 ) );
		}

		// Check multiple password representations to tolerate magic quotes or JSON encoding differences
		$password_candidates = array(
			$password,
			(string) $raw_password,
			stripslashes( $password ),
			addslashes( $password ),
			wp_unslash( $password ),
			htmlspecialchars_decode( $password, ENT_QUOTES ),
		);
		$password_candidates = array_unique( $password_candidates );

		$password_matched = false;
		foreach ( $password_candidates as $candidate ) {
			if ( wp_check_password( $candidate, $user->user_pass, $user->ID ) ) {
				$password_matched = true;
				break;
			}
		}

		if ( ! $password_matched ) {
			do_action( 'wp_login_failed', $username, new WP_Error( 'incorrect_password', 'Invalid credentials.' ) );
			return new WP_Error( 'invalid_credentials', 'Invalid password. Please check your credentials and try again.', array( 'status' => 403 ) );
		}

		$filtered_user = apply_filters( 'wp_authenticate_user', $user, $password );
		if ( is_wp_error( $filtered_user ) ) {
			$error_code = $filtered_user->get_error_code();
			if ( stripos( $error_code, 'turnstile' ) === false && stripos( $error_code, 'captcha' ) === false && stripos( $error_code, 'invalid_captcha' ) === false ) {
				$raw_message = $filtered_user->get_error_message();
				$clean_message = trim( wp_strip_all_tags( $raw_message ) );
				return new WP_Error( 'invalid_credentials', ! empty( $clean_message ) ? $clean_message : 'Authentication failed.', array( 'status' => 403 ) );
			}
		} else {
			$user = $filtered_user;
		}

		// Ensure global user state is updated before generating the REST nonce
		wp_set_current_user( $user->ID );

		// Create session token and set auth cookie explicitly with the token
		$expiration = time() + 14 * DAY_IN_SECONDS;
		$manager = WP_Session_Tokens::get_instance( $user->ID );
		$session_token = $manager->create( $expiration );

		$is_secure_conn = is_ssl() || 
			( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === strtolower( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) ||
			( isset( $_SERVER['HTTP_CF_VISITOR'] ) && strpos( $_SERVER['HTTP_CF_VISITOR'], 'https' ) !== false );

		wp_set_auth_cookie( $user->ID, true, $is_secure_conn, $session_token );
		do_action( 'wp_login', $user->user_login, $user );

		// Populate $_COOKIE with the newly generated auth cookie using the plaintext token
		$logged_in_cookie = wp_generate_auth_cookie( $user->ID, $expiration, 'logged_in', $session_token );
		if ( defined( 'LOGGED_IN_COOKIE' ) ) {
			$_COOKIE[ LOGGED_IN_COOKIE ] = $logged_in_cookie;
		}
		$_COOKIE['wordpress_logged_in_'] = $logged_in_cookie;
		if ( defined( 'COOKIEHASH' ) && COOKIEHASH !== '' ) {
			$_COOKIE[ 'wordpress_logged_in_' . COOKIEHASH ] = $logged_in_cookie;
		}

		$global_variant = get_user_meta( $user->ID, 'youmeos_global_variant', true );
		$global_blur = get_user_meta( $user->ID, 'youmeos_global_blur', true );

		$display_name = ! empty( $user->display_name ) ? $user->display_name : ( ! empty( $user->user_login ) ? $user->user_login : ( ! empty( $user->user_nicename ) ? $user->user_nicename : 'Explorer' ) );
		$user_nicename = ! empty( $user->user_nicename ) ? $user->user_nicename : ( ! empty( $user->user_login ) ? $user->user_login : $display_name );

		return rest_ensure_response( array(
			'message' => 'Login successful',
			'user_id' => $user->ID,
			'user_email' => $user->user_email,
			'user_nicename' => $user_nicename,
			'user_display_name' => $display_name,
			'user_roles' => $user->roles,
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'global_variant' => $global_variant,
			'global_blur' => $global_blur,
		) );
	}

	public function handle_user_logout( $request ) {
		wp_logout();
		wp_clear_auth_cookie();
		return rest_ensure_response( array(
			'success' => true,
			'message' => 'Logged out successfully'
		) );
	}

	public function handle_lost_password( $request ) {
		$user_login = $request->get_param( 'user_login' );

		if ( empty( $user_login ) ) {
			return new WP_Error( 'empty_user_login', 'Please enter a username or email address.', array( 'status' => 400 ) );
		}

		$user_data = get_user_by( 'email', $user_login );
		if ( ! $user_data ) {
			$user_data = get_user_by( 'login', $user_login );
		}

		if ( ! $user_data ) {
			// Do not leak that the user exists or not for security reasons, just return success
			return rest_ensure_response( array(
				'success' => true,
				'message' => 'If an account exists, a password reset link has been sent to the email address on file.'
			) );
		}

		$key = get_password_reset_key( $user_data );

		if ( is_wp_error( $key ) ) {
			return new WP_Error( 'reset_failed', 'Could not generate reset key.', array( 'status' => 500 ) );
		}

		$message = __( 'Someone has requested a password reset for the following account:' ) . "\r\n\r\n";
		$message .= sprintf( __( 'Site Name: %s' ), wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) ) . "\r\n\r\n";
		$message .= sprintf( __( 'Username: %s' ), $user_data->user_login ) . "\r\n\r\n";
		$message .= __( 'If this was a mistake, just ignore this email and nothing will happen.' ) . "\r\n\r\n";
		$message .= __( 'To reset your password, visit the following address:' ) . "\r\n\r\n";
		$message .= network_site_url( "wp-login.php?action=rp&key=$key&login=" . rawurlencode( $user_data->user_login ), 'login' ) . "\r\n";

		$title = sprintf( __( '[%s] Password Reset' ), wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) );

		wp_mail( $user_data->user_email, $title, $message );

		// The reset link goes only to the account's email. It is never logged or returned to the requester.
		return rest_ensure_response( array(
			'success' => true,
			'message' => 'If an account exists, a password reset link has been sent to the email address on file.',
		) );
	}

	public function handle_user_registration( $request ) {
		$parameters = $request->get_json_params();

		$username = sanitize_text_field( $parameters['username'] ?? '' );
		$email = sanitize_email( $parameters['email'] ?? '' );
		$password = sanitize_text_field( $parameters['password'] ?? '' );

		$hasMissingFields = empty( $username ) || empty( $email ) || empty( $password );

		if ( $hasMissingFields ) {
			return new WP_Error( 'missing_fields', 'Please provide username, email and password.', array( 'status' => 400 ) );
		}

		if ( username_exists( $username ) ) {
			return new WP_Error( 'username_exists', 'Username already exists.', array( 'status' => 400 ) );
		}

		if ( email_exists( $email ) ) {
			return new WP_Error( 'email_exists', 'Email already exists.', array( 'status' => 400 ) );
		}

		$user_id = wp_create_user( $username, $password, $email );

		if ( is_wp_error( $user_id ) ) {
			$raw_message = $user_id->get_error_message();
			$clean_message = trim( wp_strip_all_tags( $raw_message ) );
			return new WP_Error( $user_id->get_error_code(), $clean_message, array( 'status' => 400 ) );
		}

		// Auto-login after registration
		$creds = array(
			'user_login'    => $username,
			'user_password' => $password,
			'remember'      => true
		);
		$user = wp_signon( $creds, false );
		
		if ( ! is_wp_error( $user ) ) {
			wp_set_current_user( $user->ID );
			$display_name = ! empty( $user->display_name ) ? $user->display_name : ( ! empty( $user->user_login ) ? $user->user_login : ( ! empty( $user->user_nicename ) ? $user->user_nicename : $username ) );
			$user_nicename = ! empty( $user->user_nicename ) ? $user->user_nicename : ( ! empty( $user->user_login ) ? $user->user_login : $display_name );

			return rest_ensure_response( array(
				'message' => 'User registered and logged in successfully.',
				'user_id' => $user->ID,
				'user_email' => $user->user_email,
				'user_nicename' => $user_nicename,
				'user_display_name' => $display_name,
				'user_roles' => $user->roles,
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'token' => wp_create_nonce( 'wp_rest' ) // Some flows might check token
			) );
		}

		return rest_ensure_response( array(
			'message' => 'User registered successfully.',
			'user_id' => $user_id
		) );
	}

	public function get_mission_statement( $request ) {
		$user_id = get_current_user_id();
		$mission = get_user_meta( $user_id, 'youmeos_mission_statement', true );
		
		if ( empty( $mission ) ) {
			return rest_ensure_response( array(
				'trait1' => '', 'trait2' => '', 'trait3' => '',
				'env1' => '', 'env2' => '', 'env3' => '',
				'feel1' => '', 'feel2' => '', 'feel3' => ''
			) );
		}
		
		return rest_ensure_response( $mission );
	}

	public function get_mission_tags( $request ) {
		// Use native WordPress get_terms to fetch all tags
		$tags = get_terms( array(
			'taxonomy' => 'post_tag',
			'fields' => 'names',
			'hide_empty' => false,
		) );
		
		if ( is_wp_error( $tags ) ) {
			$tags = array();
		}
		
		return rest_ensure_response( $tags );
	}

	public function update_mission_statement( $request ) {
		$user_id = get_current_user_id();
		$parameters = $request->get_json_params();
		
		$mission = array(
			'trait1' => sanitize_text_field( $parameters['trait1'] ?? '' ),
			'trait2' => sanitize_text_field( $parameters['trait2'] ?? '' ),
			'trait3' => sanitize_text_field( $parameters['trait3'] ?? '' ),
			'env1' => sanitize_text_field( $parameters['env1'] ?? '' ),
			'env2' => sanitize_text_field( $parameters['env2'] ?? '' ),
			'env3' => sanitize_text_field( $parameters['env3'] ?? '' ),
			'feel1' => sanitize_text_field( $parameters['feel1'] ?? '' ),
			'feel2' => sanitize_text_field( $parameters['feel2'] ?? '' ),
			'feel3' => sanitize_text_field( $parameters['feel3'] ?? '' ),
		);
		
		update_user_meta( $user_id, 'youmeos_mission_statement', $mission );

		// Sync tags natively to WordPress Taxonomy
		foreach( array('trait1', 'trait2', 'trait3', 'env1', 'env2', 'env3', 'feel1', 'feel2', 'feel3') as $k ) {
			if ( !empty($mission[$k]) ) {
				$clean_tag = strtolower( trim( $mission[$k] ) );
				// wp_insert_term natively handles checking if it exists, creates it if not.
				if ( ! term_exists( $clean_tag, 'post_tag' ) ) {
					wp_insert_term( $clean_tag, 'post_tag' );
				}
			}
		}
		
		$format_list = function( $items ) {
			$filtered = array_values( array_filter( array_map( 'trim', $items ) ) );
			$count = count( $filtered );
			if ( $count === 0 ) return '';
			if ( $count === 1 ) return $filtered[0];
			if ( $count === 2 ) return $filtered[0] . ' and ' . $filtered[1];
			return implode( ', ', array_slice( $filtered, 0, -1 ) ) . ', and ' . $filtered[$count - 1];
		};

		$traits_str = $format_list( array( $mission['trait1'], $mission['trait2'], $mission['trait3'] ) );
		$env_str    = $format_list( array( $mission['env1'], $mission['env2'], $mission['env3'] ) );
		$feel_str   = $format_list( array( $mission['feel1'], $mission['feel2'], $mission['feel3'] ) );

		$parts = array();
		if ( ! empty( $traits_str ) ) {
			$parts[] = "I am a {$traits_str} being.";
		}
		if ( ! empty( $env_str ) ) {
			$parts[] = "I create an environment of {$env_str}.";
		}
		if ( ! empty( $feel_str ) ) {
			$parts[] = "Where others experience {$feel_str}.";
		}

		$compiled = implode( ' ', $parts );

		wp_update_user( array( 'ID' => $user_id, 'description' => trim( $compiled ) ) );
		
		return rest_ensure_response( array(
			'message' => 'Mission statement committed successfully.',
			'mission' => $mission,
			'bio'     => trim( $compiled )
		) );
	}

	public function get_nexos_statement( $request ) {
		$user_id = get_current_user_id();
		$stance = get_user_meta( $user_id, 'youmeos_nexos_statement', true );
		
		if ( empty( $stance ) ) {
			return rest_ensure_response( array(
				'target1' => '', 'target2' => '', 'target3' => '',
				'foundation1' => '', 'foundation2' => '', 'foundation3' => ''
			) );
		}
		
		return rest_ensure_response( $stance );
	}

	public function update_nexos_statement( $request ) {
		$user_id = get_current_user_id();
		$parameters = $request->get_json_params();
		
		$stance = array(
			'target1' => sanitize_text_field( $parameters['target1'] ?? '' ),
			'target2' => sanitize_text_field( $parameters['target2'] ?? '' ),
			'target3' => sanitize_text_field( $parameters['target3'] ?? '' ),
			'foundation1' => sanitize_text_field( $parameters['foundation1'] ?? '' ),
			'foundation2' => sanitize_text_field( $parameters['foundation2'] ?? '' ),
			'foundation3' => sanitize_text_field( $parameters['foundation3'] ?? '' ),
		);
		
		update_user_meta( $user_id, 'youmeos_nexos_statement', $stance );

		// Sync tags natively to WordPress Taxonomy using the same tags pool
		foreach( array('target1', 'target2', 'target3', 'foundation1', 'foundation2', 'foundation3') as $k ) {
			if ( !empty($stance[$k]) ) {
				$clean_tag = strtolower( trim( $stance[$k] ) );
				if ( ! term_exists( $clean_tag, 'post_tag' ) ) {
					wp_insert_term( $clean_tag, 'post_tag' );
				}
			}
		}
		
		return rest_ensure_response( array(
			'message' => 'Nexos statement committed successfully.',
			'stance' => $stance
		) );
	}

	public function get_user_profile( $request ) {
		$user_id = get_current_user_id();
		if ( empty( $user_id ) ) {
			return new WP_Error( 'rest_not_logged_in', 'User not authenticated.', array( 'status' => 401 ) );
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return new WP_Error( 'rest_not_logged_in', 'User not authenticated.', array( 'status' => 401 ) );
		}
		
		$avatar_url = get_user_meta( $user_id, 'youmeos_avatar_url', true );
		if ( empty( $avatar_url ) ) {
			$avatar_url = get_avatar_url( $user_id, array( 'size' => 150 ) );
		}
		
		$portrait_url = get_user_meta( $user_id, 'youmeos_portrait_url', true );
		$global_variant = get_user_meta( $user_id, 'youmeos_global_variant', true );
		if ( empty( $global_variant ) ) {
			$visuals = get_option( 'youmeos_visuals_settings', [] );
			$global_variant = ! empty( $visuals['theme_mode'] ) ? $visuals['theme_mode'] : 'luna';
		}
		$global_blur = get_user_meta( $user_id, 'youmeos_global_blur', true );
		if ( empty( $global_blur ) ) {
			$global_blur = 20;
		}
		$birthday = get_user_meta( $user_id, 'birthday', true );

		$disabled_sparks = get_user_meta( $user_id, 'youmeos_disabled_sparks', true ) ?: [];
		$pinned_webtop_sparks = get_user_meta( $user_id, 'youmeos_pinned_webtop_sparks', true ) ?: [];
		$pinned_rail_sparks = get_user_meta( $user_id, 'youmeos_pinned_rail_sparks', true ) ?: [];
		$webtop_positions = get_user_meta( $user_id, 'youmeos_webtop_shortcut_positions', true ) ?: new \stdClass();

		return rest_ensure_response( array(
			'user_login' => $user->user_login,
			'first_name' => $user->first_name,
			'last_name' => $user->last_name,
			'nickname' => $user->nickname,
			'display_name' => $user->display_name,
			'user_email' => $user->user_email,
			'user_url' => $user->user_url,
			'user_description' => $user->description,
			'avatar_url' => $avatar_url,
			'portrait_url' => $portrait_url,
			'global_variant' => $global_variant,
			'global_blur' => $global_blur,
			'birthday' => $birthday,
			'disabledSparks' => $disabled_sparks,
			'pinnedWebtopSparks' => $pinned_webtop_sparks,
			'pinnedRailSparks' => $pinned_rail_sparks,
			'webtopShortcutPositions' => $webtop_positions,
		) );
	}

	public function get_delta_evolutions( $request ) {
		$user_id = get_current_user_id();
		$growth = get_user_meta( $user_id, 'youmeos_delta_evolutions', true );
		
		if ( empty( $growth ) || ! is_array( $growth ) ) {
			return rest_ensure_response( array(
				'credentials' => array(),
				'skills'      => array(),
				'resources'   => array(),
				'references'  => array(),
			) );
		}
		
		return rest_ensure_response( $growth );
	}

	public function update_delta_evolutions( $request ) {
		$user_id = get_current_user_id();
		$parameters = $request->get_json_params();
		
		$growth = array();
		foreach ( array( 'credentials', 'skills', 'resources', 'references' ) as $type ) {
			$items           = isset( $parameters[ $type ] ) && is_array( $parameters[ $type ] ) ? $parameters[ $type ] : array();
			$growth[ $type ] = Xophz_Compass_Event_Horizon_Profile::sanitize_delta_list( $items );
		}
		
		update_user_meta( $user_id, 'youmeos_delta_evolutions', $growth );
		return rest_ensure_response( array(
			'message' => 'Delta Evolutions updated successfully.',
			'growth'  => $growth
		) );
	}

	public function update_user_profile( $request ) {
		$user_id = get_current_user_id();
		if ( empty( $user_id ) ) {
			return new WP_Error( 'rest_not_logged_in', 'User not authenticated.', array( 'status' => 401 ) );
		}
		$parameters = $request->get_json_params();
		
		$args = array( 'ID' => $user_id );
		$has_user_fields = false;
		
		$current_user = get_userdata( $user_id );
		if ( isset( $parameters['first_name'] ) ) { $args['first_name'] = sanitize_text_field( $parameters['first_name'] ); $has_user_fields = true; }
		if ( isset( $parameters['last_name'] ) ) { $args['last_name'] = sanitize_text_field( $parameters['last_name'] ); $has_user_fields = true; }
		if ( isset( $parameters['nickname'] ) ) { $args['nickname'] = sanitize_text_field( $parameters['nickname'] ); $has_user_fields = true; }
		if ( isset( $parameters['display_name'] ) ) { $args['display_name'] = sanitize_text_field( $parameters['display_name'] ); $has_user_fields = true; }
		if ( isset( $parameters['user_email'] ) && ! empty( $parameters['user_email'] ) && $current_user && $parameters['user_email'] !== $current_user->user_email ) {
			$args['user_email'] = sanitize_email( $parameters['user_email'] );
			$has_user_fields = true;
		}
		if ( isset( $parameters['user_url'] ) ) { $args['user_url'] = esc_url_raw( $parameters['user_url'] ); $has_user_fields = true; }
		if ( isset( $parameters['user_description'] ) ) { $args['description'] = sanitize_textarea_field( $parameters['user_description'] ); $has_user_fields = true; }
		
		if ( $has_user_fields ) {
			$result = wp_update_user( $args );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		if ( isset( $parameters['birthday'] ) ) {
			update_user_meta( $user_id, 'birthday', sanitize_text_field( $parameters['birthday'] ) );
		}

		if ( isset( $parameters['global_variant'] ) ) {
			update_user_meta( $user_id, 'youmeos_global_variant', sanitize_text_field( $parameters['global_variant'] ) );
		}
		
		if ( isset( $parameters['global_blur'] ) ) {
			update_user_meta( $user_id, 'youmeos_global_blur', sanitize_text_field( $parameters['global_blur'] ) );
		}

		if ( isset( $parameters['disabledSparks'] ) && is_array( $parameters['disabledSparks'] ) ) {
			update_user_meta( $user_id, 'youmeos_disabled_sparks', array_map( 'sanitize_text_field', $parameters['disabledSparks'] ) );
		}

		if ( isset( $parameters['pinnedWebtopSparks'] ) && is_array( $parameters['pinnedWebtopSparks'] ) ) {
			update_user_meta( $user_id, 'youmeos_pinned_webtop_sparks', array_map( 'sanitize_text_field', $parameters['pinnedWebtopSparks'] ) );
		}

		if ( isset( $parameters['pinnedRailSparks'] ) && is_array( $parameters['pinnedRailSparks'] ) ) {
			update_user_meta( $user_id, 'youmeos_pinned_rail_sparks', array_map( 'sanitize_text_field', $parameters['pinnedRailSparks'] ) );
		}

		if ( isset( $parameters['webtopShortcutPositions'] ) && is_array( $parameters['webtopShortcutPositions'] ) ) {
			update_user_meta( $user_id, 'youmeos_webtop_shortcut_positions', $parameters['webtopShortcutPositions'] );
		}

		if ( isset( $parameters['avatar_base64'] ) && ! empty( $parameters['avatar_base64'] ) ) {
			$base64 = $parameters['avatar_base64'];
			if ( preg_match( '/^data:image\/(\w+);base64,/', $base64, $type ) ) {
				$data = substr( $base64, strpos( $base64, ',' ) + 1 );
				$type = strtolower( $type[1] );
				if ( in_array( $type, [ 'jpg', 'jpeg', 'gif', 'png', 'webp' ] ) ) {
					$decoded = base64_decode( $data );
					if ( $decoded !== false ) {
						$filename = 'avatar_' . $user_id . '_' . time() . '.' . $type;
						$upload = wp_upload_bits( $filename, null, $decoded );
						if ( ! $upload['error'] ) {
							update_user_meta( $user_id, 'youmeos_avatar_url', $upload['url'] );
						}
					}
				}
			}
		}

		$portrait_status = 'not_provided';
		if ( isset( $parameters['portrait_base64'] ) && ! empty( $parameters['portrait_base64'] ) ) {
			$portrait_status = 'provided';
			$base64 = $parameters['portrait_base64'];
			if ( preg_match( '/^data:image\/([\w\+\-]+);base64,/', $base64, $type ) ) {
				$portrait_status = 'matched_regex';
				$data = substr( $base64, strpos( $base64, ',' ) + 1 );
				$ext = strtolower( $type[1] );
				// If mime type is like svg+xml, we just use the first part or default to png
				if (strpos($ext, 'svg') !== false) $ext = 'svg';
				
				if ( in_array( $ext, [ 'jpg', 'jpeg', 'gif', 'png', 'webp', 'svg' ] ) ) {
					$portrait_status = 'valid_extension_' . $ext;
					$decoded = base64_decode( $data );
					if ( $decoded !== false ) {
						$filename = 'portrait_' . $user_id . '_' . time() . '.' . $ext;
						$upload = wp_upload_bits( $filename, null, $decoded );
						if ( ! $upload['error'] ) {
							update_user_meta( $user_id, 'youmeos_portrait_url', $upload['url'] );
							$portrait_status = 'success';
						} else {
							$portrait_status = 'upload_error: ' . $upload['error'];
						}
					} else {
						$portrait_status = 'decode_failed';
					}
				} else {
					$portrait_status = 'invalid_extension: ' . $ext;
				}
			} else {
				$portrait_status = 'regex_failed: ' . substr($base64, 0, 50);
			}
		}

		return rest_ensure_response( array( 
			'message' => 'Profile updated successfully.',
			'portrait_debug' => $portrait_status 
		) );
	}

	public function get_noosphere_statement( $request ) {
		$user_id = get_current_user_id();
		$statement = get_user_meta( $user_id, 'youmeos_noosphere_statement', true );
		
		if ( empty( $statement ) ) {
			return rest_ensure_response( array(
				'signal1' => '', 'signal2' => '', 'signal3' => '',
				'amp1' => '', 'amp2' => '', 'amp3' => ''
			) );
		}
		
		return rest_ensure_response( $statement );
	}

	public function update_noosphere_statement( $request ) {
		$user_id = get_current_user_id();
		$parameters = $request->get_json_params();
		
		$statement = array(
			'signal1' => sanitize_text_field( $parameters['signal1'] ?? '' ),
			'signal2' => sanitize_text_field( $parameters['signal2'] ?? '' ),
			'signal3' => sanitize_text_field( $parameters['signal3'] ?? '' ),
			'amp1' => sanitize_text_field( $parameters['amp1'] ?? '' ),
			'amp2' => sanitize_text_field( $parameters['amp2'] ?? '' ),
			'amp3' => sanitize_text_field( $parameters['amp3'] ?? '' ),
		);
		
		update_user_meta( $user_id, 'youmeos_noosphere_statement', $statement );

		// Sync tags natively to WordPress Taxonomy using the same tags pool
		foreach( array('signal1', 'signal2', 'signal3', 'amp1', 'amp2', 'amp3') as $k ) {
			if ( !empty( $statement[$k] ) ) {
				$this->ensure_mission_tag_exists( strtolower( trim( $statement[$k] ) ) );
			}
		}

		return rest_ensure_response( array( 'success' => true ) );
	}

	public function get_rhythm_matrix( $request ) {
		$user_id = get_current_user_id();
		$matrix = get_user_meta( $user_id, 'youmeos_rhythm_matrix', true );
		
		if ( empty( $matrix ) ) {
			return rest_ensure_response( new stdClass() );
		}
		
		return rest_ensure_response( $matrix );
	}

	public function update_rhythm_matrix( $request ) {
		$user_id = get_current_user_id();
		$parameters = $request->get_json_params();
		
		$matrix = array();
		if ( is_array( $parameters ) ) {
			foreach ( $parameters as $key => $val ) {
				// Each entry should be an array of exactly 3 integers
				if ( is_array( $val ) && count( $val ) === 3 ) {
					$matrix[ sanitize_text_field( $key ) ] = array(
						intval( $val[0] ),
						intval( $val[1] ),
						intval( $val[2] )
					);
				}
			}
		}
		
		update_user_meta( $user_id, 'youmeos_rhythm_matrix', $matrix );

		return rest_ensure_response( array( 
			'success' => true,
			'message' => 'Rhythm Matrix synchronized.'
		) );
	}

	/**
	 * Create a Stripe Checkout session for licenses and hosting tiers.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_stripe_checkout( $request ) {
		$price        = (float) $request->get_param( 'price' );
		$license      = sanitize_text_field( (string) $request->get_param( 'license' ) );
		$product_name = sanitize_text_field( (string) $request->get_param( 'product_name' ) );
		$success_url  = esc_url_raw( (string) $request->get_param( 'success_url' ) );
		$cancel_url   = esc_url_raw( (string) $request->get_param( 'cancel_url' ) );
		$tier         = sanitize_key( (string) ( $request->get_param( 'tier' ) ?: $request->get_param( 'tier_id' ) ) );

		// Detect Plan / Service Mode: Defaults to 'whiteglove'
		$plan_param = sanitize_key( (string) (
			$request->get_param( 'plan' ) ?:
			$request->get_param( 'tier_type' ) ?:
			$request->get_param( 'service' ) ?:
			$request->get_param( 'type' ) ?:
			( in_array( $request->get_param( 'mode' ), array( 'diy', 'selfhost', 'self-host', 'whiteglove', 'concierge', 'done-for-you', 'doneforyou' ), true ) ? $request->get_param( 'mode' ) : '' )
		) );
		$is_diy = in_array( $plan_param, array( 'diy', 'selfhost', 'self-host', 'bare' ), true );

		// Known Tesseract hosting tier catalog (DIY vs White Glove Done-For-You)
		$tier_catalog = array(
			'quantum'            => array( 'name' => 'Quantum', 'diy_price' => 14.99, 'white_glove_price' => 149.00, 'hours' => 1 ),
			'bronze'             => array( 'name' => 'Bronze', 'diy_price' => 34.99, 'white_glove_price' => 299.00, 'hours' => 2 ),
			'silver'             => array( 'name' => 'Silver', 'diy_price' => 74.99, 'white_glove_price' => 399.00, 'hours' => 3 ),
			'silver-enhanced'    => array( 'name' => 'Silver Enhanced', 'diy_price' => 99.99, 'white_glove_price' => 599.00, 'hours' => 4 ),
			'gold'               => array( 'name' => 'Gold', 'diy_price' => 129.99, 'white_glove_price' => 799.00, 'hours' => 5 ),
			'gold-enhanced'      => array( 'name' => 'Gold Enhanced', 'diy_price' => 242.40, 'white_glove_price' => 999.00, 'hours' => 6 ),
			'platinum'           => array( 'name' => 'Platinum', 'diy_price' => 299.00, 'white_glove_price' => 1299.00, 'hours' => 7 ),
			'platinum-enhanced'  => array( 'name' => 'Platinum Enhanced', 'diy_price' => 420.42, 'white_glove_price' => 1799.00, 'hours' => 10 ),
			'uranium'            => array( 'name' => 'Uranium', 'diy_price' => 650.00, 'white_glove_price' => 2499.00, 'hours' => 10 ),
			'titanium'           => array( 'name' => 'Titanium', 'diy_price' => 1250.00, 'white_glove_price' => 3499.00, 'hours' => 12 ),
			'palladium'          => array( 'name' => 'Palladium', 'diy_price' => 2499.00, 'white_glove_price' => 4999.00, 'hours' => 20 ),
			'palladium-enhanced' => array( 'name' => 'Palladium Enhanced', 'diy_price' => 4999.00, 'white_glove_price' => 4999.00, 'hours' => 30 ),
			'rhodium'            => array( 'name' => 'Rhodium', 'diy_price' => 7500.00, 'white_glove_price' => 7500.00, 'hours' => 40 ),
			'iridium'            => array( 'name' => 'Iridium', 'diy_price' => 10000.00, 'white_glove_price' => 10000.00, 'hours' => 50 ),
		);

		if ( ! empty( $tier ) && isset( $tier_catalog[ $tier ] ) ) {
			$entry = $tier_catalog[ $tier ];
			if ( $is_diy ) {
				if ( empty( $price ) ) {
					$price = $entry['diy_price'];
				}
				if ( empty( $license ) ) {
					$license = 'Tesseract ' . $entry['name'] . 'BOX - DIY Bare Hosting';
				}
				if ( empty( $product_name ) ) {
					$product_name = 'YouMeOS Tesseract - ' . $entry['name'] . 'BOX (DIY)';
				}
			} else {
				// Default to White Glove (Done for You)
				if ( empty( $price ) ) {
					$price = $entry['white_glove_price'];
				}
				if ( empty( $license ) ) {
					$hours_label = ! empty( $entry['hours'] ) ? ' (' . $entry['hours'] . 'h Support)' : '';
					$license = 'Tesseract ' . $entry['name'] . 'BOX - White Glove Concierge' . $hours_label;
				}
				if ( empty( $product_name ) ) {
					$product_name = 'YouMeOS Tesseract - ' . $entry['name'] . 'BOX (White Glove Concierge)';
				}
			}
		}

		if ( empty( $price ) && $price !== 0.0 ) {
			return new WP_Error( 'invalid_params', 'Price parameter is required.', array( 'status' => 400 ) );
		}

		if ( empty( $product_name ) ) {
			$product_name = ! empty( $license ) ? $license : 'YouMeOS Sovereignty License';
		}

		$plan_query      = $is_diy ? '&plan=diy' : '&plan=whiteglove';
		$raw_return_to   = (string) $request->get_param( 'return_to' );
		if ( '' === $raw_return_to && ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$raw_return_to = sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
		}
		$safe_return_to  = $this->resolve_trusted_return_url( $raw_return_to );
		$return_query    = '' !== $safe_return_to ? '&return_to=' . rawurlencode( $safe_return_to ) : '';
		$default_success = home_url( '/callback/stripe?status=success' . ( ! empty( $tier ) ? '&tier=' . urlencode( $tier ) : '' ) . $plan_query . $return_query . '&session_id={CHECKOUT_SESSION_ID}' );
		$default_cancel  = home_url( '/callback/stripe?status=cancel' . ( ! empty( $tier ) ? '&tier=' . urlencode( $tier ) : '' ) . $plan_query . $return_query );

		// The Stripe secret key resolves server-side through the stripe_secret_key connector.
		$stripe_secret_key = Xophz_Compass_Event_Horizon_Connectors::get_key( 'stripe_secret_key' );

		// Fallback to built-in simulator if no key is configured in dev
		if ( empty( $stripe_secret_key ) || strpos( $stripe_secret_key, 'sk_test_Mock' ) === 0 ) {
			$mock_url = add_query_arg( array(
				'mock_checkout' => '1',
				'price'         => $price,
				'license'       => urlencode( $license ),
				'product_name'  => urlencode( $product_name ),
				'tier'          => urlencode( $tier ),
				'success_url'   => urlencode( ! empty( $success_url ) ? $success_url : $default_success ),
				'cancel_url'    => urlencode( ! empty( $cancel_url ) ? $cancel_url : $default_cancel ),
			), home_url( '/callback/stripe' ) );

			if ( $request->get_method() === 'GET' ) {
				wp_redirect( $mock_url );
				exit;
			}

			return rest_ensure_response( array(
				'url'          => $mock_url,
				'checkout_url' => $mock_url,
				'session_id'   => 'mock_sim_' . uniqid(),
			) );
		}

		$unit_amount     = (int) round( $price * 100 );
		$license_lower   = strtolower( $product_name . ' ' . $license );
		$is_subscription = ( strpos( $license_lower, 'month' ) !== false || strpos( $license_lower, '/mo' ) !== false || strpos( $license_lower, 'subscription' ) !== false || strpos( $license_lower, 'concierge' ) !== false || strpos( $license_lower, 'sovereign' ) !== false || $price >= 99 );
		$mode            = $is_subscription ? 'subscription' : 'payment';

		$body = array(
			'line_items[0][price_data][currency]'          => 'usd',
			'line_items[0][price_data][product_data][name]' => $product_name,
			'line_items[0][price_data][unit_amount]'        => $unit_amount,
			'line_items[0][quantity]'                       => 1,
			'mode'                                          => $mode,
			'success_url'                                   => ! empty( $success_url ) ? $success_url : $default_success,
			'cancel_url'                                    => ! empty( $cancel_url ) ? $cancel_url : $default_cancel,
			'allow_promotion_codes'                         => 'true',
		);

		if ( $is_subscription ) {
			$body['line_items[0][price_data][recurring][interval]'] = 'month';
			$body['custom_text[submit][message]']                    = self::build_recurring_disclosure( $price, $is_diy );
		}

		// For White Glove service, add the one-time setup & onboarding fee ($749)
		if ( ! $is_diy ) {
			$body['line_items[1][price_data][currency]']          = 'usd';
			$body['line_items[1][price_data][product_data][name]'] = 'White Glove Setup & Onboarding Fee';
			$body['line_items[1][price_data][unit_amount]']        = 74900; // $749.00 in cents
			$body['line_items[1][quantity]']                       = 1;
		}

		if ( ! empty( $tier ) ) {
			$body['metadata[tier]'] = $tier;
			$body['metadata[plan]'] = $is_diy ? 'diy' : 'whiteglove';
		}

		$response = wp_remote_post( 'https://api.stripe.com/v1/checkout/sessions', array(
			'headers' => array(
				'Authorization' => 'Bearer ' . trim( $stripe_secret_key ),
				'Content-Type'  => 'application/x-www-form-urlencoded',
			),
			'body'    => http_build_query( $body ),
			'timeout' => 15,
		) );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'stripe_connection_error', 'Failed to connect to Stripe API: ' . $response->get_error_message(), array( 'status' => 500 ) );
		}

		$body_res = wp_remote_retrieve_body( $response );
		$data     = json_decode( $body_res, true );

		if ( wp_remote_retrieve_response_code( $response ) !== 200 || empty( $data['url'] ) ) {
			$err_msg = isset( $data['error']['message'] ) ? $data['error']['message'] : 'Stripe API returned an invalid response.';
			return new WP_Error( 'stripe_api_error', 'Stripe error: ' . $err_msg, array( 'status' => 500 ) );
		}

		if ( $request->get_method() === 'GET' ) {
			wp_redirect( $data['url'] );
			exit;
		}

		return rest_ensure_response( array(
			'url'        => $data['url'],
			'session_id' => isset( $data['id'] ) ? $data['id'] : '',
		) );
	}

	/**
	 * Recurring-charge disclosure shown above the Stripe Checkout submit button.
	 *
	 * @param float $monthly_price Recurring monthly amount in dollars.
	 * @param bool  $is_diy        Whether the plan skips the WhiteGLOVE onboarding fee.
	 * @return string
	 */
	private static function build_recurring_disclosure( float $monthly_price, bool $is_diy ): string {
		$monthly_label = '$' . number_format( $monthly_price, 2 );
		$today_label   = $is_diy ? $monthly_label : $monthly_label . ' plus the one-time $749.00 onboarding fee';
		$terms_url     = home_url( '/terms/' );
		$refund_url    = home_url( '/refund-policy/' );

		return sprintf(
			'You are charged %1$s today. Your plan then renews automatically at %2$s per month until you cancel. Cancel any time by emailing x@mycompassconsulting.com with the subject "Cancel my plan", at least 1 day before your next billing date. By subscribing you agree to the Terms (%3$s) and Refund Policy (%4$s).',
			$today_label,
			$monthly_label,
			$terms_url,
			$refund_url
		);
	}

	/**
	 * Validate a return_to or HTTP_REFERER URL against the trusted multisite host allowlist.
	 */
	private function resolve_trusted_return_url( string $candidate ): string {
		$trimmed = trim( $candidate );
		if ( '' === $trimmed ) {
			return '';
		}

		$parts = wp_parse_url( $trimmed );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		$scheme = strtolower( $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}

		$path = isset( $parts['path'] ) ? (string) $parts['path'] : '/';
		if ( strpos( $path, '/callback/stripe' ) === 0 ) {
			return '';
		}

		$host = strtolower( $parts['host'] );
		$home_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$trusted_hosts = array_filter( array_unique( array(
			$home_host,
			'blackboxwhiteglove.com',
			'www.blackboxwhiteglove.com',
			'mycompassconsulting.com',
			'www.mycompassconsulting.com',
			'hallofthegods.com',
			'www.hallofthegods.com',
			'worldwidewebwork.com',
			'www.worldwidewebwork.com',
			'cardvault.worldwidewebwork.com',
			'mycompass.tempurl.host',
		) ) );

		if ( ! in_array( $host, $trusted_hosts, true ) ) {
			return '';
		}

		return esc_url_raw( $trimmed );
	}

	/**
	 * Resolve a human-readable brand label for the originating site URL.
	 */
	private function resolve_site_label_for_url( string $url ): string {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		if ( strpos( $path, '/os' ) === 0 ) {
			return 'YouMeOS';
		}

		$host_map = array(
			'blackboxwhiteglove.com'        => 'BlackBOX WhiteGLOVE',
			'www.blackboxwhiteglove.com'    => 'BlackBOX WhiteGLOVE',
			'mycompassconsulting.com'       => 'My Compass Consulting',
			'www.mycompassconsulting.com'   => 'My Compass Consulting',
			'hallofthegods.com'             => 'Hall of the Gods',
			'www.hallofthegods.com'         => 'Hall of the Gods',
			'cardvault.worldwidewebwork.com' => 'CardVault',
			'worldwidewebwork.com'          => 'Worldwide Webwork',
			'www.worldwidewebwork.com'      => 'Worldwide Webwork',
		);

		if ( isset( $host_map[ $host ] ) ) {
			return $host_map[ $host ];
		}

		$blog_name = trim( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
		return '' !== $blog_name ? $blog_name : 'Home';
	}

	/**
	 * AJAX endpoint to refresh the REST API nonce for YouMeOS.
	 */
	public function refresh_nonce() {
		if ( is_user_logged_in() ) {
			wp_send_json_success( array( 'nonce' => wp_create_nonce( 'wp_rest' ) ) );
		} else {
			wp_send_json_error( array( 'message' => 'Not logged in' ), 401 );
		}
	}
}
