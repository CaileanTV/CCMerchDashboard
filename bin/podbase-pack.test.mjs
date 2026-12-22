/**
 * Tests of bin/podbase-pack.mjs (step 85.4): names, paths and masks of the
 * provider's layouts, with layers as ag-psd reads them.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
	key,
	expand,
	names,
	qualifier,
	match,
	flatten,
	simplify,
	encode,
	decode,
	grid,
	modelGroups,
	fullShape,
	clearShape,
	MAX_POINTS,
} from './podbase-pack.mjs';

/**
 * A rectangle as a vector mask of straight knots.
 *
 * @param {number} left   Left.
 * @param {number} top    Top.
 * @param {number} right  Right.
 * @param {number} bottom Bottom.
 * @return {Object} vectorMask.
 */
function rect( left, top, right, bottom ) {
	const knot = ( x, y ) => ( { points: [ x, y, x, y, x, y ] } );

	return {
		paths: [
			{
				open: false,
				knots: [
					knot( left, top ),
					knot( right, top ),
					knot( right, bottom ),
					knot( left, bottom ),
				],
			},
		],
	};
}

test( "names are compared without case, spaces, 4G/5G and with the layouts' misspellings", () => {
	assert.equal(
		key( 'Sasmung Galaxy S23 Ultra 5G' ),
		key( 'Samsung Galaxy S23 Ultra' )
	);
	assert.equal( key( 'iPhone SE(2020)' ), key( 'iPhone SE (2020)' ) );
	assert.equal( key( 'Huawei 30' ), key( 'Huawei P30' ) );
	assert.equal( key( 'Samsung Galaxy 24' ), key( 'Samsung Galaxy S24' ) );
	assert.notEqual(
		key( 'Xiaomi Redmi Note 11 Pro+' ),
		key( 'Xiaomi Redmi Note 11 Pro' )
	);
	assert.equal( qualifier( 'Samsung Galaxy Z Flip 4 (Snap)' ), 'snap' );
} );

test( 'a group of several models gives each of them', () => {
	assert.deepEqual( expand( 'iPhone 12/12 Pro' ), [
		'iPhone 12/12 Pro',
		'iPhone 12',
		'iPhone 12 Pro',
	] );
	assert.deepEqual( expand( 'iPhone X - XS' ).slice( 1 ), [
		'iPhone X',
		'iPhone XS',
	] );
	assert.deepEqual( expand( 'Xiaomi 11T-11T Pro' ).slice( 1 ), [
		'Xiaomi 11T',
		'Xiaomi 11T Pro',
	] );
	assert.deepEqual( expand( 'Samsung Galaxy A72 4G / 5G' ), [
		'Samsung Galaxy A72',
	] );
	// "iPhone 17/18 Pro" may also be "iPhone 17 Pro", less surely.
	assert.ok(
		names( 'iPhone 17/18 Pro' ).some(
			( one ) => 'iPhone 17 Pro' === one.name && 2 === one.weight
		)
	);
} );

test( "a model takes the surest group, its product's qualifier first", () => {
	const group = ( name ) => ( {
		name,
		qualifier: qualifier( name ),
		names: names( name ).map( ( one ) => ( {
			key: key( one.name ),
			weight: one.weight,
		} ) ),
	} );
	const groups = [
		group( 'iPhone 17' ),
		group( 'iPhone 17/18 Pro' ),
		group( 'Samsung Galaxy Z Flip 4 (Snap)' ),
		group( 'Samsung Galaxy Z Flip 4 (Tough)' ),
	];

	assert.equal( match( 'iPhone 17', groups, '' ).name, 'iPhone 17' );
	assert.equal(
		match( 'iPhone 17 Pro', groups, '' ).name,
		'iPhone 17/18 Pro'
	);
	assert.equal(
		match( 'Samsung Galaxy Z Flip 4', groups, 'snap' ).name,
		'Samsung Galaxy Z Flip 4 (Snap)'
	);
	assert.equal(
		match( 'Samsung Galaxy Z Flip 4', groups, 'tough' ).name,
		'Samsung Galaxy Z Flip 4 (Tough)'
	);
	assert.equal( match( 'iPhone 18 Pro Max', groups, '' ), null );
} );

test( 'a Bézier path becomes a polygon of few points', () => {
	// A circle of radius 100 as four Bézier arcs.
	const k = 0.5523 * 100;
	const knots = [
		{ points: [ 100 - k, 0, 100, 0, 100 + k, 0 ] },
		{ points: [ 200, 100 - k, 200, 100, 200, 100 + k ] },
		{ points: [ 100 + k, 200, 100, 200, 100 - k, 200 ] },
		{ points: [ 0, 100 + k, 0, 100, 0, 100 - k ] },
	];
	const points = simplify( flatten( knots ) );

	assert.ok( points.length >= 12 && points.length <= MAX_POINTS );

	for ( const [ x, y ] of points ) {
		assert.ok( Math.abs( Math.hypot( x - 100, y - 100 ) - 100 ) < 1.5 );
	}

	assert.equal(
		simplify( flatten( rect( 0, 0, 10, 10 ).paths[ 0 ].knots ) ).length,
		4
	);
} );

test( 'a mask is written as runs and read back', () => {
	const cells = [
		false,
		true,
		true,
		false,
		false,
		true,
		true,
		false,
		true,
		true,
		true,
		true,
	];
	const rows = encode( cells, 4 );

	assert.deepEqual( rows, [ '1,2,1*2', '0,4' ] );
	assert.deepEqual( decode( rows, 4 ), [ '0110', '0110', '1111' ] );

	const { across, down } = grid( 2000, 3400, () => true );

	assert.deepEqual( [ across, down ], [ 300, 510 ] );
} );

test( 'a Tough model gives its safe path and cameras; a model holding another gives both', () => {
	const inner = {
		name: 'Xiaomi 13 Lite',
		children: [
			{ name: 'Xiaomi 13 Lite', text: { text: 'Xiaomi 13 Lite' } },
			{ name: 'Camera', vectorMask: rect( 400, 300, 900, 1100 ) },
			{
				name: 'Safe area for text and details',
				vectorMask: rect( 300, 200, 1700, 3200 ),
			},
		],
	};
	const model = {
		name: 'Xiaomi 12',
		children: [
			{ name: 'Xiaomi 12', text: { text: 'Xiaomi 12' } },
			{
				name: 'Save area for text and details',
				vectorMask: rect( 300, 200, 1700, 3200 ),
			},
			{ name: 'CAmera', vectorMask: rect( 400, 300, 800, 1200 ) },
			{
				name: 'Group 1',
				children: [
					{
						name: 'Ellipse 1',
						vectorMask: rect( 900, 300, 1000, 400 ),
					},
				],
			},
			inner,
		],
	};
	const found = modelGroups( [
		{ name: 'Xiaomi', children: [ model ] },
		{ name: 'Logo placement', children: [ { name: 'Name / Logo' } ] },
	] );

	assert.deepEqual(
		found.map( ( group ) => group.name ),
		[ 'Xiaomi 12', 'Xiaomi 13 Lite' ]
	);

	const { shape, notes } = fullShape( model, 2000, 3400 );

	assert.deepEqual( notes, [] );
	assert.equal(
		shape.holes.length,
		2,
		'The camera and the lens of "Group 1", not the inner model\'s.'
	);
	assert.deepEqual( shape.safe_path[ 0 ], [ 0.15, 0.0588 ] );

	const none = fullShape(
		{
			name: 'iPhone 17',
			children: [ { name: 'iPhone 17', text: { text: 'iPhone 17' } } ],
		},
		2000,
		3400
	);

	assert.equal( none.shape, null, 'Without a camera a model has no shape.' );
} );

test( 'a camera drawn in pixels becomes a mask', () => {
	const data = new Uint8ClampedArray( 100 * 100 * 4 ).fill( 255 );
	const camera = {
		name: 'Camera',
		left: 400,
		top: 300,
		right: 500,
		bottom: 400,
		imageData: { width: 100, height: 100, data },
	};
	const { shape, notes } = fullShape(
		{
			name: 'Samsung Galaxy S24',
			children: [
				{
					name: 'Safe area for text and details',
					vectorMask: rect( 300, 200, 1700, 3200 ),
				},
				camera,
			],
		},
		2000,
		3400
	);

	assert.deepEqual( notes, [ 'camera traced' ] );
	assert.equal( shape.mask.across, 300 );
	assert.ok(
		decode( shape.mask.rows, 300 ).some( ( row ) => row.includes( '0' ) )
	);
} );

test( "a Clear model's bleed area becomes a mask and its print area the safe distance", () => {
	// 30 × 60 px: transparent (printed) inside a 3 px border.
	const width = 30;
	const height = 60;
	const data = new Uint8ClampedArray( width * height * 4 );

	for ( let y = 0; y < height; y++ ) {
		for ( let x = 0; x < width; x++ ) {
			data[ ( y * width + x ) * 4 + 3 ] =
				x < 3 || y < 3 || x >= width - 3 || y >= height - 3 ? 255 : 0;
		}
	}

	const group = {
		name: 'iPhone 16',
		children: [
			{ name: 'Info', text: { text: 'iPhone 16 75.52mm x 151.47mm' } },
			{
				name: 'Bleed Area',
				left: 100,
				top: 0,
				right: 130,
				bottom: 60,
				imageData: { width, height, data },
			},
			{ name: 'Print Area', left: 104, top: 4, right: 126, bottom: 56 },
		],
	};
	const { shape, size, info } = clearShape( group );
	const rows = decode( shape.mask.rows, shape.mask.across );

	assert.deepEqual( size, [ 30, 60 ] );
	assert.equal( info, 'iPhone 16 75.52mm x 151.47mm' );
	assert.equal( shape.safe, 0.34, '4 px at 300 dpi.' );
	assert.equal( rows[ 0 ], '0'.repeat( 30 ) );
	assert.equal( rows[ 30 ], '000' + '1'.repeat( 24 ) + '000' );
} );
