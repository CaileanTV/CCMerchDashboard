/**
 * Phone models on a model side (phase 84, ADR-146): one design on the side's
 * print area, and per model the frame it prints. A model fills its frame
 * (the largest part of the print area in the model's shape, centred) unless
 * the creator zoomed in or moved it. The frame, the model's shape (camera
 * holes, edges, safe distance) and the checks are drawn and computed here;
 * the server crops the print files and places them the same way
 * (ModelFrames). Pure functions only.
 */
import type {
	DesignerMerged,
	DesignerModel,
	DesignerModelShape,
} from '../../api/designer';
import { adapted } from './format-designs';
import { DESIGN_VERSION, mapParts, objectBounds } from './design-model';
import type { DesignDocument, DesignObject, ModelAdjust } from './design-model';

/** The most a creator zooms into a model's frame. */
export const MAX_ZOOM = 2;

/** A part of the print area, as shares. */
export interface Frame {
	readonly x: number;
	readonly y: number;
	readonly width: number;
	readonly height: number;
}

/** What a check found on a model: text or an element under a camera hole, or past the safe distance. */
export type ModelCheck = 'hole' | 'edge';

/** A point as shares of the frame. */
type Point = readonly [ number, number ];

/**
 * Rounds to five decimals, as the server does.
 *
 * @param value Number.
 */
const round = ( value: number ): number =>
	Math.round( value * 100000 ) / 100000;

/**
 * The frame a model prints, as shares of the print area.
 *
 * @param model  The model.
 * @param adjust The creator's zoom and centre; undefined for "Fill".
 */
export function frameOf( model: DesignerModel, adjust?: ModelAdjust ): Frame {
	const zoom = Math.min( MAX_ZOOM, Math.max( 1, adjust?.zoom ?? 1 ) );
	const width = model.across / zoom;
	const height = model.down / zoom;
	const x = adjust?.x ?? 0.5;
	const y = adjust?.y ?? 0.5;

	return {
		x: round( Math.min( Math.max( x - width / 2, 0 ), 1 - width ) ),
		y: round( Math.min( Math.max( y - height / 2, 0 ), 1 - height ) ),
		width: round( width ),
		height: round( height ),
	};
}

/**
 * An adjustment kept inside the print area: its centre where the frame
 * really is.
 *
 * @param model  The model.
 * @param adjust The wanted zoom and centre.
 */
export function clamped(
	model: DesignerModel,
	adjust: ModelAdjust
): ModelAdjust {
	const zoom = Math.min( MAX_ZOOM, Math.max( 1, adjust.zoom ) );
	const frame = frameOf( model, { ...adjust, zoom } );

	return {
		zoom: Math.round( zoom * 1000 ) / 1000,
		x: round( frame.x + frame.width / 2 ),
		y: round( frame.y + frame.height / 2 ),
	};
}

/**
 * Whether an adjustment is "Fill": no zoom, centred.
 *
 * @param adjust The adjustment.
 */
export function isFill( adjust: ModelAdjust | undefined ): boolean {
	return (
		adjust === undefined ||
		( adjust.zoom <= 1.0005 &&
			Math.abs( adjust.x - 0.5 ) < 0.0005 &&
			Math.abs( adjust.y - 0.5 ) < 0.0005 )
	);
}

/**
 * A design part's adjustment of a model; undefined for "Fill".
 *
 * @param part The design part.
 * @param side Side key.
 * @param size The model.
 */
export function adjustOf(
	part: DesignDocument,
	side: string,
	size: string
): ModelAdjust | undefined {
	return part.models?.[ side ]?.[ size ];
}

/**
 * The part with a model's adjustment set, or dropped for "Fill" (null).
 *
 * @param part   The design part.
 * @param side   Side key.
 * @param size   The model.
 * @param adjust The adjustment; null for "Fill".
 */
export function withAdjust(
	part: DesignDocument,
	side: string,
	size: string,
	adjust: ModelAdjust | null
): DesignDocument {
	const sizes = { ...part.models?.[ side ] };

	if ( adjust === null || isFill( adjust ) ) {
		delete sizes[ size ];
	} else {
		sizes[ size ] = adjust;
	}

	const models = { ...part.models, [ side ]: sizes };

	if ( Object.keys( sizes ).length === 0 ) {
		delete models[ side ];
	}

	const { models: _old, ...rest } = part;

	return Object.keys( models ).length === 0
		? { ...rest, version: DESIGN_VERSION }
		: { ...rest, version: DESIGN_VERSION, models };
}

/**
 * The plain outline of a model without a shape: its frame with rounded
 * corners (the server's ModelShapes::plain()).
 */
export function plainOutline(): Point[] {
	const across = 0.08;
	const down = 0.044;
	const points: Point[] = [];
	const corners: ReadonlyArray< readonly [ number, number, number ] > = [
		[ 1 - across, down, -90 ],
		[ 1 - across, 1 - down, 0 ],
		[ across, 1 - down, 90 ],
		[ across, down, 180 ],
	];

	for ( const [ cx, cy, start ] of corners ) {
		for ( let step = 0; step <= 4; step++ ) {
			const angle = ( ( start + step * 22.5 ) * Math.PI ) / 180;

			points.push( [
				Math.round( ( cx + across * Math.cos( angle ) ) * 10000 ) /
					10000,
				Math.round( ( cy + down * Math.sin( angle ) ) * 10000 ) / 10000,
			] );
		}
	}

	return points;
}

/**
 * A model's shape, or the plain outline with the default safe distance.
 *
 * @param model The model.
 */
export function shapeOf( model: DesignerModel ): DesignerModelShape {
	return model.shape ?? { outline: plainOutline(), holes: [], safe: 3 };
}

/** A box as shares: left, top, right, bottom. */
interface Bounds {
	readonly left: number;
	readonly top: number;
	readonly right: number;
	readonly bottom: number;
}

/**
 * The bounds of points.
 *
 * @param points Points.
 */
function boundsOf( points: readonly Point[] ): Bounds {
	return {
		left: Math.min( ...points.map( ( [ x ] ) => x ) ),
		top: Math.min( ...points.map( ( [ , y ] ) => y ) ),
		right: Math.max( ...points.map( ( [ x ] ) => x ) ),
		bottom: Math.max( ...points.map( ( [ , y ] ) => y ) ),
	};
}

/**
 * Whether two boxes overlap.
 *
 * @param a A box.
 * @param b Another.
 */
function overlaps( a: Bounds, b: Bounds ): boolean {
	return (
		a.left < b.right &&
		a.right > b.left &&
		a.top < b.bottom &&
		a.bottom > b.top
	);
}

/**
 * What a model's checks find: text or an element (not a background that
 * covers the whole frame) under a camera hole, or past the safe distance
 * from the outline's edge.
 *
 * @param objects     The side's objects in print pixels.
 * @param model       The model.
 * @param adjust      The creator's adjustment; undefined for "Fill".
 * @param printWidth  The side's print width in pixels.
 * @param printHeight The side's print height in pixels.
 */
export function checksOf(
	objects: readonly DesignObject[],
	model: DesignerModel,
	adjust: ModelAdjust | undefined,
	printWidth: number,
	printHeight: number
): ModelCheck[] {
	const frame = frameOf( model, adjust );
	const shape = shapeOf( model );
	const outline = boundsOf( shape.outline );
	const safeX = shape.safe / model.widthMm;
	const safeY = shape.safe / model.heightMm;
	// Step 85.4: the provider's safe area, when it has one, is the box things must stay in.
	const safe: Bounds = shape.safePath
		? boundsOf( shape.safePath )
		: {
				left: outline.left + safeX,
				top: outline.top + safeY,
				right: outline.right - safeX,
				bottom: outline.bottom - safeY,
			};
	const holes = shape.holes.map( boundsOf );
	const found = new Set< ModelCheck >();

	for ( const object of objects ) {
		const size = objectBounds( object );
		const box: Bounds = {
			left:
				( ( object.x - size.width / 2 ) / printWidth - frame.x ) /
				frame.width,
			top:
				( ( object.y - size.height / 2 ) / printHeight - frame.y ) /
				frame.height,
			right:
				( ( object.x + size.width / 2 ) / printWidth - frame.x ) /
				frame.width,
			bottom:
				( ( object.y + size.height / 2 ) / printHeight - frame.y ) /
				frame.height,
		};

		// A background that covers the frame is meant to run past its edges and under the holes.
		const covering =
			object.type !== 'text' &&
			box.left <= 0.02 &&
			box.top <= 0.02 &&
			box.right >= 0.98 &&
			box.bottom >= 0.98;

		// Not on this model at all.
		if (
			covering ||
			box.right <= 0 ||
			box.left >= 1 ||
			box.bottom <= 0 ||
			box.top >= 1
		) {
			continue;
		}

		if ( holes.some( ( hole ) => overlaps( box, hole ) ) ) {
			found.add( 'hole' );
		}

		if (
			box.left < safe.left ||
			box.top < safe.top ||
			box.right > safe.right ||
			box.bottom > safe.bottom
		) {
			found.add( 'edge' );
		}
	}

	return [ 'hole', 'edge' ].filter( ( check ): check is ModelCheck =>
		found.has( check as ModelCheck )
	);
}

/** A model side as the move of older drafts needs it. */
export interface MergedView {
	readonly key: string;
	readonly printWidth: number;
	readonly printHeight: number;
	readonly merged: DesignerMerged | null;
}

/**
 * A draft saved before its base product's sides of shapes were merged
 * (phase 83 → 84), moved onto the model sides: the design the merged sides
 * shared (or the kept side's own) fills the new print area, the merged
 * sides' own designs and links go. A draft saved since is returned as is.
 *
 * @param design      The draft's design.
 * @param views       The base product's sides.
 * @param baseVersion The base product's version the draft was saved on.
 */
export function movedOnto(
	design: DesignDocument,
	views: readonly MergedView[],
	baseVersion: number | undefined
): DesignDocument {
	const stale = views.filter(
		( view ) =>
			view.merged !== null &&
			baseVersion !== undefined &&
			baseVersion < view.merged.version
	);

	if ( stale.length === 0 ) {
		return design;
	}

	return mapParts( design, ( part ) =>
		stale.reduce( ( next, view ) => moved( next, view ), part )
	);
}

/**
 * One design part moved onto one model side.
 *
 * @param part The part.
 * @param view The model side.
 */
function moved( part: DesignDocument, view: MergedView ): DesignDocument {
	const merged = view.merged!;
	const keys = [
		view.key,
		...merged.keys.filter( ( key ) => key !== view.key ),
	];
	const formats = part.formats;
	const linked = keys.some(
		( key ) => formats?.links[ key ] === merged.link
	);
	const shared = linked ? formats?.shared[ merged.link ] : undefined;
	const own = keys.find( ( key ) => ( part.sides[ key ] ?? [] ).length > 0 );
	const objects =
		shared?.objects ??
		( own === undefined ? [] : ( part.sides[ own ] ?? [] ) );
	// A side's own design was drawn at that side's print size.
	const print = own === undefined ? undefined : merged.prints[ own ];
	const from =
		shared !== undefined
			? { width: shared.width, height: shared.height }
			: {
					width: print?.[ 0 ] ?? merged.width,
					height: print?.[ 1 ] ?? merged.height,
				};
	const color =
		shared?.background ??
		keys
			.map( ( key ) => part.background?.[ key ] )
			.find( ( value ) => value !== undefined );
	const sides = { ...part.sides };
	const background = { ...part.background };

	for ( const key of keys ) {
		delete sides[ key ];
		delete background[ key ];
	}

	if ( objects.length > 0 || color !== undefined ) {
		sides[ view.key ] = adapted(
			objects,
			from,
			{ width: view.printWidth, height: view.printHeight },
			'fill'
		);
	}

	if ( color !== undefined ) {
		background[ view.key ] = color;
	}

	const { formats: _formats, background: _background, ...rest } = part;
	let next: DesignDocument = { ...rest, version: DESIGN_VERSION, sides };

	if ( Object.keys( background ).length > 0 ) {
		next = { ...next, background };
	}

	if ( formats !== undefined ) {
		const links = Object.fromEntries(
			Object.entries( formats.links ).filter(
				( [ key ] ) => ! keys.includes( key )
			)
		);
		const fit = Object.fromEntries(
			Object.entries( formats.fit ).filter(
				( [ key ] ) => ! keys.includes( key )
			)
		);
		const used = new Set( Object.values( links ) );
		const kept = Object.fromEntries(
			Object.entries( formats.shared ).filter( ( [ key ] ) =>
				used.has( key )
			)
		);

		if ( Object.keys( links ).length > 0 ) {
			next = { ...next, formats: { shared: kept, links, fit } };
		}
	}

	return next;
}
