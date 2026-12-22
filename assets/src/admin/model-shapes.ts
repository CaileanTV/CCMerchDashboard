/**
 * The editor of a phone model's shape on a Printify base product (phase 84,
 * ADR-146). A shape is drawn as a rounded rectangle inside the print area
 * with rounded holes (camera islands), in millimetres; it is stored as the
 * outline and holes in fractions of the print area, as measured and traced
 * shapes are. A stored shape opens as the nearest rounded rectangles, and a
 * new model can start from another model's shape. Saving sends the form;
 * the server approves the administrator's own shape at once.
 *
 * Step 85.4 (ADR-148): a shape from the provider's layout may have its safe
 * area as a path (`safe_path`). The editor keeps it, draws it instead of
 * the safe distance, and can remove it to go back to the distance.
 */
import { __ } from '@wordpress/i18n';

/** A point as fractions of the print area (0..1 across, 0..1 down). */
export type Point = [ number, number ];

/** A stored shape. */
export interface Shape {
	outline: Point[];
	holes: Point[][];
	safe: number;
	safe_path?: Point[];
	source?: string;
	approved?: boolean;
}

/** A model as the page sends it. */
export interface Model {
	size: string;
	width_mm: number;
	height_mm: number;
	shape: Shape | null;
}

/** A rounded rectangle in millimetres from the print area's top left. */
export interface Box {
	x: number;
	y: number;
	w: number;
	h: number;
	r: number;
}

/** A shape as the editor draws it. */
export interface Drawing {
	outline: Box;
	holes: Box[];
	safe: number;
	/** The provider's safe area, kept as it is (fractions). */
	safePath?: Point[];
}

/** Points per corner of a rounded rectangle. */
const STEPS = 6;

/** The most holes, as the server takes. */
export const MAX_HOLES = 8;

/** The safe distance from the edge when none is given, in mm. */
export const SAFE_MM = 3;

/**
 * Rounds to three decimals (fractions) or one (mm).
 *
 * @param value  Number.
 * @param digits Decimals.
 */
function round( value: number, digits: number ): number {
	const factor = 10 ** digits;

	return Math.round( value * factor ) / factor;
}

/**
 * A rounded rectangle's points as fractions of the print area, clockwise
 * on the screen from the top right corner.
 *
 * @param box    The rectangle in mm.
 * @param width  The print area's width in mm.
 * @param height The print area's height in mm.
 */
export function roundedRect(
	box: Box,
	width: number,
	height: number
): Point[] {
	const r = Math.max( 0, Math.min( box.r, box.w / 2, box.h / 2 ) );
	const corners: Array< [ number, number, number ] > = [
		[ box.x + box.w - r, box.y + r, -90 ],
		[ box.x + box.w - r, box.y + box.h - r, 0 ],
		[ box.x + r, box.y + box.h - r, 90 ],
		[ box.x + r, box.y + r, 180 ],
	];
	const points: Point[] = [];

	for ( const [ cx, cy, start ] of corners ) {
		for ( let step = 0; step <= STEPS; step++ ) {
			const angle = ( ( start + ( 90 * step ) / STEPS ) * Math.PI ) / 180;

			points.push( [
				round( ( cx + r * Math.cos( angle ) ) / width, 4 ),
				round( ( cy + r * Math.sin( angle ) ) / height, 4 ),
			] );

			if ( r === 0 ) {
				break;
			}
		}
	}

	return points;
}

/**
 * The rounded rectangle nearest to points: their bounds, and the corner
 * radius from how far the nearest point keeps from a corner (r(√2−1) for
 * a true rounded corner).
 *
 * @param points Fractions.
 * @param width  The print area's width in mm.
 * @param height The print area's height in mm.
 */
export function boxOf( points: Point[], width: number, height: number ): Box {
	const xs = points.map( ( [ x ] ) => x * width );
	const ys = points.map( ( [ , y ] ) => y * height );
	const left = Math.min( ...xs );
	const top = Math.min( ...ys );
	const w = Math.max( ...xs ) - left;
	const h = Math.max( ...ys ) - top;
	const corners: Point[] = [
		[ left, top ],
		[ left + w, top ],
		[ left + w, top + h ],
		[ left, top + h ],
	];
	let gap = 0;

	for ( const [ cx, cy ] of corners ) {
		let nearest = Infinity;

		xs.forEach( ( x, index ) => {
			nearest = Math.min(
				nearest,
				Math.hypot( x - cx, ( ys[ index ] ?? 0 ) - cy )
			);
		} );
		gap += nearest / 4;
	}

	return {
		x: round( left, 1 ),
		y: round( top, 1 ),
		w: round( w, 1 ),
		h: round( h, 1 ),
		r: round( Math.min( gap / ( Math.SQRT2 - 1 ), w / 2, h / 2 ), 1 ),
	};
}

/**
 * The plain outline of a model: the print area with rounded corners.
 *
 * @param width  The print area's width in mm.
 * @param height The print area's height in mm.
 */
export function plainDrawing( width: number, height: number ): Drawing {
	return {
		outline: {
			x: 0,
			y: 0,
			w: round( width, 1 ),
			h: round( height, 1 ),
			r: round( width * 0.08, 1 ),
		},
		holes: [],
		safe: SAFE_MM,
	};
}

/**
 * A stored shape as the editor draws it (or the plain outline).
 *
 * @param shape  The shape; null for none.
 * @param width  The print area's width in mm.
 * @param height The print area's height in mm.
 */
export function drawingOf(
	shape: Shape | null,
	width: number,
	height: number
): Drawing {
	if ( ! shape || shape.outline.length < 3 ) {
		return plainDrawing( width, height );
	}

	return {
		outline: boxOf( shape.outline, width, height ),
		holes: shape.holes
			.filter( ( hole ) => hole.length >= 3 )
			.slice( 0, MAX_HOLES )
			.map( ( hole ) => boxOf( hole, width, height ) ),
		safe: shape.safe,
		...( shape.safe_path && shape.safe_path.length >= 3
			? { safePath: shape.safe_path }
			: {} ),
	};
}

/**
 * A drawing as the shape the server stores.
 *
 * @param drawing The drawing.
 * @param width   The print area's width in mm.
 * @param height  The print area's height in mm.
 */
export function shapeOf(
	drawing: Drawing,
	width: number,
	height: number
): Shape {
	return {
		outline: roundedRect( drawing.outline, width, height ),
		holes: drawing.holes
			.slice( 0, MAX_HOLES )
			.map( ( hole ) => roundedRect( hole, width, height ) ),
		safe: Math.max( 0, Math.min( 15, drawing.safe ) ),
		...( drawing.safePath ? { safe_path: drawing.safePath } : {} ),
	};
}

/**
 * Another model's drawing moved onto this one: kept at the same distances
 * from the top and the sides, the outline stretched to the new size.
 *
 * @param drawing The other model's drawing.
 * @param from    The other model.
 * @param to      This model.
 */
export function movedDrawing(
	drawing: Drawing,
	from: Model,
	to: Model
): Drawing {
	const dx = to.width_mm - from.width_mm;
	const dy = to.height_mm - from.height_mm;
	const middle = from.width_mm / 2;

	return {
		outline: {
			...drawing.outline,
			w: round( Math.max( 1, drawing.outline.w + dx ), 1 ),
			h: round( Math.max( 1, drawing.outline.h + dy ), 1 ),
		},
		// A hole right of the middle keeps its distance from the right edge.
		holes: drawing.holes.map( ( hole ) => ( {
			...hole,
			x: round( hole.x + ( hole.x + hole.w / 2 > middle ? dx : 0 ), 1 ),
		} ) ),
		safe: drawing.safe,
	};
}

/**
 * An SVG path of points.
 *
 * @param points Fractions.
 * @param width  Pixels across.
 * @param height Pixels down.
 */
function path( points: Point[], width: number, height: number ): string {
	return (
		points
			.map(
				( [ x, y ], index ) =>
					`${ index === 0 ? 'M' : 'L' }${ round( x * width, 1 ) } ${ round(
						y * height,
						1
					) }`
			)
			.join( ' ' ) + ' Z'
	);
}

/**
 * Builds the editor in a form marked `data-merchboard-shape-editor`.
 *
 * @param form The form.
 */
export function attachShapeEditor( form: HTMLFormElement ): void {
	let models: Model[];

	try {
		models = JSON.parse(
			form.dataset.merchboardShapeEditor ?? '[]'
		) as Model[];
	} catch {
		return;
	}

	if ( models.length === 0 ) {
		return;
	}

	const found = form.querySelector< HTMLInputElement >(
		'input[name="shape"]'
	);
	const first = models[ 0 ];

	if ( ! found || ! first ) {
		return;
	}

	const field: HTMLInputElement = found;

	const doc = form.ownerDocument;
	const element = < K extends keyof HTMLElementTagNameMap >(
		tag: K,
		text = ''
	): HTMLElementTagNameMap[ K ] => {
		const node = doc.createElement( tag );
		node.textContent = text;

		return node;
	};
	const label = ( text: string, input: HTMLElement ): HTMLLabelElement => {
		const node = element( 'label', text + ' ' );
		node.append( input );
		node.style.marginRight = '1em';

		return node;
	};
	const number = (
		value: number,
		change: ( value: number ) => void
	): HTMLInputElement => {
		const input = element( 'input' );
		input.type = 'number';
		input.step = '0.1';
		input.min = '0';
		input.value = String( value );
		input.style.width = '5.5em';
		input.addEventListener( 'input', () => {
			const parsed = Number.parseFloat( input.value );

			if ( Number.isFinite( parsed ) ) {
				change( parsed );
				draw();
			}
		} );

		return input;
	};

	const size = element( 'input' );
	size.type = 'hidden';
	size.name = 'size';

	const choice = element( 'select' );
	const from = element( 'select' );
	const preview = element( 'div' );
	const boxes = element( 'div' );
	const actions = element( 'p' );
	const save = element( 'button', __( 'Save and approve', 'merchboard' ) );
	const remove = element( 'button', __( 'Remove the shape', 'merchboard' ) );
	const add = element( 'button', __( 'Add a hole', 'merchboard' ) );

	models.forEach( ( model, index ) => {
		const option = element( 'option', model.size );
		option.value = String( index );
		choice.append( option );
	} );

	const fromNone = element( 'option', __( '(this model)', 'merchboard' ) );
	fromNone.value = '';
	const fromPlain = element(
		'option',
		__( 'The plain outline', 'merchboard' )
	);
	fromPlain.value = 'plain';
	from.append( fromNone, fromPlain );
	models.forEach( ( model, index ) => {
		if ( model.shape ) {
			const option = element( 'option', model.size );
			option.value = String( index );
			from.append( option );
		}
	} );

	save.type = 'submit';
	save.className = 'button button-primary';
	remove.type = 'submit';
	remove.className = 'button';
	remove.name = 'shape_remove';
	remove.value = '1';
	add.type = 'button';
	add.className = 'button';
	actions.append( save, ' ', remove );

	let model: Model = first;
	let drawing = drawingOf( model.shape, model.width_mm, model.height_mm );

	function draw(): void {
		const height = 320;
		const width = Math.max(
			1,
			Math.round( ( height * model.width_mm ) / model.height_mm )
		);
		const shape = shapeOf( drawing, model.width_mm, model.height_mm );
		const inset = drawing.safePath
			? 0
			: ( drawing.safe / model.width_mm ) * width;
		const old = model.shape
			? `<path d="${ path( model.shape.outline, width, height ) }" fill="none" stroke="#2271b1" stroke-dasharray="2 2"/>`
			: '';

		preview.innerHTML =
			`<svg xmlns="http://www.w3.org/2000/svg" width="${ width }" height="${ height }" viewBox="0 0 ${ width } ${ height }" role="img" aria-label="${ __( 'The shape', 'merchboard' ) }">` +
			`<rect width="${ width }" height="${ height }" fill="#c3c4c7"/>` +
			`<path d="${ path( shape.outline, width, height ) }" fill="#fff" stroke="#1d2327"/>` +
			shape.holes
				.map(
					( hole ) =>
						`<path d="${ path( hole, width, height ) }" fill="#8c8f94" stroke="#1d2327"/>`
				)
				.join( '' ) +
			( inset > 0 && 2 * inset < width
				? `<rect x="${ inset }" y="${ inset }" width="${ width - 2 * inset }" height="${ height - 2 * inset }" fill="none" stroke="#d63638" stroke-dasharray="3 2"/>`
				: '' ) +
			( drawing.safePath
				? `<path d="${ path( drawing.safePath, width, height ) }" fill="none" stroke="#d63638" stroke-dasharray="3 2"/>`
				: '' ) +
			old +
			'</svg>';
		field.value = JSON.stringify( shape );
	}

	function build(): void {
		boxes.replaceChildren();

		const outline = element( 'p' );
		outline.append(
			element( 'strong', __( 'Outline (mm)', 'merchboard' ) + ' ' ),
			label(
				__( 'Left', 'merchboard' ),
				number( drawing.outline.x, ( v ) => ( drawing.outline.x = v ) )
			),
			label(
				__( 'Top', 'merchboard' ),
				number( drawing.outline.y, ( v ) => ( drawing.outline.y = v ) )
			),
			label(
				__( 'Width', 'merchboard' ),
				number( drawing.outline.w, ( v ) => ( drawing.outline.w = v ) )
			),
			label(
				__( 'Height', 'merchboard' ),
				number( drawing.outline.h, ( v ) => ( drawing.outline.h = v ) )
			),
			label(
				__( 'Corner', 'merchboard' ),
				number( drawing.outline.r, ( v ) => ( drawing.outline.r = v ) )
			),
			label(
				__( 'Safe distance', 'merchboard' ),
				number( drawing.safe, ( v ) => ( drawing.safe = v ) )
			)
		);
		boxes.append( outline );

		if ( drawing.safePath ) {
			const safeRow = element( 'p' );
			const dropSafe = element(
				'button',
				__( 'Use the safe distance instead', 'merchboard' )
			);
			dropSafe.type = 'button';
			dropSafe.className = 'button-link';
			dropSafe.addEventListener( 'click', () => {
				delete drawing.safePath;
				build();
			} );
			safeRow.append(
				element(
					'span',
					__(
						'The safe area is the line from the layout (dashed red); the safe distance is not used.',
						'merchboard'
					) + ' '
				),
				dropSafe
			);
			boxes.append( safeRow );
		}

		drawing.holes.forEach( ( hole, index ) => {
			const row = element( 'p' );
			const drop = element( 'button', __( 'Remove', 'merchboard' ) );
			drop.type = 'button';
			drop.className = 'button-link';
			drop.addEventListener( 'click', () => {
				drawing.holes.splice( index, 1 );
				build();
			} );
			row.append(
				element(
					'strong',
					__( 'Hole', 'merchboard' ) + ` ${ index + 1 } `
				),
				label(
					__( 'Left', 'merchboard' ),
					number( hole.x, ( v ) => ( hole.x = v ) )
				),
				label(
					__( 'Top', 'merchboard' ),
					number( hole.y, ( v ) => ( hole.y = v ) )
				),
				label(
					__( 'Width', 'merchboard' ),
					number( hole.w, ( v ) => ( hole.w = v ) )
				),
				label(
					__( 'Height', 'merchboard' ),
					number( hole.h, ( v ) => ( hole.h = v ) )
				),
				label(
					__( 'Corner', 'merchboard' ),
					number( hole.r, ( v ) => ( hole.r = v ) )
				),
				drop
			);
			boxes.append( row );
		} );

		add.disabled = drawing.holes.length >= MAX_HOLES;
		size.value = model.size;
		draw();
	}

	choice.addEventListener( 'change', () => {
		model = models[ Number( choice.value ) ] ?? first;
		drawing = drawingOf( model.shape, model.width_mm, model.height_mm );
		from.value = '';
		build();
	} );
	from.addEventListener( 'change', () => {
		if ( from.value === 'plain' ) {
			drawing = plainDrawing( model.width_mm, model.height_mm );
		} else if ( from.value === '' ) {
			drawing = drawingOf( model.shape, model.width_mm, model.height_mm );
		} else {
			const other = models[ Number( from.value ) ];

			if ( other ) {
				drawing = movedDrawing(
					drawingOf( other.shape, other.width_mm, other.height_mm ),
					other,
					model
				);
			}
		}

		build();
	} );
	add.addEventListener( 'click', () => {
		drawing.holes.push( {
			x: round( model.width_mm * 0.08, 1 ),
			y: round( model.width_mm * 0.08, 1 ),
			w: round( model.width_mm * 0.4, 1 ),
			h: round( model.width_mm * 0.4, 1 ),
			r: round( model.width_mm * 0.08, 1 ),
		} );
		build();
	} );

	const top = element( 'p' );
	top.append(
		label( __( 'Model', 'merchboard' ), choice ),
		label( __( 'Start from', 'merchboard' ), from )
	);
	const help = element(
		'p',
		__(
			"Measure from the model's template or photo: the outline is the printed part, each hole a camera opening. The dashed blue line is the stored shape; the dashed red line the safe distance.",
			'merchboard'
		)
	);
	help.className = 'description';

	form.append( size, top, help, preview, boxes, add, actions );
	form.hidden = false;
	build();
}
