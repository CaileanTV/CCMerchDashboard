<?php
/**
 * A refused product designer operation.
 *
 * @package MerchBoard
 */

declare( strict_types=1 );

namespace MerchBoard\Modules\ProductDesigner;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * A refused operation of the product designer (ADR-080), with a stable
 * reason code for the UI. The message is never shown.
 */
final class DesignerException extends RuntimeException {

	public const NOT_AUTHORIZED = 'not_authorized';

	public const CAMPAIGN_NAME = 'campaign_name';

	public const CAMPAIGN_PERIOD = 'campaign_period';

	public const CAMPAIGN_SCOPE = 'campaign_scope';

	public const CAMPAIGN_CODES = 'campaign_codes';

	public const CAMPAIGN_CREATOR_CODE = 'campaign_creator_code';

	public const CAMPAIGN_RESERVED_CODE = 'campaign_reserved_code';

	public const CAMPAIGN_UNKNOWN = 'campaign_unknown';

	public const CAMPAIGN_IN_USE = 'campaign_in_use';

	public const NOT_DESIGNER_PRODUCT = 'not_designer_product';

	public const PRICES_EXCL_TAX = 'prices_excl_tax';

	public const FILE_MISSING = 'file_missing';

	public const FILE_TOO_LARGE = 'file_too_large';

	public const FILE_TYPE = 'file_type';

	public const BASE_NAME = 'base_name';

	public const BASE_PRICE = 'base_price';

	public const BASE_EXTRA = 'base_extra';

	public const BASE_CATEGORY = 'base_category';

	/**
	 * A product tag of a base product is not a `product_tag` term (ADR-100).
	 */
	public const BASE_TAG = 'base_tag';

	/**
	 * The weight of a base product is not 0.001–100 kg (phase 71).
	 */
	public const BASE_WEIGHT = 'base_weight';

	/**
	 * The third choice of a base product is incomplete (phase 81, ADR-143):
	 * a name, 2–10 values with different names, prices of at least 0 at the
	 * store precision, and sizes the base product has.
	 */
	public const BASE_EXTRA_CHOICE = 'base_extra_choice';

	/**
	 * The third choice would give a product in the shop more variants than
	 * one product can have (phase 81 review, DesignerVariations::MAX).
	 */
	public const BASE_EXTRA_TOO_MANY = 'base_extra_too_many';

	/**
	 * A line of the weight rules is not `word|word = kg` (phase 71).
	 */
	public const WEIGHT_RULES = 'weight_rules';

	/**
	 * The product names cannot be updated: there is no job queue (phase 72).
	 */
	public const NAMES_UNAVAILABLE = 'names_unavailable';

	public const BASE_COLORS = 'base_colors';

	public const BASE_SIZES = 'base_sizes';

	public const BASE_VIEW = 'base_view';

	public const BASE_LAYER_SIZE = 'base_layer_size';

	public const BASE_INCOMPLETE = 'base_incomplete';

	// Phase 80 (ADR-142): an unknown access mode, or too many chosen creators.
	public const BASE_ACCESS = 'base_access';

	public const BASE_UNKNOWN = 'base_unknown';

	public const BASE_IN_USE = 'base_in_use';

	public const CLIPART_NAME = 'clipart_name';

	public const CLIPART_UNKNOWN = 'clipart_unknown';

	/**
	 * A clipart's definition, preview or atlas does not read (ADR-121).
	 */
	public const CLIPART_DEFINITION = 'clipart_definition';

	/**
	 * A clipart's products: "only these" with none chosen (ADR-121).
	 */
	public const CLIPART_BASES = 'clipart_bases';

	public const DESIGNER_DISABLED = 'designer_disabled';

	public const DESIGN_INVALID = 'design_invalid';

	public const DESIGN_CLIPART = 'design_clipart';

	public const DESIGN_UNKNOWN = 'design_unknown';

	public const DESIGN_NOT_DRAFT = 'design_not_draft';

	public const DESIGN_TITLE = 'design_title';

	public const DESIGN_PROFIT = 'design_profit';

	public const DESIGN_OPTIONS = 'design_options';

	/** Phase 78: the chosen colours and sizes make more variations than a product may have (Designs\DesignerVariations::MAX). */
	public const DESIGN_VARIATIONS = 'design_variations';

	/** Phase 74: the design cannot move to that base product (another provider, no embroidered side, nothing to move). */
	public const DESIGN_TRANSFER = 'design_transfer';

	public const UPLOAD_QUOTA = 'upload_quota';

	public const UPLOAD_UNKNOWN = 'upload_unknown';

	public const DESIGN_EMPTY = 'design_empty';

	/** A digitization fee's amount is invalid, or the fee is not charged. */
	public const FEE_INVALID = 'fee_invalid';

	/** With sides per size: a chosen size has no design, or a design lies on a size that is not chosen. */
	public const DESIGN_SIZES = 'design_sizes';

	public const DESIGN_STALE = 'design_stale';

	public const SUBMISSION_FILE = 'submission_file';

	public const SUBMISSION_FILES = 'submission_files';

	public const SUBMISSION_PENDING = 'submission_pending';

	public const NOT_PENDING = 'not_pending';

	public const REVIEW_NOTE = 'review_note';

	public const NOT_LIVE = 'not_live';

	public const BASE_RETIRED = 'base_retired';

	public const PRINTFUL_TOKEN = 'printful_token';

	public const GELATO_ACCOUNT = 'gelato_account';

	public const PRODIGI_KEY = 'prodigi_key';

	/** No place of Prodigi's variants was chosen (ADR-139). */
	public const PRODIGI_REGIONS = 'prodigi_regions';

	/** A Prodigi base product would have no variant in use (step 79.3a). */
	public const PRODIGI_SKUS = 'prodigi_skus';

	/** The Printify token was refused (ADR-087). */
	public const PRINTIFY_KEY = 'printify_key';

	/** The Printify shop was refused (ADR-122). */
	public const PRINTIFY_SHOP = 'printify_shop';

	/** The Podbase key was refused (ADR-147). */
	public const PODBASE_KEY = 'podbase_key';

	/** The dpi of Podbase's "Full file area" files was refused (ADR-148). */
	public const PODBASE_DPI = 'podbase_dpi';

	/** An uploaded CSV of Podbase's print sizes was refused (ADR-148). */
	public const PODBASE_SPECS = 'podbase_specs';

	public const PREVIEW_UNAVAILABLE = 'preview_unavailable';

	public const PREVIEW_BUSY = 'preview_busy';

	public const PREVIEW_FAILED = 'preview_failed';

	/** The creator started PreviewQuota::PER_DAY previews today (ADR-116). */
	public const PREVIEW_QUOTA = 'preview_quota';

	/**
	 * The product is being written to the shop just now (ADR-096): try again.
	 */
	public const DESIGN_BUSY = 'design_busy';

	public const MOCKUPS_PENDING = 'mockups_pending';

	/** The catalog import (review 30.15): no colour, size or side was ticked. */
	public const BASE_PICK = 'base_pick';

	/** The base product is being imported and cannot be changed meanwhile. */
	public const IMPORT_RUNNING = 'import_running';

	/** A render of the provider failed. */
	public const IMPORT_RENDER = 'import_render';

	/** The renders took too long. */
	public const IMPORT_TIMEOUT = 'import_timeout';

	/** No side's marker was found in the renders. */
	public const IMPORT_NO_AREA = 'import_no_area';

	/** The renders gave no pair of photos to compare. */
	public const IMPORT_NO_PHOTOS = 'import_no_photos';

	/** A render could not be read as an image. */
	public const IMPORT_IMAGE = 'import_image';

	/** The server has no GD to measure the renders. */
	public const IMPORT_GD = 'import_gd';

	/** The import could not be queued. */
	public const IMPORT_QUEUE = 'import_queue';

	/** Another product has the same name. */
	public const DESIGN_NAME_TAKEN = 'design_name_taken';

	/** A design is on its way to the shop and cannot be deleted now. */
	public const DESIGN_APPLYING = 'design_applying';

	/** An embroidery pack is unknown or its values are refused. */
	public const THREAD_PACK = 'thread_pack';

	/** An embroidery pack is used by a base product. */
	public const THREAD_PACK_IN_USE = 'thread_pack_in_use';

	/** A print file does not keep to its side's embroidery pack. */
	public const PRINT_THREADS = 'print_threads';

	/** A product wish without its kind of product, or too long (phase 75). */
	public const WISH_PRODUCT_TYPE = 'wish_product_type';

	/** A product wish without a description, or too long. */
	public const WISH_DESCRIPTION = 'wish_description';

	/** A product wish's link is not an https address. */
	public const WISH_LINK = 'wish_link';

	/** The creator sent as many product wishes as a day allows. */
	public const WISH_LIMIT = 'wish_limit';

	/** The product wish does not exist. */
	public const WISH_UNKNOWN = 'wish_unknown';

	/** A product wish's status or note is not valid. */
	public const WISH_STATUS = 'wish_status';

	/** The product wishes are already the same group. */
	public const WISH_GROUP = 'wish_group';

	/** A product wish is "Made" only as a base product. */
	public const WISH_BASE = 'wish_base';

	/** Printify's templates could not be read: no ZIP, too many files, or an image GD cannot read (phase 83). */
	public const TEMPLATES_UNREADABLE = 'templates_unreadable';

	/** No file of Printify's templates matched a size by name and pixels (phase 83). */
	public const TEMPLATES_UNMATCHED = 'templates_unmatched';

	/**
	 * Constructor.
	 *
	 * @param string $reason Reason code.
	 */
	public function __construct( private string $reason ) {
		parent::__construct( 'Product designer operation refused: ' . $reason );
	}

	/**
	 * The reason code.
	 */
	public function reason(): string {
		return $this->reason;
	}
}
