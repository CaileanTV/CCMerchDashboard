#!/usr/bin/env node
/**
 * Builds src/Modules/ProductDesigner/Providers/prodigi-scenes.json, the fixed
 * list of Prodigi's mockup scenes per product and SKU (phase 78.4, ADR-137).
 *
 * Prodigi's API cannot list a product's scenes, and its image service answers
 * an unknown scene with an empty 204, so the list is a fixed source: the
 * owner's survey `produkter-scener.json` (schema ccmerch.prodigi-mockups/1,
 * kept up to date with its own `opdater.js`). Run this after each update:
 *
 *   node bin/prodigi-scenes.mjs <path to produkter-scener.json>
 *
 * Kept per product (by Prodigi's product id, the base product's reference):
 *
 * - `scenes`: the product's named scenes in the survey's order, and `skus`:
 *   the scenes of each surveyed SKU (a scene can be for one SKU only);
 * - `count`: the number of scenes of a product whose names are unknown, tried
 *   from `candidates` until that many are found;
 * - `none`: a product without mockups or without SKUs: no mockups are asked
 *   for.
 *
 * A product the survey got no answer for (or one Prodigi added since) is left
 * out: Prodigi's default scene is tried. `labels` holds each scene's English
 * and Danish name.
 */
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const SCENE = /^[A-Za-z_]{1,40}$/;
const source = process.argv[ 2 ];

if ( ! source ) {
	process.stderr.write(
		'usage: node bin/prodigi-scenes.mjs <produkter-scener.json>\n'
	);
	process.exit( 1 );
}

const text = readFileSync( source, 'utf8' );
// The survey is written with a byte order mark.
const survey = JSON.parse(
	0xfeff === text.charCodeAt( 0 ) ? text.slice( 1 ) : text
);

if ( 'ccmerch.prodigi-mockups/1' !== survey.schema ) {
	throw new Error( `Unknown schema: ${ survey.schema }` );
}

const scene = ( id ) => {
	if ( ! SCENE.test( id ) ) {
		throw new Error( `Unexpected scene name: ${ id }` );
	}

	return id;
};

const labels = {};

for ( const entry of survey.scener ) {
	labels[ scene( entry.id ) ] = [
		entry.navn || entry.id,
		entry.navn_da || entry.navn || entry.id,
	];
}

const products = {};

for ( const product of survey.produkter ) {
	if ( 'scener' === product.status ) {
		const skus = {};

		for ( const sku of product.skuer ) {
			if ( sku.scener.length > 0 ) {
				skus[ sku.sku ] = sku.scener.map( scene );
			}
		}

		products[ product.id ] = {
			scenes: product.scener.map( ( entry ) => scene( entry.id ) ),
			skus,
		};

		for ( const entry of product.scener ) {
			labels[ entry.id ] ??= [
				entry.navn || entry.id,
				entry.navn_da || entry.navn || entry.id,
			];
		}
	} else if (
		'scener_uden_navne' === product.status &&
		product.antal_scener > 0
	) {
		products[ product.id ] = { count: product.antal_scener };
	} else if (
		'ingen_mockups' === product.status ||
		'ingen_sku' === product.status
	) {
		products[ product.id ] = { none: true };
	}
}

const data = {
	source: survey.schema,
	fetched: survey.hentet,
	candidates: survey.scenenavne_set_uden_produkt.map( scene ),
	labels,
	products,
};

const target = join(
	dirname( fileURLToPath( import.meta.url ) ),
	'..',
	'src/Modules/ProductDesigner/Providers/prodigi-scenes.json'
);

writeFileSync( target, JSON.stringify( data, null, '\t' ) + '\n' );
process.stdout.write(
	`${ Object.keys( products ).length } products, ${
		Object.keys( labels ).length
	} scene names -> ${ target }\n`
);
