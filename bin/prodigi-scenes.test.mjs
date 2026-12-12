/**
 * Tests of bin/prodigi-scenes.mjs (phase 79.1, ADR-138), run by `npm run
 * test:js` with Node's own test runner. The fixtures are cut from the owner's
 * real lists (2026-12-11): classic frames, calendars and greeting cards with
 * SKUs with and without mockups, a mug without any, and golf balls without
 * SKUs.
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

import { build, format, read, FORMAT } from './prodigi-scenes.mjs';

const fixtures = join(
	dirname( fileURLToPath( import.meta.url ) ),
	'..',
	'tests/Fixtures/prodigi-scenes'
);
const fixture = ( name ) => read( join( fixtures, name ) );
const survey = () => fixture( 'produkter-scener.json' );
const variants = () => fixture( 'varianter-scener.json' );
const snapshot = () => fixture( 'variants.json' );

test( 'both files give the committed list the PHP tests read', () => {
	assert.equal(
		format( build( survey(), variants(), snapshot() ) ),
		readFileSync( join( fixtures, 'prodigi-scenes.json' ), 'utf8' )
	);
} );

test( 'each SKU keeps its set or "none", per SKU and never per product', () => {
	const {
		format: version,
		products,
		labels,
	} = build( survey(), variants(), snapshot() );

	assert.equal( version, FORMAT );
	assert.deepEqual( products[ 'prod-classic-frames' ].skus, {
		'GLOBAL-CFP-A4': 0,
		'GLOBAL-CFP-14X24': 'none',
		'GLOBAL-CFP-17X35': 'none',
		'GLOBAL-CFP-18X18': 'none',
		'SET2-GLOBAL-CFP-A4': 'none',
	} );
	assert.deepEqual( products[ 'prod-classic-frames' ].sets, [
		[ 'Angled', 'CloseUp', 'HeadOn' ],
	] );

	const calendars = products[ 'prod-calendars' ];

	assert.equal(
		calendars.sets[ calendars.skus[ 'CALENDAR-A4-L-DATED' ] ].length,
		15
	);
	assert.equal( calendars.skus[ 'CALENDAR-A4-L-UNDATED' ], 'none' );
	assert.equal( calendars.area[ 'CALENDAR-A4-L-DATED' ], 'cover' );
	assert.equal( calendars.areas[ 'CALENDAR-A4-L-DATED' ].length, 14 );
	assert.equal(
		calendars.area[ 'CALENDAR-A4-L-UNDATED' ],
		undefined,
		'An SKU without mockups has no area.'
	);

	const cards = products[ 'prod-classic-greetings-cards' ];

	assert.equal( cards.skus[ 'CLASSIC-GRE-FEDR-A5-BLA' ], 'none' );
	assert.equal(
		cards.sets[ cards.skus[ 'CLASSIC-GRE-FEDR-A5-BLA-10' ] ].length,
		12
	);
	assert.equal(
		cards.sets[ cards.skus[ 'CLASSIC-GRE-FEDR-7X5-BLA' ] ].length,
		12
	);
	assert.deepEqual( cards.regions[ 'CLASSIC-GRE-FEDR-7X5-BLA' ], [ 'GB' ] );

	assert.deepEqual(
		products[ 'prod-latte-mugs' ],
		{ none: true },
		'A product whose SKUs all lack mockups.'
	);
	assert.deepEqual(
		products[ 'prod-golf-balls' ],
		{ none: true },
		'A product without SKUs.'
	);
	assert.deepEqual( labels.HeadOn, [ 'Head On', 'Forfra' ] );
} );

test( 'a wrong schema or a swapped order is refused clearly', () => {
	assert.throws(
		() => build( variants(), survey() ),
		/The first file \(produkter-scener\.json\) has schema "ccmerch\.prodigi-varianter\/1", expected ccmerch\.prodigi-mockups\/1/
	);
	assert.throws(
		() =>
			build( survey(), {
				...variants(),
				schema: 'ccmerch.prodigi-varianter/2',
			} ),
		/The second file \(varianter-scener\.json\) has schema/
	);
} );

test( 'a set index that does not exist, a bad scene or a bad SKU is refused', () => {
	const broken = ( change ) => {
		const json = variants();

		change( json.produkter[ 'prod-classic-frames' ] );

		return () => build( survey(), json );
	};

	assert.throws(
		broken( ( product ) => ( product.skuer[ 'GLOBAL-CFP-A4' ] = 3 ) ),
		/Unexpected scene set for GLOBAL-CFP-A4/
	);
	assert.throws(
		broken( ( product ) => ( product.saet[ 0 ][ 0 ] = 'Head On!' ) ),
		/Unexpected scene name/
	);
	assert.throws(
		broken( ( product ) => ( product.skuer[ 'BAD SKU' ] = 0 ) ),
		/Unexpected SKU/
	);
} );

test( 'without a snapshot the regions of the list written before are kept', () => {
	const before = build( survey(), variants(), snapshot() );
	const after = build( survey(), variants(), null, before );

	assert.deepEqual( after, before );
	assert.deepEqual(
		build( survey(), variants(), null, { ...before, format: 1 } ).products[
			'prod-calendars'
		].regions,
		{},
		'An old list is not read.'
	);
} );

test( 'arrays of plain values are one line each, and a comma in a name is kept', () => {
	const text = format( { labels: { A: [ 'Head, On', 'Forfra' ] } } );

	assert.match( text, /"A": \["Head, On", "Forfra"\]/ );
	assert.deepEqual( JSON.parse( text ), {
		labels: { A: [ 'Head, On', 'Forfra' ] },
	} );
} );
