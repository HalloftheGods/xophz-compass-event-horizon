<?php
/**
 * THEOS profile document REST API.
 *
 * GET  /xophz-compass/v1/profile/document?view=owner|connections|public
 * POST /xophz-compass/v1/profile/sections
 *
 * The server assembles the document: placements from user meta, joined with
 * each section's data source, trust derived here, filtered by the view.
 * Spec: docs/superpowers/specs/2026-11-24-theos-profile-blueprints-design.md
 *
 * @package Xophz_Compass_Event_Horizon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_Event_Horizon_Profile {

	const NAMESPACE_V1        = 'xophz-compass/v1';
	const META_SECTIONS       = 'youmeos_profile_sections';
	const META_DEFAULT_VIS    = 'youmeos_profile_default_visibility';
	const META_MIGRATED       = 'youmeos_profile_migrated';
	const META_NOTICE_PENDING = 'youmeos_profile_notice_pending';
	const META_DELTA          = 'youmeos_delta_evolutions';
	const DELTA_TYPES         = array( 'credentials', 'skills', 'resources', 'references' );

	public function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/profile/document',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_document' ),
				'permission_callback' => 'is_user_logged_in',
				'args'                => array(
					'view' => array(
						'type'    => 'string',
						'enum'    => array( 'owner', 'connections', 'public' ),
						'default' => 'owner',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/profile/sections',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'update_sections' ),
				'permission_callback' => 'is_user_logged_in',
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/profile/public/(?P<handle>[a-zA-Z0-9._-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_public_document' ),
				'permission_callback' => 'is_user_logged_in',
				'args'                => array(
					'handle' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	public function get_document( $request ) {
		$view = (string) $request->get_param( 'view' );
		return rest_ensure_response( self::assemble( get_current_user_id(), $view ? $view : 'owner' ) );
	}

	public function get_public_document( $request ) {
		$handle = (string) $request->get_param( 'handle' );
		$user   = get_user_by( 'slug', $handle );
		// Logins and email-derived handles answer like unknown ones, so nobody can test for an account.
		if ( ! $user || '' === self::public_alias( $user ) ) {
			return new WP_Error( 'profile_not_found', 'Corridor profile not found.', array( 'status' => 404 ) );
		}
		return rest_ensure_response( self::assemble( (int) $user->ID, 'public' ) );
	}

	/** The handle other people may see, or "" when it would reveal an email address. */
	public static function public_alias( $user ): string {
		if ( class_exists( 'Xophz_Compass_Xp_Public_Handle' ) ) {
			return Xophz_Compass_Xp_Public_Handle::for_user( $user );
		}
		$is_email_login = false !== strpos( (string) $user->user_login, '@' );
		return $is_email_login ? '' : (string) $user->user_nicename;
	}

	/** The name other people may see, or "Member" when it would reveal an email address. */
	public static function public_name( $user ): string {
		if ( class_exists( 'Xophz_Compass_Xp_Public_Name' ) ) {
			return Xophz_Compass_Xp_Public_Name::for_user( $user );
		}
		$name = (string) $user->display_name;
		return '' === $name || false !== strpos( $name, '@' ) ? 'Member' : $name;
	}

	/** Only the owner's own view carries the raw login and display name. */
	private static function owner_identity( $user, string $view ): array {
		if ( ! $user ) {
			return array( 'alias' => '', 'displayName' => '' );
		}
		if ( 'owner' === $view ) {
			return array( 'alias' => $user->user_login, 'displayName' => $user->display_name );
		}
		return array( 'alias' => self::public_alias( $user ), 'displayName' => self::public_name( $user ) );
	}

	public function update_sections( $request ) {
		$user_id = get_current_user_id();
		$params  = (array) $request->get_json_params();

		if ( isset( $params['defaultVisibility'] ) && Xophz_Compass_Event_Horizon_Profile_Rules::is_visibility( $params['defaultVisibility'] ) ) {
			update_user_meta( $user_id, self::META_DEFAULT_VIS, $params['defaultVisibility'] );
		}

		if ( isset( $params['sections'] ) && is_array( $params['sections'] ) ) {
			$placements = Xophz_Compass_Event_Horizon_Profile_Rules::sanitize_placements( $params['sections'], self::default_visibility( $user_id ) );
			// Nothing recognised is not "reset": storing an empty layout would drop every privacy choice.
			$is_unrecognised = ! empty( $params['sections'] ) && empty( $placements );
			if ( ! $is_unrecognised ) {
				update_user_meta( $user_id, self::META_SECTIONS, self::sanitize_document_data( $placements ) );
			}
		}

		if ( isset( $params['about'] ) && is_array( $params['about'] ) ) {
			$about_keys = array(
				'mission'  => 'youmeos_mission_statement',
				'stance'   => 'youmeos_nexos_statement',
				'emission' => 'youmeos_noosphere_statement',
			);
			foreach ( $about_keys as $field => $meta_key ) {
				if ( is_string( $params['about'][ $field ] ?? null ) ) {
					$text = sanitize_textarea_field( $params['about'][ $field ] );
					update_user_meta( $user_id, $meta_key, $text );
				}
			}
		}

		if ( isset( $params['skills'] ) && is_array( $params['skills'] ) ) {
			self::save_skills( $user_id, $params['skills'] );
		}

		if ( isset( $params['links'] ) && is_array( $params['links'] ) ) {
			self::save_links( $user_id, $params['links'] );
		}

		if ( ! empty( $params['dismissNotice'] ) ) {
			delete_user_meta( $user_id, self::META_NOTICE_PENDING );
		}

		if ( isset( $params['migrate'] ) && is_array( $params['migrate'] ) ) {
			self::migrate( $user_id, $params['migrate'] );
		}

		return rest_ensure_response( self::assemble( $user_id, 'owner' ) );
	}

	/** Replaces the skills list; an issuer the client did not send back is kept from the stored skill. */
	private static function save_skills( int $user_id, array $skills ): void {
		$delta   = self::delta( $user_id );
		$issuers = array();
		foreach ( self::sanitize_delta_list( (array) ( $delta['skills'] ?? array() ) ) as $stored ) {
			if ( is_array( $stored ) && isset( $stored['issuer'] ) ) {
				$issuers[ strtolower( $stored['title'] ) ] = $stored['issuer'];
			}
		}

		$clean = array();
		foreach ( self::sanitize_delta_list( $skills ) as $skill ) {
			$issuer = is_array( $skill ) ? ( $issuers[ strtolower( $skill['title'] ) ] ?? '' ) : '';
			if ( '' !== $issuer && ! isset( $skill['issuer'] ) ) {
				$skill['issuer'] = $issuer;
			}
			$clean[] = $skill;
		}

		$delta['skills'] = $clean;
		foreach ( self::DELTA_TYPES as $type ) {
			$delta[ $type ] = $delta[ $type ] ?? array();
		}
		update_user_meta( $user_id, self::META_DELTA, $delta );
	}

	/** Replaces the links list in place, adding the links section when the layout has none. */
	private static function save_links( int $user_id, array $links ): void {
		$placements = Xophz_Compass_Event_Horizon_Profile_Rules::with_links_placement( self::placements( $user_id ), array(), self::default_visibility( $user_id ) );
		foreach ( $placements as $index => $placement ) {
			if ( 'links' === $placement['type'] ) {
				$placements[ $index ]['data'] = array( 'links' => array_filter( $links, 'is_array' ) );
				break;
			}
		}
		update_user_meta( $user_id, self::META_SECTIONS, self::sanitize_document_data( $placements ) );
	}

	public static function assemble( int $user_id, string $view ): array {
		$user       = get_userdata( $user_id );
		$placements = self::placements( $user_id );
		$host       = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$sections   = array();

		foreach ( $placements as $placement ) {
			$sections[] = self::join_source( $placement, $user_id, $host );
		}

		$sections = Xophz_Compass_Event_Horizon_Profile_Rules::filter_for_view( $sections, $view );
		if ( 'owner' !== $view ) {
			$sections = array_values( array_filter( $sections, array( __CLASS__, 'has_content' ) ) );
		}

		$portrait = (string) get_user_meta( $user_id, 'youmeos_portrait_url', true );
		$owner    = self::owner_identity( $user, $view ) + array( 'homePlanet' => $host );
		if ( '' !== $portrait ) {
			$owner['portrait'] = esc_url_raw( $portrait );
		}

		return array(
			'owner'                   => $owner,
			'view'                    => $view,
			'sections'                => $sections,
			'defaultVisibility'       => self::default_visibility( $user_id ),
			'visibilityNoticePending' => 'owner' === $view && (bool) get_user_meta( $user_id, self::META_NOTICE_PENDING, true ),
		);
	}

	private static function placements( int $user_id ): array {
		$stored = get_user_meta( $user_id, self::META_SECTIONS, true );
		$has_stored = is_array( $stored ) && ! empty( $stored );
		if ( $has_stored ) {
			return Xophz_Compass_Event_Horizon_Profile_Rules::sanitize_placements( $stored, self::default_visibility( $user_id ) );
		}
		return Xophz_Compass_Event_Horizon_Profile_Rules::default_placements( self::default_visibility( $user_id ) );
	}

	private static function default_visibility( int $user_id ): string {
		$stored = get_user_meta( $user_id, self::META_DEFAULT_VIS, true );
		return Xophz_Compass_Event_Horizon_Profile_Rules::is_visibility( $stored ) ? $stored : 'public';
	}

	private static function join_source( array $placement, int $user_id, string $host ): array {
		$type = $placement['type'];

		if ( in_array( $type, self::DELTA_TYPES, true ) ) {
			$delta                 = self::delta( $user_id );
			$placement['claims']   = Xophz_Compass_Event_Horizon_Profile_Rules::delta_items_to_claims( (array) ( $delta[ $type ] ?? array() ), $type );
			return $placement;
		}

		switch ( $type ) {
			case 'about':
				$placement['data'] = self::about_data( $user_id );
				break;
			case 'accounts':
				$placement['claims'] = Xophz_Compass_Event_Horizon_Profile_Rules::account_claims(
					get_user_meta( $user_id, '_xophz_discord_profile', true ),
					(string) get_user_meta( $user_id, 'google_oauth_id', true ),
					time()
				);
				break;
			case 'stats':
				$placement['claims'] = Xophz_Compass_Event_Horizon_Profile_Rules::stat_claims( self::xp_stats( $user_id ), $host );
				break;
			case 'milestones':
				$placement['claims'] = self::milestone_claims( $user_id, $host );
				break;
			case 'links':
				$placement['claims'] = self::link_claims( (array) ( $placement['data']['links'] ?? array() ) );
				break;
		}

		return $placement;
	}

	private static function delta( int $user_id ): array {
		$delta = get_user_meta( $user_id, self::META_DELTA, true );
		return is_array( $delta ) ? $delta : array();
	}

	private static function about_data( int $user_id ): array {
		$data = array();
		$keys = array(
			'mission'  => 'youmeos_mission_statement',
			'stance'   => 'youmeos_nexos_statement',
			'emission' => 'youmeos_noosphere_statement',
		);
		foreach ( $keys as $field => $meta_key ) {
			$value = get_user_meta( $user_id, $meta_key, true );
			if ( ! empty( $value ) ) {
				$data[ $field ] = $value;
			}
		}
		return $data;
	}

	private static function xp_stats( int $user_id ): array {
		$has_xp = class_exists( 'Xophz_Compass_Xp_Players' ) && method_exists( 'Xophz_Compass_Xp_Players', 'get_user_stats' );
		return $has_xp ? (array) Xophz_Compass_Xp_Players::get_user_stats( $user_id ) : array();
	}

	private static function milestone_claims( int $user_id, string $host ): array {
		$unlocked = json_decode( (string) get_user_meta( $user_id, '_xp_unlocked_badges', true ), true );
		if ( ! is_array( $unlocked ) || empty( $unlocked ) ) {
			return array();
		}

		$claims = array();
		foreach ( array_map( 'intval', $unlocked ) as $badge_id ) {
			$badge = get_post( $badge_id );
			$is_badge = $badge && 'xp_badge' === $badge->post_type && 'publish' === $badge->post_status;
			if ( ! $is_badge ) {
				continue;
			}
			$claims[] = array(
				'id'    => 'badge-' . $badge_id,
				'label' => $badge->post_title,
				'trust' => array(
					'level'  => 'verified',
					'method' => 'issuer',
					'by'     => array( $host ),
				),
			);
		}
		return $claims;
	}

	private static function link_claims( array $links ): array {
		$claims = array();
		foreach ( $links as $link ) {
			$url = esc_url_raw( (string) ( $link['url'] ?? '' ) );
			if ( '' === $url ) {
				continue;
			}
			$platform = sanitize_key( (string) ( $link['platform'] ?? 'web' ) );
			$label    = sanitize_text_field( (string) ( $link['label'] ?? '' ) );
			$claims[] = array(
				'id'     => 'link-' . substr( md5( Xophz_Compass_Event_Horizon_Profile_Rules::normalize_url( $url ) ), 0, 10 ),
				'label'  => '' !== $label ? $label : $platform,
				'detail' => $platform,
				'url'    => $url,
				'trust'  => array( 'level' => 'claimed' ),
			);
		}
		return $claims;
	}

	private static function has_content( array $section ): bool {
		return ! empty( $section['claims'] ) || ! empty( $section['data'] ) || 'passport' === $section['type'];
	}

	/**
	 * Placement data is free-form per type; keep only the shapes the types use.
	 */
	private static function sanitize_document_data( array $placements ): array {
		foreach ( $placements as $index => $placement ) {
			$type = $placement['type'];
			$data = (array) ( $placement['data'] ?? array() );
			unset( $placements[ $index ]['data'] );

			if ( 'links' === $type ) {
				$placements[ $index ]['data'] = array( 'links' => self::sanitize_links( (array) ( $data['links'] ?? array() ) ) );
			} elseif ( 'highlights' === $type ) {
				$refs                         = array_values( array_filter( (array) ( $data['refs'] ?? array() ), 'is_string' ) );
				$placements[ $index ]['data'] = array( 'refs' => array_slice( array_map( 'sanitize_text_field', $refs ), 0, Xophz_Compass_Event_Horizon_Profile_Rules::MAX_HIGHLIGHTS ) );
			}
		}
		return $placements;
	}

	private static function sanitize_links( array $links ): array {
		$clean = array();
		foreach ( $links as $link ) {
			$url = esc_url_raw( (string) ( $link['url'] ?? '' ) );
			if ( '' === $url ) {
				continue;
			}
			$entry = array(
				'platform' => sanitize_key( (string) ( $link['platform'] ?? 'web' ) ),
				'url'      => $url,
			);
			$label = sanitize_text_field( (string) ( $link['label'] ?? '' ) );
			if ( '' !== $label ) {
				$entry['label'] = $label;
			}
			$clean[] = $entry;
		}
		return $clean;
	}

	/**
	 * Delta Evolutions items: legacy plain strings stay strings; arrays keep
	 * title, issuer and detail only, as plain text.
	 */
	public static function sanitize_delta_list( array $items ): array {
		$clean = array();
		foreach ( $items as $item ) {
			if ( is_string( $item ) ) {
				$text = sanitize_text_field( $item );
				if ( '' !== $text ) {
					$clean[] = $text;
				}
				continue;
			}
			if ( ! is_array( $item ) ) {
				continue;
			}
			$entry = array( 'title' => sanitize_text_field( (string) ( $item['title'] ?? $item['label'] ?? '' ) ) );
			if ( '' === $entry['title'] ) {
				continue;
			}
			foreach ( array( 'issuer', 'detail' ) as $field ) {
				$value = sanitize_text_field( (string) ( $item[ $field ] ?? '' ) );
				if ( '' !== $value ) {
					$entry[ $field ] = $value;
				}
			}
			$clean[] = $entry;
		}
		return $clean;
	}

	private static function link_count( array $placements ): int {
		$count = 0;
		foreach ( $placements as $placement ) {
			if ( 'links' === $placement['type'] ) {
				$count += count( (array) ( $placement['data']['links'] ?? array() ) );
			}
		}
		return $count;
	}

	/**
	 * Merges browser-only data into the server copies. Never overwrites.
	 */
	private static function migrate( int $user_id, array $migrate ): void {
		$added = false;

		$local_links = self::sanitize_links( (array) ( $migrate['links'] ?? array() ) );
		if ( $local_links ) {
			$before     = self::placements( $user_id );
			$placements = Xophz_Compass_Event_Horizon_Profile_Rules::with_links_placement( $before, $local_links, self::default_visibility( $user_id ) );
			$added      = $added || self::link_count( $placements ) > self::link_count( $before );
			update_user_meta( $user_id, self::META_SECTIONS, self::sanitize_document_data( $placements ) );
		}

		$local_credentials = array();
		foreach ( (array) ( $migrate['credentials'] ?? array() ) as $item ) {
			$label = sanitize_text_field( (string) ( $item['label'] ?? '' ) );
			if ( '' === $label ) {
				continue;
			}
			$local_credentials[] = array(
				'label'  => $label,
				'issuer' => sanitize_text_field( (string) ( $item['issuer'] ?? '' ) ),
				'detail' => sanitize_text_field( (string) ( $item['detail'] ?? '' ) ),
			);
		}
		if ( $local_credentials ) {
			$delta  = self::delta( $user_id );
			$server = (array) ( $delta['credentials'] ?? array() );
			$merged = Xophz_Compass_Event_Horizon_Profile_Rules::merge_credentials( $server, $local_credentials );
			$added  = $added || count( $merged ) > count( $server );
			$delta['credentials'] = $merged;
			foreach ( self::DELTA_TYPES as $type ) {
				$delta[ $type ] = $delta[ $type ] ?? array();
			}
			update_user_meta( $user_id, self::META_DELTA, $delta );
		}

		update_user_meta( $user_id, self::META_MIGRATED, time() );
		if ( $added ) {
			update_user_meta( $user_id, self::META_NOTICE_PENDING, 1 );
		}
	}
}
