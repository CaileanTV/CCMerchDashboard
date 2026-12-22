/**
 * A mockup PSD with smart objects: the administrator's browser reads it (it
 * is never uploaded) and keeps what a creator's browser needs to draw the
 * mockup: the layers around each design, in one image (the atlas), and each
 * smart object's warp. Smart objects with "design" in their name take the
 * print file; "højre"/"right" shows its right end, "venstre"/"left" its left
 * end, anything else its middle.
 *
 * Hidden layers and groups are left out. Layers in a normal blend are merged.
 * Layer masks, of layers and of groups, are applied (phase 85). A Levels
 * layer on all channels, in groups that pass through, becomes a step of its
 * own with its masks (step 85.5: Podbase's Tough scenes have one). Effects
 * and other adjustment layers cannot be redrawn: they are named in
 * `warnings`, and the administrator can merge them in Photoshop.
 */
import { readPsd } from 'ag-psd';
import type { Layer, LevelsAdjustmentChannel, Psd } from 'ag-psd';

import { FLAT_MESH } from '../dashboard/sections/designer/scene';
import type {
	Pixels,
	Scene,
	SceneBlend,
	SceneDesign,
	SceneLevels,
	SceneRect,
	SceneStep,
} from '../dashboard/sections/designer/scene';
import { MAX_PIXELS, TemplateError } from './psd-template';

/** The longest side of a mockup: a shop image needs no more. */
export const MAX_SCENE_SIDE = 2000;

/** The width the atlas is filled to before a new one row starts. */
const ATLAS_WIDTH = 4096;

export interface SceneOptions {
	/**
	 * A colour fill that a design is clipped to only gives the design its
	 * shape and is not drawn (ADR-149): the provider's scenes mark the print
	 * area with a coloured fill, which a print with transparent parts would
	 * otherwise show.
	 */
	readonly fillsAsMasks?: boolean;
	/** The scene's longest side, at most MAX_SCENE_SIDE. */
	readonly maxSide?: number;
}

export interface PsdScene {
	readonly scene: Scene;
	readonly atlas: Pixels;
	/** The design layers found. */
	readonly designs: readonly string[];
	/** What could not be redrawn. */
	readonly warnings: readonly string[];
}

const BLENDS: Readonly< Record< string, SceneBlend > > = {
	normal: 'normal',
	multiply: 'multiply',
	screen: 'screen',
	overlay: 'overlay',
	darken: 'darken',
	lighten: 'lighten',
	'color dodge': 'color-dodge',
	'color burn': 'color-burn',
	'hard light': 'hard-light',
	'darker color': 'darker-color',
};

/** A part of the document at the scene's scale. */
interface Piece {
	readonly left: number;
	readonly top: number;
	readonly width: number;
	readonly height: number;
	readonly data: Uint8ClampedArray;
}

/**
 * Whether the bottom layer is the PSD's background (ADR-114): named so
 * (Photoshop's "Background"/"Baggrund"), or one opaque colour over the whole
 * document. An image without background leaves it out, as a PNG export with
 * the layer hidden.
 *
 * @param layer  The layer.
 * @param image  Its pixels on the document.
 * @param width  Document width.
 * @param height Document height.
 */
export function isBackdrop(
	layer: Layer,
	image: Piece,
	width: number,
	height: number
): boolean {
	if (
		/^(background|baggrund|hintergrund|arrière-plan)$/i.test(
			( layer.name ?? '' ).trim()
		)
	) {
		return true;
	}

	if (
		image.left > 0 ||
		image.top > 0 ||
		image.left + image.width < width ||
		image.top + image.height < height
	) {
		return false;
	}

	const { data } = image;
	const first = [ data[ 0 ] ?? 0, data[ 1 ] ?? 0, data[ 2 ] ?? 0 ];

	for ( let row = 0; row < 16; row++ ) {
		for ( let column = 0; column < 16; column++ ) {
			const x = Math.floor( ( column * ( image.width - 1 ) ) / 15 );
			const y = Math.floor( ( row * ( image.height - 1 ) ) / 15 );
			const at = ( y * image.width + x ) * 4;

			if (
				( data[ at + 3 ] ?? 0 ) < 255 ||
				Math.abs( ( data[ at ] ?? 0 ) - ( first[ 0 ] ?? 0 ) ) > 8 ||
				Math.abs( ( data[ at + 1 ] ?? 0 ) - ( first[ 1 ] ?? 0 ) ) > 8 ||
				Math.abs( ( data[ at + 2 ] ?? 0 ) - ( first[ 2 ] ?? 0 ) ) > 8
			) {
				return false;
			}
		}
	}

	return true;
}

/** A visible layer with what its groups give it. */
interface Visible {
	readonly layer: Layer;
	readonly opacity: number;
	/** The groups around it that have a mask. */
	readonly groups: readonly Layer[];
	/** Whether a group around it is drawn on its own (blends other than pass through). */
	readonly isolated: boolean;
}

/**
 * Whether a layer has a pixel mask to apply.
 *
 * @param layer The layer.
 */
function hasMask( layer: Layer ): boolean {
	return (
		layer.mask !== undefined &&
		layer.mask.disabled !== true &&
		layer.mask.imageData !== undefined
	);
}

/**
 * The visible layers, bottom first, with the opacity and masks of their groups.
 *
 * @param children Layers and groups.
 * @param opacity  The groups' opacity.
 * @param warnings Receives what cannot be redrawn.
 * @param groups   The groups' masks.
 * @param isolated Whether a group around them is drawn on its own.
 */
function visible(
	children: readonly Layer[],
	opacity: number,
	warnings: Set< string >,
	groups: readonly Layer[] = [],
	isolated = false
): Visible[] {
	return children.flatMap( ( layer ) => {
		if ( layer.hidden === true ) {
			return [];
		}

		if ( layer.children !== undefined ) {
			if (
				layer.blendMode !== undefined &&
				layer.blendMode !== 'pass through' &&
				layer.blendMode !== 'normal'
			) {
				warnings.add( layer.name ?? '' );
			}

			return visible(
				layer.children,
				opacity * ( layer.opacity ?? 1 ),
				warnings,
				hasMask( layer ) ? [ ...groups, layer ] : groups,
				isolated ||
					( layer.blendMode !== undefined &&
						layer.blendMode !== 'pass through' )
			);
		}

		return [ { layer, opacity, groups, isolated } ];
	} );
}

/**
 * A Levels layer's values, or null when it is none or cannot be redrawn
 * (values per channel).
 *
 * @param layer The layer.
 */
export function levelsOf(
	layer: Layer
): Pick< SceneLevels, 'black' | 'white' | 'gamma' | 'low' | 'high' > | null {
	const adjustment = layer.adjustment;

	if (
		adjustment?.type !== 'levels' ||
		adjustment.rgb === undefined ||
		( layer.blendMode !== undefined && layer.blendMode !== 'normal' )
	) {
		return null;
	}

	const plain = ( channel: LevelsAdjustmentChannel | undefined ) =>
		channel === undefined ||
		( channel.shadowInput === 0 &&
			channel.highlightInput === 255 &&
			channel.shadowOutput === 0 &&
			channel.highlightOutput === 255 &&
			channel.midtoneInput === 1 );

	if (
		! plain( adjustment.red ) ||
		! plain( adjustment.green ) ||
		! plain( adjustment.blue )
	) {
		return null;
	}

	const { rgb } = adjustment;
	const byte = ( value: number ) =>
		Math.min( 255, Math.max( 0, Math.round( value ) ) );
	const black = byte( rgb.shadowInput );
	const white = byte( rgb.highlightInput );
	const gamma = Number( rgb.midtoneInput.toFixed( 2 ) );

	return white - black >= 2 && gamma >= 0.1 && gamma <= 9.99
		? {
				black,
				white,
				gamma,
				low: byte( rgb.shadowOutput ),
				high: byte( rgb.highlightOutput ),
			}
		: null;
}

/**
 * Whether a layer has an effect, a mask or an adjustment that is left out.
 *
 * @param layer The layer.
 */
function hasLoss( layer: Layer ): boolean {
	const effects = Object.entries( layer.effects ?? {} ).some(
		( [ key, value ] ) =>
			key !== 'scale' &&
			( Array.isArray( value )
				? value.some( ( effect ) => effect.enabled === true )
				: typeof value === 'object' &&
					value !== null &&
					( value as { enabled?: boolean } ).enabled === true )
	);

	return (
		effects ||
		layer.adjustment !== undefined ||
		( layer.mask !== undefined &&
			layer.mask.disabled !== true &&
			! hasMask( layer ) )
	);
}

/**
 * A layer's pixels at the scene's scale.
 *
 * @param layer The layer.
 * @param scale The scale, at most 1.
 */
function piece( layer: Layer, scale: number ): Piece | null {
	const source = layer.imageData;

	if ( source === undefined || source.width === 0 || source.height === 0 ) {
		return null;
	}

	if ( ! (
		source.data instanceof Uint8ClampedArray ||
		source.data instanceof Uint8Array
	) ) {
		throw new TemplateError( 'depth' );
	}

	const left = Math.floor( ( layer.left ?? 0 ) * scale );
	const top = Math.floor( ( layer.top ?? 0 ) * scale );
	const width =
		Math.ceil( ( ( layer.left ?? 0 ) + source.width ) * scale ) - left;
	const height =
		Math.ceil( ( ( layer.top ?? 0 ) + source.height ) * scale ) - top;
	const sums = new Float64Array( width * height * 5 );

	for ( let y = 0; y < source.height; y++ ) {
		const row = Math.floor( ( y + ( layer.top ?? 0 ) ) * scale ) - top;

		for ( let x = 0; x < source.width; x++ ) {
			const at = ( y * source.width + x ) * 4;
			const alpha = source.data[ at + 3 ] as number;
			const to =
				( row * width +
					Math.floor( ( x + ( layer.left ?? 0 ) ) * scale ) -
					left ) *
				5;

			sums[ to ] =
				( sums[ to ] as number ) +
				( source.data[ at ] as number ) * alpha;
			sums[ to + 1 ] =
				( sums[ to + 1 ] as number ) +
				( source.data[ at + 1 ] as number ) * alpha;
			sums[ to + 2 ] =
				( sums[ to + 2 ] as number ) +
				( source.data[ at + 2 ] as number ) * alpha;
			sums[ to + 3 ] = ( sums[ to + 3 ] as number ) + alpha;
			sums[ to + 4 ] = ( sums[ to + 4 ] as number ) + 1;
		}
	}

	const data = new Uint8ClampedArray( width * height * 4 );

	for ( let index = 0; index < width * height; index++ ) {
		const weight = sums[ index * 5 + 3 ] as number;

		if ( weight > 0 ) {
			data[ index * 4 ] = ( sums[ index * 5 ] as number ) / weight;
			data[ index * 4 + 1 ] =
				( sums[ index * 5 + 1 ] as number ) / weight;
			data[ index * 4 + 2 ] =
				( sums[ index * 5 + 2 ] as number ) / weight;
			data[ index * 4 + 3 ] =
				weight / ( sums[ index * 5 + 4 ] as number );
		}
	}

	return { left, top, width, height, data };
}

/**
 * A layer's mask at the scene's scale, one byte a pixel of the document:
 * the mask's own value inside its box, its default colour outside.
 *
 * @param layer  The layer or group.
 * @param scale  The scene's scale.
 * @param width  Scene width.
 * @param height Scene height.
 */
function maskOf(
	layer: Layer,
	scale: number,
	width: number,
	height: number
): Uint8ClampedArray {
	const mask = layer.mask;
	const out = new Uint8ClampedArray( width * height ).fill(
		mask?.defaultColor ?? 0
	);
	const source = mask?.imageData;

	if ( mask === undefined || source === undefined ) {
		return out.fill( 255 );
	}

	const left = mask.left ?? 0;
	const top = mask.top ?? 0;

	for ( let y = 0; y < height; y++ ) {
		const row = Math.floor( ( y + 0.5 ) / scale ) - top;

		if ( row < 0 || row >= source.height ) {
			continue;
		}

		for ( let x = 0; x < width; x++ ) {
			const column = Math.floor( ( x + 0.5 ) / scale ) - left;

			if ( column >= 0 && column < source.width ) {
				out[ y * width + x ] = source.data[
					( row * source.width + column ) * 4
				] as number;
			}
		}
	}

	return out;
}

/**
 * The masks of a layer and its groups, multiplied, or null without any.
 *
 * @param item   The layer.
 * @param scale  The scene's scale.
 * @param width  Scene width.
 * @param height Scene height.
 */
function masksOf(
	item: Visible,
	scale: number,
	width: number,
	height: number
): Uint8ClampedArray | null {
	const layers = [
		...item.groups,
		...( hasMask( item.layer ) ? [ item.layer ] : [] ),
	];
	let alpha: Uint8ClampedArray | null = null;

	for ( const layer of layers ) {
		const own = maskOf( layer, scale, width, height );

		alpha =
			alpha === null
				? own
				: alpha.map(
						( value, index ) =>
							( value * ( own[ index ] as number ) ) / 255
					);
	}

	return alpha;
}

/**
 * A piece with a scene-size mask multiplied into its alpha.
 *
 * @param image The piece.
 * @param mask  The mask.
 * @param width Scene width.
 */
function masked( image: Piece, mask: Uint8ClampedArray, width: number ): Piece {
	const data = new Uint8ClampedArray( image.data );
	const height = mask.length / width;

	for ( let row = 0; row < image.height; row++ ) {
		const y = row + image.top;

		for ( let column = 0; column < image.width; column++ ) {
			const x = column + image.left;
			const at = ( row * image.width + column ) * 4 + 3;
			const value =
				x < 0 || y < 0 || x >= width || y >= height
					? 0
					: ( mask[ y * width + x ] as number );

			data[ at ] = ( ( data[ at ] as number ) * value ) / 255;
		}
	}

	return { ...image, data };
}

/**
 * Lays a piece on a document-size layer in a normal blend.
 *
 * @param target      The layer.
 * @param size        The document.
 * @param size.width  Width.
 * @param size.height Height.
 * @param image       The piece.
 * @param opacity     Its opacity.
 * @param clip        The alpha it is clipped to, or null.
 */
function merge(
	target: Uint8ClampedArray,
	size: { readonly width: number; readonly height: number },
	image: Piece,
	opacity: number,
	clip: Uint8ClampedArray | null
): void {
	for ( let row = 0; row < image.height; row++ ) {
		const y = row + image.top;

		for ( let column = 0; column < image.width; column++ ) {
			const x = column + image.left;

			if ( x < 0 || y < 0 || x >= size.width || y >= size.height ) {
				continue;
			}

			const place = y * size.width + x;
			const from = ( row * image.width + column ) * 4;
			const to = place * 4;
			const top =
				( ( image.data[ from + 3 ] as number ) / 255 ) *
				opacity *
				( clip === null ? 1 : ( clip[ place ] as number ) / 255 );

			if ( top === 0 ) {
				continue;
			}

			const below = ( target[ to + 3 ] as number ) / 255;
			const alpha = top + below * ( 1 - top );

			for ( let channel = 0; channel < 3; channel++ ) {
				target[ to + channel ] =
					( ( image.data[ from + channel ] as number ) * top +
						( target[ to + channel ] as number ) *
							below *
							( 1 - top ) ) /
					alpha;
			}

			target[ to + 3 ] = alpha * 255;
		}
	}
}

/**
 * A piece's alpha on the whole scene, one byte a pixel.
 *
 * @param image  The piece.
 * @param width  Scene width.
 * @param height Scene height.
 */
function alphaOf(
	image: Piece,
	width: number,
	height: number
): Uint8ClampedArray {
	const alpha = new Uint8ClampedArray( width * height );

	for ( let row = 0; row < image.height; row++ ) {
		for ( let column = 0; column < image.width; column++ ) {
			const x = column + image.left;
			const y = row + image.top;

			if ( x >= 0 && y >= 0 && x < width && y < height ) {
				alpha[ y * width + x ] = image.data[
					( row * image.width + column ) * 4 + 3
				] as number;
			}
		}
	}

	return alpha;
}

/**
 * The visible box of a document-size layer, as a piece.
 *
 * @param data   The layer.
 * @param width  Document width.
 * @param height Document height.
 */
function cropped(
	data: Uint8ClampedArray,
	width: number,
	height: number
): Piece | null {
	let minX = width;
	let minY = height;
	let maxX = -1;
	let maxY = -1;

	for ( let y = 0; y < height; y++ ) {
		for ( let x = 0; x < width; x++ ) {
			if ( ( data[ ( y * width + x ) * 4 + 3 ] as number ) > 0 ) {
				minX = Math.min( minX, x );
				minY = Math.min( minY, y );
				maxX = Math.max( maxX, x );
				maxY = Math.max( maxY, y );
			}
		}
	}

	if ( maxX < 0 ) {
		return null;
	}

	const boxWidth = maxX - minX + 1;
	const boxHeight = maxY - minY + 1;
	const box = new Uint8ClampedArray( boxWidth * boxHeight * 4 );

	for ( let row = 0; row < boxHeight; row++ ) {
		box.set(
			data.subarray(
				( ( row + minY ) * width + minX ) * 4,
				( ( row + minY ) * width + maxX + 1 ) * 4
			),
			row * boxWidth * 4
		);
	}

	return {
		left: minX,
		top: minY,
		width: boxWidth,
		height: boxHeight,
		data: box,
	};
}

/**
 * A smart object as a step. The warp's points lie in a box of their own, which
 * the transform puts on the document.
 *
 * @param layer The layer.
 * @param scale The scene's scale.
 * @param mask  Where it may show.
 */
function design(
	layer: Layer,
	scale: number,
	mask: SceneDesign[ 'mask' ]
): SceneDesign {
	const placedLayer = layer.placedLayer;

	if ( placedLayer === undefined ) {
		throw new TemplateError( 'unreadable' );
	}

	const warp = placedLayer.warp;
	const points = warp?.customEnvelopeWarp?.meshPoints;

	if (
		warp !== undefined &&
		warp.style !== 'none' &&
		( points === undefined || points.length !== 16 )
	) {
		throw new TemplateError( 'warp', layer.name ?? '' );
	}

	let mesh = FLAT_MESH;

	if ( points !== undefined && points.length === 16 ) {
		const across = points.map( ( point ) => point.x );
		const down = points.map( ( point ) => point.y );
		const minX = Math.min( ...across );
		const minY = Math.min( ...down );
		const spanX = Math.max( ...across ) - minX || 1;
		const spanY = Math.max( ...down ) - minY || 1;

		mesh = points.flatMap( ( point ) => [
			Number( ( ( point.x - minX ) / spanX ).toFixed( 5 ) ),
			Number( ( ( point.y - minY ) / spanY ).toFixed( 5 ) ),
		] );
	}

	const name = ( layer.name ?? '' ).toLowerCase();
	let end: SceneDesign[ 'end' ] = 'middle';

	if ( /højre|hojre|right/.test( name ) ) {
		end = 'end';
	} else if ( /venstre|left/.test( name ) ) {
		end = 'start';
	}

	return {
		type: 'design',
		end,
		width: Math.max( 1, Math.round( placedLayer.width ?? 1 ) ),
		height: Math.max( 1, Math.round( placedLayer.height ?? 1 ) ),
		quad: placedLayer.transform.map( ( value ) =>
			Number( ( value * scale ).toFixed( 2 ) )
		),
		mesh,
		mask,
	};
}

/**
 * Packs the pieces into one image, row by row.
 *
 * @param pieces The pieces.
 * @return The image and each piece's place in it.
 */
function pack( pieces: readonly Piece[] ): {
	readonly atlas: Pixels;
	readonly places: readonly SceneRect[];
} {
	const order = pieces
		.map( ( _, index ) => index )
		.sort(
			( a, b ) =>
				( pieces[ b ] as Piece ).height -
				( pieces[ a ] as Piece ).height
		);
	const places: SceneRect[] = pieces.map( () => ( {
		x: 0,
		y: 0,
		width: 0,
		height: 0,
	} ) );
	let x = 0;
	let y = 0;
	let rowHeight = 0;
	let width = 1;

	for ( const index of order ) {
		const item = pieces[ index ] as Piece;

		if ( x > 0 && x + item.width > ATLAS_WIDTH ) {
			x = 0;
			y += rowHeight + 1;
			rowHeight = 0;
		}

		places[ index ] = { x, y, width: item.width, height: item.height };
		x += item.width + 1;
		width = Math.max( width, x );
		rowHeight = Math.max( rowHeight, item.height );
	}

	const height = Math.max( 1, y + rowHeight );

	if ( width > MAX_PIXELS || height > MAX_PIXELS ) {
		throw new TemplateError( 'size' );
	}

	const data = new Uint8ClampedArray( width * height * 4 );

	pieces.forEach( ( item, index ) => {
		const place = places[ index ] as SceneRect;

		for ( let row = 0; row < item.height; row++ ) {
			data.set(
				item.data.subarray(
					row * item.width * 4,
					( row + 1 ) * item.width * 4
				),
				( ( row + place.y ) * width + place.x ) * 4
			);
		}
	} );

	return { atlas: { width, height, data }, places };
}

/**
 * The scene of a PSD file's bytes.
 *
 * @param buffer The PSD.
 */
export function readScene( buffer: ArrayBuffer ): PsdScene {
	let psd: Psd;

	try {
		psd = readPsd( buffer, {
			useImageData: true,
			skipCompositeImageData: true,
			skipThumbnail: true,
			skipLinkedFilesData: true,
		} );
	} catch {
		throw new TemplateError( 'unreadable' );
	}

	return sceneFromPsd( psd );
}

/**
 * Turns the pixels and masks of a 16-bit PSD's layers into 8 bits, in place
 * (phase 85: the provider's scenes are partly 16-bit).
 *
 * @param layers Layers and groups.
 */
function eightBit( layers: readonly Layer[] ): void {
	const convert = (
		image: { width: number; height: number; data: unknown } | undefined
	): void => {
		if ( image !== undefined && image.data instanceof Uint16Array ) {
			const wide = image.data;
			const data = new Uint8ClampedArray( wide.length );

			for ( let at = 0; at < wide.length; at++ ) {
				data[ at ] = Math.floor( ( wide[ at ] as number ) / 256 );
			}

			image.data = data;
		}
	};

	for ( const layer of layers ) {
		convert( layer.imageData );
		convert( layer.mask?.imageData );

		if ( layer.children !== undefined ) {
			eightBit( layer.children );
		}
	}
}

/**
 * The scene of a read PSD.
 *
 * @param psd     The PSD as ag-psd reads it.
 * @param options How to read it.
 */
export function sceneFromPsd( psd: Psd, options: SceneOptions = {} ): PsdScene {
	if ( psd.bitsPerChannel === 16 ) {
		eightBit( psd.children ?? [] );
	} else if ( psd.bitsPerChannel !== undefined && psd.bitsPerChannel !== 8 ) {
		throw new TemplateError( 'depth' );
	}

	const scale = Math.min(
		1,
		Math.min( options.maxSide ?? MAX_SCENE_SIDE, MAX_SCENE_SIDE ) /
			Math.max( psd.width, psd.height )
	);
	const width = Math.round( psd.width * scale );
	const height = Math.round( psd.height * scale );
	const size = { width, height };
	const lost = new Set< string >();
	const pieces: Piece[] = [];
	// A step with the index of its piece until the atlas is packed.
	const drafts: (
		| {
				readonly piece: number;
				readonly blend: SceneBlend;
				readonly opacity: number;
				readonly background?: boolean;
		  }
		| { readonly design: Layer; readonly mask: number | null }
		| {
				readonly levels: NonNullable< ReturnType< typeof levelsOf > >;
				readonly opacity: number;
				readonly mask: number | null;
		  }
	)[] = [];
	const names: string[] = [];
	let plate = new Uint8ClampedArray( width * height * 4 );
	let clip: Uint8ClampedArray | null = null;

	const flush = ( background = false ): void => {
		const image = cropped( plate, width, height );

		if ( image !== null ) {
			pieces.push( image );
			drafts.push( {
				piece: pieces.length - 1,
				blend: 'normal',
				opacity: 1,
				...( background ? { background: true } : {} ),
			} );
			plate = new Uint8ClampedArray( width * height * 4 );
		}
	};
	let bottom = true;
	const list = visible( psd.children ?? [], 1, lost );
	const isDesign = ( layer: Layer ): boolean =>
		layer.placedLayer !== undefined && /design/i.test( layer.name ?? '' );
	// Whether a design is clipped to the layer at an index.
	const clipsDesign = ( index: number ): boolean => {
		for ( let next = index + 1; next < list.length; next++ ) {
			const above = ( list[ next ] as Visible ).layer;

			if ( above.clipping !== true ) {
				return false;
			}

			if ( isDesign( above ) ) {
				return true;
			}
		}

		return false;
	};

	for ( const [ index, item ] of list.entries() ) {
		const { layer, opacity } = item;
		const levels = item.isolated ? null : levelsOf( layer );

		if ( hasLoss( layer ) && levels === null ) {
			lost.add( layer.name ?? '' );
		}

		const layerMask = masksOf( item, scale, width, height );
		let clipped = layer.clipping === true ? clip : null;

		// Step 85.5: Levels over all drawn so far, where its masks (and what it is clipped to) let it.
		if ( levels !== null ) {
			flush();

			const where =
				layerMask !== null && clipped !== null
					? clipped.map(
							( value, at ) =>
								( value * ( layerMask[ at ] as number ) ) / 255
						)
					: ( layerMask ?? clipped );
			let mask: number | null = null;

			if ( where !== null ) {
				const alpha = new Uint8ClampedArray( width * height * 4 );

				where.forEach( ( value, at ) => {
					alpha[ at * 4 + 3 ] = value;
				} );

				const image = cropped( alpha, width, height );

				// Masked away entirely: it changes nothing.
				if ( image === null ) {
					continue;
				}

				pieces.push( image );
				mask = pieces.length - 1;
			}

			drafts.push( {
				levels,
				opacity: Number(
					(
						opacity *
						( layer.opacity ?? 1 ) *
						( layer.fillOpacity ?? 1 )
					).toFixed( 4 )
				),
				mask,
			} );
			continue;
		}

		if ( layerMask !== null && isDesign( layer ) ) {
			clipped =
				clipped === null
					? layerMask
					: clipped.map(
							( value, at ) =>
								( value * ( layerMask[ at ] as number ) ) / 255
						);
		}

		if ( isDesign( layer ) && layer.placedLayer !== undefined ) {
			flush();

			if (
				( layer.placedLayer.filter?.list.length ?? 0 ) > 0 &&
				layer.placedLayer.filter?.enabled === true
			) {
				lost.add( layer.name ?? '' );
			}

			let mask: number | null = null;

			if ( clipped !== null ) {
				const alpha = new Uint8ClampedArray( width * height * 4 );

				clipped.forEach( ( value, at ) => {
					alpha[ at * 4 + 3 ] = value;
				} );

				const image = cropped( alpha, width, height );

				if ( image !== null ) {
					pieces.push( image );
					mask = pieces.length - 1;
				}
			}

			drafts.push( { design: layer, mask } );
			names.push( layer.name ?? '' );
			continue;
		}

		const strength =
			opacity * ( layer.opacity ?? 1 ) * ( layer.fillOpacity ?? 1 );
		let image = piece( layer, scale );

		// A colour fill without pixels fills the document, or what it is clipped to.
		if ( image === null && layer.vectorFill?.type === 'color' ) {
			const fill = layer.vectorFill.color as {
				r?: number;
				g?: number;
				b?: number;
			};

			image = {
				left: 0,
				top: 0,
				width,
				height,
				data: new Uint8ClampedArray( width * height * 4 ).map(
					( _, at ) =>
						[ fill.r ?? 0, fill.g ?? 0, fill.b ?? 0, 255 ][
							at % 4
						] as number
				),
			};
		}

		if ( image === null ) {
			continue;
		}

		if ( layerMask !== null ) {
			image = masked( image, layerMask, width );
		}

		// Only the shape a design is clipped to (ADR-149): not drawn.
		if (
			options.fillsAsMasks === true &&
			layer.vectorFill?.type === 'color' &&
			layer.clipping !== true &&
			clipsDesign( index )
		) {
			clip = alphaOf( image, width, height );
			bottom = false;
			continue;
		}

		const blend = BLENDS[ layer.blendMode ?? 'normal' ];

		if ( blend === undefined ) {
			lost.add( layer.name ?? '' );
		}

		// The PSD's background stays a step of its own, so an image without background can leave it out.
		if (
			bottom &&
			drafts.length === 0 &&
			( blend === undefined || blend === 'normal' ) &&
			isBackdrop( layer, image, width, height )
		) {
			merge( plate, size, image, strength, clipped );
			flush( true );
		} else if ( blend === undefined || blend === 'normal' ) {
			merge( plate, size, image, strength, clipped );
		} else {
			flush();

			const own = new Uint8ClampedArray( width * height * 4 );

			merge( own, size, image, 1, clipped );

			const box = cropped( own, width, height );

			if ( box !== null ) {
				pieces.push( box );
				drafts.push( {
					piece: pieces.length - 1,
					blend,
					opacity: Number( strength.toFixed( 4 ) ),
				} );
			}
		}

		bottom = false;

		if ( layer.clipping !== true ) {
			clip = alphaOf( image, width, height );
		}
	}

	flush();

	if ( names.length === 0 ) {
		throw new TemplateError( 'no_design' );
	}

	const { atlas, places } = pack( pieces );
	const steps: SceneStep[] = drafts.map( ( draft ) => {
		if ( 'levels' in draft ) {
			const rect =
				draft.mask === null
					? null
					: ( places[ draft.mask ] as SceneRect );
			const box =
				draft.mask === null ? null : ( pieces[ draft.mask ] as Piece );

			return {
				type: 'levels',
				...draft.levels,
				opacity: draft.opacity,
				mask:
					rect === null || box === null
						? null
						: { ...rect, left: box.left, top: box.top },
			};
		}

		if ( 'design' in draft ) {
			const rect =
				draft.mask === null
					? null
					: ( places[ draft.mask ] as SceneRect );
			const box =
				draft.mask === null ? null : ( pieces[ draft.mask ] as Piece );

			return design(
				draft.design,
				scale,
				rect === null || box === null
					? null
					: { ...rect, left: box.left, top: box.top }
			);
		}

		const box = pieces[ draft.piece ] as Piece;

		return {
			type: 'image',
			rect: places[ draft.piece ] as SceneRect,
			left: box.left,
			top: box.top,
			blend: draft.blend,
			opacity: draft.opacity,
			...( draft.background === true ? { background: true } : {} ),
		};
	} );

	return {
		scene: { width, height, steps },
		atlas,
		designs: names,
		warnings: [ ...lost ].filter( ( name ) => name !== '' ),
	};
}
