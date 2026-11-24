<?php
/**
 * Pure rules for the THEOS profile document: visibility, trust and merging.
 *
 * No WordPress calls live here, so the rules run under plain `php -r` in
 * tests/profile-rules.test.mjs. Xophz_Compass_Event_Horizon_Profile does the
 * REST, user meta and joins.
 *
 * @package Xophz_Compass_Event_Horizon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_Event_Horizon_Profile_Rules {

	const SECTION_TABS = array(
		'passport'    => 'overview',
		'about'       => 'overview',
		'highlights'  => 'overview',
		'credentials' => 'credentials',
		'skills'      => 'credentials',
		'references'  => 'credentials',
		'resources'   => 'credentials',
		'links'       => 'links',
		'accounts'    => 'links',
		'stats'       => 'growth',
		'milestones'  => 'growth',
	);

	const VISIBILITY_RANKS = array(
		'public'      => 0,
		'connections' => 1,
		'private'     => 2,
	);

	const VIEW_LIMITS = array(
		'public'      => 0,
		'connections' => 1,
		'owner'       => 2,
	);

	const MAX_HIGHLIGHTS = 5;

	public static function visibility_rank( string $visibility ): int {
		return self::VISIBILITY_RANKS[ $visibility ] ?? 2;
	}

	public static function is_visibility( $value ): bool {
		return is_string( $value ) && isset( self::VISIBILITY_RANKS[ $value ] );
	}

	/**
	 * Keeps only the sections the view may see, then prunes highlight refs to
	 * claims that survived.
	 */
	public static function filter_for_view( array $sections, string $view ): array {
		$limit   = self::VIEW_LIMITS[ $view ] ?? 0;
		$visible = array_values(
			array_filter(
				$sections,
				static function ( $section ) use ( $limit ) {
					return self::visibility_rank( (string) ( $section['visibility'] ?? 'private' ) ) <= $limit;
				}
			)
		);

		foreach ( $visible as $index => $section ) {
			$is_highlights = ( $section['type'] ?? '' ) === 'highlights';
			if ( $is_highlights && isset( $section['data']['refs'] ) && is_array( $section['data']['refs'] ) ) {
				$visible[ $index ]['data']['refs'] = self::prune_highlight_refs( $section['data']['refs'], $visible );
			}
		}

		return $visible;
	}

	/**
	 * Refs look like "<sectionType>:<claimId>". Keeps refs that resolve, at most five.
	 */
	public static function prune_highlight_refs( array $refs, array $sections ): array {
		$known = array();
		foreach ( $sections as $section ) {
			foreach ( (array) ( $section['claims'] ?? array() ) as $claim ) {
				$known[ ( $section['type'] ?? '' ) . ':' . ( $claim['id'] ?? '' ) ] = true;
			}
		}

		$kept = array_values(
			array_filter(
				$refs,
				static function ( $ref ) use ( $known ) {
					return is_string( $ref ) && isset( $known[ $ref ] );
				}
			)
		);

		return array_slice( array_values( array_unique( $kept ) ), 0, self::MAX_HIGHLIGHTS );
	}

	/**
	 * Delta Evolutions items are plain strings (legacy) or arrays with title/label.
	 */
	public static function delta_items_to_claims( array $items, string $type ): array {
		$claims = array();
		foreach ( $items as $item ) {
			$claim = self::delta_item_to_claim( $item, $type );
			if ( null !== $claim ) {
				$claims[] = $claim;
			}
		}
		return $claims;
	}

	private static function delta_item_to_claim( $item, string $type ): ?array {
		$fields = is_array( $item ) ? $item : array( 'title' => $item );
		$label  = trim( (string) ( $fields['title'] ?? $fields['label'] ?? '' ) );
		if ( '' === $label ) {
			return null;
		}

		$issuer = trim( (string) ( $fields['issuer'] ?? '' ) );
		$detail = trim( (string) ( $fields['detail'] ?? '' ) );
		$claim  = array(
			'id'    => $type . '-' . substr( md5( strtolower( $label ) . '|' . strtolower( $issuer ) ), 0, 10 ),
			'label' => $label,
			'trust' => array( 'level' => 'claimed' ),
		);
		if ( '' !== $issuer ) {
			$claim['issuer'] = $issuer;
		}
		if ( '' !== $detail ) {
			$claim['detail'] = $detail;
		}
		return $claim;
	}

	/**
	 * Stats the home site keeps itself: verified by that site, not proven.
	 */
	public static function stat_claims( array $stats, string $host ): array {
		$fields = array(
			'level'    => 'Level',
			'total_xp' => 'XP',
			'total_ap' => 'AP',
			'total_gp' => 'GP',
		);
		$claims = array();
		foreach ( $fields as $key => $label ) {
			$is_recorded = isset( $stats[ $key ] ) && is_numeric( $stats[ $key ] );
			if ( ! $is_recorded ) {
				continue;
			}
			$claims[] = array(
				'id'    => 'stat-' . $key,
				'label' => $label,
				'value' => (int) ( $stats[ $key ] ?? 0 ),
				'trust' => array(
					'level'  => 'verified',
					'method' => 'issuer',
					'by'     => array( $host ),
				),
			);
		}
		return $claims;
	}

	/**
	 * Accounts the server holds an OAuth link for. Never copies tokens or emails.
	 */
	public static function account_claims( $discord_profile, $google_id, int $now ): array {
		$claims = array();

		$has_discord = is_array( $discord_profile ) && ( ! empty( $discord_profile['id'] ) || ! empty( $discord_profile['username'] ) );
		if ( $has_discord ) {
			$claims[] = self::oauth_claim( 'account-discord', (string) ( $discord_profile['username'] ?? 'Discord' ), 'Discord', 'discord', $now );
		}

		$has_google = is_string( $google_id ) && '' !== $google_id;
		if ( $has_google ) {
			$claims[] = self::oauth_claim( 'account-google', 'Google', 'Google account', 'google', $now );
		}

		return $claims;
	}

	private static function oauth_claim( string $id, string $label, string $detail, string $provider, int $now ): array {
		return array(
			'id'     => $id,
			'label'  => $label,
			'detail' => $detail,
			'trust'  => array(
				'level'     => 'verified',
				'method'    => 'oauth',
				'by'        => array( $provider ),
				'checkedAt' => $now * 1000,
			),
		);
	}

	public static function default_placements( string $visibility ): array {
		$visibility = self::is_visibility( $visibility ) ? $visibility : 'public';
		$orders     = array();
		$placements = array();
		foreach ( self::SECTION_TABS as $type => $tab ) {
			$orders[ $tab ] = isset( $orders[ $tab ] ) ? $orders[ $tab ] + 1 : 0;
			$placements[]   = array(
				'id'         => $type,
				'type'       => $type,
				'tab'        => $tab,
				'order'      => $orders[ $tab ],
				'visibility' => $visibility,
				'faces'      => array( 'main' ),
			);
		}
		return $placements;
	}

	/**
	 * Keeps known types and fields only; one placement per id.
	 */
	public static function sanitize_placements( array $raw, string $fallback_visibility ): array {
		$seen       = array();
		$placements = array();
		foreach ( $raw as $item ) {
			$placement = self::sanitize_placement( $item, $fallback_visibility );
			if ( null === $placement || isset( $seen[ $placement['id'] ] ) ) {
				continue;
			}
			$seen[ $placement['id'] ] = true;
			$placements[]             = $placement;
		}
		return $placements;
	}

	private static function sanitize_placement( $item, string $fallback_visibility ): ?array {
		$is_known = is_array( $item ) && isset( $item['id'], $item['type'] ) && is_string( $item['type'] ) && isset( self::SECTION_TABS[ $item['type'] ] );
		if ( ! $is_known ) {
			return null;
		}

		$type      = (string) $item['type'];
		$tab       = (string) ( $item['tab'] ?? '' );
		$faces     = array_values( array_filter( (array) ( $item['faces'] ?? array() ), 'is_string' ) );
		$placement = array(
			'id'         => substr( preg_replace( '/[^a-z0-9_-]/i', '', (string) $item['id'] ), 0, 64 ),
			'type'       => $type,
			'tab'        => in_array( $tab, self::SECTION_TABS, true ) ? $tab : self::SECTION_TABS[ $type ],
			'order'      => (int) ( $item['order'] ?? 0 ),
			'visibility' => self::is_visibility( $item['visibility'] ?? null ) ? $item['visibility'] : $fallback_visibility,
			'faces'      => $faces ? $faces : array( 'main' ),
		);
		if ( isset( $item['title'] ) && is_string( $item['title'] ) && '' !== trim( $item['title'] ) ) {
			$placement['title'] = substr( trim( $item['title'] ), 0, 80 );
		}
		if ( isset( $item['data'] ) && is_array( $item['data'] ) ) {
			$placement['data'] = $item['data'];
		}
		return '' === $placement['id'] ? null : $placement;
	}

	/**
	 * Merges links into the links placement, adding that placement when none is stored,
	 * so migrated links always land somewhere.
	 */
	public static function with_links_placement( array $placements, array $links, string $visibility ): array {
		foreach ( $placements as $index => $placement ) {
			if ( 'links' !== ( $placement['type'] ?? '' ) ) {
				continue;
			}
			$server                               = (array) ( $placement['data']['links'] ?? array() );
			$placements[ $index ]['data']['links'] = self::merge_links( $server, $links );
			return $placements;
		}

		foreach ( self::default_placements( $visibility ) as $default ) {
			if ( 'links' === $default['type'] ) {
				$default['data'] = array( 'links' => self::merge_links( array(), $links ) );
				$placements[]    = $default;
			}
		}
		return $placements;
	}

	public static function normalize_url( string $url ): string {
		$url = strtolower( trim( $url ) );
		$url = preg_replace( '#^[a-z][a-z0-9+.-]*://#', '', $url );
		$url = preg_replace( '#^www\.#', '', $url );
		return rtrim( $url, '/' );
	}

	public static function merge_links( array $server, array $local ): array {
		$known = array();
		foreach ( $server as $link ) {
			$known[ self::normalize_url( (string) ( $link['url'] ?? '' ) ) ] = true;
		}

		$merged = array_values( $server );
		foreach ( $local as $link ) {
			$key = self::normalize_url( (string) ( $link['url'] ?? '' ) );
			if ( '' === $key || isset( $known[ $key ] ) ) {
				continue;
			}
			$known[ $key ] = true;
			$merged[]      = $link;
		}
		return $merged;
	}

	public static function merge_credentials( array $server, array $local ): array {
		$known = array();
		foreach ( $server as $item ) {
			$known[ self::credential_key( $item ) ] = true;
		}

		$merged = array_values( $server );
		foreach ( $local as $item ) {
			$key = self::credential_key( $item );
			if ( '|' === $key || isset( $known[ $key ] ) ) {
				continue;
			}
			$known[ $key ] = true;
			$merged[]      = self::credential_from_local( $item );
		}
		return $merged;
	}

	private static function credential_key( $item ): string {
		$fields = is_array( $item ) ? $item : array( 'title' => $item );
		$label  = strtolower( trim( (string) ( $fields['title'] ?? $fields['label'] ?? '' ) ) );
		$issuer = strtolower( trim( (string) ( $fields['issuer'] ?? '' ) ) );
		return $label . '|' . $issuer;
	}

	private static function credential_from_local( array $item ): array {
		$credential = array( 'title' => trim( (string) ( $item['label'] ?? $item['title'] ?? '' ) ) );
		foreach ( array( 'issuer', 'detail' ) as $field ) {
			$value = trim( (string) ( $item[ $field ] ?? '' ) );
			if ( '' !== $value ) {
				$credential[ $field ] = $value;
			}
		}
		return $credential;
	}
}
