/**
 * `/me/designer` (phase 30, steps 30.8–30.10 and 30.14, ADR-080): the base products,
 * files, fonts and designer products of the creator the server resolves, and
 * the submission of a draft with the files the browser rendered. Every
 * answer is validated; files are fetched with the session and shown as
 * `data:` URLs (the dashboard's CSP allows only `img-src 'self' data:`).
 */
import { parseClipartFields } from './clipart';
import type { DesignerClipartFields } from './clipart';
import { request, requestFile } from './client';
import type { ApiResult } from './client';
import { isRecord, readSameOriginUrl } from './validate';
import type { UnknownRecord } from './validate';
import type { DesignDocument } from '../sections/designer/design-model';
import type { Scene } from '../sections/designer/scene';
import { parseDesign } from '../sections/designer/design-model';

const PATH = '/merchboard/v1/me/designer';

export const LAYERS = [
	'background',
	'color',
	'shading',
	'highlight',
	// Where it is opaque, the product lies in front of the design (ADR-099).
	'cutout',
	// The product's outline for the images without background (ADR-114).
	'silhouette',
] as const;

export type LayerKind = ( typeof LAYERS )[ number ];

export interface DesignerColor {
	readonly key: string;
	readonly name: string;
	readonly hex: string;
}

export interface DesignerThread {
	readonly code: string;
	readonly name: string;
	readonly hex: string;
}

/** The embroidery pack of a side: its threads and the most it may use. */
export interface DesignerEmbroidery {
	readonly max: number;
	readonly threads: readonly DesignerThread[];
	/** The browser's images show stitches and stay the product's images. */
	readonly stitched: boolean;
}

export interface DesignerView {
	readonly key: string;
	readonly name: string;
	readonly width: number;
	readonly height: number;
	readonly layers: Partial< Record< LayerKind, number > >;
	/** The mockup from a PSD, with the asset of its image; null without one. */
	readonly scene: ( Scene & { readonly asset: number } ) | null;
	/**
	 * A colour's own background (a photo of the product in that colour),
	 * by colour key: drawn instead of the background and the tinted colour
	 * mask.
	 */
	readonly backgrounds: Readonly< Record< string, number > >;
	readonly area: {
		readonly x: number;
		readonly y: number;
		readonly width: number;
		readonly height: number;
	};
	readonly printWidth: number;
	readonly printHeight: number;
	readonly dpi: number;
	/** Null when the side is printed. */
	readonly embroidery: DesignerEmbroidery | null;
	/** A flat part of an all-over product: designed on its sewing pattern. */
	readonly flat: boolean;
	/** The sizes the side belongs to; empty for every size. */
	readonly sizes: readonly string[];
	/**
	 * The colours (values of the first axis, e.g. an orientation) the side
	 * belongs to; empty for every colour (ADR-115).
	 */
	readonly colors: readonly string[];
	/**
	 * Where each size is cut, as shares of the print area: what a size keeps
	 * of the print file without its bleed (ADR-115). Only sizes that lose
	 * anything; the designer draws the line, never the files.
	 */
	readonly trims: Readonly< Record< string, DesignerTrim > >;
	/**
	 * A format group's side of a poster (ADR-115): it can share a design with
	 * the other formats of its value (ADR-118).
	 */
	readonly format: boolean;
	/**
	 * Phase 83 (ADR-145): the placement whose sides in other shapes (e.g. a
	 * phone case's models) can share this side's design; null for none.
	 */
	readonly shapeGroup: string | null;
	/**
	 * Phase 84 (ADR-146): a model side's phone models, each with its print
	 * size, the share of the print area it keeps when it fills its frame and
	 * its shape; null for any other side.
	 */
	readonly models: readonly DesignerModel[] | null;
	/**
	 * Phase 84: what the designs of the sides merged into this one were
	 * drawn at, their keys and the base product's version after the merge;
	 * null for none.
	 */
	readonly merged: DesignerMerged | null;
	/** A small design area: as an extra area it costs `smallSidePrice`. */
	readonly small: boolean;
	/**
	 * Where the product's views face on a print around it (ADR-122), in
	 * order along the print area; empty for other sides.
	 */
	readonly guides: readonly DesignerGuide[];
}

/** A phone model of a model side (phase 84). */
export interface DesignerModel {
	readonly size: string;
	readonly widthMm: number;
	readonly heightMm: number;
	/** The shares of the print area the model keeps when it fills its frame. */
	readonly across: number;
	readonly down: number;
	/** Its approved shape; null for a plain outline. */
	readonly shape: DesignerModelShape | null;
	/** Whether the print wraps around the case's edges: outside the outline is printed on the edge. */
	readonly wrap?: boolean;
	/** Phase 86: the model's own template over its frame; null for none. */
	readonly guide?: DesignerModelGuide | null;
}

/**
 * A model's template (phase 86, ADR-150): the image over its frame, where
 * the dashed line to the safe print area leaves the frame and whether the
 * edges of the case are striped.
 */
export interface DesignerModelGuide {
	readonly asset: number;
	/** The side the line leaves, its height and how far out it goes (shares of the frame). */
	readonly line: {
		readonly side: 'left' | 'right';
		readonly y: number;
		readonly length: number;
	} | null;
	readonly edges: boolean;
	/** ADR-158: where a clear case's picture lies (shares of the frame), also outside it; without one it fills the frame. */
	readonly box?: {
		readonly x: number;
		readonly y: number;
		readonly width: number;
		readonly height: number;
	};
}

/** A model's shape: points as shares of its frame, the safe distance in mm. */
export interface DesignerModelShape {
	readonly outline: ReadonlyArray< readonly [ number, number ] >;
	readonly holes: ReadonlyArray<
		ReadonlyArray< readonly [ number, number ] >
	>;
	readonly safe: number;
}

/** Sides merged into a model side (phase 84). */
export interface DesignerMerged {
	readonly width: number;
	readonly height: number;
	readonly link: string;
	readonly keys: readonly string[];
	/** Each merged side's print size: a side's own design was drawn at it. */
	readonly prints: Readonly< Record< string, readonly [ number, number ] > >;
	readonly version: number;
}

/** A view of a print around the product: where it faces and its image. */
export interface DesignerGuide {
	/** A share of the print area's width, 0 to 1. */
	readonly x: number;
	readonly label: string;
	/** The view's drawing or photo (an asset), 0 for none. */
	readonly figure: number;
	/**
	 * On a drawing (step 57.19), the part of the print the view shows, as
	 * shares of the drawing; null on a photo.
	 */
	readonly box: DesignerTrim | null;
	/**
	 * Where the sheet starts on the drawing, as a share of its width: the
	 * view is shown at both ends of the print area. Null for other views.
	 */
	readonly seam: number | null;
}

/** A share of a print area: x, y, width and height between 0 and 1. */
export interface DesignerTrim {
	readonly x: number;
	readonly y: number;
	readonly width: number;
	readonly height: number;
}

/**
 * One of the provider's photos of a blank product: its asset and label.
 */
export interface ProviderPhoto {
	readonly id: number;
	readonly label: string;
}

/** A model's photo of the blank product (phase 82): its size (or size and value) and what it is. */
export interface ModelPhoto extends ProviderPhoto {
	readonly key: string;
}

export interface DesignerBase {
	readonly id: number;
	readonly name: string;
	/** Whether the finished product can be shown before a design is sent. */
	readonly preview: boolean;
	/** Phase 83: whether the finished product can be shown per model (size). */
	readonly previewModels: boolean;
	/**
	 * Whether the main image is chosen among the provider's photos of the
	 * draft (step 57.22): only where those photos are the shop's.
	 */
	readonly previewChoice: boolean;
	/** The stitch colours the creator can choose; empty without a choice. */
	readonly stitches: readonly string[];
	/**
	 * The embroidered sides whose finished product is shown with real
	 * stitched photos instead of the drawing (phase 69): a design that uses
	 * exactly one of them and no other side.
	 */
	readonly stitchedPreview?: readonly string[];
	readonly description: string;
	/** What the administrator tells creators about this product. */
	readonly note: string;
	/** The base price of a size that has its own. */
	readonly sizePrices: Readonly< Record< string, string > >;
	readonly basePrice: string;
	/** What each further used large side adds to the base price. */
	readonly extraSidePrice: string;
	/** What each further used small side adds to the base price. */
	readonly smallSidePrice: string;
	/** Whether the creator can give the design a background colour (ADR-095). */
	readonly backgroundColor: boolean;
	/** The first axis's name, e.g. "Orientation" (ADR-115); empty for colours. */
	readonly colorLabel: string;
	/** Whether a poster's formats can share one design (ADR-118). */
	readonly shareFormats: boolean;
	/**
	 * Phase 87 (ADR-151): a token shared by the covers a design can be copied
	 * between; empty or absent for none.
	 */
	readonly coverGroup?: string;
	/**
	 * The sizes made of each colour key (phase 78); null when every colour is
	 * made in every size.
	 */
	readonly pairs?: Readonly< Record< string, readonly string[] > > | null;
	/**
	 * Whether a design always has every colour (ADR-157): a phone case, whose
	 * "colours" are finishes such as glossy and matte.
	 */
	readonly everyColor?: boolean;
	/** Whether a design always has every size (ADR-159): a phone case's models. */
	readonly everySize?: boolean;
	/** The most variants one product can have (phase 78). */
	readonly maxVariations?: number;
	/**
	 * A third choice beside colour and size (phase 81, ADR-143), e.g. a
	 * screen protector; null or absent without one.
	 */
	readonly extra?: DesignerExtra | null;
	/**
	 * False when the creator may not start new designs on it, only finish
	 * their own (phase 80); absent means open.
	 */
	readonly open?: boolean;
	readonly currency: string;
	/** The template's version: a new one may change how the product looks. */
	readonly version: number;
	/**
	 * The colour key the catalog shows the blank product in (phase 65); empty
	 * when the administrator fixed none.
	 */
	readonly defaultColor: string;
	/** The administrator's own image for the catalog (phase 65); null for none. */
	readonly catalogImage: {
		readonly id: number;
		readonly mime: string;
	} | null;
	/**
	 * The provider's finished photos of the blank product per colour key
	 * (phase 65; every colour since phase 70, JPEG assets with labels) and
	 * the start colour; null without them. A colour without photos shows the
	 * drawn pictures.
	 */
	readonly providerPhotos: {
		readonly start: string;
		readonly colors: Readonly< Record< string, readonly ProviderPhoto[] > >;
	} | null;
	/**
	 * Each model's photo of the blank product per colour key, in the base
	 * product's order of sizes (phase 82, e.g. each phone model); null
	 * without any.
	 */
	readonly modelPhotos: Readonly<
		Record< string, readonly ModelPhoto[] >
	> | null;
	/**
	 * The pictures of the blank product the administrator's browser made
	 * (phase 65, JPEG assets): the card's, and each side's in each colour by
	 * `<side>:<colour>`.
	 */
	readonly blankImages: {
		readonly card: number | null;
		readonly sides: Readonly< Record< string, number > >;
	};
	readonly colors: readonly DesignerColor[];
	readonly sizes: readonly string[];
	readonly views: readonly DesignerView[];
}

/** A value of a base product's third choice (phase 81). */
export interface DesignerExtraValue {
	readonly key: string;
	readonly name: string;
	/** What it adds to the base price, a decimal string. */
	readonly price: string;
	/** The sizes it is in; null for every size. */
	readonly sizes: readonly string[] | null;
}

/** A base product's third choice (phase 81, ADR-143). */
export interface DesignerExtra {
	readonly name: string;
	/** Whether the creator ticks the values a product offers; else every value. */
	readonly creatorChooses: boolean;
	/** The first is the standard, in every size. */
	readonly values: readonly DesignerExtraValue[];
}

export interface DesignerAsset {
	readonly id: number;
	readonly name: string;
	readonly width: number;
	readonly height: number;
	readonly mime: string;
	/** A clipart for chosen base products, maybe with parts (ADR-121). */
	readonly clipart?: DesignerClipartFields;
}

export interface DesignerFont {
	readonly family: string;
	readonly weights: readonly number[];
}

export interface DesignerProductSummary {
	readonly id: number;
	readonly baseId: number;
	readonly title: string;
	readonly status: string;
	readonly state: DesignerShopState;
	/** Whether a change of a product in the shop is being made. */
	readonly change: boolean;
	readonly inShop: boolean;
	/**
	 * The type of the picture on its card in "My designs" (phase 65): its main
	 * mockup, or its draft's small picture; null without one.
	 */
	readonly image: string | null;
	/** Changes with the picture, so a new one is loaded again (phase 65). */
	readonly imageKey: string | null;
	readonly updatedAt: string;
}

/** A design in the creator's deleted designs. */
export interface DesignerDeleted {
	readonly id: number;
	readonly title: string;
	/** The base product's name. */
	readonly base: string;
	/** The type of its picture; null without one. */
	readonly preview: string | null;
	/** Whether it has been in the shop. */
	readonly inShop: boolean;
}

export interface DesignerOverview {
	/** The creator's name, the fixed start of their products' names. */
	readonly creator: string;
	readonly bases: readonly DesignerBase[];
	readonly cliparts: readonly DesignerAsset[];
	readonly uploads: readonly DesignerAsset[];
	readonly fonts: readonly DesignerFont[];
	readonly products: readonly DesignerProductSummary[];
	deleted: readonly DesignerDeleted[];
	readonly maxUploadBytes: number;
	readonly maxObjects: number;
	readonly priceDecimals: number;
	/** What a new embroidery file costs the creator; '0.0000' for nothing. */
	readonly digitizationFee: string;
}

export type ProfitKind = 'percent' | 'fixed';

export interface DesignerDraft {
	/** The creator's addition to the product's name. */
	readonly postfix: string;
	readonly number: number;
	readonly title: string;
	readonly description: string;
	readonly colors: readonly string[];
	readonly sizes: readonly string[];
	/** The ticked values of the third choice (phase 81); null for all. */
	readonly extras?: readonly string[] | null;
	readonly design: DesignDocument;
	readonly profitKind: ProfitKind;
	readonly profitValue: string;
	readonly price: string | null;
	/** The mockup the creator chose as the product's image, `<side>:<colour>` (ADR-096). */
	readonly primaryImage: string | null;
	/** The base product's version the draft was saved on (phase 84 moves older drafts). */
	readonly baseVersion?: number;
	readonly updatedAt: string;
}

/** The version waiting for approval. */
export interface DesignerPending {
	readonly number: number;
	readonly title: string;
	readonly price: string | null;
	readonly submittedAt: string;
}

/** The version in the shop. */
export interface DesignerLive {
	readonly number: number;
	readonly title: string;
	readonly price: string | null;
	/** The mockups the product's image can be (ADR-096). */
	readonly images: readonly {
		readonly image: string;
		readonly label: string;
		/** The approved image itself; null when it cannot be shown. */
		readonly url: string | null;
		/** The same image large. */
		readonly large: string | null;
	}[];
	readonly primaryImage: string | null;
}

/** The administrator's rejection a draft continues. */
export interface DesignerRejection {
	readonly number: number;
	readonly note: string;
	readonly decidedAt: string;
}

/** A designer product's state in the section Products (step 30.14). */
export type DesignerShopState =
	| 'in_shop'
	| 'hidden'
	| 'waiting'
	| 'approved'
	| 'rejected'
	| 'retired'
	| 'draft';

/** A designer product as the section Products shows it. */
export interface DesignerShopProduct {
	readonly id: number;
	readonly title: string;
	readonly state: DesignerShopState;
	readonly currency: string;
	/** The price in the shop (incl. VAT), while in the shop. */
	readonly price: string | null;
	/** The product page, while published. */
	readonly url: string | null;
	readonly pending: {
		readonly number: number;
		readonly price: string | null;
		readonly submittedAt: string;
	} | null;
	readonly rejection: DesignerRejection | null;
	readonly draft: boolean;
}

export interface DesignerProduct {
	readonly id: number;
	readonly baseId: number;
	readonly state: DesignerShopState;
	readonly inShop: boolean;
	readonly draft: DesignerDraft | null;
	readonly pending: DesignerPending | null;
	readonly live: DesignerLive | null;
	readonly rejection: DesignerRejection | null;
	/** The draft's cliparts, also those no longer in the library (ADR-121). */
	readonly assets: readonly DesignerAsset[];
}

const isInt = ( value: unknown, min = 0 ): value is number =>
	typeof value === 'number' && Number.isInteger( value ) && value >= min;

const isString = ( value: unknown ): value is string =>
	typeof value === 'string';

const DECIMAL = /^-?\d{1,15}\.\d{4}$/;

/**
 * A list where every item passes, or null.
 *
 * @param value Value.
 * @param item  Item parser.
 */
function list< T >(
	value: unknown,
	item: ( entry: unknown ) => T | null
): T[] | null {
	if ( ! Array.isArray( value ) ) {
		return null;
	}

	const result: T[] = [];

	for ( const entry of value ) {
		const parsed = item( entry );

		if ( parsed === null ) {
			return null;
		}

		result.push( parsed );
	}

	return result;
}

/**
 * A string list.
 *
 * @param value Value.
 */
function strings( value: unknown ): string[] | null {
	return list( value, ( entry ) => ( isString( entry ) ? entry : null ) );
}

/**
 * An asset.
 *
 * @param value Value.
 */
export function parseAsset( value: unknown ): DesignerAsset | null {
	if (
		! isRecord( value ) ||
		! isInt( value.id, 1 ) ||
		! isString( value.name ) ||
		! isInt( value.width, 1 ) ||
		! isInt( value.height, 1 ) ||
		! isString( value.mime ) ||
		! value.mime.startsWith( 'image/' )
	) {
		return null;
	}

	const clipart = parseClipartFields( value, value.width, value.height );

	if ( clipart === null ) {
		return null;
	}

	return {
		id: value.id,
		name: value.name,
		width: value.width,
		height: value.height,
		mime: value.mime,
		...( clipart === undefined ? {} : { clipart } ),
	};
}

/**
 * The embroidery pack of a side; null when it is printed or invalid.
 *
 * @param value Value.
 */
function parseEmbroidery( value: unknown ): DesignerEmbroidery | null {
	if (
		! isRecord( value ) ||
		! isInt( value.max, 1 ) ||
		! Array.isArray( value.threads )
	) {
		return null;
	}

	const threads = value.threads.flatMap( ( thread: unknown ) =>
		isRecord( thread ) &&
		isString( thread.code ) &&
		isString( thread.name ) &&
		isString( thread.hex )
			? [ { code: thread.code, name: thread.name, hex: thread.hex } ]
			: []
	);

	return threads.length === 0
		? null
		: { max: value.max, threads, stitched: value.stitched === true };
}

/**
 * A side's PSD scene. The server checked its shape when it was imported.
 *
 * @param value The scene from the server.
 * @param asset The asset of its image.
 */
function parseScene( value: unknown, asset: unknown ): DesignerView[ 'scene' ] {
	return isRecord( value ) &&
		isInt( value.width, 1 ) &&
		isInt( value.height, 1 ) &&
		Array.isArray( value.steps ) &&
		isInt( asset, 1 )
		? { ...( value as unknown as Scene ), asset }
		: null;
}

/**
 * A side.
 *
 * @param value Value.
 */
export function parseView( value: unknown ): DesignerView | null {
	if (
		! isRecord( value ) ||
		! isString( value.key ) ||
		! isString( value.name ) ||
		! isInt( value.width, 1 ) ||
		! isInt( value.height, 1 ) ||
		! isRecord( value.layers ) ||
		! isRecord( value.area ) ||
		! isInt( value.print_width, 1 ) ||
		! isInt( value.print_height, 1 ) ||
		! isInt( value.dpi, 1 )
	) {
		return null;
	}

	const layers: Partial< Record< LayerKind, number > > = {};

	for ( const kind of LAYERS ) {
		const id = ( value.layers as UnknownRecord )[ kind ];

		if ( id !== undefined ) {
			if ( ! isInt( id, 1 ) ) {
				return null;
			}

			layers[ kind ] = id;
		}
	}

	const backgrounds: Record< string, number > = {};

	for ( const [ name, id ] of Object.entries( value.layers ) ) {
		if ( name.startsWith( 'background:' ) ) {
			if ( ! isInt( id, 1 ) ) {
				return null;
			}

			backgrounds[ name.slice( 'background:'.length ) ] = id;
		}
	}

	const area = value.area as UnknownRecord;

	if (
		! isInt( area.x ) ||
		! isInt( area.y ) ||
		! isInt( area.width, 1 ) ||
		! isInt( area.height, 1 )
	) {
		return null;
	}

	return {
		key: value.key,
		name: value.name,
		width: value.width,
		height: value.height,
		layers,
		scene: parseScene(
			value.scene,
			( value.layers as UnknownRecord ).scene
		),
		backgrounds,
		area: { x: area.x, y: area.y, width: area.width, height: area.height },
		printWidth: value.print_width,
		printHeight: value.print_height,
		dpi: value.dpi,
		embroidery: parseEmbroidery( value.embroidery ),
		flat: value.flat === true,
		sizes: Array.isArray( value.sizes )
			? value.sizes.filter( isString )
			: [],
		colors: Array.isArray( value.colors )
			? value.colors.filter( isString )
			: [],
		trims: parseTrims( value.trims ),
		format: value.format === true,
		shapeGroup:
			typeof value.shape_group === 'string' && value.shape_group !== ''
				? value.shape_group
				: null,
		models: parseModels( value.models ),
		merged: parseMerged( value.merged ),
		small: value.small === true,
		guides: parseGuides( value.guides ),
	};
}

/**
 * A side's guides; an entry that is no share of the area is left out.
 *
 * @param value Value.
 */
function parseGuides( value: unknown ): DesignerGuide[] {
	if ( ! Array.isArray( value ) ) {
		return [];
	}

	return value
		.filter(
			( guide ): guide is UnknownRecord =>
				isRecord( guide ) &&
				typeof guide.x === 'number' &&
				guide.x >= 0 &&
				guide.x <= 1 &&
				isString( guide.label ) &&
				guide.label !== ''
		)
		.map( ( guide ) => {
			const box = parseBox( guide.box );

			return {
				x: guide.x as number,
				label: guide.label as string,
				figure: isInt( guide.figure, 1 )
					? ( guide.figure as number )
					: 0,
				box,
				seam:
					box !== null &&
					typeof guide.seam === 'number' &&
					guide.seam >= 0 &&
					guide.seam <= 1
						? guide.seam
						: null,
			};
		} )
		.sort( ( a, b ) => a.x - b.x );
}

/**
 * A part of a drawing: x, y, width and height as shares, inside it; null
 * for anything else.
 *
 * @param value Value.
 */
function parseBox( value: unknown ): DesignerTrim | null {
	const share = ( number: unknown ): number is number =>
		typeof number === 'number' && number >= 0 && number <= 1;

	if (
		! isRecord( value ) ||
		! share( value.x ) ||
		! share( value.y ) ||
		! share( value.width ) ||
		! share( value.height ) ||
		value.width === 0 ||
		value.height === 0 ||
		value.x + value.width > 1.0001 ||
		value.y + value.height > 1.0001
	) {
		return null;
	}

	return {
		x: value.x,
		y: value.y,
		width: value.width,
		height: value.height,
	};
}

/**
 * Points as shares: pairs of numbers near 0..1; null for anything else.
 *
 * @param value Value.
 */
function parsePoints( value: unknown ): Array< [ number, number ] > | null {
	if ( ! Array.isArray( value ) || value.length < 3 ) {
		return null;
	}

	const points: Array< [ number, number ] > = [];

	for ( const point of value ) {
		if (
			! Array.isArray( point ) ||
			typeof point[ 0 ] !== 'number' ||
			typeof point[ 1 ] !== 'number'
		) {
			return null;
		}

		points.push( [ point[ 0 ], point[ 1 ] ] );
	}

	return points;
}

/**
 * A model side's models (phase 84); null for any other side.
 *
 * @param value Value.
 */
function parseModels( value: unknown ): DesignerModel[] | null {
	if ( ! Array.isArray( value ) ) {
		return null;
	}

	return value.filter( isRecord ).flatMap( ( model ): DesignerModel[] => {
		const share = ( number: unknown ): number is number =>
			typeof number === 'number' && number > 0 && number <= 1;

		if (
			! isString( model.size ) ||
			typeof model.width_mm !== 'number' ||
			typeof model.height_mm !== 'number' ||
			! share( model.across ) ||
			! share( model.down )
		) {
			return [];
		}

		const shape = isRecord( model.shape ) ? model.shape : null;
		const outline = shape === null ? null : parsePoints( shape.outline );

		return [
			{
				size: model.size,
				widthMm: model.width_mm,
				heightMm: model.height_mm,
				across: model.across,
				down: model.down,
				wrap: model.wrap === true,
				guide: parseGuide( model.guide ),
				shape:
					shape === null || outline === null
						? null
						: {
								outline,
								holes: Array.isArray( shape.holes )
									? shape.holes.flatMap( ( hole ) => {
											const points = parsePoints( hole );

											return points === null
												? []
												: [ points ];
										} )
									: [],
								safe:
									typeof shape.safe === 'number'
										? shape.safe
										: 3,
							},
			},
		];
	} );
}

/**
 * A model's template (phase 86); null for none.
 *
 * @param value Value.
 */
export function parseGuide( value: unknown ): DesignerModelGuide | null {
	if ( ! isRecord( value ) || ! isInt( value.asset, 1 ) ) {
		return null;
	}

	const line = isRecord( value.line ) ? value.line : null;
	const box = isRecord( value.box ) ? value.box : null;
	const share = ( number: unknown ): number =>
		typeof number === 'number' ? Math.min( 1, Math.max( 0, number ) ) : 0;

	return {
		asset: value.asset,
		line:
			line !== null && ( line.side === 'left' || line.side === 'right' )
				? {
						side: line.side,
						y: share( line.y ),
						length: share( line.length ),
					}
				: null,
		edges: value.edges === true,
		...( box !== null &&
		typeof box.x === 'number' &&
		typeof box.y === 'number' &&
		typeof box.width === 'number' &&
		typeof box.height === 'number' &&
		box.width > 0 &&
		box.height > 0
			? {
					box: {
						x: box.x,
						y: box.y,
						width: box.width,
						height: box.height,
					},
				}
			: {} ),
	};
}

/**
 * What the sides merged into a model side were (phase 84); null for none.
 *
 * @param value Value.
 */
function parseMerged( value: unknown ): DesignerMerged | null {
	return isRecord( value ) &&
		isInt( value.width, 1 ) &&
		isInt( value.height, 1 ) &&
		isString( value.link ) &&
		isInt( value.version, 1 )
		? {
				width: value.width,
				height: value.height,
				link: value.link,
				keys: Array.isArray( value.keys )
					? value.keys.filter( isString )
					: [],
				prints: parsePrints( value.prints ),
				version: value.version,
			}
		: null;
}

/**
 * Print sizes by side key; a size that is not two whole pixels is left out.
 *
 * @param value Value.
 */
function parsePrints(
	value: unknown
): Record< string, readonly [ number, number ] > {
	const prints: Record< string, readonly [ number, number ] > = {};

	for ( const [ key, print ] of Object.entries(
		isRecord( value ) ? value : {}
	) ) {
		if (
			Array.isArray( print ) &&
			isInt( print[ 0 ], 1 ) &&
			isInt( print[ 1 ], 1 )
		) {
			prints[ key ] = [ print[ 0 ], print[ 1 ] ];
		}
	}

	return prints;
}

/**
 * A side's cuts by size; a cut that is no share of the area is left out.
 *
 * @param value Value.
 */
function parseTrims( value: unknown ): Record< string, DesignerTrim > {
	const trims: Record< string, DesignerTrim > = {};
	const share = ( number: unknown ): number is number =>
		typeof number === 'number' && number >= 0 && number <= 1;

	if ( ! isRecord( value ) ) {
		return trims;
	}

	for ( const [ size, trim ] of Object.entries( value ) ) {
		if (
			isRecord( trim ) &&
			share( trim.x ) &&
			share( trim.y ) &&
			share( trim.width ) &&
			share( trim.height ) &&
			trim.width > 0 &&
			trim.height > 0
		) {
			trims[ size ] = {
				x: trim.x,
				y: trim.y,
				width: trim.width,
				height: trim.height,
			};
		}
	}

	return trims;
}

/**
 * The pictures of a blank product (phase 65); none when anything is off.
 *
 * @param value Value.
 */
function parseBlankImages( value: unknown ): DesignerBase[ 'blankImages' ] {
	if ( ! isRecord( value ) || ! isRecord( value.sides ) ) {
		return { card: null, sides: {} };
	}

	return {
		card: isInt( value.card, 1 ) ? value.card : null,
		sides: Object.fromEntries(
			Object.entries( value.sides ).filter(
				( entry ): entry is [ string, number ] =>
					/^[a-z0-9-]+:[a-z0-9-]+$/.test( entry[ 0 ] ) &&
					isInt( entry[ 1 ], 1 )
			)
		),
	};
}

/**
 * The provider's photos of a blank product per colour (phases 65 and 70);
 * colours that are not the base product's or whose photos are off are left
 * out, and null without any.
 *
 * @param value  Value.
 * @param colors The base product's colours.
 */
function parseProviderPhotos(
	value: unknown,
	colors: readonly DesignerColor[]
): DesignerBase[ 'providerPhotos' ] {
	if ( ! isRecord( value ) || ! isRecord( value.colors ) ) {
		return null;
	}

	const byColor: Record< string, readonly ProviderPhoto[] > = {};

	for ( const color of colors ) {
		const photos = list( value.colors[ color.key ], ( entry ) =>
			isRecord( entry ) && isInt( entry.id, 1 )
				? {
						id: entry.id,
						label: isString( entry.label ) ? entry.label : '',
					}
				: null
		);

		if ( photos !== null && photos.length > 0 ) {
			byColor[ color.key ] = photos;
		}
	}

	return Object.keys( byColor ).length === 0
		? null
		: {
				start: isString( value.start ) ? value.start : '',
				colors: byColor,
			};
}

/**
 * Each model's photo of a blank product per colour (phase 82); colours
 * that are not the base product's are left out, and null without any.
 *
 * @param value  Value.
 * @param colors The base product's colours.
 */
export function parseModelPhotos(
	value: unknown,
	colors: readonly DesignerColor[]
): DesignerBase[ 'modelPhotos' ] {
	if ( ! isRecord( value ) ) {
		return null;
	}

	const byColor: Record< string, readonly ModelPhoto[] > = {};

	for ( const color of colors ) {
		const photos = list( value[ color.key ], ( entry ) =>
			isRecord( entry ) &&
			isInt( entry.id, 1 ) &&
			isString( entry.key ) &&
			entry.key !== ''
				? {
						id: entry.id,
						key: entry.key,
						label: isString( entry.label )
							? entry.label
							: entry.key,
					}
				: null
		);

		if ( photos !== null && photos.length > 0 ) {
			byColor[ color.key ] = photos;
		}
	}

	return Object.keys( byColor ).length === 0 ? null : byColor;
}

/** The most variants of one product when the server names none (phase 78). */
export const MAX_VARIATIONS = 2000;

/**
 * The sizes made of each colour key, or null when every pair is made.
 *
 * @param value Value.
 */
function parsePairs(
	value: unknown
): Readonly< Record< string, readonly string[] > > | null {
	if ( ! isRecord( value ) ) {
		return null;
	}

	const pairs: Record< string, readonly string[] > = {};

	for ( const [ key, sizes ] of Object.entries( value ) ) {
		pairs[ key ] = strings( sizes ) ?? [];
	}

	return pairs;
}

/**
 * The keys of the third choice's values a product offers (phase 81): every
 * value unless the creator chooses, else the ticked ones and always the
 * first. Empty without a third choice.
 *
 * @param extra  The base product's third choice.
 * @param chosen The ticked keys; null for all.
 */
export function offeredExtras(
	extra: DesignerExtra | null | undefined,
	chosen: readonly string[] | null | undefined
): readonly string[] {
	if ( extra === null || extra === undefined ) {
		return [];
	}

	return extra.values
		.filter(
			( value, index ) =>
				index === 0 ||
				! extra.creatorChooses ||
				chosen === null ||
				chosen === undefined ||
				chosen.includes( value.key )
		)
		.map( ( value ) => value.key );
}

/**
 * How many variants the chosen colours and sizes make (phase 78), each
 * size once per value of the third choice it has (phase 81).
 *
 * @param colors The chosen colour keys.
 * @param sizes  The chosen sizes.
 * @param pairs  The sizes made of each colour key; null for every pair.
 * @param extra  The base product's third choice.
 * @param chosen Its ticked values; null for all.
 */
export function variantCount(
	colors: readonly string[],
	sizes: readonly string[],
	pairs: Readonly< Record< string, readonly string[] > > | null | undefined,
	extra?: DesignerExtra | null,
	chosen?: readonly string[] | null
): number {
	const offered = offeredExtras( extra, chosen );
	const per = ( size: string ): number =>
		extra === null || extra === undefined
			? 1
			: extra.values.filter(
					( value ) =>
						offered.includes( value.key ) &&
						( value.sizes === null || value.sizes.includes( size ) )
				).length;
	const made = ( color: string ): readonly string[] =>
		pairs === null || pairs === undefined
			? sizes
			: ( pairs[ color ] ?? [] ).filter( ( size ) =>
					sizes.includes( size )
				);

	return colors.reduce(
		( count, color ) =>
			count +
			made( color ).reduce( ( sum, size ) => sum + per( size ), 0 ),
		0
	);
}

/**
 * A base product's third choice (phase 81), or null.
 *
 * @param value Value.
 */
function parseExtra( value: unknown ): DesignerExtra | null {
	if ( ! isRecord( value ) || ! isString( value.name ) ) {
		return null;
	}

	const values = list( value.values, ( entry ) =>
		isRecord( entry ) &&
		isString( entry.key ) &&
		isString( entry.name ) &&
		isString( entry.price ) &&
		DECIMAL.test( entry.price )
			? {
					key: entry.key,
					name: entry.name,
					price: entry.price,
					sizes:
						entry.sizes === null
							? null
							: ( strings( entry.sizes ) ?? [] ),
				}
			: null
	);

	return values === null || values.length < 2
		? null
		: {
				name: value.name,
				creatorChooses: value.creator_chooses !== false,
				values,
			};
}

/**
 * A base product.
 *
 * @param value Value.
 */
function parseBase( value: unknown ): DesignerBase | null {
	if (
		! isRecord( value ) ||
		! isInt( value.id, 1 ) ||
		! isString( value.name ) ||
		! isString( value.description ) ||
		! isString( value.base_price ) ||
		! DECIMAL.test( value.base_price ) ||
		! isString( value.extra_side_price ) ||
		! DECIMAL.test( value.extra_side_price ) ||
		! isString( value.small_side_price ) ||
		! DECIMAL.test( value.small_side_price ) ||
		! isString( value.currency )
	) {
		return null;
	}

	const colors = list( value.colors, ( entry ) =>
		isRecord( entry ) &&
		isString( entry.key ) &&
		isString( entry.name ) &&
		isString( entry.hex ) &&
		/^#[0-9a-f]{6}$/.test( entry.hex )
			? { key: entry.key, name: entry.name, hex: entry.hex }
			: null
	);
	const sizes = strings( value.sizes );
	const views = list( value.views, parseView );

	return colors === null || sizes === null || views === null
		? null
		: {
				id: value.id,
				name: value.name,
				description: value.description,
				note: isString( value.note ) ? value.note : '',
				sizePrices: isRecord( value.size_prices )
					? ( value.size_prices as Record< string, string > )
					: {},
				basePrice: value.base_price,
				extraSidePrice: value.extra_side_price,
				smallSidePrice: value.small_side_price,
				backgroundColor: value.background_color === true,
				colorLabel: isString( value.color_label )
					? value.color_label
					: '',
				shareFormats: value.share_formats === true,
				coverGroup: isString( value.cover_group )
					? value.cover_group
					: '',
				pairs: parsePairs( value.pairs ),
				maxVariations: isInt( value.max_variations, 1 )
					? value.max_variations
					: MAX_VARIATIONS,
				everyColor: value.every_color === true,
				everySize: value.every_size === true,
				extra: parseExtra( value.extra ),
				open: value.open !== false,
				currency: value.currency,
				version: isInt( value.version, 1 ) ? value.version : 1,
				defaultColor:
					isString( value.default_color ) &&
					colors.some(
						( color ) => color.key === value.default_color
					)
						? value.default_color
						: '',
				catalogImage:
					isRecord( value.catalog_image ) &&
					isInt( value.catalog_image.id, 1 ) &&
					isString( value.catalog_image.mime ) &&
					/^image\/(png|jpeg)$/.test( value.catalog_image.mime )
						? {
								id: value.catalog_image.id,
								mime: value.catalog_image.mime,
							}
						: null,
				blankImages: parseBlankImages( value.blank_images ),
				providerPhotos: parseProviderPhotos(
					value.provider_photos,
					colors
				),
				modelPhotos: parseModelPhotos( value.model_photos, colors ),
				preview: value.preview === true,
				previewModels: value.preview_models === true,
				previewChoice: value.preview_choice === true,
				stitches: strings( value.stitches ) ?? [],
				stitchedPreview: strings( value.stitched_preview ) ?? [],
				colors,
				sizes,
				views,
			};
}

/**
 * A draft's sizes: on a phone case every model (ADR-159), the one of the
 * main image first (ADR-160).
 *
 * @param base  The base product.
 * @param sizes The draft's sizes.
 */
export function draftSizes(
	base: DesignerBase,
	sizes: readonly string[]
): readonly string[] {
	if ( base.everySize !== true ) {
		return sizes;
	}

	const main = sizes.find( ( size ) => base.sizes.includes( size ) );

	return main === undefined ? base.sizes : withMainModel( base, main );
}

/**
 * A phone case's sizes with the model of the main image first (ADR-160).
 *
 * @param base The base product.
 * @param main The model.
 */
export function withMainModel(
	base: DesignerBase,
	main: string
): readonly string[] {
	return [ main, ...base.sizes.filter( ( size ) => size !== main ) ];
}

/**
 * The models the main image can show: those made in every chosen colour, so
 * each colour has its photo; all of them when none is.
 *
 * @param base   The base product.
 * @param colors The chosen colours.
 */
export function mainModels(
	base: DesignerBase,
	colors: readonly string[]
): readonly string[] {
	const pairs = base.pairs ?? null;
	const made =
		pairs === null
			? base.sizes
			: base.sizes.filter( ( size ) =>
					colors.every( ( color ) =>
						pairs[ color ]?.includes( size )
					)
				);

	return made.length === 0 ? base.sizes : made;
}

/**
 * A draft's colours: on a phone case every one, the chosen first (ADR-157).
 *
 * @param base   The base product.
 * @param colors The draft's colour keys.
 */
export function draftColors(
	base: DesignerBase,
	colors: readonly string[]
): readonly string[] {
	return base.everyColor === true
		? [
				...colors,
				...base.colors
					.map( ( color ) => color.key )
					.filter( ( key ) => ! colors.includes( key ) ),
			]
		: colors;
}

/**
 * Validates `GET /me/designer`.
 *
 * @param body Response body.
 */
export function parseOverview( body: unknown ): DesignerOverview | null {
	if ( ! isRecord( body ) || ! isRecord( body.limits ) ) {
		return null;
	}

	const bases = list( body.bases, parseBase );
	const cliparts = list( body.cliparts, parseAsset );
	const uploads = list( body.uploads, parseAsset );
	const fonts = list( body.fonts, ( entry ) => {
		const weights = isRecord( entry )
			? list( entry.weights, ( weight ) =>
					isInt( weight, 100 ) ? weight : null
				)
			: null;

		return isRecord( entry ) && isString( entry.family ) && weights !== null
			? { family: entry.family, weights }
			: null;
	} );
	const products = list( body.products, ( entry ) =>
		isRecord( entry ) &&
		isInt( entry.id, 1 ) &&
		isInt( entry.base_id, 1 ) &&
		isString( entry.title ) &&
		isString( entry.status ) &&
		typeof entry.in_shop === 'boolean' &&
		isString( entry.updated_at )
			? {
					id: entry.id,
					baseId: entry.base_id,
					title: entry.title,
					status: entry.status,
					state: shopState( entry.state ),
					change: entry.change === true,
					inShop: entry.in_shop,
					image:
						isString( entry.image ) &&
						/^image\/(png|jpeg|webp)$/.test( entry.image )
							? entry.image
							: null,
					imageKey: isString( entry.image_key )
						? entry.image_key
						: null,
					updatedAt: entry.updated_at,
				}
			: null
	);
	const deleted = list( body.deleted ?? [], ( entry ) =>
		isRecord( entry ) &&
		isInt( entry.id, 1 ) &&
		isString( entry.title ) &&
		isString( entry.base ) &&
		( entry.preview === null || isString( entry.preview ) ) &&
		typeof entry.in_shop === 'boolean'
			? {
					id: entry.id,
					title: entry.title,
					base: entry.base,
					preview: entry.preview,
					inShop: entry.in_shop,
				}
			: null
	);
	const limits = body.limits;

	return bases === null ||
		cliparts === null ||
		uploads === null ||
		fonts === null ||
		products === null ||
		deleted === null ||
		! isInt( limits.max_upload_bytes, 1 ) ||
		! isInt( limits.max_objects, 1 ) ||
		! isInt( limits.price_decimals ) ||
		limits.price_decimals > 4
		? null
		: {
				creator: isString( body.creator ) ? body.creator : '',
				bases,
				cliparts,
				uploads,
				fonts,
				products,
				deleted,
				maxUploadBytes: limits.max_upload_bytes,
				maxObjects: limits.max_objects,
				priceDecimals: limits.price_decimals,
				digitizationFee: isString( limits.digitization_fee )
					? limits.digitization_fee
					: '0.0000',
			};
}

/**
 * Validates a designer product.
 *
 * @param body Response body.
 */
export function parseProduct( body: unknown ): DesignerProduct | null {
	if (
		! isRecord( body ) ||
		! isInt( body.id, 1 ) ||
		! isInt( body.base_id, 1 ) ||
		typeof body.in_shop !== 'boolean'
	) {
		return null;
	}

	const pending = parsePending( body.pending );
	const live = parseLive( body.live );
	const rejection = parseRejection( body.rejection );
	// An answer from before phase 56 has none.
	const assets =
		body.assets === undefined ? [] : list( body.assets, parseAsset );

	if (
		pending === undefined ||
		live === undefined ||
		rejection === undefined ||
		assets === null
	) {
		return null;
	}

	if ( body.draft === null ) {
		return {
			id: body.id,
			baseId: body.base_id,
			inShop: body.in_shop,
			state: shopState( body.state ),
			draft: null,
			pending,
			live,
			rejection,
			assets,
		};
	}

	const draft = body.draft;

	if ( ! isRecord( draft ) ) {
		return null;
	}

	const colors = strings( draft.colors );
	const sizes = strings( draft.sizes );
	const design = parseDesign( draft.design );

	if (
		colors === null ||
		sizes === null ||
		design === null ||
		! isInt( draft.number, 1 ) ||
		! isString( draft.title ) ||
		! isString( draft.description ) ||
		( draft.profit_kind !== 'percent' && draft.profit_kind !== 'fixed' ) ||
		! isString( draft.profit_value ) ||
		( draft.price !== null && ! isString( draft.price ) ) ||
		! isString( draft.updated_at )
	) {
		return null;
	}

	return {
		id: body.id,
		baseId: body.base_id,
		inShop: body.in_shop,
		state: shopState( body.state ),
		draft: {
			number: draft.number,
			postfix: isString( draft.postfix ) ? draft.postfix : draft.title,
			title: draft.title,
			description: draft.description,
			colors,
			sizes,
			extras:
				draft.extras === null || draft.extras === undefined
					? null
					: strings( draft.extras ),
			design,
			profitKind: draft.profit_kind,
			profitValue: draft.profit_value,
			price: draft.price,
			primaryImage: isString( draft.primary_image )
				? draft.primary_image
				: null,
			...( isInt( draft.base_version, 1 )
				? { baseVersion: draft.base_version }
				: {} ),
			updatedAt: draft.updated_at,
		},
		pending,
		live,
		rejection,
		assets,
	};
}

/**
 * The live version: null without one, undefined when invalid.
 *
 * @param value Response field (missing: none).
 */
function parseLive( value: unknown ): DesignerLive | null | undefined {
	if ( value === null || value === undefined ) {
		return null;
	}

	if (
		! isRecord( value ) ||
		! isInt( value.number, 1 ) ||
		! isString( value.title ) ||
		( value.price !== null && ! isString( value.price ) )
	) {
		return undefined;
	}

	const images = Array.isArray( value.images )
		? value.images.flatMap( ( item ) =>
				isRecord( item ) &&
				isString( item.image ) &&
				isString( item.label )
					? [
							{
								image: item.image,
								label: item.label,
								url: isString( item.url ) ? item.url : null,
								large: isString( item.large )
									? item.large
									: null,
							},
						]
					: []
			)
		: [];

	return {
		number: value.number,
		title: value.title,
		price: value.price,
		images,
		primaryImage: isString( value.primary_image )
			? value.primary_image
			: null,
	};
}

/**
 * The rejection: null without one, undefined when invalid.
 *
 * @param value Response field (missing: none).
 */
function parseRejection(
	value: unknown
): DesignerRejection | null | undefined {
	if ( value === null || value === undefined ) {
		return null;
	}

	if (
		! isRecord( value ) ||
		! isInt( value.number, 1 ) ||
		! isString( value.note ) ||
		! isString( value.decided_at )
	) {
		return undefined;
	}

	return {
		number: value.number,
		note: value.note,
		decidedAt: value.decided_at,
	};
}

/**
 * The waiting version: null when none waits, undefined when invalid.
 *
 * @param value Response field (missing: none waits).
 */
function parsePending( value: unknown ): DesignerPending | null | undefined {
	if ( value === null || value === undefined ) {
		return null;
	}

	if (
		! isRecord( value ) ||
		! isInt( value.number, 1 ) ||
		! isString( value.title ) ||
		( value.price !== null && ! isString( value.price ) ) ||
		! isString( value.submitted_at )
	) {
		return undefined;
	}

	return {
		number: value.number,
		title: value.title,
		price: value.price,
		submittedAt: value.submitted_at,
	};
}

/**
 * The designer's state.
 *
 * @param signal Abort signal.
 */
export function getDesigner(
	signal?: AbortSignal
): Promise< ApiResult< DesignerOverview > > {
	return request(
		{ path: PATH, ...( signal === undefined ? {} : { signal } ) },
		parseOverview
	);
}

/**
 * Uploads an image.
 *
 * @param file The image.
 */
export function uploadDesignerImage(
	file: File
): Promise< ApiResult< DesignerAsset > > {
	const body = new FormData();
	body.append( 'file', file );

	return request(
		{ path: `${ PATH }/uploads`, method: 'POST', body },
		parseAsset
	);
}

/**
 * Deletes an upload.
 *
 * @param id Asset id.
 */
export function deleteDesignerImage(
	id: number
): Promise< ApiResult< DesignerOverview > > {
	return request(
		{ path: `${ PATH }/uploads/${ id }`, method: 'DELETE' },
		parseOverview
	);
}

/**
 * Starts a designer product.
 *
 * @param baseId Base product.
 */
export function createDesignerProduct(
	baseId: number,
	color: string | null = null
): Promise< ApiResult< DesignerProduct > > {
	return request(
		{
			path: `${ PATH }/products`,
			method: 'POST',
			data:
				color === null
					? { base_id: baseId }
					: { base_id: baseId, color },
		},
		parseProduct
	);
}

/**
 * "Copy design": a new product with the setup of this one, as a draft
 * (ADR-096 pkt. 7).
 *
 * @param id Designer product to copy.
 */
export function copyDesignerProduct(
	id: number
): Promise< ApiResult< DesignerProduct > > {
	return request(
		{ path: `${ PATH }/products/${ id }/copy`, method: 'POST' },
		parseProduct
	);
}

/** A base product an embroidered design can be used on (phase 74). */
export interface DesignerMoveTarget {
	readonly id: number;
	readonly name: string;
}

/** A design used on another product, and what did not come along as it was. */
export interface DesignerMoved {
	readonly product: DesignerProduct;
	/** Names of the sides left out: the target had no room for them. */
	readonly dropped: readonly string[];
	/** Names of the target's sides where the design was made smaller. */
	readonly smaller: readonly string[];
}

/**
 * The products an embroidered design can be used on: the same embroidery
 * on another product, without a new digitization fee (ADR-133).
 *
 * @param id Designer product.
 */
export function getDesignerMoveTargets(
	id: number
): Promise< ApiResult< DesignerMoveTarget[] > > {
	return request(
		{ path: `${ PATH }/products/${ id }/move`, method: 'GET' },
		( body ) =>
			isRecord( body )
				? list( body.bases, ( entry ) =>
						isRecord( entry ) &&
						isInt( entry.id, 1 ) &&
						typeof entry.name === 'string'
							? { id: entry.id, name: entry.name }
							: null
					)
				: null
	);
}

/**
 * "Use on another product": a new draft on that product with the design in
 * the same millimetres (phase 74).
 *
 * @param id     Designer product.
 * @param baseId The other product.
 */
export function moveDesignerProduct(
	id: number,
	baseId: number
): Promise< ApiResult< DesignerMoved > > {
	return request(
		{
			path: `${ PATH }/products/${ id }/move`,
			method: 'POST',
			data: { base_id: baseId },
		},
		parseMoved
	);
}

/**
 * Validates a product answer with what did not come along as it was.
 *
 * @param body Response body.
 */
function parseMoved( body: unknown ): DesignerMoved | null {
	const product = parseProduct( body );
	const moved = isRecord( body ) ? body.moved : null;

	if ( product === null || ! isRecord( moved ) ) {
		return null;
	}

	const dropped = strings( moved.dropped );
	const smaller = strings( moved.smaller );

	return dropped === null || smaller === null
		? null
		: { product, dropped, smaller };
}

/** Another of the creator's products whose design can come in (phase 74). */
export interface DesignerImportSource {
	readonly id: number;
	readonly title: string;
}

/**
 * The creator's other products whose embroidered design can come into this
 * one: the same embroidery, no new digitization fee (ADR-133).
 *
 * @param id Designer product.
 */
export function getDesignerImportSources(
	id: number
): Promise< ApiResult< DesignerImportSource[] > > {
	return request(
		{ path: `${ PATH }/products/${ id }/import`, method: 'GET' },
		( body ) =>
			isRecord( body )
				? list( body.products, ( entry ) =>
						isRecord( entry ) &&
						isInt( entry.id, 1 ) &&
						typeof entry.title === 'string'
							? { id: entry.id, title: entry.title }
							: null
					)
				: null
	);
}

/**
 * "Get the design from another product": that product's embroidered design
 * into this draft, in the same millimetres (phase 74).
 *
 * @param id   The draft's designer product.
 * @param from The product the design comes from.
 */
export function importDesignerDesign(
	id: number,
	from: number
): Promise< ApiResult< DesignerMoved > > {
	return request(
		{
			path: `${ PATH }/products/${ id }/import`,
			method: 'POST',
			data: { from },
		},
		parseMoved
	);
}

const SHOP_STATES: readonly DesignerShopState[] = [
	'in_shop',
	'hidden',
	'waiting',
	'approved',
	'rejected',
	'retired',
	'draft',
];

/**
 * The waiting version of a designer product in the section Products: null
 * when there is none, undefined when malformed.
 *
 * @param value Value.
 */
function parseShopPending(
	value: unknown
): DesignerShopProduct[ 'pending' ] | undefined {
	if ( value === null ) {
		return null;
	}

	if (
		! isRecord( value ) ||
		! isInt( value.number, 1 ) ||
		( value.price !== null &&
			! ( isString( value.price ) && DECIMAL.test( value.price ) ) ) ||
		! isString( value.submitted_at )
	) {
		return undefined;
	}

	return {
		number: value.number,
		price: value.price,
		submittedAt: value.submitted_at,
	};
}

/**
 * A designer product of `GET /me/designer/products`, or null.
 *
 * @param value Value.
 */
function parseShopProduct( value: unknown ): DesignerShopProduct | null {
	if (
		! isRecord( value ) ||
		! isInt( value.id, 1 ) ||
		! isString( value.title ) ||
		! SHOP_STATES.includes( value.state as DesignerShopState ) ||
		! isString( value.currency ) ||
		( value.price !== null &&
			! ( isString( value.price ) && DECIMAL.test( value.price ) ) ) ||
		( value.url !== null && ! isString( value.url ) ) ||
		typeof value.draft !== 'boolean'
	) {
		return null;
	}

	const pending = parseShopPending( value.pending );
	const rejection = parseRejection( value.rejection );

	if ( pending === undefined || rejection === undefined ) {
		return null;
	}

	return {
		id: value.id,
		title: value.title,
		state: value.state as DesignerShopState,
		currency: value.currency,
		price: value.price,
		url:
			value.url === null
				? null
				: readSameOriginUrl( value.url, window.location.origin ),
		pending,
		rejection,
		draft: value.draft,
	};
}

/**
 * Validates `GET /me/designer/products`.
 *
 * @param body Response body.
 */
export function parseShopProducts(
	body: unknown
): DesignerShopProduct[] | null {
	return list( body, parseShopProduct );
}

/**
 * The creator's designer products with their state (step 30.14).
 *
 * @param signal Abort signal.
 */
export function getDesignerShopProducts(
	signal?: AbortSignal
): Promise< ApiResult< DesignerShopProduct[] > > {
	return request(
		{
			path: `${ PATH }/products`,
			...( signal === undefined ? {} : { signal } ),
		},
		parseShopProducts
	);
}

/**
 * A designer product with its draft.
 *
 * @param id     Designer product.
 * @param signal Abort signal.
 */
export function getDesignerProduct(
	id: number,
	signal?: AbortSignal
): Promise< ApiResult< DesignerProduct > > {
	return request(
		{
			path: `${ PATH }/products/${ id }`,
			...( signal === undefined ? {} : { signal } ),
		},
		parseProduct
	);
}

export interface DraftChanges {
	readonly title: string;
	readonly description: string;
	readonly colors: readonly string[];
	readonly sizes: readonly string[];
	/** The ticked values of the third choice (phase 81); null for all, absent to keep them. */
	readonly extras?: readonly string[] | null;
	readonly profitKind: ProfitKind;
	readonly profitValue: string;
	readonly design: DesignDocument;
	/** The product's image, `<side>:<colour>`; null for the first colour's first side. */
	readonly primaryImage?: string | null;
	/** The creator confirmed a name another product has (ADR-124). */
	readonly sameName?: boolean;
	/** The name addition the editor opened with: unchanged, the stored name stays (ADR-124). */
	readonly titleBase?: string;
}

/**
 * Saves the draft.
 *
 * @param id      Designer product.
 * @param changes The draft.
 */
export function saveDesignerDraft(
	id: number,
	changes: DraftChanges
): Promise< ApiResult< DesignerProduct > > {
	return request(
		{
			path: `${ PATH }/products/${ id }`,
			method: 'PATCH',
			data: {
				title: changes.title,
				description: changes.description,
				colors: changes.colors,
				sizes: changes.sizes,
				profit_kind: changes.profitKind,
				profit_value: changes.profitValue,
				design: changes.design,
				primary_image: changes.primaryImage ?? null,
				same_name: changes.sameName === true,
				...( changes.extras === undefined
					? {}
					: { extras: changes.extras } ),
				...( changes.titleBase === undefined
					? {}
					: { title_base: changes.titleBase } ),
			},
		},
		parseProduct
	);
}

/**
 * Deletes a designer product that never left the draft.
 *
 * @param id Designer product.
 */
export function deleteDesignerProduct(
	id: number
): Promise< ApiResult< DesignerOverview > > {
	return request(
		{ path: `${ PATH }/products/${ id }`, method: 'DELETE' },
		parseOverview
	);
}

/**
 * Sends one rendered file of the submission (`print:<side>` or
 * `mockup:<side>:<colour>`).
 *
 * @param id   Designer product.
 * @param slot Slot.
 * @param file The rendered image.
 * @param name File name (its extension matches the type).
 */
/** The state of a draft's finished-product photos. */
export interface DesignerPreview {
	readonly status: 'none' | 'pending' | 'failed' | 'done';
	readonly images: readonly {
		readonly side: string;
		readonly color: string;
		readonly url: string;
		/** The main image it would be, `<key>` of `<key>:<colour>` (step 57.22). */
		readonly choice?: string;
		/** What it shows, e.g. "Left side"; only with a choice. */
		readonly label?: string;
	}[];
}

/**
 * A preview's answer.
 *
 * @param body Body.
 */
export function parsePreview( body: unknown ): DesignerPreview | null {
	if ( ! isRecord( body ) || ! Array.isArray( body.images ) ) {
		return null;
	}

	const { status } = body;
	const images = body.images.flatMap(
		( image ): DesignerPreview[ 'images' ][ number ][] => {
			if (
				! isRecord( image ) ||
				! isString( image.side ) ||
				! isString( image.color ) ||
				! isString( image.url ) ||
				! image.url.startsWith( 'data:image/' )
			) {
				return [];
			}

			const parsed = {
				side: image.side,
				color: image.color,
				url: image.url,
			};

			// A choice only with its name, and only of a main image's form.
			return isString( image.choice ) &&
				isString( image.label ) &&
				/^[a-z0-9_-]{1,40}$/.test( image.choice )
				? [ { ...parsed, choice: image.choice, label: image.label } ]
				: [ parsed ];
		}
	);

	return status === 'none' ||
		status === 'pending' ||
		status === 'failed' ||
		status === 'done'
		? { status, images }
		: null;
}

/**
 * Starts the finished product's photos of the saved draft.
 *
 * @param id    Designer product.
 * @param color One of the draft's colours (step 57.22); its first without.
 * @param size  One of the draft's sizes, e.g. a phone model (phase 83); its first without.
 */
export function startPreview(
	id: number,
	color?: string,
	size?: string
): Promise< ApiResult< true > > {
	const data = {
		...( color === undefined ? {} : { color } ),
		...( size === undefined ? {} : { size } ),
	};

	return request(
		{
			path: `${ PATH }/products/${ id }/preview`,
			method: 'POST',
			...( Object.keys( data ).length === 0 ? {} : { data } ),
		},
		() => true
	);
}

/**
 * The state of the finished product's photos.
 *
 * @param id Designer product.
 */
export function fetchPreview(
	id: number
): Promise< ApiResult< DesignerPreview > > {
	return request(
		{ path: `${ PATH }/products/${ id }/preview` },
		parsePreview
	);
}

export function uploadSubmissionFile(
	id: number,
	slot: string,
	file: Blob,
	name: string
): Promise< ApiResult< DesignerProduct > > {
	const body = new FormData();
	body.append( 'slot', slot );
	body.append( 'file', file, name );

	return request(
		{ path: `${ PATH }/products/${ id }/files`, method: 'POST', body },
		parseProduct
	);
}

/**
 * Gives a colour a copy of the mockup of a colour that looks the same on
 * the side (phase 78): nothing is drawn or sent again.
 *
 * @param id   Designer product.
 * @param slot The colour's mockup slot.
 * @param same The mockup slot already sent.
 */
export function copySubmissionFile(
	id: number,
	slot: string,
	same: string
): Promise< ApiResult< DesignerProduct > > {
	const body = new FormData();
	body.append( 'slot', slot );
	body.append( 'same', same );

	return request(
		{ path: `${ PATH }/products/${ id }/files`, method: 'POST', body },
		parseProduct
	);
}

/**
 * Sends the draft for approval.
 *
 * @param id Designer product.
 */
export function submitDesign(
	id: number
): Promise< ApiResult< DesignerProduct > > {
	return request(
		{ path: `${ PATH }/products/${ id }/submit`, method: 'POST' },
		parseProduct
	);
}

/**
 * Withdraws the waiting version; a new draft continues it.
 *
 * @param id Designer product.
 */
export function withdrawDesign(
	id: number
): Promise< ApiResult< DesignerProduct > > {
	return request(
		{ path: `${ PATH }/products/${ id }/withdraw`, method: 'POST' },
		parseProduct
	);
}

/**
 * Drops the change of a product in the shop.
 *
 * @param id Designer product.
 */
export function discardChange(
	id: number
): Promise< ApiResult< DesignerProduct > > {
	return request(
		{ path: `${ PATH }/products/${ id }/discard`, method: 'POST' },
		parseProduct
	);
}

/**
 * Takes a product out of the shop or puts it back.
 *
 * @param id        Designer product.
 * @param published Whether it is to be in the shop.
 */
export function setShopPublished(
	id: number,
	published: boolean
): Promise< ApiResult< DesignerProduct > > {
	return request(
		{
			path: `${ PATH }/products/${ id }/shop`,
			method: 'POST',
			data: { published },
		},
		parseProduct
	);
}

/**
 * Another image for a product in the shop, without a new approval (ADR-096).
 *
 * @param id    Designer product.
 * @param image `<side>:<colour>`.
 */
export function setDesignerImage(
	id: number,
	image: string
): Promise< ApiResult< DesignerProduct > > {
	return request(
		{
			path: `${ PATH }/products/${ id }/image`,
			method: 'POST',
			data: { image },
		},
		parseProduct
	);
}

/**
 * Starts a change of a product in the shop: a new draft of the live version.
 *
 * @param id Designer product.
 */
export function startChange(
	id: number
): Promise< ApiResult< DesignerProduct > > {
	return request(
		{ path: `${ PATH }/products/${ id }/change`, method: 'POST' },
		parseProduct
	);
}

const IMAGE_DATA_URL = /^data:image\/(png|jpeg|webp);base64,/;

/**
 * A file as a `data:` URL, or null.
 *
 * @param asset      The asset.
 * @param asset.id   Asset id.
 * @param asset.mime Its type.
 * @param signal     Abort signal.
 */
export function designerAssetUrl(
	asset: { readonly id: number; readonly mime: string },
	signal?: AbortSignal
): Promise< string | null > {
	return fileUrl( `${ PATH }/assets/${ asset.id }`, asset.mime, signal );
}

/**
 * A clipart's atlas (ADR-121) as a `data:` URL, or null.
 *
 * @param id     Asset id.
 * @param signal Abort signal.
 */
export function clipartAtlasUrl(
	id: number,
	signal?: AbortSignal
): Promise< string | null > {
	return fileUrl( `${ PATH }/assets/${ id }?atlas=1`, 'image/png', signal );
}

/**
 * The picture of one of the creator's designs on its card (phase 65) as a
 * `data:` URL, or null.
 *
 * @param id     Designer product.
 * @param type   The picture's type.
 * @param signal Abort signal.
 */
export function designCardUrl(
	id: number,
	type: string,
	signal?: AbortSignal
): Promise< string | null > {
	return fileUrl( `${ PATH }/products/${ id }/card`, type, signal );
}

/**
 * Keeps the small picture of a draft the browser drew when it was saved
 * (phase 65).
 *
 * @param id   Designer product.
 * @param file The JPEG.
 */
export function uploadDraftPreview(
	id: number,
	file: Blob
): Promise< ApiResult< boolean > > {
	const body = new FormData();
	body.append( 'file', file, 'draft.jpg' );

	return request(
		{ path: `${ PATH }/products/${ id }/card`, method: 'POST', body },
		( value ) => ( isRecord( value ) && value.saved === true ? true : null )
	);
}

/**
 * A deleted design's picture as a `data:` URL, or null.
 *
 * @param id     Designer product.
 * @param type   The picture's type.
 * @param signal Abort signal.
 */
export function deletedDesignUrl(
	id: number,
	type: string,
	signal?: AbortSignal
): Promise< string | null > {
	return fileUrl( `${ PATH }/deleted/${ id }/preview`, type, signal );
}

/**
 * Deletes a deleted design for good.
 *
 * @param id Designer product.
 */
export function purgeDesign(
	id: number
): Promise< ApiResult< DesignerOverview > > {
	return request(
		{ path: `${ PATH }/deleted/${ id }`, method: 'DELETE' },
		parseOverview
	);
}

/**
 * A file as a `data:` URL, or null.
 *
 * @param path   Path.
 * @param mime   Its type.
 * @param signal Abort signal.
 */
async function fileUrl(
	path: string,
	mime: string,
	signal?: AbortSignal
): Promise< string | null > {
	const result = await requestFile(
		{
			path,
			...( signal === undefined ? {} : { signal } ),
		},
		mime
	);

	if ( ! result.ok ) {
		return null;
	}

	return new Promise( ( resolve ) => {
		const reader = new FileReader();
		reader.onload = () =>
			resolve(
				typeof reader.result === 'string' &&
					IMAGE_DATA_URL.test( reader.result )
					? reader.result
					: null
			);
		reader.onerror = () => resolve( null );
		reader.readAsDataURL( result.data );
	} );
}

/**
 * A product's state; a draft when it is not known.
 *
 * @param value Value.
 */
function shopState( value: unknown ): DesignerShopState {
	return SHOP_STATES.includes( value as DesignerShopState )
		? ( value as DesignerShopState )
		: 'draft';
}
