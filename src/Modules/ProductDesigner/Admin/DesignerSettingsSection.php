<?php
/**
 * The settings and embroidery packs of the product designer.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner\Admin;

use MerchBoard\Core\Security\Capabilities;
use MerchBoard\Core\Settings\Settings;
use MerchBoard\Modules\ProductDesigner\DesignerException;
use MerchBoard\Modules\ProductDesigner\Providers\GelatoAccount;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseAccount;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseException;
use MerchBoard\Modules\ProductDesigner\Providers\PodbasePrint;
use MerchBoard\Modules\ProductDesigner\Providers\PodbaseSpecs;
use MerchBoard\Modules\ProductDesigner\Providers\PrintifyAccount;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiAccount;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiRegions;
use MerchBoard\Modules\ProductDesigner\Providers\ProdigiScenes;
use MerchBoard\Modules\ProductDesigner\Providers\PrintfulToken;
use MerchBoard\Modules\ProductDesigner\ThreadPacks;

defined( 'ABSPATH' ) || exit;

/**
 * The kill switches of the product designer (ADR-080), Printful (ADR-081)
 * and Gelato (ADR-082), and the embroidery packs, as tabs of the designer's
 * page (DesignerMenu) for users with `merchboard_manage_designer`. All
 * switches are off by default. Read-only rendering with its own form, nonce and
 * notices; every change goes through DesignerSettingsActions. Everything is
 * escaped at output.
 */
final class DesignerSettingsSection {

	/**
	 * Constructor.
	 *
	 * @param PrintfulToken|null   $token  The Printful token (step 30.12).
	 * @param GelatoAccount|null   $gelato The Gelato key and store (step 30.13).
	 * @param ProdigiAccount|null  $prodigi The Prodigi key (ADR-084).
	 * @param PrintifyAccount|null $printify The Printify token (ADR-087).
	 * @param PodbaseAccount|null  $podbase  The Podbase key (ADR-147).
	 */
	public function __construct( private ?PrintfulToken $token = null, private ?GelatoAccount $gelato = null, private ?ProdigiAccount $prodigi = null, private ?PrintifyAccount $printify = null, private ?PodbaseAccount $podbase = null ) {
	}

	/**
	 * Message and type for an outcome code; null for unknown codes.
	 *
	 * @param string $code Outcome code.
	 * @return array{0: string, 1: string}|null [message, 'success'|'info'|'error']
	 */
	public static function result_message( string $code ): ?array {
		return match ( $code ) {
			'saved'                           => array( __( 'The product designer settings were saved.', 'merchboard' ), 'success' ),
			'no_changes'                      => array( __( 'No changes were made to the product designer settings.', 'merchboard' ), 'info' ),
			DesignerException::NOT_AUTHORIZED => array( __( 'You are not allowed to change these settings.', 'merchboard' ), 'error' ),
			DesignerException::PRINTFUL_TOKEN => array( __( 'The Printful token was not saved: use the token as Printful shows it (letters, digits, - and _).', 'merchboard' ), 'error' ),
			DesignerException::GELATO_ACCOUNT => array( __( 'The Gelato settings were not saved: use the API key as Gelato shows it and the store id from the store\'s address (a UUID).', 'merchboard' ), 'error' ),
			DesignerException::PRODIGI_REGIONS => array( __( 'Nothing was saved: choose at least one production location for Prodigi.', 'merchboard' ), 'error' ),
			DesignerException::PRODIGI_KEY    => array( __( 'The Prodigi key was not saved: paste the API key as Prodigi\'s dashboard shows it (a sandbox key with sandbox_ before it).', 'merchboard' ), 'error' ),
			DesignerException::PRINTIFY_KEY   => array( __( 'The Printify token was not saved: paste the whole access token as Printify shows it.', 'merchboard' ), 'error' ),
			DesignerException::PODBASE_KEY    => array( __( 'The Podbase key was not saved: paste the API key as Podbase shows it.', 'merchboard' ), 'error' ),
			DesignerException::PODBASE_DPI    => array( __( 'Nothing was saved: the dpi of Podbase\'s full-area files must be a whole number from 150 to 1200.', 'merchboard' ), 'error' ),
			DesignerException::PODBASE_SPECS  => array( __( 'The print sizes were not saved: upload the sheet as a CSV file of at most 1 MB with the columns Product, Model, Variant ID, SKU, Design file type and Print file dimensions.', 'merchboard' ), 'error' ),
			'podbase_specs_saved'             => array( __( 'Podbase\'s print sizes were updated. Base products get them at their next import.', 'merchboard' ), 'success' ),
			'podbase_logo_saved'              => array( __( 'The logo was saved. Print files of Tough and Snap cases get it from now on.', 'merchboard' ), 'success' ),
			'podbase_logo_removed'            => array( __( 'The logo was removed. Print files of Tough and Snap cases are sent without it.', 'merchboard' ), 'success' ),
			'podbase_specs_own'               => array( __( 'The print sizes that came with the plugin are used again.', 'merchboard' ), 'success' ),
			'podbase_ok'                      => array( __( 'Podbase answered: the connection works.', 'merchboard' ), 'success' ),
			PodbaseException::NOT_CONFIGURED  => array( __( 'Podbase was not asked: switch Podbase on and store a key first.', 'merchboard' ), 'error' ),
			PodbaseException::UNAUTHORIZED    => array( __( 'Podbase refused the key. Check it in Podbase and paste it again.', 'merchboard' ), 'error' ),
			PodbaseException::RATE_LIMITED    => array( __( 'Podbase is busy (more than 100 calls a minute). Try again in a minute.', 'merchboard' ), 'error' ),
			PodbaseException::FAILED          => array( __( 'Podbase did not answer as expected. The technical log has the details.', 'merchboard' ), 'error' ),
			PodbaseException::INVALID         => array( __( 'Podbase answered, but with no products we can read. The technical log has the details.', 'merchboard' ), 'error' ),
			DesignerException::PRINTIFY_SHOP  => array( __( 'The Printify shop was not saved: use the digits of the shop\'s id from its address in Printify.', 'merchboard' ), 'error' ),
			DesignerException::THREAD_PACK    => array( __( 'The embroidery pack was not saved: it needs a name and at least one thread, each thread a unique code, a name and a colour, and a limit between 1 and the number of threads.', 'merchboard' ), 'error' ),
			DesignerException::WEIGHT_RULES   => array( __( 'Nothing was saved: each line of the weight rules must be words separated by | followed by = and a weight of 0.001–100 kg, e.g. "flaske|bottle = 0.35".', 'merchboard' ), 'error' ),
			DesignerException::THREAD_PACK_IN_USE => array( __( 'A base product uses this embroidery pack, so it cannot be deleted.', 'merchboard' ), 'error' ),
			'pack_deleted'                    => array( __( 'The embroidery pack was deleted.', 'merchboard' ), 'success' ),
			'error'                           => array( __( 'A technical error occurred. The product designer settings were not changed.', 'merchboard' ), 'error' ),
			default                           => null,
		};
	}

	/**
	 * The notice of the last change.
	 */
	private static function render_notice(): void {
		// Read-only outcome code; nothing is changed by this request.
		$code   = isset( $_GET[ DesignerSettingsActions::RESULT_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ DesignerSettingsActions::RESULT_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$notice = self::result_message( $code );

		if ( null !== $notice && 'podbase_ok' === $code ) {
			$count     = isset( $_GET['podbase_count'] ) ? absint( wp_unslash( $_GET['podbase_count'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
			$notice[0] = sprintf(
				/* translators: %d: number of products in Podbase's catalog */
				_n( 'Podbase answered with %d product: the connection works.', 'Podbase answered with %d products: the connection works.', $count, 'merchboard' ),
				$count
			);
		}

		if ( null !== $notice ) {
			printf( '<div class="notice notice-%1$s inline"><p>%2$s</p></div>', esc_attr( $notice[1] ), esc_html( $notice[0] ) );
		}
	}

	/**
	 * Renders the settings.
	 */
	public function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			return;
		}

		$fields = array(
			Settings::DESIGNER_ENABLED => array(
				__( 'Product designer', 'merchboard' ),
				__( 'Creators can design their own products', 'merchboard' ),
				__( 'Off by default. New products and changes always wait for an administrator\'s approval. Products that were not made in the designer are never changed by it.', 'merchboard' ),
				Settings::designer_enabled(),
			),
			Settings::PRINTFUL_ENABLED => array(
				__( 'Printful', 'merchboard' ),
				__( 'Use Printful for base products and mockups', 'merchboard' ),
				__( 'Off by default. Only the catalog and the mockup generator are used; orders are not sent to Printful.', 'merchboard' ),
				Settings::printful_enabled(),
			),
			Settings::GELATO_ENABLED   => array(
				__( 'Gelato', 'merchboard' ),
				__( 'Use Gelato for base products and mockups', 'merchboard' ),
				__( 'Off by default. Only the catalog and mockups from your Gelato templates are used; orders are not sent to Gelato.', 'merchboard' ),
				Settings::gelato_enabled(),
			),
			Settings::GELATO_STITCHED  => array(
				__( 'Gelato embroidery', 'merchboard' ),
				__( 'Get Gelato\'s stitched images of embroidery through draft orders', 'merchboard' ),
				__( 'On by default. A draft order shipping to CCMerch is made, its stitched images are kept as mockups, and the draft is deleted again. A draft is never confirmed, so nothing is produced or paid.', 'merchboard' ),
				Settings::gelato_stitched(),
			),
			Settings::PRODIGI_ENABLED  => array(
				__( 'Prodigi', 'merchboard' ),
				__( 'Use Prodigi for base products and mockups', 'merchboard' ),
				__( 'Off by default. Only the catalogue and mockups are used; orders are not sent to Prodigi.', 'merchboard' ),
				Settings::prodigi_enabled(),
			),
			Settings::PRINTIFY_ENABLED => array(
				__( 'Printify', 'merchboard' ),
				__( 'Use Printify\'s catalog for base products', 'merchboard' ),
				__( 'Off by default. The catalog gives products with their colours, sizes and print areas. With a shop for photos, an import makes a temporary product there for the photos and deletes it again. Nothing is published and no orders are made.', 'merchboard' ),
				Settings::printify_enabled(),
			),
			Settings::PODBASE_ENABLED  => array(
				__( 'Podbase', 'merchboard' ),
				__( 'Use Podbase\'s catalog for base products', 'merchboard' ),
				__( 'Off by default. Only the catalog is read (products and phone models); orders are not sent to Podbase from here. Print sizes, shapes and scenes come with the plugin.', 'merchboard' ),
				Settings::podbase_enabled(),
			),
		);

		self::render_notice();

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( DesignerSettingsActions::SAVE_ACTION ) . '">';
		wp_nonce_field( DesignerSettingsActions::SAVE_ACTION );
		echo '<table class="form-table" role="presentation"><tbody>';

		foreach ( $fields as $key => [ $title, $label, $help, $on ] ) {
			echo '<tr><th scope="row">' . esc_html( $title ) . '</th><td>';
			echo '<label><input type="checkbox" name="' . esc_attr( $key ) . '" value="1"' . checked( $on, true, false ) . '> ' . esc_html( $label ) . '</label>';
			echo '<p class="description">' . esc_html( $help ) . '</p>';
			echo '</td></tr>';
		}

		$configured = null !== $this->token && $this->token->configured();

		echo '<tr><th scope="row"><label for="merchboard-printful-token">' . esc_html__( 'Printful API token', 'merchboard' ) . '</label></th><td>';
		echo '<input type="password" id="merchboard-printful-token" name="printful_token" value="" class="regular-text" autocomplete="off"> ';
		echo '<span>' . esc_html( $configured ? __( 'A token is stored.', 'merchboard' ) : __( 'No token yet.', 'merchboard' ) ) . '</span>';

		if ( $configured ) {
			echo '<br><label><input type="checkbox" name="printful_token_remove" value="1"> ' . esc_html__( 'Remove the stored token', 'merchboard' ) . '</label>';
		}

		echo '<p class="description">' . esc_html__( 'A private token from the Printful Developer Portal with as few scopes as possible (the catalog and the mockup generator need no store access). It is stored encrypted and never shown again; leave the field empty to keep the stored one.', 'merchboard' ) . '</p>';
		echo '<details style="margin-top:8px"><summary>' . esc_html__( 'How to set up Printful', 'merchboard' ) . '</summary><ol>';

		foreach (
			array(
				__( 'Create an account at printful.com and a store of the type "Manual order platform / API" that is not connected to a web shop, so nothing is published or sold through Printful.', 'merchboard' ),
				__( 'In Printful\'s Developer Portal (developers.printful.com), create a private token with access to that one store and as few scopes as possible. Do not choose orders, sync products or webhooks: Merch Dashboard never creates orders or products at Printful.', 'merchboard' ),
				__( 'Paste the token above, switch Printful on and save.', 'merchboard' ),
				__( 'Import catalog products under Merch Dashboard → Product designer → Base products ("Import from Printful"), check them, set the base price and activate them.', 'merchboard' ),
				__( 'Printful fetches print files from a short-lived link on this site, so mockups from Printful only work on a site Printful can reach (not on a local test site).', 'merchboard' ),
			) as $step
		) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}

		echo '</ol></details>';
		echo '</td></tr>';
		$this->render_gelato();
		$this->render_prodigi();
		$this->render_printify();
		$this->render_podbase();
		self::render_weight_rules();
		echo '</tbody></table>';
		submit_button( __( 'Save product designer settings', 'merchboard' ), 'secondary' );
		echo '</form>';
		$this->render_podbase_test();
		$this->render_podbase_specs();
	}

	/**
	 * The embroidery packs: one form per pack and one for a new pack.
	 */
	public function render_packs(): void {
		if ( ! current_user_can( Capabilities::MANAGE_DESIGNER ) ) {
			return;
		}

		self::render_notice();

		echo '<p class="description">' . esc_html__( 'A pack holds the thread colours creators may use and the most of them on one embroidered side. Choose a pack on each embroidered side of a base product. A change counts from the next time a design is saved; products in the shop and sent designs do not change.', 'merchboard' ) . '</p>';

		foreach ( ThreadPacks::all() as $pack ) {
			$this->render_pack( $pack );
		}

		$this->render_pack( null );
	}

	/**
	 * The form of a pack.
	 *
	 * @param array{id: string, name: string, max: int, threads: list<array{code: string, name: string, hex: string}>}|null $pack The pack; null for a new one.
	 */
	private function render_pack( ?array $pack ): void {
		$threads = array_merge( $pack['threads'] ?? array(), array_fill( 0, null === $pack ? 6 : 3, array( 'code' => '', 'name' => '', 'hex' => '#000000' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		/* translators: 1: pack name, 2: number of threads. */
		$title = null === $pack ? __( 'New embroidery pack', 'merchboard' ) : sprintf( __( '%1$s (%2$d threads)', 'merchboard' ), $pack['name'], count( $pack['threads'] ) );

		echo '<details class="card" style="max-width:none;margin-bottom:1em"><summary><strong>' . esc_html( $title ) . '</strong></summary>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( DesignerSettingsActions::PACK_ACTION ) . '"><input type="hidden" name="pack_id" value="' . esc_attr( $pack['id'] ?? '' ) . '">';
		wp_nonce_field( DesignerSettingsActions::PACK_ACTION );
		echo '<p><label>' . esc_html__( 'Name', 'merchboard' ) . ' <input type="text" name="pack_name" maxlength="60" value="' . esc_attr( $pack['name'] ?? '' ) . '"></label> ';
		echo '<label>' . esc_html__( 'Most threads on one side', 'merchboard' ) . ' <input type="number" name="pack_max" min="1" max="' . esc_attr( (string) ThreadPacks::MAX_THREADS ) . '" step="1" style="width:5rem" value="' . esc_attr( (string) ( $pack['max'] ?? 6 ) ) . '"></label></p>';
		echo '<table class="widefat striped" style="max-width:40rem"><thead><tr><th>' . esc_html__( 'Code', 'merchboard' ) . '</th><th>' . esc_html__( 'Name', 'merchboard' ) . '</th><th>' . esc_html__( 'Colour', 'merchboard' ) . '</th><th>' . esc_html__( 'Remove', 'merchboard' ) . '</th></tr></thead><tbody>';

		foreach ( $threads as $index => $thread ) {
			$field = static fn( string $name ): string => 'threads[' . $index . '][' . $name . ']';

			echo '<tr><td><input type="text" maxlength="16" style="width:6rem" name="' . esc_attr( $field( 'code' ) ) . '" value="' . esc_attr( $thread['code'] ) . '"></td>';
			echo '<td><input type="text" maxlength="40" name="' . esc_attr( $field( 'name' ) ) . '" value="' . esc_attr( $thread['name'] ) . '"></td>';
			echo '<td><input type="color" name="' . esc_attr( $field( 'hex' ) ) . '" value="' . esc_attr( $thread['hex'] ) . '"></td>';
			echo '<td>' . ( '' === $thread['code'] ? '' : '<input type="checkbox" name="' . esc_attr( $field( 'remove' ) ) . '" value="1">' ) . '</td></tr>';
		}

		echo '</tbody></table><p><button type="submit" class="button button-secondary">' . esc_html__( 'Save embroidery pack', 'merchboard' ) . '</button>';

		if ( null !== $pack ) {
			echo ' <button type="submit" name="do" value="delete" class="button-link button-link-delete">' . esc_html__( 'Delete embroidery pack', 'merchboard' ) . '</button>';
		}

		echo '</p></form></details>';
	}

	/**
	 * The weight rules of base products (phase 71).
	 */
	private static function render_weight_rules(): void {
		echo '<tr><th scope="row"><label for="merchboard-weight-rules">' . esc_html__( 'Weight rules', 'merchboard' ) . '</label></th><td>';
		echo '<textarea id="merchboard-weight-rules" name="weight_rules" rows="12" class="large-text code" maxlength="' . esc_attr( (string) Settings::DESIGNER_WEIGHT_RULES_MAX_LENGTH ) . '">' . esc_textarea( Settings::designer_weight_rules() ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'The shipping weight a new base product gets from its name, one rule per line: words separated by |, then = and the weight in kg, e.g. "flaske|bottle = 0.35". The first rule with a word in the name wins, so put a precise rule before a wider one. A word counts at the start of a word in the name ("sok" finds "Sokker"); a word of four or more letters also at the end of one ("flaske" finds "Vandflaske"). When the rules are changed, base products without a weight get one from them in the background; a weight already on a base product is never changed by the rules.', 'merchboard' ) . '</p></td></tr>';
	}

	/**
	 * The Printify access token with the setup guide (ADR-087).
	 */
	private function render_printify(): void {
		$stored = null !== $this->printify && $this->printify->configured();

		echo '<tr><th scope="row"><label for="merchboard-printify-key">' . esc_html__( 'Printify access token', 'merchboard' ) . '</label></th><td>';
		echo '<input type="password" id="merchboard-printify-key" name="printify_key" value="" class="regular-text" autocomplete="off"> ';
		echo '<span>' . esc_html( $stored ? __( 'A token is stored.', 'merchboard' ) : __( 'No token yet.', 'merchboard' ) ) . '</span>';

		if ( $stored ) {
			echo '<br><label><input type="checkbox" name="printify_key_remove" value="1"> ' . esc_html__( 'Remove the stored token', 'merchboard' ) . '</label>';
		}

		echo '<p class="description">' . esc_html__( 'A personal access token from Printify (My Profile → Connections) with the scopes catalog.read and print_providers.read, and for photos also products.read, products.write, uploads.read and uploads.write. It is stored encrypted and never shown again; leave the field empty to keep the stored one. A token is valid for one year.', 'merchboard' ) . '</p></td></tr>';

		// ADR-122: the shop for the import's temporary products.
		echo '<tr><th scope="row"><label for="merchboard-printify-shop">' . esc_html__( 'Printify shop for photos', 'merchboard' ) . '</label></th><td>';
		echo '<input type="text" id="merchboard-printify-shop" name="printify_shop" value="' . esc_attr( null !== $this->printify ? $this->printify->shop() : '' ) . '" class="regular-text" inputmode="numeric" pattern="\d{1,12}" autocomplete="off">';
		echo '<p class="description">' . esc_html__( 'The id of an empty shop in Printify, from its address (printify.com/app/store/<id>/…). An import then makes a temporary product there, takes one photo per colour and side and measures the print areas, and deletes the product again; it is never published. Use a shop that is not connected to a store. Without a shop, an import gives white sheets for your own photos.', 'merchboard' ) . '</p></td></tr>';
	}

	/**
	 * The Prodigi API key with the setup guide (ADR-084).
	 */
	private function render_prodigi(): void {
		$stored = null !== $this->prodigi && $this->prodigi->configured();

		echo '<tr><th scope="row"><label for="merchboard-prodigi-key">' . esc_html__( 'Prodigi API key', 'merchboard' ) . '</label></th><td>';
		echo '<input type="password" id="merchboard-prodigi-key" name="prodigi_key" value="" class="regular-text" autocomplete="off"> ';
		echo '<span>' . esc_html( $stored ? __( 'A key is stored.', 'merchboard' ) : __( 'No key yet.', 'merchboard' ) ) . '</span>';

		if ( $stored ) {
			echo '<br><label><input type="checkbox" name="prodigi_key_remove" value="1"> ' . esc_html__( 'Remove the stored key', 'merchboard' ) . '</label>';
		}

		echo '<p class="description">' . esc_html__( 'The API key from Prodigi\'s dashboard. It is stored encrypted and never shown again; leave the field empty to keep the stored one.', 'merchboard' ) . '</p>';
		echo '<details style="margin-top:8px"><summary>' . esc_html__( 'How to set up Prodigi', 'merchboard' ) . '</summary><ol>';

		foreach (
			array(
				__( 'Create an account at prodigi.com and an API key under API settings in its dashboard (dashboard.prodigi.com). Paste it as it is shown; a key from the sandbox dashboard needs sandbox_ before it.', 'merchboard' ),
				__( 'Paste the key above, switch Prodigi on and save.', 'merchboard' ),
				__( 'Import a product under Merch Dashboard → Product designer → Base products. Prodigi\'s catalogue has no photos or colour codes: creators design on a white sheet, and you correct the colours on the base product.', 'merchboard' ),
				__( 'Prodigi fetches print files from a short-lived link on this site, so mockups from Prodigi only work on a site Prodigi can reach (not on a local test site).', 'merchboard' ),
				__( 'This connection has not been tried against Prodigi yet. Test it on the staging site first.', 'merchboard' ),
			) as $step
		) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}

		echo '</ol></details>';
		echo '</td></tr>';

		// Step 79.3 (ADR-139): where Prodigi's variants may be made, by default.
		echo '<tr><th scope="row">' . esc_html__( 'Prodigi production location', 'merchboard' ) . '</th><td>';
		ProdigiRegionPicker::render( 'merchboard-prodigi-regions', ProdigiRegions::options( ProdigiScenes::region_lists() ), Settings::prodigi_regions(), Settings::prodigi_region_mode() );
		echo '<p class="description">' . esc_html__( 'The default of the import list and of new base products. Each base product can have its own choice.', 'merchboard' ) . '</p>';
		echo '</td></tr>';
	}

	/**
	 * The Gelato API key and store id with the setup guide (step 30.13).
	 */
	private function render_gelato(): void {
		$stored = null !== $this->gelato && null !== $this->gelato->key();
		$store  = null === $this->gelato ? null : $this->gelato->store();

		echo '<tr><th scope="row"><label for="merchboard-gelato-key">' . esc_html__( 'Gelato API key', 'merchboard' ) . '</label></th><td>';
		echo '<input type="password" id="merchboard-gelato-key" name="gelato_key" value="" class="regular-text" autocomplete="off"> ';
		echo '<span>' . esc_html( $stored ? __( 'A key is stored.', 'merchboard' ) : __( 'No key yet.', 'merchboard' ) ) . '</span>';

		if ( $stored ) {
			echo '<br><label><input type="checkbox" name="gelato_key_remove" value="1"> ' . esc_html__( 'Remove the stored key', 'merchboard' ) . '</label>';
		}

		echo '<p class="description">' . esc_html__( 'An API key from Gelato\'s dashboard. It is stored encrypted and never shown again; leave the field empty to keep the stored one.', 'merchboard' ) . '</p>';
		echo '<p><label for="merchboard-gelato-store">' . esc_html__( 'Gelato store id', 'merchboard' ) . '</label><br>';
		echo '<input type="text" id="merchboard-gelato-store" name="gelato_store" value="' . esc_attr( (string) $store ) . '" class="regular-text" autocomplete="off" pattern="[0-9a-fA-F-]{36}"></p>';
		echo '<details style="margin-top:8px"><summary>' . esc_html__( 'How to set up Gelato', 'merchboard' ) . '</summary><ol>';

		foreach (
			array(
				__( 'Create an account at gelato.com and a store that is only used through the API and is not connected to a web shop or sales channel, so nothing is published or sold through Gelato. Products made for mockups stay in that store.', 'merchboard' ),
				__( 'Create an API key in Gelato\'s dashboard (Developer → API keys) and copy the store id from the store\'s address.', 'merchboard' ),
				__( 'Paste the key and the store id above, switch Gelato on and save.', 'merchboard' ),
				__( 'In Gelato\'s dashboard, make a template per product: the product, the colours and sizes creators may choose, and one image placeholder per side. Import it under Merch Dashboard → Product designer → Base products ("Import from Gelato") with its template id, check it, set the base price and activate it.', 'merchboard' ),
				__( 'Gelato fetches print files from a short-lived link on this site, so mockups from Gelato only work on a site Gelato can reach (not on a local test site).', 'merchboard' ),
			) as $step
		) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}

		echo '</ol></details>';
		echo '</td></tr>';
	}

	/**
	 * The Podbase key and the dpi of its "Full file area" files (ADR-147, ADR-148).
	 */
	private function render_podbase(): void {
		$stored = null !== $this->podbase && $this->podbase->configured();

		echo '<tr><th scope="row"><label for="merchboard-podbase-key">' . esc_html__( 'Podbase API key', 'merchboard' ) . '</label></th><td>';
		echo '<input type="password" id="merchboard-podbase-key" name="podbase_key" value="" class="regular-text" autocomplete="off"> ';
		echo '<span>' . esc_html( $stored ? __( 'A key is stored.', 'merchboard' ) : __( 'No key yet.', 'merchboard' ) ) . '</span>';

		if ( $stored ) {
			echo '<br><label><input type="checkbox" name="podbase_key_remove" value="1"> ' . esc_html__( 'Remove the stored key', 'merchboard' ) . '</label>';
		}

		echo '<p class="description">' . esc_html__( 'The API key of your Podbase shop\'s API integration. It is stored encrypted and never shown again; leave the field empty to keep the stored one. A Podbase shop has one integration only, so the Lumise addon uses this same key.', 'merchboard' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="merchboard-podbase-dpi">' . esc_html__( 'Podbase full-area dpi', 'merchboard' ) . '</label></th><td>';
		echo '<input type="number" id="merchboard-podbase-dpi" name="' . esc_attr( Settings::PODBASE_FULL_DPI ) . '" value="' . esc_attr( (string) Settings::podbase_full_dpi() ) . '" min="' . esc_attr( (string) Settings::PODBASE_DPI_MIN ) . '" max="' . esc_attr( (string) Settings::PODBASE_DPI_MAX ) . '" step="1" class="small-text"> dpi';
		echo '<p class="description">' . esc_html__( 'The resolution of Podbase\'s "Full file area" print files (Tough, MagSafe, Magnetic and Snap cases: always 2000 × 3400 px). Podbase has not confirmed it; 500 dpi matches a Clear case. It counts from the next import. Cut-out files (Clear cases) are always 300 dpi.', 'merchboard' ) . '</p></td></tr>';
	}

	/**
	 * The logo on Podbase's Tough and Snap cases (step 85.6): off until a PNG
	 * is stored.
	 */
	private function render_podbase_logo(): void {
		$logo = PodbasePrint::logo();

		echo '<h3>' . esc_html__( 'Logo on Tough and Snap cases', 'merchboard' ) . '</h3>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( DesignerSettingsActions::PODBASE_LOGO_ACTION ) . '">';
		wp_nonce_field( DesignerSettingsActions::PODBASE_LOGO_ACTION );
		echo '<p>' . esc_html(
			null === $logo
				? __( 'No logo: the cases are printed with the creator\'s design only.', 'merchboard' )
				/* translators: 1: width in px, 2: height in px. */
				: sprintf( __( 'A logo of %1$d × %2$d px is stored.', 'merchboard' ), $logo['width'], $logo['height'] )
		) . '</p>';
		echo '<p><label>' . esc_html__( 'Logo (PNG with a transparent background)', 'merchboard' ) . ' <input type="file" name="podbase_logo" accept=".png,image/png"></label> ';
		submit_button( null === $logo ? __( 'Save the logo', 'merchboard' ) : __( 'Replace the logo', 'merchboard' ), 'secondary', 'submit', false );
		echo '</p>';

		if ( null !== $logo ) {
			echo '<p><label><input type="checkbox" name="podbase_logo_remove" value="1"> ' . esc_html__( 'Remove the logo', 'merchboard' ) . '</label></p>';
		}

		echo '<p class="description">' . esc_html__( 'Printed on every Tough, MagSafe, Magnetic and Snap case in Podbase\'s "Name / Logo" place: centred, near the bottom of the back, at most 437 × 146 px of the 2000 × 3400 px file, over the creator\'s design. Clear cases never get it. Creators do not see it in the designer.', 'merchboard' ) . '</p>';
		echo '</form>';
	}

	/**
	 * "Test the connection" to Podbase: its own form after the settings.
	 */
	private function render_podbase_test(): void {
		if ( null === $this->podbase || ! $this->podbase->configured() ) {
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( DesignerSettingsActions::PODBASE_TEST_ACTION ) . '">';
		wp_nonce_field( DesignerSettingsActions::PODBASE_TEST_ACTION );
		submit_button( __( 'Test the Podbase connection', 'merchboard' ), 'secondary', 'submit', false );
		echo ' <span class="description">' . esc_html__( 'Reads Podbase\'s catalog once. Save the settings first.', 'merchboard' ) . '</span>';
		echo '</form>';
	}

	/**
	 * Podbase's print sizes: where they come from, "Update print sizes" and
	 * the rows that are not used (ADR-148).
	 */
	private function render_podbase_specs(): void {
		if ( ! Settings::podbase_enabled() ) {
			return;
		}

		[ $date, $uploaded ] = PodbaseSpecs::source();
		$variants            = PodbaseSpecs::variants();
		$cases               = count( array_filter( $variants, static fn( array $spec ): bool => PodbaseSpecs::phone_case( $spec['product'] ) ) );

		echo '<h3>' . esc_html__( 'Podbase print sizes', 'merchboard' ) . '</h3>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: number of variants, 2: number of phone case variants, 3: date of the sheet */
				__( '%1$d variants with a print size, %2$d of them phone cases, from the sheet of %3$s.', 'merchboard' ),
				count( $variants ),
				$cases,
				'' === $date ? '–' : $date
			)
		) . ' ' . esc_html( $uploaded ? __( 'Uploaded by an administrator.', 'merchboard' ) : __( 'They came with the plugin.', 'merchboard' ) ) . '</p>';

		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( DesignerSettingsActions::PODBASE_SPECS_ACTION ) . '">';
		wp_nonce_field( DesignerSettingsActions::PODBASE_SPECS_ACTION );
		echo '<p><label>' . esc_html__( 'Update print sizes', 'merchboard' ) . ' <input type="file" name="podbase_specs" accept=".csv,text/csv"></label> ';
		submit_button( __( 'Upload', 'merchboard' ), 'secondary', 'submit', false );
		echo '</p><p class="description">' . esc_html__( 'Download Podbase\'s sheet of print file sizes as CSV yourself (File → Download → CSV) and upload it here. The plugin never fetches it. Base products get new sizes at their next import.', 'merchboard' ) . '</p>';

		if ( $uploaded ) {
			echo '<p><label><input type="checkbox" name="podbase_specs_own" value="1"> ' . esc_html__( 'Use the print sizes that came with the plugin instead', 'merchboard' ) . '</label></p>';
		}

		echo '</form>';

		$this->render_podbase_logo();

		$unused = PodbaseSpecs::unused();

		if ( array() === $unused ) {
			return;
		}

		$reasons = array(
			PodbaseSpecs::NO_ID    => __( 'No variant id yet', 'merchboard' ),
			PodbaseSpecs::NO_PRINT => __( 'No print file', 'merchboard' ),
			PodbaseSpecs::NO_SIZE  => __( 'The size cannot be read', 'merchboard' ),
		);

		/* translators: %d: number of rows */
		echo '<details><summary>' . esc_html( sprintf( _n( '%d row is not used', '%d rows are not used', count( $unused ), 'merchboard' ), count( $unused ) ) ) . '</summary>';
		echo '<table class="widefat striped" style="max-width:48rem"><thead><tr><th>' . esc_html__( 'Product', 'merchboard' ) . '</th><th>' . esc_html__( 'Model', 'merchboard' ) . '</th><th>' . esc_html__( 'SKU', 'merchboard' ) . '</th><th>' . esc_html__( 'Why', 'merchboard' ) . '</th></tr></thead><tbody>';

		foreach ( $unused as $row ) {
			echo '<tr><td>' . esc_html( $row['product'] ) . '</td><td>' . esc_html( $row['model'] ) . '</td><td>' . esc_html( $row['sku'] ) . '</td><td>' . esc_html( $reasons[ $row['reason'] ] ?? $row['reason'] ) . '</td></tr>';
		}

		echo '</tbody></table></details>';
	}
}
