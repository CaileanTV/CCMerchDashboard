<?php
/**
 * State-changing request of the "Product designer" settings section.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Admin;

use MerchBoard\Core\Database\DatabaseException;
use MerchBoard\Core\Logging\Logger;
use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\DesignerSettings;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoAccount;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseAccount;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseApi;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseException;
use MerchBoard\Modules\ProductDesigner\Providers\PodbasePrint;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseSpecs;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyAccount;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiAccount;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiRegions;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulToken;
use MerchBoard\Modules\ProductDesigner\ThreadPacks;

defined( 'ABSPATH' ) || exit;

/**
 * Saves the product designer's switches (ADR-080–082). Order of checks:
 * capability `merchboard_manage_designer` → nonce → input (three
 * checkboxes) → DesignerSettings (checks the capability again, audits).
 * Post/Redirect/Get to the settings screen with a whitelisted outcome code.
 */
final class DesignerSettingsActions {

	/**
	 * The admin-post action and nonce action.
	 */
	public const SAVE_ACTION = 'merchboard_save_designer_settings';

	/**
	 * The admin-post action and nonce action of an embroidery pack.
	 */
	public const PACK_ACTION = 'merchboard_save_thread_pack';

	/**
	 * "Test the connection" to Podbase (ADR-147): one `GET /catalog`.
	 */
	public const PODBASE_TEST_ACTION = 'merchboard_test_podbase';

	/**
	 * "Update print sizes" for Podbase (ADR-148): an uploaded CSV export.
	 */
	public const PODBASE_SPECS_ACTION = 'merchboard_podbase_specs';

	/**
	 * The logo on Podbase's Tough and Snap cases (step 85.6): a PNG, or none.
	 */
	public const PODBASE_LOGO_ACTION = 'merchboard_podbase_logo';

	/**
	 * Query argument: outcome code after a redirect.
	 */
	public const RESULT_ARG = 'merchboard_designer_result';

	/**
	 * Constructor.
	 *
	 * @param DesignerSettings     $settings Switches.
	 * @param Logger               $logger   Technical log.
	 * @param PrintfulToken|null   $token  The Printful token (step 30.12).
	 * @param GelatoAccount|null   $gelato The Gelato key and store (step 30.13).
	 * @param ThreadPacks|null     $packs  The embroidery packs.
	 * @param ProdigiAccount|null  $prodigi The Prodigi key (ADR-084).
	 * @param PrintifyAccount|null $printify The Printify token (ADR-087).
	 * @param PodbaseAccount|null  $podbase  The Podbase key (ADR-147).
	 * @param PodbaseApi|null      $podbase_api Podbase's catalog, for "Test the connection".
	 * @param PodbasePrint|null    $podbase_print The logo on Podbase's Tough and Snap cases (step 85.6).
	 */
	public function __construct( private DesignerSettings $settings, private Logger $logger, private ?PrintfulToken $token = null, private ?GelatoAccount $gelato = null, private ?ThreadPacks $packs = null, private ?ProdigiAccount $prodigi = null, private ?PrintifyAccount $printify = null, private ?PodbaseAccount $podbase = null, private ?PodbaseApi $podbase_api = null, private ?PodbasePrint $podbase_print = null ) {
	}

	/**
	 * URL of a tab with an outcome code.
	 *
	 * @param string $result Outcome code.
	 * @param string $tab    The tab.
	 */
	public static function url( string $result, string $tab = DesignerMenu::SETTINGS ): string {
		return DesignerMenu::url( $tab, array( self::RESULT_ARG => $result ) );
	}

	/**
	 * Registers the admin-post handler.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save_request' ) );
		add_action( 'admin_post_' . self::PACK_ACTION, array( $this, 'handle_pack_request' ) );
		add_action( 'admin_post_' . self::PODBASE_TEST_ACTION, array( $this, 'handle_podbase_test_request' ) );
		add_action( 'admin_post_' . self::PODBASE_SPECS_ACTION, array( $this, 'handle_podbase_specs_request' ) );
		add_action( 'admin_post_' . self::PODBASE_LOGO_ACTION, array( $this, 'handle_podbase_logo_request' ) );
	}

	/**
	 * WordPress entry point of an embroidery pack.
	 */
	public function handle_pack_request(): void {
		// The nonce is verified in save_pack() before any input is used.
		wp_safe_redirect( $this->save_pack( wp_unslash( $_POST ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified and the fields validated in save_pack() and ThreadPacks.
		exit;
	}

	/**
	 * Saves or deletes an embroidery pack.
	 *
	 * @param array<mixed> $input Unslashed request data.
	 * @return string Redirect URL.
	 */
	public function save_pack( array $input ): string {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the product designer.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		$text = static fn( string $key ): string => is_string( $input[ $key ] ?? null ) ? $input[ $key ] : '';

		if ( 1 !== wp_verify_nonce( $text( '_wpnonce' ), self::PACK_ACTION ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please try again.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		if ( null === $this->packs ) {
			return self::url( 'error', DesignerMenu::PACKS );
		}

		$rows = array();

		foreach ( is_array( $input['threads'] ?? null ) ? $input['threads'] : array() as $row ) {
			if ( is_array( $row ) ) {
				$rows[] = array(
					'code'   => is_string( $row['code'] ?? null ) ? $row['code'] : '',
					'name'   => is_string( $row['name'] ?? null ) ? $row['name'] : '',
					'hex'    => is_string( $row['hex'] ?? null ) ? $row['hex'] : '',
					'remove' => '1' === ( $row['remove'] ?? '' ),
				);
			}
		}

		try {
			if ( 'delete' === $text( 'do' ) ) {
				$this->packs->delete( $text( 'pack_id' ) );

				return self::url( 'pack_deleted', DesignerMenu::PACKS );
			}

			return self::url( $this->packs->save( $text( 'pack_id' ), $text( 'pack_name' ), $text( 'pack_max' ), $rows ) ? 'saved' : 'no_changes', DesignerMenu::PACKS );
		} catch ( DesignerException $e ) {
			return self::url( $e->reason(), DesignerMenu::PACKS );
		} catch ( DatabaseException $e ) {
			$this->logger->error( 'Saving an embroidery pack failed.', $e->context() );

			return self::url( 'error', DesignerMenu::PACKS );
		}
	}

	/**
	 * WordPress entry point.
	 */
	public function handle_save_request(): void {
		// The nonce is verified in save() before any input is used.
		wp_safe_redirect( $this->save( wp_unslash( $_POST ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified and the fields read as flags in save().
		exit;
	}

	/**
	 * Processes the form.
	 *
	 * @param array<mixed> $input Unslashed request data.
	 * @return string Redirect URL.
	 */
	public function save( array $input ): string {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the product designer.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		$nonce = is_scalar( $input['_wpnonce'] ?? null ) ? (string) $input['_wpnonce'] : '';

		if ( 1 !== wp_verify_nonce( $nonce, self::SAVE_ACTION ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please try again.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		$values = array();

		foreach ( DesignerSettings::SWITCHES as $key ) {
			$values[ $key ] = '1' === ( is_scalar( $input[ $key ] ?? null ) ? (string) $input[ $key ] : '' );
		}

		$token  = is_string( $input['printful_token'] ?? null ) ? trim( $input['printful_token'] ) : '';
		$remove = '1' === ( is_scalar( $input['printful_token_remove'] ?? null ) ? (string) $input['printful_token_remove'] : '' );
		$key    = is_string( $input['gelato_key'] ?? null ) ? $input['gelato_key'] : '';
		$store  = is_string( $input['gelato_store'] ?? null ) ? $input['gelato_store'] : '';
		$drop   = '1' === ( is_scalar( $input['gelato_key_remove'] ?? null ) ? (string) $input['gelato_key_remove'] : '' );
		$pkey   = is_string( $input['prodigi_key'] ?? null ) ? $input['prodigi_key'] : '';
		$pdrop  = '1' === ( is_scalar( $input['prodigi_key_remove'] ?? null ) ? (string) $input['prodigi_key_remove'] : '' );
		$ptoken = is_string( $input['printify_key'] ?? null ) ? $input['printify_key'] : '';
		$pclear = '1' === ( is_scalar( $input['printify_key_remove'] ?? null ) ? (string) $input['printify_key_remove'] : '' );
		$pshop  = is_string( $input['printify_shop'] ?? null ) ? $input['printify_shop'] : null;
		$bkey   = is_string( $input['podbase_key'] ?? null ) ? $input['podbase_key'] : '';
		$bdrop  = '1' === ( is_scalar( $input['podbase_key_remove'] ?? null ) ? (string) $input['podbase_key_remove'] : '' );
		// A form without the field (an older page) keeps the dpi.
		$bdpi = is_string( $input[ Settings::PODBASE_FULL_DPI ] ?? null ) ? trim( $input[ Settings::PODBASE_FULL_DPI ] ) : null;
		// Phase 71: a form without the field (an older page) keeps the rules.
		$rules = is_string( $input['weight_rules'] ?? null ) ? $input['weight_rules'] : null;

		// Step 79.3 (ADR-139): a form without the field (an older page) keeps Prodigi's production locations.
		$regions = isset( $input['prodigi_region_mode'] ) ? ( $input['prodigi_regions'] ?? array() ) : null;

		// Refused rules or no production location change nothing, not even the switches.
		try {
			if ( null !== $rules ) {
				DesignerSettings::check_weight_rules( $rules );
			}

			if ( null !== $regions ) {
				ProdigiRegions::chosen( $regions );
			}

			if ( null !== $bdpi ) {
				DesignerSettings::check_podbase_dpi( $bdpi );
			}
		} catch ( DesignerException $e ) {
			return self::url( $e->reason() );
		}

		// The keys first: a refused key changes nothing, not even the switches (review 30.15).
		try {
			$changed = array();

			if ( null !== $this->token && '' !== $token ) {
				$this->token->set( $token );
				$changed[] = 'printful_token';
			} elseif ( null !== $this->token && $remove ) {
				$this->token->clear();
				$changed[] = 'printful_token';
			}

			if ( null !== $this->gelato && $this->gelato->set( $key, $store ) ) {
				$changed[] = 'gelato';
			}

			if ( null !== $this->gelato && $drop && '' === trim( $key ) ) {
				$this->gelato->clear();
				$changed[] = 'gelato_key';
			}

			if ( null !== $this->printify && $this->printify->set( $ptoken ) ) {
				$changed[] = 'printify_key';
			} elseif ( null !== $this->printify && $pclear ) {
				$this->printify->clear();
				$changed[] = 'printify_key';
			}

			// A form without the field (an older page) keeps the shop.
			if ( null !== $this->printify && null !== $pshop && $this->printify->set_shop( $pshop ) ) {
				$changed[] = 'printify_shop';
			}

			if ( null !== $this->prodigi && $this->prodigi->set( $pkey ) ) {
				$changed[] = 'prodigi_key';
			} elseif ( null !== $this->prodigi && $pdrop ) {
				$this->prodigi->clear();
				$changed[] = 'prodigi_key';
			}

			if ( null !== $this->podbase && $this->podbase->set( $bkey ) ) {
				$changed[] = 'podbase_key';
			} elseif ( null !== $this->podbase && $bdrop ) {
				$this->podbase->clear();
				$changed[] = 'podbase_key';
			}

			$changed = array_merge( $changed, $this->settings->save( $values ) );

			if ( null !== $bdpi && $this->settings->save_podbase_dpi( $bdpi ) ) {
				$changed[] = Settings::PODBASE_FULL_DPI;
			}

			if ( null !== $rules && $this->settings->save_weight_rules( $rules ) ) {
				$changed[] = 'weight_rules';
			}

			if ( null !== $regions && $this->settings->save_prodigi_regions( $regions, $input['prodigi_region_mode'] ) ) {
				$changed[] = 'prodigi_regions';
			}
		} catch ( DesignerException $e ) {
			return self::url( $e->reason() );
		} catch ( DatabaseException $e ) {
			$this->logger->error( 'Saving the product designer settings failed.', $e->context() );

			return self::url( 'error' );
		}

		return self::url( array() === $changed ? 'no_changes' : 'saved' );
	}

	/**
	 * Handles "Test the connection" to Podbase.
	 */
	public function handle_podbase_test_request(): void {
		// The nonce is verified in test_podbase() before anything is called.
		wp_safe_redirect( $this->test_podbase( wp_unslash( $_POST ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in test_podbase(); no other field is read.
		exit;
	}

	/**
	 * "Test the connection" to Podbase (ADR-147): asks for the catalog
	 * without the cache. Nothing is stored except the cached catalog.
	 *
	 * @param array<mixed> $input Form input.
	 * @return string Where to go: the settings with the outcome.
	 */
	public function test_podbase( array $input ): string {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the product designer.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		$nonce = is_scalar( $input['_wpnonce'] ?? null ) ? (string) $input['_wpnonce'] : '';

		if ( 1 !== wp_verify_nonce( $nonce, self::PODBASE_TEST_ACTION ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please try again.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		if ( null === $this->podbase_api ) {
			return self::url( 'error' );
		}

		try {
			$products = $this->podbase_api->catalog( true );
		} catch ( PodbaseException $e ) {
			$this->logger->warning(
				'The Podbase connection test failed.',
				array(
					'reason' => $e->reason(),
					'call'   => $e->call,
					'detail' => $e->detail,
				)
			);

			return self::url( $e->reason() );
		}

		return DesignerMenu::url(
			DesignerMenu::SETTINGS,
			array(
				self::RESULT_ARG => 'podbase_ok',
				'podbase_count'  => (string) count( $products ),
			)
		);
	}

	/**
	 * Handles the logo on Podbase's cases.
	 */
	public function handle_podbase_logo_request(): void {
		// The nonce is verified in podbase_logo() before the file is read.
		wp_safe_redirect( $this->podbase_logo( wp_unslash( $_POST ), $_FILES['podbase_logo'] ?? null ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Nonce verified in podbase_logo(); the upload is checked as a PNG there.
		exit;
	}

	/**
	 * The logo on Podbase's Tough and Snap cases (step 85.6): a PNG stored,
	 * replaced or removed. Off until one is stored.
	 *
	 * @param array<mixed> $input Form input.
	 * @param mixed        $file  The upload (`$_FILES['podbase_logo']`).
	 * @return string Where to go: the settings with the outcome.
	 */
	public function podbase_logo( array $input, mixed $file ): string {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the product designer.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		$nonce = is_scalar( $input['_wpnonce'] ?? null ) ? (string) $input['_wpnonce'] : '';

		if ( 1 !== wp_verify_nonce( $nonce, self::PODBASE_LOGO_ACTION ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please try again.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		if ( null === $this->podbase_print ) {
			return self::url( 'no_changes' );
		}

		try {
			if ( '1' === ( is_scalar( $input['podbase_logo_remove'] ?? null ) ? (string) $input['podbase_logo_remove'] : '' ) ) {
				return self::url( $this->podbase_print->set_logo( null ) ? 'podbase_logo_removed' : 'no_changes' );
			}

			if ( ! is_array( $file ) || UPLOAD_ERR_NO_FILE === ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
				return self::url( 'no_changes' );
			}

			$this->podbase_print->set_logo( $file );
		} catch ( DesignerException $e ) {
			return self::url( $e->reason() );
		}

		return self::url( 'podbase_logo_saved' );
	}

	/**
	 * Handles "Update print sizes" for Podbase.
	 */
	public function handle_podbase_specs_request(): void {
		// The nonce is verified in podbase_specs() before the file is read.
		wp_safe_redirect( $this->podbase_specs( wp_unslash( $_POST ), $_FILES['podbase_specs'] ?? null ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Nonce verified in podbase_specs(); the upload is read from its temporary file and checked there.
		exit;
	}

	/**
	 * "Update print sizes" for Podbase (ADR-148): a CSV export of the sheet
	 * (at most 1 MB) replaces the plugin's own rows; "Use the plugin's own"
	 * goes back. The plugin never fetches the sheet itself (ADR-016).
	 *
	 * @param array<mixed> $input Form input.
	 * @param mixed        $file  The upload (`$_FILES['podbase_specs']`).
	 * @return string Where to go: the settings with the outcome.
	 */
	public function podbase_specs( array $input, mixed $file ): string {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the product designer.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		$nonce = is_scalar( $input['_wpnonce'] ?? null ) ? (string) $input['_wpnonce'] : '';

		if ( 1 !== wp_verify_nonce( $nonce, self::PODBASE_SPECS_ACTION ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please try again.', 'merchboard' ), '', array( 'response' => 403 ) );
		}

		try {
			if ( '1' === ( is_scalar( $input['podbase_specs_own'] ?? null ) ? (string) $input['podbase_specs_own'] : '' ) ) {
				return self::url( $this->settings->save_podbase_specs( null ) ? 'podbase_specs_own' : 'no_changes' );
			}

			$path = is_array( $file ) && UPLOAD_ERR_OK === ( $file['error'] ?? null ) && is_string( $file['tmp_name'] ?? null ) ? $file['tmp_name'] : '';
			$name = is_array( $file ) && is_string( $file['name'] ?? null ) ? $file['name'] : '';
			$size = '' !== $path && is_uploaded_file( $path ) ? (int) filesize( $path ) : 0;

			if ( $size < 1 || $size > PodbaseSpecs::MAX_CSV_BYTES || ! str_ends_with( strtolower( $name ), '.csv' ) ) {
				return self::url( DesignerException::PODBASE_SPECS );
			}

			$csv = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The uploaded temporary file, checked above.

			$this->settings->save_podbase_specs( PodbaseSpecs::csv_rows( false === $csv ? '' : $csv ) );
		} catch ( DesignerException $e ) {
			return self::url( $e->reason() );
		} catch ( DatabaseException $e ) {
			$this->logger->error( 'Saving Podbase\'s print sizes failed.', $e->context() );

			return self::url( 'error' );
		}

		return self::url( 'podbase_specs_saved' );
	}
}
