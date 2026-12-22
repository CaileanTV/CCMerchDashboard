#!/usr/bin/env node
/**
 * Builds src/Modules/ProductDesigner/Providers/podbase-shapes.json, the shape
 * of every phone model that comes with the plugin (step 85.4, ADR-148).
 *
 * The provider's layout PSDs are not committed: the owner downloads them and
 * this script reads them (never from the internet, ADR-016):
 *
 *   node bin/podbase-pack.mjs <folder> [date]
 *
 * where <folder> holds the provider's folders as downloaded ("Phone cases.
 * Tough and Tough Magsafe", "Phone cases. Clear and Clear Magsafe" …).
 *
 * - Tough and Snap (one layout, 2000 × 3400 px, printed around the edge):
 *   the safe area and the cameras are vector paths. Béziers become
 *   polygons in shares of the file; the outline is the whole file. A camera
 *   drawn in pixels (Galaxy S24) is kept as a mask the import traces.
 * - Clear (a layout per kind, a print file per model, cut out): the
 *   printed part is a raster layer ("Bleed Area"), kept as a mask the
 *   import traces into the outline and the camera notch; "Print Area" lies
 *   a fixed distance inside it, kept as the safe distance in mm.
 *
 * Groups are matched with the print sizes' models (podbase-specs.json) by
 * name, case and spaces ignored, the layouts' misspellings accepted, and a
 * group of several models ("iPhone 12/12 Pro") gives each of them. The file
 * maps each variant id to a shape. A report says what was read, what must be
 * traced and what has no shape.
 *
 * Masks are traced by the plugin's own ShapeTracer (PHP), here and not at
 * import: the same mask always gives the same shape, and a trace takes
 * seconds. `php` must be on the PATH (or PHP_BINARY set); without it the
 * masks stay in the file and the import traces them.
 */
import { readFileSync, writeFileSync, readdirSync, statSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

export const FORMAT = 1;

/**
 * The cells across a mask (ShapeTracer::CELLS).
 */
export const CELLS = 300;

/**
 * The most points of a polygon (ModelShapes::MAX_POINTS).
 */
export const MAX_POINTS = 240;

/**
 * The most holes of a shape (ModelShapes::MAX_HOLES).
 */
export const MAX_HOLES = 8;

/**
 * How far a simplified line may stray, in px of the file.
 */
const TOLERANCE = 1.5;

/**
 * Clear's print files are at 300 dpi.
 */
const CUTOUT_DPI = 300;

/**
 * The layouts, by the print sizes' products that use them, and whether a
 * group's "(Tough)" or "(Snap)" decides between two of the same model.
 */
export const LAYOUTS = [
	{
		key: 'full',
		file: [
			'Phone cases. Tough and Tough Magsafe',
			'Print File Guidelines',
			'Tough-Snap phone cases. Layouts.psd',
		],
		products: {
			'Tough Phone Case': 'tough',
			'MagSafe Tough Phone Case': 'tough',
			'Magnetic Tough Phone Case': 'tough',
			'Snap Phone Case': 'snap',
		},
	},
	{
		key: 'clear',
		file: [
			'Phone cases. Clear and Clear Magsafe',
			'Print File Guidelines',
			'Clear cases. Layouts.psd',
		],
		products: { 'Clear Phone Case': '' },
	},
	{
		key: 'clear_magsafe',
		file: [
			'Phone cases. Clear and Clear Magsafe',
			'Print File Guidelines',
			'Clear case MagSafe layouts.psd',
		],
		products: { 'MagSafe Clear Phone Case': '' },
	},
];

/**
 * Words a model's name may start with before its number ("Samsung Galaxy
 * Z Flip" in "Samsung Galaxy Z Flip 6 / 7 FE").
 */
const PREFIX_WORDS = new Set( [
	'iphone',
	'samsung',
	'sasmung',
	'galaxy',
	'google',
	'pixel',
	'xiaomi',
	'mi',
	'redmi',
	'note',
	'oneplus',
	'huawei',
	'motorola',
	'moto',
	'z',
	'flip',
	'fold',
	'g',
	'power',
	'ace',
] );

/**
 * A name as compared: lower case, the misspellings fixed, without "4G" or
 * "5G", the qualifier in brackets and anything but letters and digits.
 *
 * @param {string} name Name.
 * @return {string} Key.
 */
export function key( name ) {
	return name
		.toLowerCase()
		.replace( /sasmung/g, 'samsung' )
		.replace( /\((?:tough|snap)\)/g, '' )
		.replace( /\b[45]g\b(?:\s*[/-]\s*[45]g\b)?/g, '' )
		.replace( /\+/g, 'plus' )
		.replace( /[^a-z0-9]+/g, '' )
		.replace( /^huawei(\d)/, 'huaweip$1' )
		.replace( /^samsunggalaxy(\d)/, 'samsunggalaxys$1' );
}

/**
 * The models a name stands for: "iPhone 12/12 Pro" is "iPhone 12" and
 * "iPhone 12 Pro"; "iPhone X - XS" is "iPhone X" and "iPhone XS".
 *
 * @param {string} name Name.
 * @return {string[]} Names.
 */
export function expand( name ) {
	return names( name )
		.filter( ( one ) => one.weight < 2 )
		.map( ( one ) => one.name );
}

/**
 * The models a group's name may stand for, each with how sure: 0 the whole
 * name, 1 a part of it ("iPhone 12/12 Pro" is "iPhone 12" and "iPhone 12
 * Pro"), 2 a part with the last part's ending ("iPhone 17/18 Pro" is also
 * "iPhone 17 Pro", where "Z Flip 6 / 7 FE" is not "Z Flip 6 FE"). A model
 * takes the surest group.
 *
 * @param {string} name Name.
 * @return {{name: string, weight: number}[]} Names.
 */
export function names( name ) {
	const plain = name
		.replace( /\((?:tough|snap)\)/gi, '' )
		.replace( /\b[45]G\s*[/-]\s*[45]G\b/gi, '' )
		.trim();
	const parts = plain
		.split( /\s*\/\s*|\s+-\s+|-(?=\d)/ )
		.map( ( part ) => part.trim() )
		.filter( Boolean );

	if ( parts.length < 2 ) {
		return [ { name: plain, weight: 0 } ];
	}

	const words = parts[ 0 ].split( /\s+/ );
	let at = 0;

	while (
		at < words.length - 1 &&
		PREFIX_WORDS.has( words[ at ].toLowerCase() )
	) {
		at++;
	}

	const prefix = words.slice( 0, at ).join( ' ' );
	const full = parts.map( ( part, index ) => {
		const first = part.split( /\s+/ )[ 0 ].toLowerCase();

		return 0 === index || PREFIX_WORDS.has( first ) || '' === prefix
			? part
			: `${ prefix } ${ part }`;
	} );
	const ending = parts.at( -1 ).split( /\s+/ ).slice( 1 ).join( ' ' );
	const found = [
		{ name: plain, weight: 0 },
		...full.map( ( one ) => ( { name: one, weight: 1 } ) ),
	];

	if ( '' !== ending ) {
		full.slice( 0, -1 ).forEach( ( one ) => {
			if ( ! one.toLowerCase().endsWith( ending.toLowerCase() ) ) {
				found.push( { name: `${ one } ${ ending }`, weight: 2 } );
			}
		} );
	}

	return found;
}

/**
 * The qualifier of a group's name: 'tough', 'snap' or ''.
 *
 * @param {string} name Name.
 * @return {string} Qualifier.
 */
export function qualifier( name ) {
	const found = /\((tough|snap)\)/i.exec( name );

	return found ? found[ 1 ].toLowerCase() : '';
}

/**
 * A cubic Bézier path (ag-psd's knots: in-handle, anchor, out-handle, in px)
 * as a polygon.
 *
 * @param {{points: number[]}[]} knots Knots.
 * @param {boolean}              open  Whether the path is open.
 * @return {number[][]} Points in px.
 */
export function flatten( knots, open = false ) {
	const points = [];
	const count = open ? knots.length - 1 : knots.length;

	for ( let i = 0; i < count; i++ ) {
		const a = knots[ i ].points;
		const b = knots[ ( i + 1 ) % knots.length ].points;
		const p0 = [ a[ 2 ], a[ 3 ] ];
		const p1 = [ a[ 4 ], a[ 5 ] ];
		const p2 = [ b[ 0 ], b[ 1 ] ];
		const p3 = [ b[ 2 ], b[ 3 ] ];
		const length =
			Math.hypot( p1[ 0 ] - p0[ 0 ], p1[ 1 ] - p0[ 1 ] ) +
			Math.hypot( p2[ 0 ] - p1[ 0 ], p2[ 1 ] - p1[ 1 ] ) +
			Math.hypot( p3[ 0 ] - p2[ 0 ], p3[ 1 ] - p2[ 1 ] );
		const straight =
			p0[ 0 ] === p1[ 0 ] &&
			p0[ 1 ] === p1[ 1 ] &&
			p2[ 0 ] === p3[ 0 ] &&
			p2[ 1 ] === p3[ 1 ];
		const steps = straight
			? 1
			: Math.max( 4, Math.min( 32, Math.ceil( length / 12 ) ) );

		for ( let s = 0; s < steps; s++ ) {
			const t = s / steps;
			const u = 1 - t;

			points.push( [
				u * u * u * p0[ 0 ] +
					3 * u * u * t * p1[ 0 ] +
					3 * u * t * t * p2[ 0 ] +
					t * t * t * p3[ 0 ],
				u * u * u * p0[ 1 ] +
					3 * u * u * t * p1[ 1 ] +
					3 * u * t * t * p2[ 1 ] +
					t * t * t * p3[ 1 ],
			] );
		}
	}

	return points;
}

/**
 * A closed polygon with as few points as keep within the tolerance
 * (Douglas–Peucker), at most MAX_POINTS.
 *
 * @param {number[][]} points    Points.
 * @param {number}     tolerance Most stray in px.
 * @return {number[][]} Points.
 */
export function simplify( points, tolerance = TOLERANCE ) {
	if ( points.length <= 3 ) {
		return points;
	}

	const reduce = ( list, from, to, keep ) => {
		let far = -1;
		let most = 0;
		const [ ax, ay ] = list[ from ];
		const [ bx, by ] = list[ to ];
		const length = Math.hypot( bx - ax, by - ay ) || 1;

		for ( let i = from + 1; i < to; i++ ) {
			const distance =
				Math.abs(
					( bx - ax ) * ( ay - list[ i ][ 1 ] ) -
						( ax - list[ i ][ 0 ] ) * ( by - ay )
				) / length;

			if ( distance > most ) {
				most = distance;
				far = i;
			}
		}

		if ( far >= 0 && most > keep ) {
			reduce( list, from, far, keep );
			reduce( list, far, to, keep );
		} else {
			list.kept.add( from );
			list.kept.add( to );
		}
	};

	let tolerated = tolerance;
	let result = points;

	do {
		// The farthest point from the first splits the closed polygon in two open lines.
		let split = 1;

		points.forEach( ( point, index ) => {
			if (
				Math.hypot(
					point[ 0 ] - points[ 0 ][ 0 ],
					point[ 1 ] - points[ 0 ][ 1 ]
				) >
				Math.hypot(
					points[ split ][ 0 ] - points[ 0 ][ 0 ],
					points[ split ][ 1 ] - points[ 0 ][ 1 ]
				)
			) {
				split = index;
			}
		} );

		const list = [ ...points, points[ 0 ] ];

		list.kept = new Set();
		reduce( list, 0, split, tolerated );
		reduce( list, split, list.length - 1, tolerated );
		list.kept.delete( list.length - 1 );
		result = [ ...list.kept ]
			.sort( ( a, b ) => a - b )
			.map( ( index ) => points[ index ] );
		tolerated *= 1.5;
	} while ( result.length > MAX_POINTS );

	return result;
}

/**
 * Points in px as shares of the file, 4 decimals.
 *
 * @param {number[][]} points Points.
 * @param {number}     width  File width.
 * @param {number}     height File height.
 * @return {number[][]} Shares.
 */
export function shares( points, width, height ) {
	return points.map( ( [ x, y ] ) => [
		Math.round( ( x / width ) * 1e4 ) / 1e4,
		Math.round( ( y / height ) * 1e4 ) / 1e4,
	] );
}

/**
 * The closed polygons of a layer's vector mask, in px.
 *
 * @param {Object} layer ag-psd layer.
 * @return {number[][][]} Polygons.
 */
export function polygons( layer ) {
	return ( layer.vectorMask?.paths ?? [] )
		.filter( ( path ) => ! path.open && path.knots.length >= 2 )
		.map( ( path ) => simplify( flatten( path.knots ) ) )
		.filter( ( points ) => points.length >= 3 );
}

/**
 * A mask as rows of runs: each row is its run lengths, alternately not
 * printed and printed, from the left ("0" first); a row the same as the one
 * before is counted ("*n").
 *
 * @param {boolean[]} cells  Cells row by row: true where printed.
 * @param {number}    across Cells across.
 * @return {string[]} Rows.
 */
export function encode( cells, across ) {
	const rows = [];
	let last = null;
	let repeat = 0;

	for ( let y = 0; y * across < cells.length; y++ ) {
		const runs = [];
		let printed = false;
		let run = 0;

		for ( let x = 0; x < across; x++ ) {
			if ( cells[ y * across + x ] === printed ) {
				run++;
			} else {
				runs.push( run );
				printed = ! printed;
				run = 1;
			}
		}

		runs.push( run );

		const row = runs.join( ',' );

		if ( row === last ) {
			repeat++;
			rows[ rows.length - 1 ] = `${ row }*${ repeat + 1 }`;
		} else {
			rows.push( row );
			last = row;
			repeat = 0;
		}
	}

	return rows;
}

/**
 * The mask's cells back from encode(), as ShapeTracer reads them.
 *
 * @param {string[]} rows   Encoded rows.
 * @param {number}   across Cells across.
 * @return {string[]} A string of "0" and "1" per row.
 */
export function decode( rows, across ) {
	const out = [];

	for ( const row of rows ) {
		const [ runs, times ] = row.split( '*' );
		let line = '';

		runs.split( ',' ).forEach( ( run, index ) => {
			line += ( 0 === index % 2 ? '0' : '1' ).repeat( Number( run ) );
		} );

		if ( line.length !== across ) {
			throw new Error(
				`A row of ${ line.length } cells, not ${ across }.`
			);
		}

		for ( let i = 0; i < Number( times ?? 1 ); i++ ) {
			out.push( line );
		}
	}

	return out;
}

/**
 * A grid of CELLS across over a file: true where printed, by whether most
 * of a cell is printed.
 *
 * @param {number}                            width   File width.
 * @param {number}                            height  File height.
 * @param {(x: number, y: number) => boolean} printed Whether a pixel of the file is printed.
 * @return {{cells: boolean[], across: number, down: number}} Grid.
 */
export function grid( width, height, printed ) {
	const across = Math.min( CELLS, width );
	const down = Math.max( 1, Math.round( ( across * height ) / width ) );
	const cells = [];

	for ( let y = 0; y < down; y++ ) {
		for ( let x = 0; x < across; x++ ) {
			const x0 = Math.floor( ( x * width ) / across );
			const x1 = Math.max(
				x0 + 1,
				Math.floor( ( ( x + 1 ) * width ) / across )
			);
			const y0 = Math.floor( ( y * height ) / down );
			const y1 = Math.max(
				y0 + 1,
				Math.floor( ( ( y + 1 ) * height ) / down )
			);
			let yes = 0;
			let all = 0;

			for ( let py = y0; py < y1; py += 2 ) {
				for ( let px = x0; px < x1; px += 2 ) {
					yes += printed( px, py ) ? 1 : 0;
					all++;
				}
			}

			cells.push( 2 * yes > all );
		}
	}

	return { cells, across, down };
}

/**
 * The alpha of a layer's pixel at a point of the document, 0 outside it.
 *
 * @param {Object} layer ag-psd layer with imageData.
 * @param {number} x     Across.
 * @param {number} y     Down.
 * @return {number} Alpha.
 */
function alpha( layer, x, y ) {
	const image = layer.imageData;
	const lx = x - layer.left;
	const ly = y - layer.top;

	if (
		! image ||
		lx < 0 ||
		ly < 0 ||
		lx >= image.width ||
		ly >= image.height
	) {
		return 0;
	}

	return image.data[ ( ly * image.width + lx ) * 4 + 3 ];
}

const isSafe = ( name ) => /^(safe|save)\b.*\barea/i.test( name.trim() );
const isCamera = ( name ) => /^ca+me+ra/i.test( name.trim() );
const isClosed = ( name ) => /^non\s*print/i.test( name.trim() );

/**
 * Whether a group is a model of its own: it has a safe area, or a camera and
 * the model's name, or a bleed or print area (Clear).
 *
 * @param {Object} group ag-psd group.
 * @return {boolean} Whether it is.
 */
export function isModel( group ) {
	const children = group.children ?? [];

	return (
		children.some(
			( layer ) =>
				isSafe( layer.name ) ||
				/^(bleed|print)\s*area/i.test( layer.name.trim() )
		) ||
		( children.some( ( layer ) => isCamera( layer.name ) ) &&
			children.some( ( layer ) => layer.text ) )
	);
}

/**
 * The layers of a group, its subgroups' included.
 *
 * @param {Object} group ag-psd group.
 * @return {Object[]} Layers.
 */
function leaves( group ) {
	return ( group.children ?? [] ).flatMap( ( child ) =>
		child.children ? leaves( child ) : [ child ]
	);
}

/**
 * The model groups of a layout: groups with a safe area, a camera or a
 * bleed area of their own.
 *
 * @param {Object[]} children ag-psd layers.
 * @return {Object[]} Groups.
 */
export function modelGroups( children ) {
	const found = [];

	for ( const child of children ?? [] ) {
		if ( ! child.children ) {
			continue;
		}

		// A model whose lines lie in a group "Template" of its own (Galaxy S25 Fe).
		const template = child.children.find(
			( layer ) =>
				layer.children &&
				/^template$/i.test( layer.name.trim() ) &&
				( layer.children ?? [] ).some( ( one ) => isSafe( one.name ) )
		);

		if ( isModel( child ) ) {
			found.push( child );
			// A model may hold another (Xiaomi 13 Lite inside Xiaomi 12).
			found.push(
				...modelGroups(
					child.children.filter(
						( layer ) => layer.children && isModel( layer )
					)
				)
			);
		} else if ( template ) {
			found.push( { ...template, name: child.name } );
		} else if ( ! /^template$/i.test( child.name.trim() ) ) {
			found.push( ...modelGroups( child.children ) );
		}
	}

	return found;
}

/**
 * A Tough/Snap model's shape: the safe area as a path, the cameras and the
 * parts not printed as holes, a camera drawn in pixels as a mask.
 *
 * @param {Object}   group  Model group.
 * @param {number}   width  File width.
 * @param {number}   height File height.
 * @param {Function} pixels A layer's pixels ({width, height, data}), decoded when asked for.
 * @return {{shape: Object|null, notes: string[]}} Shape and what is missing.
 */
export function fullShape(
	group,
	width,
	height,
	pixels = ( layer ) => layer.imageData
) {
	const notes = [];
	const holes = [];
	const drawn = [];
	let safe = null;

	for ( const child of group.children ?? [] ) {
		if ( isSafe( child.name ) && ! child.children ) {
			safe = polygons( child )[ 0 ] ?? null;
		} else if (
			isCamera( child.name ) ||
			isClosed( child.name ) ||
			( child.children &&
				! isModel( child ) &&
				! /^template$/i.test( child.name.trim() ) ) ||
			( child.vectorMask && ! child.text )
		) {
			// Cameras, the parts not printed, and groups or shapes of lines without a name (Galaxy A34's "Group 1").
			for ( const layer of child.children
				? leaves( child )
				: [ child ] ) {
				const found = layer.text ? [] : polygons( layer );

				if ( found.length > 0 ) {
					holes.push( ...found );
				} else if (
					isCamera( layer.name ) &&
					! layer.text &&
					layer.right > layer.left &&
					pixels( layer )
				) {
					// A camera drawn in pixels (Galaxy S24): the import traces it.
					layer.imageData = pixels( layer );
					drawn.push( layer );
				}
			}
		}
	}

	if ( null === safe ) {
		notes.push( 'no safe area' );
	}

	if ( 0 === holes.length && 0 === drawn.length ) {
		notes.push( 'no camera' );
	}

	// Without the camera a shape would tell creators nothing is in the way: the model gets none ("Missing shape").
	if ( 0 === holes.length && 0 === drawn.length ) {
		return { shape: null, notes };
	}

	const shape = {
		holes: holes
			.slice( 0, MAX_HOLES )
			.map( ( points ) => shares( points, width, height ) ),
	};

	if ( null !== safe ) {
		shape.safe_path = shares( safe, width, height );
	}

	if ( drawn.length > 0 ) {
		const { cells, across } = grid(
			width,
			height,
			( x, y ) => ! drawn.some( ( layer ) => alpha( layer, x, y ) > 127 )
		);

		shape.mask = { across, rows: encode( cells, across ) };
		notes.push( 'camera traced' );
	}

	return { shape, notes };
}

/**
 * A Clear model's shape: the printed part of "Bleed Area" (transparent where
 * printed) as a mask, and the distance to "Print Area" as the safe distance.
 *
 * @param {Object}   group  Model group.
 * @param {Function} pixels A layer's pixels, decoded when asked for.
 * @return {{shape: Object|null, notes: string[], size: number[]|null, info: string}} Shape, notes, the file's px and the layout's text.
 */
export function clearShape( group, pixels = ( layer ) => layer.imageData ) {
	const bleed = group.children.find( ( layer ) =>
		/^bleed\s*area/i.test( layer.name.trim() )
	);
	const info =
		group.children.find( ( layer ) => /^info/i.test( layer.name.trim() ) )
			?.text?.text ?? '';

	if ( ! bleed || ! pixels( bleed ) ) {
		return { shape: null, notes: [ 'no bleed area' ], size: null, info };
	}

	bleed.imageData = pixels( bleed );

	const print = group.children.find( ( layer ) =>
		/^print\s*area/i.test( layer.name.trim() )
	);

	const width = bleed.right - bleed.left;
	const height = bleed.bottom - bleed.top;
	const { cells, across } = grid(
		width,
		height,
		( x, y ) => alpha( bleed, bleed.left + x, bleed.top + y ) < 128
	);
	const inset = print
		? Math.min(
				print.left - bleed.left,
				print.top - bleed.top,
				bleed.right - print.right,
				bleed.bottom - print.bottom
			)
		: 0;
	const shape = {
		mask: { across, rows: encode( cells, across ) },
		safe:
			Math.round( ( Math.max( 0, inset ) / CUTOUT_DPI ) * 25.4 * 100 ) /
			100,
	};

	return {
		shape,
		notes: print ? [] : [ 'no print area' ],
		size: [ width, height ],
		info,
	};
}

/**
 * The print sizes' variants by product (podbase-specs.json rows).
 *
 * @param {string[][]} rows Rows.
 * @return {Map<string, {model: string, id: string, size: number[]|null}[]>} Variants by product.
 */
export function variantsByProduct( rows ) {
	const map = new Map();

	for ( const [ product, model, id, , , size ] of rows ) {
		if ( ! /^PBV-/i.test( id ?? '' ) ) {
			continue;
		}

		const found = /^(\d+)\s*[x×]\s*(\d+)$/i.exec( ( size ?? '' ).trim() );

		map.set( product, [
			...( map.get( product ) ?? [] ),
			{
				model,
				id: id.toUpperCase(),
				size: found
					? [ Number( found[ 1 ] ), Number( found[ 2 ] ) ]
					: null,
			},
		] );
	}

	return map;
}

/**
 * Which group gives a model: the one whose names hold the model's, with
 * the product's qualifier first ("(Tough)" before none before "(Snap)").
 *
 * @param {string}   model  The print sizes' model.
 * @param {Object[]} groups Groups with `names` ({key, weight}) and `qualifier`.
 * @param {string}   want   'tough', 'snap' or ''.
 * @return {Object|null} Group.
 */
export function match( model, groups, want ) {
	const wanted = new Set( expand( model ).map( key ) );
	const rank = ( group ) => {
		if ( group.qualifier === want ) {
			return 0;
		}

		return '' === group.qualifier ? 1 : 2;
	};
	const found = groups
		.map( ( group ) => ( {
			group,
			weight: Math.min(
				...group.names
					.filter( ( one ) => wanted.has( one.key ) )
					.map( ( one ) => one.weight )
			),
		} ) )
		.filter( ( one ) => Number.isFinite( one.weight ) );

	found.sort(
		( a, b ) => a.weight - b.weight || rank( a.group ) - rank( b.group )
	);

	return found[ 0 ]?.group ?? null;
}

/**
 * Reads the layouts and builds the pack.
 *
 * @param {string}     folder The owner's folder of the provider's files.
 * @param {string[][]} rows   The print sizes' rows.
 * @param {Function}   read   readPsd.
 * @param {Function}   pixels A layer's pixels from its raw data (getLayerImageData).
 * @return {{pack: Object, report: string[]}} The pack and the report.
 */
export function build( folder, rows, read, pixels ) {
	const shapes = [];
	const variants = {};
	const report = [];
	const byProduct = variantsByProduct( rows );

	for ( const layout of LAYOUTS ) {
		const path = join( folder, ...layout.file );
		// Raw layers: only the few drawn in pixels that are needed are decoded (a layout holds GBs of pixels).
		const psd = read( readFileSync( path ), {
			skipCompositeImageData: true,
			skipThumbnail: true,
			useImageData: true,
			useRawData: true,
		} );
		const decoded = new Map();
		const image = ( layer ) => {
			if ( ! decoded.has( layer ) ) {
				decoded.set(
					layer,
					layer.imageData ??
						( layer.rawData ? pixels( layer ) : null )
				);
			}

			return decoded.get( layer );
		};
		const groups = modelGroups( psd.children ).map( ( group ) => ( {
			group,
			names: names( group.name ).map( ( one ) => ( {
				key: key( one.name ),
				weight: one.weight,
			} ) ),
			qualifier: qualifier( group.name ),
			name: group.name.trim(),
			index: null,
			used: false,
		} ) );

		report.push(
			`${ layout.key }: ${ groups.length } groups in ${ layout.file.at( -1 ) } (${ psd.width } × ${ psd.height })`
		);

		for ( const entry of groups ) {
			const made =
				'full' === layout.key
					? fullShape( entry.group, psd.width, psd.height, image )
					: clearShape( entry.group, image );

			if ( made.shape ) {
				entry.index = shapes.length;
				shapes.push( made.shape );
			}

			if ( made.notes.length > 0 ) {
				report.push(
					`  ${ entry.name }: ${ made.notes.join( ', ' ) }`
				);
			}

			entry.size = made.size ?? null;
			entry.info = made.info ?? '';
		}

		for ( const [ product, want ] of Object.entries( layout.products ) ) {
			const missing = [];
			let matched = 0;

			for ( const variant of byProduct.get( product ) ?? [] ) {
				const group = match( variant.model, groups, want );

				if ( ! group || null === group.index ) {
					missing.push( variant.model );
					continue;
				}

				group.used = true;
				variants[ variant.id ] = group.index;
				matched++;

				// Clear: the layout's file must be the print size's.
				if (
					group.size &&
					variant.size &&
					( Math.abs( group.size[ 0 ] - variant.size[ 0 ] ) > 2 ||
						Math.abs( group.size[ 1 ] - variant.size[ 1 ] ) > 2 )
				) {
					report.push(
						`  ${ product } ${ variant.model }: layout ${ group.size.join( '×' ) } px, print size ${ variant.size.join( '×' ) } px`
					);
				}
			}

			report.push(
				`  ${ product }: ${ matched } models with a shape${ missing.length ? `, none for ${ missing.join( ', ' ) }` : '' }`
			);
		}

		const unused = groups
			.filter( ( group ) => ! group.used )
			.map( ( group ) => group.name );

		if ( unused.length > 0 ) {
			report.push( `  groups without a model: ${ unused.join( ', ' ) }` );
		}
	}

	return { pack: { format: FORMAT, shapes, variants }, report };
}

/**
 * PHP that traces the masks of a pack file in place with ShapeTracer: each
 * shape's `mask` becomes `traced` ({outline, holes}).
 */
const TRACE = `<?php
define( 'ABSPATH', __DIR__ );
$root = $argv[1];
spl_autoload_register( static function ( string $class ) use ( $root ): void {
	$file = $root . '/src/' . str_replace( '\\\\', '/', substr( $class, strlen( 'MerchBoard\\\\' ) ) ) . '.php';
	if ( is_file( $file ) ) {
		require $file;
	}
} );
$path = $argv[2];
$pack = json_decode( file_get_contents( $path ), true );
$done = 0;
foreach ( $pack['shapes'] as $index => $shape ) {
	if ( ! isset( $shape['mask'] ) ) {
		continue;
	}
	$rows   = MerchBoard\\Modules\\ProductDesigner\\Providers\\PodbaseShapes::rows( $shape['mask'] );
	// A cut-out (Clear, with a safe distance) follows the case's own edge: no rounded rectangle is fitted.
	$traced = null === $rows ? null : MerchBoard\\Modules\\ProductDesigner\\Providers\\ShapeTracer::trace( $rows, ! isset( $shape['safe'] ) );
	if ( null !== $traced ) {
		unset( $pack['shapes'][ $index ]['mask'] );
		$pack['shapes'][ $index ]['traced'] = $traced;
		++$done;
	} else {
		fwrite( STDERR, "Mask $index could not be traced.\\n" );
	}
}
file_put_contents( $path, json_encode( $pack, JSON_UNESCAPED_SLASHES ) . "\\n" );
echo $done;
`;

/**
 * Traces the masks of a written pack with the plugin's ShapeTracer.
 *
 * @param {string} root The plugin's folder.
 * @param {string} file The pack file.
 * @return {string} What PHP said.
 */
function trace( root, file ) {
	const php = process.env.PHP_BINARY || 'php';
	const run = spawnSync( php, [ '--', root, file ], {
		input: TRACE,
		encoding: 'utf8',
	} );

	if ( 0 !== run.status ) {
		return `not traced (${ ( run.stderr || run.error?.message || '' ).trim() }); the import traces them`;
	}

	return `${ run.stdout.trim() } masks traced${ run.stderr ? ` (${ run.stderr.trim() })` : '' }`;
}

/**
 * Whether a folder holds the layouts.
 *
 * @param {string} folder Folder.
 * @return {boolean} Whether it does.
 */
function hasLayouts( folder ) {
	try {
		return (
			statSync( folder ).isDirectory() &&
			readdirSync( folder ).some( ( name ) =>
				name.startsWith( 'Phone cases.' )
			)
		);
	} catch {
		return false;
	}
}

if (
	process.argv[ 1 ] &&
	fileURLToPath( import.meta.url ) === process.argv[ 1 ]
) {
	const [ folder, date = new Date().toISOString().slice( 0, 10 ) ] =
		process.argv.slice( 2 );

	if ( ! folder || ! hasLayouts( folder ) ) {
		process.stderr.write(
			'Usage: node bin/podbase-pack.mjs <folder with the provider\'s "Phone cases." folders> [date]\n'
		);
		process.exit( 1 );
	}

	const here = dirname( fileURLToPath( import.meta.url ) );
	const providers = join(
		here,
		'..',
		'src',
		'Modules',
		'ProductDesigner',
		'Providers'
	);
	const specs = JSON.parse(
		readFileSync( join( providers, 'podbase-specs.json' ), 'utf8' )
	);
	const { readPsd, initializeCanvas, getLayerImageData } =
		await import( 'ag-psd' );

	// Plain pixel arrays: nothing is drawn, so no canvas is needed.
	initializeCanvas(
		() => {
			throw new Error( 'No canvas.' );
		},
		( width, height ) => ( {
			width,
			height,
			data: new Uint8ClampedArray( width * height * 4 ),
		} )
	);
	const { pack, report } = build(
		folder,
		specs.rows,
		readPsd,
		getLayerImageData
	);
	const out = join( providers, 'podbase-shapes.json' );

	writeFileSync(
		out,
		JSON.stringify( {
			format: pack.format,
			date,
			shapes: pack.shapes,
			variants: pack.variants,
		} ) + '\n'
	);
	report.push( trace( join( here, '..' ), out ) );
	process.stdout.write(
		report.join( '\n' ) +
			`\n${ pack.shapes.length } shapes, ${ Object.keys( pack.variants ).length } variants → ${ out }\n`
	);
}
