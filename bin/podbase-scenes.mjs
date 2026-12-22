/**
 * The scene pack of the provider's phone cases (step 85.5, ADR-149).
 *
 * Reads the provider's own mockup files, which the owner downloaded (never
 * from Google, ADR-016), and makes one scene and atlas per file with the
 * dashboard's PSD scene code (assets/src/admin/psd-scene.ts), at most
 * SCENE_SIDE px (the owner's choice 2026-12-22). Tough and Snap scenes are
 * PSDs with a smart object "design"; a Clear scene is three PNGs (the phone,
 * the printed area in white, and the case's edges and light on top), read as
 * such a PSD. Each scene lists the variant ids it shows; MagSafe and
 * Magnetic Tough take a Tough scene where they have none of their own
 * (`fallback`, the owner's choice 2026-12-22).
 *
 * Writes ZIP files of at most MAX_ZIP bytes with neutral names
 * (`tough-1.zip` …): `manifest.json` and the atlases as PNGs named by their
 * hash. The administrator uploads them on the base product. The files never
 * go into the repository.
 *
 * node --max-old-space-size=12000 bin/podbase-scenes.mjs "<filer folder>" "<out folder>" 2026-12-22
 */
import { createHash } from 'node:crypto';
import {
	closeSync,
	existsSync,
	mkdirSync,
	openSync,
	readFileSync,
	readSync,
	readdirSync,
	statSync,
	writeFileSync,
} from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { register } from 'node:module';

import { expand, key, variantsByProduct } from './podbase-pack.mjs';
import { decodePng, encodePng } from './png.mjs';
import { zipOf } from './zip.mjs';

/** The pack's format, read by the plugin. */
export const FORMAT = 1;

/** A scene's longest side in px (the owner's choice 2026-12-22). */
export const SCENE_SIDE = 1200;

/** The largest ZIP file the administrator uploads. */
export const MAX_ZIP = 20 * 1024 * 1024;

/** The print files of Clear are at 300 dpi. */
const CUTOUT_DPI = 300;

/**
 * The provider's mockup folders: the pack's product, the print sizes'
 * products whose variants a scene shows, and those that take it when they
 * have none of their own.
 */
export const SOURCES = [
	{
		product: 'tough',
		folder: [
			'Phone cases. Tough and Tough Magsafe',
			'Mockups',
			'Tough Phone Case Mockups',
			'PSD files',
		],
		kind: 'psd',
		specs: [ 'Tough Phone Case' ],
		fallback: [ 'MagSafe Tough Phone Case', 'Magnetic Tough Phone Case' ],
	},
	{
		product: 'tough-magsafe',
		folder: [
			'Phone cases. Tough and Tough Magsafe',
			'Mockups',
			'Magsafe Tough phone case Mockups',
		],
		kind: 'psd',
		specs: [ 'MagSafe Tough Phone Case' ],
		fallback: [],
	},
	{
		product: 'snap',
		folder: [ 'Phone cases. Snap', 'Mockups', 'PSD files' ],
		kind: 'psd',
		specs: [ 'Snap Phone Case' ],
		fallback: [],
	},
	{
		product: 'clear',
		folder: [
			'Phone cases. Clear and Clear Magsafe',
			'Mockups',
			'Clear phone case Mockups',
		],
		kind: 'clear',
		specs: [ 'Clear Phone Case' ],
		fallback: [],
	},
	{
		product: 'clear-magsafe',
		folder: [
			'Phone cases. Clear and Clear Magsafe',
			'Mockups',
			'MagSafe Clear Phone Case Mockups',
		],
		kind: 'clear',
		specs: [ 'MagSafe Clear Phone Case' ],
		fallback: [],
	},
];

/** The brands a file name starts with, as the print sizes name them. */
const BRANDS = {
	iphone: 'iPhone',
	samsung: 'Samsung Galaxy',
	googlepixel: 'Google Pixel',
	pixel: 'Google Pixel',
	oneplus: 'OnePlus',
	huawei: 'Huawei',
	xiaomi: 'Xiaomi',
	motorola: 'Motorola',
};

/**
 * File names that do not say the model: "4SE" was the iPhone 16e's name
 * before it came out, "7E" is the 17e (both checked by eye 2026-12-22).
 */
const ALIASES = {
	iPhone: { '4SE': [ '16e' ], '7E': [ '17e' ] },
	// The Mi 11 Lite and the 11 Lite NE have one body.
	Xiaomi: { '11LITE': [ 'MI 11 Lite', '11 Lite NE' ] },
};

const LABEL =
	/(?:^|[_\s-])(FS|EX|ES|FRONT|SIDE|EXTENDED|scene\s*\d|scn\d)(?=$|[_\s.-])/i;

/**
 * The kind of view a file shows: "FS" (front), "EX" (extended) …
 *
 * @param {string} name File or folder name.
 * @return {string} Label, upper case; '' when none.
 */
export function labelOf( name ) {
	const found = LABEL.exec( name );

	return found ? found[ 1 ].replace( /\s+/g, '' ).toUpperCase() : '';
}

/**
 * Where a view comes among a model's scenes: the front first.
 *
 * @param {string} label labelOf().
 * @return {number} Rank.
 */
export function rankOf( label ) {
	if ( /^(FS|FRONT|SCENE1|SCN1)$/.test( label ) ) {
		return 0;
	}

	if ( /^(EX|ES|EXTENDED|SCENE2|SCN2)$/.test( label ) ) {
		return 1;
	}

	return 2;
}

/**
 * The models a PSD scene's file name stands for, as the print sizes name
 * them: "Iphone_16PRO_TOUGH_FS" is "iPhone 16PRO", "Samsung_A71_A51_…"
 * is A71 and A51. Without a brand in the name, the folder's first word
 * gives it ("iPhone 14/FS_14_SNAP").
 *
 * @param {string} stem   File name without extension.
 * @param {string} folder The folder's name.
 * @return {string[]} Names.
 */
export function psdModels( stem, folder ) {
	const rest = stem
		.replace( LABEL, ' ' )
		.replace( /(^|[_\s])(?:TOUGH|SNAP|MAGSAFE)(?=$|[_\s])/gi, '$1' )
		.replace( /All Colors/gi, ' ' )
		.replace( /\s+-\s+/g, ' ' )
		.trim();
	const first = rest.split( /[_\s]+/ )[ 0 ] ?? '';
	const own = BRANDS[ first.toLowerCase() ];
	const brand =
		own ??
		BRANDS[ ( folder.split( /\s+/ )[ 0 ] ?? '' ).toLowerCase() ] ??
		'';
	const body = own ? rest.slice( first.length ) : rest;

	return body
		.split( /_|\s{2,}/ )
		.map( ( part ) => part.trim() )
		.filter( Boolean )
		.flatMap( ( part ) =>
			fixPart( brand, part ).map( ( fixed ) =>
				`${ brand } ${ fixed }`.trim()
			)
		);
}

/**
 * A model part of a file name in the print sizes' words.
 *
 * @param {string} brand BRANDS value.
 * @param {string} part  The part.
 * @return {string[]} Parts.
 */
function fixPart( brand, part ) {
	const alias = ALIASES[ brand ]?.[ part.toUpperCase() ];

	if ( alias ) {
		return alias;
	}

	if ( 'iPhone' === brand ) {
		return [ part.replace( /^IP/i, '' ).replace( /(\d|PRO)TH$/i, '$1' ) ];
	}

	if ( 'Samsung Galaxy' === brand ) {
		return [
			part
				// "S2OULTRA": a letter O for a nought.
				.replace( /^S2O/i, 'S20' )
				.replace( /^FLIP\s*(\d)/i, 'Z Flip $1' )
				.replace( /^FOLD\s*(\d)/i, 'Z Fold $1' )
				.replace( /^NOTE\s*(\d+)/i, 'Note $1 ' ),
		];
	}

	if ( 'Google Pixel' === brand ) {
		return [ part.replace( /^(\d+)XL$/i, '$1 Pro XL' ) ];
	}

	return [ part.replace( /5G$/i, '' ) ];
}

/**
 * The model of a Clear scene's folder: "Samsung S22 Ultra" is "Samsung
 * Galaxy S22 Ultra", "iPhone 12 (MagSafe)" is "iPhone 12".
 *
 * @param {string} folder The folder's name.
 * @return {string} Name.
 */
export function clearModel( folder ) {
	return folder
		.replace( /\(magsafe\)/i, '' )
		.replace( /^samsung\s+(?!galaxy)/i, 'Samsung Galaxy ' )
		.trim();
}

/**
 * The variants a file's model names show.
 *
 * @param {string[]}                      names    The file's models.
 * @param {{model: string, id: string}[]} variants The product's variants.
 * @return {{model: string, id: string}[]} Variants.
 */
export function variantsOf( names, variants ) {
	const wanted = new Set( names.map( key ) );

	return variants.filter( ( variant ) =>
		expand( variant.model ).some( ( one ) => wanted.has( key( one ) ) )
	);
}

/**
 * Whether a file is a PSD, whatever its name ends in.
 *
 * @param {string} path File.
 * @return {boolean} PSD.
 */
function isPsd( path ) {
	const head = Buffer.alloc( 4 );
	let handle = null;

	try {
		handle = openSync( path, 'r' );
		readSync( handle, head, 0, 4, 0 );

		return head.equals( Buffer.from( '8BPS', 'latin1' ) );
	} catch {
		return false;
	} finally {
		if ( null !== handle ) {
			closeSync( handle );
		}
	}
}

/**
 * The scene files of a source, sorted, with the standard names first
 * ("Samsung_S23_SNAP_FS" before "FS S23 SNAP_All Colors").
 *
 * @param {string} folder The source's folder.
 * @param {string} kind   'psd' or 'clear'.
 * @return {{path: string, folder: string, stem: string, label: string, clear?: Object}[]} Files.
 */
export function sceneFiles( folder, kind ) {
	const found = [];
	const walk = ( dir ) => {
		for ( const name of readdirSync( dir ).sort() ) {
			const path = join( dir, name );

			if ( name.startsWith( '.' ) || 'desktop.ini' === name ) {
				continue;
			}

			if ( statSync( path ).isDirectory() ) {
				if ( 'clear' === kind ) {
					const pngs = readdirSync( path );
					const part = ( end ) =>
						pngs.find( ( file ) =>
							file.toLowerCase().endsWith( `-${ end }.png` )
						);

					if ( part( 'base' ) && part( 'mask' ) && part( 'front' ) ) {
						found.push( {
							path,
							folder: dir.split( /[\\/]/ ).pop(),
							stem: name,
							label: labelOf( name ),
							clear: {
								base: join( path, part( 'base' ) ),
								mask: join( path, part( 'mask' ) ),
								front: join( path, part( 'front' ) ),
							},
						} );
						continue;
					}
				}

				walk( path );
				continue;
			}

			if ( 'psd' === kind && isPsd( path ) ) {
				found.push( {
					path,
					folder: dir.split( /[\\/]/ ).pop(),
					stem: name.replace( /\.psd$/i, '' ),
					label: labelOf( name.replace( /\.psd$/i, '' ) ),
				} );
			}
		}
	};

	walk( folder );

	const standard = ( file ) =>
		/^[A-Za-z]+_.+_(?:TOUGH|SNAP)_/i.test( file.stem ) ? 0 : 1;

	return found.sort( ( a, b ) => standard( a ) - standard( b ) );
}

/**
 * A line through points, least squares, after one round of leaving out the
 * points far from it: `along` = a × `across` + b.
 *
 * @param {number[][]} points [across, along].
 * @return {number[]|null} [a, b].
 */
export function fitLine( points ) {
	const fit = ( list ) => {
		const n = list.length;

		if ( n < 8 ) {
			return null;
		}

		const sum = ( value ) =>
			list.reduce( ( total, point ) => total + value( point ), 0 );
		const sx = sum( ( [ x ] ) => x );
		const sxx = sum( ( [ x ] ) => x * x );
		const div = n * sxx - sx * sx;

		if ( 0 === div ) {
			return null;
		}

		const sy = sum( ( [ , y ] ) => y );
		const sxy = sum( ( [ x, y ] ) => x * y );

		const a = ( n * sxy - sx * sy ) / div;

		return [ a, ( sy - a * sx ) / n ];
	};
	const first = fit( points );

	return first
		? ( fit(
				points.filter(
					( [ x, y ] ) =>
						Math.abs( first[ 0 ] * x + first[ 1 ] - y ) < 3
				)
			) ?? first )
		: null;
}

/**
 * The quadrilateral of a printed area seen at an angle: its four edges as
 * lines, fitted along their straight middle parts (away from the rounded
 * corners and the camera's notch at the top left), and where they meet.
 * Clockwise from the top left; null when an edge cannot be found.
 *
 * @param {Uint8ClampedArray} alpha  One byte a pixel.
 * @param {number}            width  Width.
 * @param {number}            height Height.
 * @param {number[]}          box    [minX, minY, maxX, maxY].
 * @return {number[][]|null} Corners.
 */
export function quadOf( alpha, width, height, box ) {
	const [ minX, minY, maxX, maxY ] = box;
	const spanX = maxX - minX;
	const spanY = maxY - minY;
	const on = ( x, y ) => alpha[ y * width + x ] > 127;
	const left = [];
	const right = [];
	const top = [];
	const bottom = [];

	for (
		let y = Math.round( minY + spanY * 0.35 );
		y <= minY + spanY * 0.9;
		y++
	) {
		let first = -1;
		let last = -1;

		for ( let x = minX; x <= maxX; x++ ) {
			if ( on( x, y ) ) {
				first = first < 0 ? x : first;
				last = x;
			}
		}

		if ( first >= 0 ) {
			left.push( [ y, first ] );
			right.push( [ y, last ] );
		}
	}

	for (
		let x = Math.round( minX + spanX * 0.15 );
		x <= minX + spanX * 0.85;
		x++
	) {
		let first = -1;
		let last = -1;

		for ( let y = minY; y <= maxY; y++ ) {
			if ( on( x, y ) ) {
				first = first < 0 ? y : first;
				last = y;
			}
		}

		if ( first >= 0 ) {
			// The top edge only right of the camera's notch.
			if ( x >= minX + spanX * 0.6 ) {
				top.push( [ x, first ] );
			}

			bottom.push( [ x, last ] );
		}
	}

	const lines = [ left, right, top, bottom ].map( fitLine );

	if ( lines.some( ( line ) => null === line ) ) {
		return null;
	}

	const [ l, r, t, b ] = lines;
	// x = a·y + c meets y = d·x + e.
	const meet = ( [ a, c ], [ d, e ] ) => {
		const y = ( d * c + e ) / ( 1 - d * a );

		return [ a * y + c, y ];
	};

	return [ meet( l, t ), meet( r, t ), meet( r, b ), meet( l, b ) ];
}

/**
 * A Clear scene's three PNGs as a PSD the scene code reads: the phone, the
 * printed area as a fill the design is clipped to, the design in it, and
 * the edges and light on top. The print file's printed part (inside the
 * bleed) fills the white area's quadrilateral (quadOf()), and the bleed
 * reaches past it.
 *
 * @param {Object}   base  The phone (pixels).
 * @param {Object}   mask  The printed area in white (pixels).
 * @param {Object}   front The edges and light (pixels).
 * @param {number[]} size  The print file's px.
 * @param {number}   inset The bleed in px of the print file.
 * @return {Object} PSD.
 */
export function clearPsd( base, mask, front, size, inset ) {
	const { width, height } = base;
	const area = new Uint8ClampedArray( width * height * 4 );
	let minX = width;
	let minY = height;
	let maxX = -1;
	let maxY = -1;

	for ( let at = 0; at < width * height; at++ ) {
		const alpha = Math.round(
			( mask.data[ at * 4 ] * mask.data[ at * 4 + 3 ] ) / 255
		);

		area.set( [ 255, 255, 255, alpha ], at * 4 );

		if ( alpha > 127 ) {
			const x = at % width;
			const y = Math.floor( at / width );

			minX = Math.min( minX, x );
			minY = Math.min( minY, y );
			maxX = Math.max( maxX, x );
			maxY = Math.max( maxY, y );
		}
	}

	if ( maxX < 0 ) {
		throw new Error( 'The mask is empty.' );
	}

	const [ printWidth, printHeight ] = size;
	const alpha = new Uint8ClampedArray( width * height );

	for ( let at = 0; at < width * height; at++ ) {
		alpha[ at ] = area[ at * 4 + 3 ];
	}

	const inner = quadOf( alpha, width, height, [
		minX,
		minY,
		maxX,
		maxY,
	] ) ?? [
		[ minX, minY ],
		[ maxX + 1, minY ],
		[ maxX + 1, maxY + 1 ],
		[ minX, maxY + 1 ],
	];
	// The printed part spans 0–1 of the quadrilateral; the whole file reaches past it by the bleed.
	const u = inset / Math.max( 1, printWidth - 2 * inset );
	const v = inset / Math.max( 1, printHeight - 2 * inset );
	const at = ( s, t ) =>
		[ 0, 1 ].map(
			( axis ) =>
				( 1 - t ) *
					( ( 1 - s ) * inner[ 0 ][ axis ] +
						s * inner[ 1 ][ axis ] ) +
				t * ( ( 1 - s ) * inner[ 3 ][ axis ] + s * inner[ 2 ][ axis ] )
		);
	const quad = [
		at( -u, -v ),
		at( 1 + u, -v ),
		at( 1 + u, 1 + v ),
		at( -u, 1 + v ),
	];
	const xs = quad.map( ( [ x ] ) => x );
	const ys = quad.map( ( [ , y ] ) => y );
	const layer = ( name, image ) => ( {
		name,
		left: 0,
		top: 0,
		right: width,
		bottom: height,
		imageData: image,
	} );

	return {
		width,
		height,
		bitsPerChannel: 8,
		children: [
			layer( 'base', base ),
			{
				...layer( 'area', { width, height, data: area } ),
				vectorFill: {
					type: 'color',
					color: { r: 255, g: 255, b: 255 },
				},
			},
			{
				name: 'design',
				clipping: true,
				left: Math.round( Math.min( ...xs ) ),
				top: Math.round( Math.min( ...ys ) ),
				right: Math.round( Math.max( ...xs ) ),
				bottom: Math.round( Math.max( ...ys ) ),
				placedLayer: {
					width: printWidth,
					height: printHeight,
					transform: quad.flat(),
				},
			},
			layer( 'front', front ),
		],
	};
}

/**
 * Splits the scenes into ZIPs of at most MAX_ZIP bytes, in order.
 *
 * @param {{png: Buffer}[]} scenes Scenes with their atlas.
 * @param {number}          limit  Bytes.
 * @return {Object[][]} Parts.
 */
export function chunks( scenes, limit = MAX_ZIP ) {
	const parts = [];
	let part = [];
	// The manifest and the ZIP's own headers.
	let size = 64 * 1024;

	for ( const scene of scenes ) {
		const bytes = scene.png.length + 200;

		if ( part.length > 0 && size + bytes > limit ) {
			parts.push( part );
			part = [];
			size = 64 * 1024;
		}

		part.push( scene );
		size += bytes;
	}

	if ( part.length > 0 ) {
		parts.push( part );
	}

	return parts;
}

/**
 * The bleed of a Clear model's print file in px, from the shape pack's safe
 * distance (the print area's inset, step 85.4).
 *
 * @param {Object} shapes podbase-shapes.json.
 * @param {string} id     Variant id.
 * @return {number} Px.
 */
function insetOf( shapes, id ) {
	const index = shapes.variants?.[ id ];
	const safe = undefined === index ? null : shapes.shapes[ index ]?.safe;

	return 'number' === typeof safe
		? Math.round( ( safe * CUTOUT_DPI ) / 25.4 )
		: 0;
}

/**
 * Makes the scenes of every source.
 *
 * @param {Object}   options              Options.
 * @param {string}   options.folder       The owner's folder of the provider's files.
 * @param {Object[]} options.rows         The print sizes' rows.
 * @param {Object}   options.shapes       podbase-shapes.json.
 * @param {Function} options.readPsd      ag-psd's readPsd.
 * @param {Function} options.sceneFromPsd The dashboard's scene code.
 * @param {Function} options.progress     Called with done and total.
 * @return {{products: Object<string, Object[]>, report: string[]}} Scenes by product and the report.
 */
export function build( {
	folder,
	rows,
	shapes,
	readPsd,
	sceneFromPsd,
	progress = () => {},
} ) {
	const byProduct = variantsByProduct( rows );
	const products = {};
	const report = [];
	const jobs = SOURCES.flatMap( ( source ) => {
		const path = join( folder, ...source.folder );

		return existsSync( path )
			? sceneFiles( path, source.kind ).map( ( file ) => ( {
					source,
					file,
				} ) )
			: [];
	} );
	const seen = new Set();
	let done = 0;

	for ( const { source, file } of jobs ) {
		progress( done++, jobs.length );

		const names =
			'clear' === source.kind
				? [ clearModel( file.folder ) ]
				: psdModels( file.stem, file.folder );
		const own = source.specs.flatMap( ( product ) =>
			variantsOf( names, byProduct.get( product ) ?? [] )
		);
		const fallback = source.fallback.flatMap( ( product ) =>
			variantsOf( names, byProduct.get( product ) ?? [] )
		);
		// One scene per model and view: the first file (standard names first).
		const fresh = own.filter(
			( variant ) => ! seen.has( `${ variant.id }|${ file.label }` )
		);

		if ( 0 === own.length ) {
			report.push(
				`${ source.product }: no model for ${ file.stem } (${ names.join(
					', '
				) })`
			);
			continue;
		}

		if ( 0 === fresh.length ) {
			report.push(
				`${ source.product }: ${ file.stem } is a second ${ file.label } of its models, left out`
			);
			continue;
		}

		fresh.forEach( ( variant ) =>
			seen.add( `${ variant.id }|${ file.label }` )
		);

		try {
			let psd;

			if ( 'clear' === source.kind ) {
				const size = fresh.find( ( variant ) => variant.size )?.size;

				if ( ! size ) {
					throw new Error( 'no print size' );
				}

				psd = clearPsd(
					decodePng( readFileSync( file.clear.base ) ),
					decodePng( readFileSync( file.clear.mask ) ),
					decodePng( readFileSync( file.clear.front ) ),
					size,
					insetOf( shapes, fresh[ 0 ].id )
				);
			} else {
				psd = readPsd( readFileSync( file.path ), {
					useImageData: true,
					skipCompositeImageData: true,
					skipThumbnail: true,
					skipLinkedFilesData: true,
				} );
			}

			const { scene, atlas, warnings } = sceneFromPsd( psd, {
				fillsAsMasks: true,
				maxSide: SCENE_SIDE,
			} );
			const png = encodePng( atlas );

			( products[ source.product ] ??= [] ).push( {
				png,
				atlas: `${ createHash( 'sha256' )
					.update( png )
					.digest( 'hex' )
					.slice( 0, 16 ) }.png`,
				scene,
				name: file.label,
				rank: rankOf( file.label ),
				variants: fresh.map( ( variant ) => variant.id ),
				fallback: fallback.map( ( variant ) => variant.id ),
			} );

			if ( warnings.length > 0 ) {
				report.push(
					`${ source.product }: ${
						file.stem
					} leaves out ${ warnings.join( ', ' ) }`
				);
			}
		} catch ( error ) {
			report.push(
				`${ source.product }: ${ file.stem } failed: ${ error.message }`
			);
		}
	}

	progress( done, jobs.length );

	for ( const source of SOURCES ) {
		const covered = new Set(
			( products[ source.product ] ?? [] ).flatMap( ( scene ) => [
				...scene.variants,
				...scene.fallback,
			] )
		);

		for ( const product of [ ...source.specs ] ) {
			const missing = ( byProduct.get( product ) ?? [] ).filter(
				( variant ) => ! covered.has( variant.id )
			);

			report.push(
				`${ product }: ${
					( byProduct.get( product ) ?? [] ).length - missing.length
				} of ${ ( byProduct.get( product ) ?? [] ).length } models have a scene${
					missing.length > 0
						? `; none for ${ missing
								.map( ( variant ) => variant.model )
								.join( ', ' ) }`
						: ''
				}`
			);
		}
	}

	return { products, report };
}

/**
 * Writes each product's scenes as ZIP files.
 *
 * @param {Object<string, Object[]>} products build()'s scenes.
 * @param {string}                   out      Folder.
 * @param {string}                   date     The files' date.
 * @return {string[]} The files written.
 */
export function write( products, out, date ) {
	const written = [];

	mkdirSync( out, { recursive: true } );

	for ( const [ product, scenes ] of Object.entries( products ) ) {
		const parts = chunks( scenes );

		parts.forEach( ( part, index ) => {
			const manifest = {
				format: FORMAT,
				date,
				product,
				part: index + 1,
				parts: parts.length,
				scenes: part.map( ( scene ) => ( {
					atlas: scene.atlas,
					scene: scene.scene,
					name: scene.name,
					rank: scene.rank,
					variants: scene.variants,
					fallback: scene.fallback,
				} ) ),
			};
			const file = join( out, `${ product }-${ index + 1 }.zip` );

			writeFileSync(
				file,
				zipOf( [
					{
						name: 'manifest.json',
						data: Buffer.from( JSON.stringify( manifest ) ),
					},
					// Two files can make the same atlas: it is packed once.
					...[
						...new Map(
							part.map( ( scene ) => [ scene.atlas, scene.png ] )
						),
					].map( ( [ name, data ] ) => ( { name, data } ) ),
				] )
			);
			written.push( file );
		} );
	}

	return written;
}

if (
	process.argv[ 1 ] &&
	fileURLToPath( import.meta.url ) === process.argv[ 1 ]
) {
	const [ folder, out, date = new Date().toISOString().slice( 0, 10 ) ] =
		process.argv.slice( 2 );

	if ( ! folder || ! out ) {
		process.stderr.write(
			'Usage: node bin/podbase-scenes.mjs "<filer folder>" "<out folder>" [date]\n'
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

	// The scene code is TypeScript: node strips the types; imports without an extension are .ts.
	register(
		'data:text/javascript,' +
			encodeURIComponent(
				'export async function resolve(s, c, next) { try { return await next(s, c); } catch (e) { if (s.startsWith(".") && !/\\.[cm]?[jt]s$/.test(s)) return next(s + ".ts", c); throw e; } }'
			)
	);

	const { sceneFromPsd } = await import(
		pathToFileURL(
			join( here, '..', 'assets', 'src', 'admin', 'psd-scene.ts' )
		).href
	);
	const { readPsd, initializeCanvas } = await import( 'ag-psd' );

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

	// Makes the calls do nothing where claude-progress is not installed.
	const { claudeProgress } = await import(
		pathToFileURL(
			`${ process.env.CLAUDE_PROGRESS_DIR }/claude-progress.js`
		).href
	).catch( () => ( { claudeProgress() {} } ) );
	const progress = ( done, total ) =>
		claudeProgress( '-n', 'podbase-scenes', `${ done }/${ total }` );
	const { products, report } = build( {
		folder,
		rows: JSON.parse(
			readFileSync( join( providers, 'podbase-specs.json' ), 'utf8' )
		).rows,
		shapes: JSON.parse(
			readFileSync( join( providers, 'podbase-shapes.json' ), 'utf8' )
		),
		readPsd,
		sceneFromPsd,
		progress,
	} );
	const written = write( products, out, date );
	const lines = [
		...report,
		...Object.entries( products ).map(
			( [ product, scenes ] ) =>
				`${ product }: ${ scenes.length } scenes, ${ (
					scenes.reduce(
						( sum, scene ) => sum + scene.png.length,
						0
					) / 1048576
				).toFixed( 1 ) } MB`
		),
		...written,
	];

	writeFileSync( join( out, 'report.txt' ), lines.join( '\n' ) + '\n' );
	claudeProgress( '-n', 'podbase-scenes', 'done' );
	process.stdout.write( lines.join( '\n' ) + '\n' );
}
