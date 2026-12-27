/**
 * Tests of bin/integration-shards.mjs, run by `npm run test:js` with Node's
 * own test runner.
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

import { shardFiles, testFiles } from './integration-shards.mjs';

const root = join( dirname( fileURLToPath( import.meta.url ) ), '..' );
const ci = readFileSync( join( root, '.github/workflows/ci.yml' ), 'utf8' );

test( 'the parts CI runs have every test file exactly once', () => {
	const files = testFiles( root );
	const shards = [ ...ci.matchAll( /'(\d+\/\d+)'/g ) ].map( ( m ) => m[ 1 ] );
	const count = shards.length;

	assert.ok( files.length > 100 );
	assert.deepEqual(
		shards,
		Array.from( { length: count }, ( _, i ) => `${ i + 1 }/${ count }` )
	);
	assert.deepEqual(
		shards.flatMap( ( shard ) => shardFiles( files, shard ) ).sort(),
		files.map( ( { file } ) => file ).sort()
	);
} );

test( 'the parts are about the same size', () => {
	const files = [ 9, 5, 4, 3, 3 ].map( ( tests, i ) => ( {
		file: `f${ i }`,
		tests,
	} ) );

	assert.deepEqual( shardFiles( files, '1/3' ), [ 'f0' ] );
	assert.deepEqual( shardFiles( files, '2/3' ), [ 'f1', 'f4' ] );
	assert.deepEqual( shardFiles( files, '3/3' ), [ 'f2', 'f3' ] );
} );

test( 'an unknown part is refused', () => {
	const files = [ { file: 'f', tests: 1 } ];

	for ( const shard of [ '', '0/1', '2/1', '1/2', 'a/b' ] ) {
		assert.throws( () => shardFiles( files, shard ), /Invalid shard/ );
	}
} );
