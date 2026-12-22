/**
 * Tests of bin/podbase-specs.mjs (step 85.2, ADR-148), run by `npm run
 * test:js` with node --test.
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

import { build, parse, pick } from './podbase-specs.mjs';

const fixture = join(
	dirname( fileURLToPath( import.meta.url ) ),
	'..',
	'tests/Fixtures/podbase/printmaal-2026-12-22.csv'
);

test( 'quoted fields keep commas, quotes and line breaks', () => {
	assert.deepEqual( parse( 'a,"b, c","d ""e""",\r\n"f\ng",h' ), [
		[ 'a', 'b, c', 'd "e"', '' ],
		[ 'f\ng', 'h' ],
	] );
} );

test( 'the columns are found by their headings', () => {
	assert.deepEqual(
		pick( [
			[
				'SKU',
				'Product',
				'Model',
				'Variant ID',
				'Design file type',
				'Print file dimensions (width x height)',
			],
			[
				'IP17-GL-T',
				'Tough Phone Case',
				'iPhone 17',
				'PBV-4EY-2LR-225P',
				'Full file area',
				'2000 x 3400',
			],
			[ '', '', '', '', '', '' ],
		] ),
		[
			[
				'Tough Phone Case',
				'iPhone 17',
				'PBV-4EY-2LR-225P',
				'IP17-GL-T',
				'Full file area',
				'2000 x 3400',
			],
		]
	);
	assert.throws( () => pick( [ [ 'Product', 'Model' ] ] ), /variant id/ );
} );

test( 'the export of 2026-12-22 gives 481 variants', () => {
	const data = build( readFileSync( fixture, 'utf8' ), '2026-12-22' );
	const ids = data.rows.filter( ( row ) => /^PBV-/.test( row[ 2 ] ) );

	assert.equal( data.format, 1 );
	assert.equal( ids.length, 481 );
	assert.deepEqual(
		data.rows.find( ( row ) => 'PBV-4EY-2LR-225P' === row[ 2 ] ),
		[
			'Tough Phone Case',
			'iPhone 17',
			'PBV-4EY-2LR-225P',
			'IP17-GL-T',
			'Full file area',
			'2000 x 3400',
		]
	);
	assert.throws( () => build( '', 'today' ), /not a date/ );
} );
