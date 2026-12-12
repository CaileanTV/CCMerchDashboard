#!/usr/bin/env node
/**
 * Builds src/Modules/ProductDesigner/Providers/prodigi-scenes.json, the fixed
 * list of which Prodigi SKUs have mockups and with which scenes (phase 79.1,
 * ADR-138; format 1 was phase 78.4, ADR-137).
 *
 * Prodigi's API cannot list a product's scenes, so the list is the owner's
 * survey in CCMerch-Elementor/prodigi-mockups (updated there with
 * `node opdater.js --alle` and `node liste.js`). Run this after each update:
 *
 *   node bin/prodigi-scenes.mjs <produkter-scener.json> <varianter-scener.json> [variants.json]
 *
 * - produkter-scener.json (schema ccmerch.prodigi-mockups/1) gives the
 *   scenes' English and Danish names;
 * - varianter-scener.json (schema ccmerch.prodigi-varianter/1) decides per
 *   SKU: its scene set, or "ingen_mockups";
 * - variants.json (optional) is a snapshot of Prodigi's v5 variants per
 *   product, for each SKU's manufacturing regions. Without it the regions of
 *   the list written before are kept.
 *
 * Written per product (by Prodigi's product id, the base product's reference):
 * `scenes` (all of the product's scenes in order), `sets` (the scene sets),
 * `skus` (SKU => set index, or "none"), `area` (the SKU's first print area to
 * try), `areas` (all its print areas) and `regions` (where it is made); a
 * product without any SKU with mockups is `{ "none": true }`. `labels` holds
 * each scene's English and Danish name. An SKU or product not in the list
 * cannot be used.
 */
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

export const FORMAT = 2;
export const SURVEY = 'ccmerch.prodigi-mockups/1';
export const VARIANTS = 'ccmerch.prodigi-varianter/1';

const SCENE = /^[A-Za-z_]{1,40}$/;
const SKU = /^[A-Za-z0-9._~-]{1,120}$/;
const AREA = /^[A-Za-z0-9._ -]{1,80}$/;
const REGION = /^[A-Z]{2}$/;
const NONE = 'ingen_mockups';

/**
 * A checked value, or an error naming what was wrong.
 *
 * @param {RegExp} pattern The value's shape.
 * @param {*}      value   The value.
 * @param {string} what    What it is, for the error.
 * @return {string} The value.
 */
const checked = ( pattern, value, what ) => {
	if ( 'string' !== typeof value || ! pattern.test( value ) ) {
		throw new Error( `Unexpected ${ what }: ${ JSON.stringify( value ) }` );
	}

	return value;
};

/**
 * Throws unless a file has the schema expected.
 *
 * @param {Object} json     The file's JSON.
 * @param {string} schema   The schema expected.
 * @param {string} argument Which argument the file was.
 */
const expect = ( json, schema, argument ) => {
	if ( schema !== json?.schema ) {
		throw new Error(
			`${ argument } has schema ${ JSON.stringify(
				json?.schema ?? null
			) }, expected ${ schema }`
		);
	}
};

/**
 * Each SKU's manufacturing regions from a v5 variants snapshot
 * ({ productId: [ { sku, manufacturingRegions } ] }), by lowercase SKU.
 *
 * @param {Object|null} snapshot The snapshot.
 * @return {Map<string, string[]>} Regions by lowercase SKU.
 */
const snapshotRegions = ( snapshot ) => {
	const regions = new Map();

	for ( const rows of Object.values( snapshot ?? {} ) ) {
		for ( const row of Array.isArray( rows ) ? rows : [] ) {
			if ( 'string' === typeof row?.sku ) {
				regions.set(
					row.sku.toLowerCase(),
					( row.manufacturingRegions ?? [] ).filter(
						( code ) =>
							'string' === typeof code && REGION.test( code )
					)
				);
			}
		}
	}

	return regions;
};

/**
 * The regions kept from the list written before, by lowercase SKU.
 *
 * @param {Object|null} previous The list written before.
 * @return {Map<string, string[]>} Regions by lowercase SKU.
 */
const previousRegions = ( previous ) => {
	const regions = new Map();

	if ( FORMAT !== previous?.format ) {
		return regions;
	}

	for ( const product of Object.values( previous.products ?? {} ) ) {
		for ( const [ sku, codes ] of Object.entries(
			product?.regions ?? {}
		) ) {
			regions.set( sku.toLowerCase(), codes );
		}
	}

	return regions;
};

/**
 * The list in the plugin's shape.
 *
 * @param {Object}      survey   produkter-scener.json.
 * @param {Object}      variants varianter-scener.json.
 * @param {Object|null} snapshot Prodigi's v5 variants per product, or null.
 * @param {Object|null} previous The list written before, or null.
 * @return {Object} The list.
 */
export function build( survey, variants, snapshot = null, previous = null ) {
	expect( survey, SURVEY, 'The first file (produkter-scener.json)' );
	expect( variants, VARIANTS, 'The second file (varianter-scener.json)' );

	const labels = {};
	const name = ( entry ) => [
		entry.navn || entry.id,
		entry.navn_da || entry.navn || entry.id,
	];

	for ( const entry of survey.scener ?? [] ) {
		labels[ checked( SCENE, entry.id, 'scene name' ) ] = name( entry );
	}

	for ( const product of survey.produkter ?? [] ) {
		for ( const entry of product.scener ?? [] ) {
			labels[ checked( SCENE, entry.id, 'scene name' ) ] ??=
				name( entry );
		}
	}

	const fresh = snapshotRegions( snapshot );
	const kept = previousRegions( previous );
	const products = {};

	for ( const [ id, product ] of Object.entries(
		variants.produkter ?? {}
	) ) {
		const sets = ( product.saet ?? [] ).map( ( set ) =>
			set.map( ( scene ) => checked( SCENE, scene, 'scene name' ) )
		);
		const entry = {
			scenes: [ ...new Set( sets.flat() ) ],
			sets,
			skus: {},
			area: {},
			areas: {},
			regions: {},
		};
		let usable = 0;

		for ( const [ sku, set ] of Object.entries( product.skuer ?? {} ) ) {
			checked( SKU, sku, 'SKU' );

			if ( NONE === set ) {
				entry.skus[ sku ] = 'none';
				continue;
			}

			if ( ! Number.isInteger( set ) || ! sets[ set ] ) {
				throw new Error(
					`Unexpected scene set for ${ sku }: ${ JSON.stringify(
						set
					) }`
				);
			}

			entry.skus[ sku ] = set;
			usable++;

			const areas = ( product.trykflader?.[ sku ] ?? [] ).map( ( area ) =>
				checked( AREA, area, 'print area' )
			);
			const first = product.flade?.[ sku ];

			entry.area[ sku ] =
				'string' === typeof first
					? checked( AREA, first, 'print area' )
					: ( areas[ 0 ] ?? 'default' );
			entry.areas[ sku ] = areas;

			const regions =
				fresh.get( sku.toLowerCase() ) ?? kept.get( sku.toLowerCase() );

			if ( regions ) {
				entry.regions[ sku ] = regions;
			}
		}

		products[ id ] = 0 === usable ? { none: true } : entry;
	}

	return {
		format: FORMAT,
		source: VARIANTS,
		fetched: variants.hentet ?? null,
		labels,
		products,
	};
}

/**
 * The list as text: indented, one SKU per line (arrays of plain values on one
 * line), so a new survey gives a readable diff.
 *
 * @param {Object} data The list.
 * @return {string} JSON.
 */
export function format( data ) {
	return (
		JSON.stringify( data, null, '\t' ).replace(
			/\[\s*([^[\]{}]*?)\s*\]/g,
			// A JSON string never holds a raw line break, so only the indentation is joined.
			( match, inner ) => `[${ inner.replace( /\n\s*/g, ' ' ) }]`
		) + '\n'
	);
}

/**
 * A JSON file, also one written with a byte order mark.
 *
 * @param {string} path The file.
 * @return {Object} Its JSON.
 */
export function read( path ) {
	const text = readFileSync( path, 'utf8' );

	return JSON.parse(
		0xfeff === text.charCodeAt( 0 ) ? text.slice( 1 ) : text
	);
}

const main = () => {
	const [ survey, variants, snapshot ] = process.argv.slice( 2 );

	if ( ! survey || ! variants ) {
		process.stderr.write(
			'usage: node bin/prodigi-scenes.mjs <produkter-scener.json> <varianter-scener.json> [variants.json]\n'
		);
		process.exit( 1 );
	}

	const target = join(
		dirname( fileURLToPath( import.meta.url ) ),
		'..',
		'src/Modules/ProductDesigner/Providers/prodigi-scenes.json'
	);

	try {
		const data = build(
			read( survey ),
			read( variants ),
			snapshot ? read( snapshot ) : null,
			existsSync( target ) ? read( target ) : null
		);
		const entries = Object.values( data.products );
		const skus = entries.flatMap( ( entry ) =>
			Object.values( entry.skus ?? {} )
		);

		writeFileSync( target, format( data ) );
		process.stdout.write(
			`${ entries.length } products (${
				entries.filter( ( entry ) => ! entry.none ).length
			} with mockups), ${
				skus.filter( ( set ) => 'none' !== set ).length
			} SKUs with mockups, ${
				Object.keys( data.labels ).length
			} scene names -> ${ target }\n`
		);
	} catch ( error ) {
		process.stderr.write( `${ error.message }\n` );
		process.exit( 1 );
	}
};

if (
	process.argv[ 1 ] &&
	resolve( process.argv[ 1 ] ) === fileURLToPath( import.meta.url )
) {
	main();
}
