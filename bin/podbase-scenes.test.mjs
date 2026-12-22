/**
 * Tests of bin/podbase-scenes.mjs, bin/png.mjs and bin/zip.mjs (step 85.5):
 * the provider's mockup file names, the Clear scenes' quadrilaterals, the
 * pack's ZIPs and the PNG files they hold.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
	labelOf,
	rankOf,
	psdModels,
	clearModel,
	variantsOf,
	fitLine,
	quadOf,
	chunks,
} from './podbase-scenes.mjs';
import { decodePng, encodePng } from './png.mjs';
import { zipOf } from './zip.mjs';

test( 'labels and ranks put the front first', () => {
	assert.equal( labelOf( 'Iphone_16_TOUGH_FS' ), 'FS' );
	assert.equal( labelOf( 'Samsung_S23_TOUGH_EX' ), 'EX' );
	assert.equal( rankOf( 'FS' ), 0 );
	assert.equal( rankOf( 'FRONT' ), 0 );
	assert.equal( rankOf( 'SCN1' ), 0 );
	assert.equal( rankOf( 'EX' ), 1 );
	assert.equal( rankOf( 'SIDE' ), 2 );
} );

test( 'file names give the models they show', () => {
	assert.deepEqual( psdModels( 'Iphone_16PRO_TOUGH_FS', 'Iphone' ), [
		'iPhone 16PRO',
	] );
	// Two models in one file, the brand once.
	assert.deepEqual(
		psdModels( 'Samsung_A71_A51_TOUGH_EX', 'Samsung' ).length,
		2
	);
	// Without a brand in the name, the folder gives it.
	assert.match( psdModels( 'FS_14_SNAP', 'iPhone 14' )[ 0 ], /^iPhone 14/ );
	assert.equal( clearModel( 'iPhone 16 (MagSafe)' ), 'iPhone 16' );
	assert.equal( clearModel( 'Samsung S24' ), 'Samsung Galaxy S24' );
} );

test( 'a file goes to the variants of its models only', () => {
	const variants = [
		{ model: 'iPhone 16 Pro', id: 'PBV-A' },
		{ model: 'iPhone 16 Pro Max', id: 'PBV-B' },
		{ model: 'iPhone 7 / 8', id: 'PBV-C' },
	];

	assert.deepEqual(
		variantsOf( [ 'iPhone 16 Pro' ], variants ).map( ( one ) => one.id ),
		[ 'PBV-A' ]
	);
	// A model sold under a joined name ("7 / 8") is found by either part.
	assert.deepEqual(
		variantsOf( [ 'iPhone 8' ], variants ).map( ( one ) => one.id ),
		[ 'PBV-C' ]
	);
} );

test( 'a line is fitted past a stray point', () => {
	const points = [];

	for ( let x = 0; x < 40; x++ ) {
		points.push( [ x, 2 * x + 5 ] );
	}

	// A pixel of the camera's ring beside the edge.
	points.push( [ 20, 55 ] );

	const [ a, b ] = fitLine( points );

	assert.ok( Math.abs( a - 2 ) < 1e-9 );
	assert.ok( Math.abs( b - 5 ) < 1e-9 );
	assert.equal( fitLine( points.slice( 0, 4 ) ), null );
} );

test( 'a printed area seen at an angle gives its four corners', () => {
	const width = 200;
	const height = 300;
	const alpha = new Uint8Array( width * height );
	// A trapezoid: 40–160 wide at the top (y 20), 20–180 at the bottom (y 280).
	const left = ( y ) => 40 - ( 20 * ( y - 20 ) ) / 260;
	const right = ( y ) => 160 + ( 20 * ( y - 20 ) ) / 260;

	for ( let y = 20; y <= 280; y++ ) {
		for (
			let x = Math.ceil( left( y ) );
			x <= Math.floor( right( y ) );
			x++
		) {
			alpha[ y * width + x ] = 255;
		}
	}

	const quad = quadOf( alpha, width, height, [ 20, 20, 180, 280 ] );
	const near = ( [ x, y ], [ wantX, wantY ] ) =>
		Math.abs( x - wantX ) < 1.5 && Math.abs( y - wantY ) < 1.5;

	assert.ok( near( quad[ 0 ], [ 40, 20 ] ), String( quad[ 0 ] ) );
	assert.ok( near( quad[ 1 ], [ 160, 20 ] ), String( quad[ 1 ] ) );
	assert.ok( near( quad[ 2 ], [ 180, 280 ] ), String( quad[ 2 ] ) );
	assert.ok( near( quad[ 3 ], [ 20, 280 ] ), String( quad[ 3 ] ) );
} );

test( 'scenes are packed in ZIPs of at most the limit', () => {
	const scene = ( bytes ) => ( { png: Buffer.alloc( bytes ) } );
	const parts = chunks(
		[ scene( 400 ), scene( 400 ), scene( 400 ), scene( 2000 ) ],
		64 * 1024 + 1300
	);

	assert.deepEqual(
		parts.map( ( part ) => part.length ),
		[ 2, 1, 1 ]
	);
} );

test( 'a PNG is written and read back unchanged', () => {
	const width = 7;
	const height = 5;
	const data = new Uint8ClampedArray( width * height * 4 );

	for ( let at = 0; at < data.length; at++ ) {
		data[ at ] = ( at * 37 ) % 256;
	}

	const read = decodePng( encodePng( { width, height, data } ) );

	assert.equal( read.width, width );
	assert.equal( read.height, height );
	assert.deepEqual( Array.from( read.data ), Array.from( data ) );
} );

test( 'a ZIP holds its entries as stored files', () => {
	const zip = zipOf( [
		{ name: 'manifest.json', data: Buffer.from( '{"format":1}' ) },
		{ name: 'a.png', data: Buffer.from( [ 1, 2, 3 ] ) },
	] );
	// The local header: signature, then the name at 30.
	assert.equal( zip.readUInt32LE( 0 ), 0x04034b50 );
	assert.equal( zip.readUInt16LE( 8 ), 0, 'stored, not deflated' );
	assert.equal(
		zip.subarray( 30, 30 + 'manifest.json'.length ).toString(),
		'manifest.json'
	);
	assert.equal(
		zip
			.subarray(
				30 + 'manifest.json'.length,
				30 + 'manifest.json'.length + 12
			)
			.toString(),
		'{"format":1}'
	);
	// The end record counts both entries.
	assert.equal( zip.readUInt32LE( zip.length - 22 ), 0x06054b50 );
	assert.equal( zip.readUInt16LE( zip.length - 22 + 10 ), 2 );
} );
