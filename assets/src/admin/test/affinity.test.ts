/**
 * Affinity documents: read, drawn and turned into a side's photos.
 *
 * @jest-environment node
 */
import { describe, expect, it } from '@jest/globals';

import type { Pixels } from '../../dashboard/sections/designer/scene';
import { AffinityFile, isAffinity } from '../affinity';
import {
	affinityScene,
	affinityTemplate,
	boardPhotos,
	boxOf,
	colorBoards,
	sidesOf,
} from '../affinity-import';

/* A small writer of the parts the reader knows. */

type Field = readonly [ name: string, type: number, value: Buffer ];

const u32 = ( value: number ): Buffer => {
	const bytes = Buffer.alloc( 4 );

	bytes.writeUInt32LE( value );

	return bytes;
};
const u64 = ( value: number ): Buffer =>
	Buffer.concat( [ u32( value ), u32( 0 ) ] );
const tag = ( name: string ): Buffer =>
	Buffer.from( [ ...name ].reverse().join( '' ), 'latin1' );
const doubles = ( ...values: number[] ): Buffer =>
	Buffer.concat(
		values.map( ( value ) => {
			const bytes = Buffer.alloc( 8 );

			bytes.writeDoubleLE( value );

			return bytes;
		} )
	);
const text = ( value: string ): Buffer =>
	Buffer.concat( [
		u32( Buffer.byteLength( value ) ),
		Buffer.from( value ),
	] );
const float = ( value: number ): Buffer => {
	const bytes = Buffer.alloc( 4 );

	bytes.writeFloatLE( value );

	return bytes;
};

let ids = 0;

const fields = ( list: readonly Field[] ): Buffer =>
	Buffer.concat( [
		...list.flatMap( ( [ name, type, value ] ) => [
			Buffer.from( [ type ] ),
			tag( name ),
			value,
		] ),
		Buffer.from( [ 0 ] ),
	] );
const object = ( name: string, list: readonly Field[] ): Buffer =>
	Buffer.concat( [
		Buffer.from( [ 1 ] ),
		u32( ++ids ),
		Buffer.from( [ 0 ] ),
		tag( name ),
		Buffer.from( [ 1, 0 ] ),
		fields( list ),
		Buffer.from( [ 2, 0 ] ),
	] );
const children = ( name: string, ...nodes: Buffer[] ): Field => [
	name,
	0xb1,
	Buffer.concat( [ u32( nodes.length ), ...nodes ] ),
];
const named = ( name: string ): Field => [ 'Desc', 0x2b, text( name ) ];
const moved = ( ...matrix: number[] ): Field => [
	'Xfrm',
	0x28,
	doubles( ...matrix ),
];
const box = ( ...sides: number[] ): Field => [
	'ShpB',
	0x26,
	doubles( ...sides ),
];
const stored = ( name: string ): Buffer =>
	Buffer.concat( [ tag( 'File' ), text( name ) ] );
const hidden: Field = [ 'Visi', 0x29, Buffer.from( [ 0 ] ) ];

/** A layer of one tile: every channel a tile, a full one or an empty one. */
const bitmap = (
	format: number,
	channels: readonly ( string | 0 | 2 )[]
): Field => [
	'Bitm',
	0x31,
	object( 'DyBm', [
		[ 'Frmt', 0x07, u32( format ) ],
		...channels.flatMap( ( channel, index ): Field[] => [
			[ `TWi${ index + 1 }`, 0x07, u32( 1 ) ],
			[
				`Sta${ index + 1 }`,
				0x81,
				Buffer.concat( [
					u32( 1 ),
					Buffer.from( [
						typeof channel === 'string' ? 4 : channel,
					] ),
				] ),
			],
			children(
				`Idx${ index + 1 }`,
				...( typeof channel === 'string'
					? [
							object( 'Blck', [
								[ 'Data', 0x33, stored( channel ) ],
							] ),
						]
					: [] )
			),
		] ),
	] ),
];
const artboard = ( name: string, left: number, ...nodes: Buffer[] ): Buffer =>
	object( 'ShpN', [
		named( name ),
		box( 0, 0, 40, 40 ),
		moved( 1, 0, left, 0, 1, 0 ),
		[ 'phrp', 0x31, object( 'aprp', [] ) ],
		children( 'Chld', ...nodes ),
	] );
const placedImage = ( ...more: Field[] ): Buffer =>
	object( 'ImgN', [
		...more,
		[
			'Bitm',
			0x31,
			object( 'DyBm', [ [ 'Bckg', 0x33, stored( 'c/1' ) ] ] ),
		],
	] );
const placedDesign = ( name: string, ...more: Field[] ): Buffer =>
	object( 'EmbN', [
		named( name ),
		...more,
		[
			'Bitm',
			0x31,
			object( 'DyBm', [
				[
					'EmCn',
					0x31,
					object( 'EmCn', [ [ 'EmbC', 0x33, stored( 'edc/1' ) ] ] ),
				],
			] ),
		],
	] );
const tree = ( width: number, height: number, ...nodes: Buffer[] ): Buffer =>
	Buffer.concat( [
		Buffer.alloc( 16 ),
		fields( [
			[ 'OVer', 0x03, u32( 1 ) ],
			[
				'DocR',
				0x31,
				object( 'DocN', [
					[ 'DfSz', 0x24, doubles( width, height ) ],
					children(
						'Chld',
						object( 'Sprd', [ children( 'Chld', ...nodes ) ] )
					),
				] ),
			],
			// The editor's own state, in a type of its own, is never reached.
			[ 'UISt', 0x7e, Buffer.alloc( 3 ) ],
		] ),
	] );

interface Inner {
	readonly name: string;
	readonly bytes: Buffer;
	/** 0x42: zstd, each byte as its difference from the one before. */
	readonly packing?: number;
}

/** A zstd frame of one block that is not packed. */
function zstd( bytes: Buffer ): Buffer {
	const head = bytes.length * 8 + 1;

	return Buffer.concat( [
		Buffer.from( [ 0x28, 0xb5, 0x2f, 0xfd, 0xa0 ] ),
		u32( bytes.length ),
		Buffer.from( [
			head % 256,
			Math.floor( head / 256 ) % 256,
			Math.floor( head / 65536 ),
		] ),
		bytes,
	] );
}

/**
 * A file with one table per save.
 *
 * @param saves The inner files each save wrote.
 */
function affinity( ...saves: ( readonly Inner[] )[] ): Blob {
	const parts: Buffer[] = [ Buffer.alloc( 32 ) ];
	const known = new Map< string, number >();
	let at = 32;
	let last = 0;
	const add = ( bytes: Buffer ): number => {
		const from = at;

		parts.push( bytes );
		at += bytes.length;

		return from;
	};

	for ( const save of saves ) {
		const entries = save.map( ( { name, bytes, packing = 0 } ) => {
			const delta =
				packing >= 0x40
					? bytes.map( ( value, index ) =>
							index === 0
								? value
								: value - ( bytes[ index - 1 ] ?? 0 )
						)
					: bytes;
			const packed =
				packing % 0x40 === 2
					? zstd( Buffer.from( delta ) )
					: Buffer.from( delta );
			const offset = add(
				Buffer.concat( [ Buffer.from( '#Fil' ), packed ] )
			);
			const old = known.get( name );
			const id = old ?? known.size + 1;

			known.set( name, id );

			return Buffer.concat( [
				u32( id ),
				Buffer.from( [ old === undefined ? 0 : 1 ] ),
				u64( offset ),
				u64( bytes.length ),
				u64( packed.length ),
				u32( 0 ),
				Buffer.from( [ packing ] ),
				Buffer.alloc( 8 ),
				...( old === undefined
					? [ Buffer.from( [ name.length, 0 ] ), Buffer.from( name ) ]
					: [] ),
			] );
		} );

		last = add(
			Buffer.concat( [
				Buffer.from( '#FT4' ),
				u64( last ),
				Buffer.alloc( 32 ),
				u32( entries.length ),
				Buffer.alloc( 11 ),
				...entries,
			] )
		);
	}

	const file = Buffer.concat( parts );

	Buffer.from( [ 0x00, 0xff, 0x4b, 0x41 ] ).copy( file, 0 );
	file.write( 'nsrP', 4 );
	file.write( '#Inf', 12 );
	u64( last ).copy( file, 16 );

	return new Blob( [ file ] );
}

async function embedded( width: number, height: number ): Promise< Inner > {
	const inner = affinity( [
		{ name: 'doc.dat', bytes: tree( width, height ) },
	] );

	return {
		name: 'edc/1',
		bytes: Buffer.concat( [
			Buffer.from( 'EmDc' ),
			Buffer.alloc( 4 ),
			Buffer.from( await inner.arrayBuffer() ),
		] ),
	};
}

/** A tile whose value is told by its place. */
function tile( value: ( x: number, y: number ) => number ): Buffer {
	return Buffer.from(
		Array.from( { length: 65536 }, ( _, index ) =>
			value( index % 256, Math.floor( index / 256 ) )
		)
	);
}

const PNG: Inner = {
	name: 'c/1',
	bytes: Buffer.from( [ 9, 9, 9, 0x89, 0x50, 0x4e, 0x47, 1 ] ),
};

/** Every placed picture is 80 × 80 and blue. */
const decode = async ( bytes: Uint8Array ): Promise< Pixels > => {
	expect( [ ...bytes.slice( 0, 4 ) ] ).toEqual( [ 0x89, 0x50, 0x4e, 0x47 ] );

	const data = new Uint8ClampedArray( 80 * 80 * 4 );

	for ( let at = 0; at < data.length; at += 4 ) {
		data.set( [ 0, 0, 200, 255 ], at );
	}

	return { width: 80, height: 80, data };
};

const pixel = ( image: Pixels, x: number, y: number ): number[] => [
	...image.data.slice(
		( y * image.width + x ) * 4,
		( y * image.width + x ) * 4 + 4
	),
];

describe( 'affinity', () => {
	it( 'knows an Affinity file from a PSD', async () => {
		expect(
			await isAffinity(
				affinity( [ { name: 'doc.dat', bytes: tree( 1, 1 ) } ] )
			)
		).toBe( true );
		expect( await isAffinity( new Blob( [ '8BPS....' ] ) ) ).toBe( false );
	} );

	it( 'reads the newest save, and refuses a file it cannot read', async () => {
		const file = await AffinityFile.open(
			affinity(
				[ { name: 'doc.dat', bytes: tree( 10, 20 ) } ],
				[ { name: 'doc.dat', bytes: tree( 30, 40 ), packing: 2 } ]
			)
		);

		expect( file.size ).toEqual( { width: 30, height: 40 } );

		for ( const bad of [
			new Blob( [ 'nothing' ] ),
			affinity( [ { name: 'other', bytes: Buffer.alloc( 4 ) } ] ),
			affinity( [
				{ name: 'doc.dat', bytes: tree( 1, 1 ).subarray( 0, 40 ) },
			] ),
		] ) {
			await expect( AffinityFile.open( bad ) ).rejects.toMatchObject( {
				code: 'af_unreadable',
			} );
		}
	} );

	it( 'gives a photo per colour, without the design', async () => {
		const photo = object( 'Rstr', [
			bitmap( 0, [ 'd/1', 0, 2, 2 ] ),
			children( 'AdCh', object( 'MRst', [ bitmap( 6, [ 'd/2' ] ) ] ) ),
		] );
		const file = await AffinityFile.open(
			affinity( [
				{
					name: 'doc.dat',
					bytes: tree(
						200,
						40,
						object( 'Grup', [
							children(
								'Chld',
								artboard(
									'Navy Forside',
									50,
									photo,
									placedDesign(
										'Logo',
										moved( 0.5, 0, 20, 0, 0.5, 16 )
									),
									placedImage( named( 'Above' ) )
								),
								artboard( 'Navy forside', 100, photo )
							),
						] ),
						artboard(
							'Sort Bagside',
							0,
							placedImage( moved( 0.5, 0, 0, 0, 0.5, 0 ), [
								'Opac',
								0x09,
								float( 0.5 ),
							] )
						),
						artboard( 'Front Print', 150, placedDesign( 'Logo' ) ),
						object( 'ShpN', [
							named( 'Plain shape' ),
							box( 0, 0, 9, 9 ),
						] )
					),
				},
				{
					name: 'd/1',
					bytes: tile( ( x, y ) => x + y ),
					packing: 0x42,
				},
				{
					name: 'd/2',
					bytes: tile( ( x ) => ( x < 10 ? 255 : 0 ) ),
					packing: 2,
				},
				PNG,
				await embedded( 40, 20 ),
			] )
		);
		const boards = colorBoards( file );

		expect( boards.map( ( { color, side } ) => [ color, side ] ) ).toEqual(
			[
				[ 'Navy', 'Forside' ],
				[ 'Navy', 'forside' ],
				[ 'Sort', 'Bagside' ],
			]
		);
		expect( sidesOf( boards ) ).toEqual( [ 'Forside', 'Bagside' ] );

		const front = await boardPhotos(
			file,
			boards.slice( 0, 2 ),
			null,
			decode
		);

		expect( front.files.map( ( { color } ) => color ) ).toEqual( [
			'Navy',
		] );
		expect( front.warnings ).toEqual( [] );
		// The placed page's middle is at 20, 16, at half its size.
		expect( front.area ).toEqual( { x: 10, y: 11, width: 20, height: 10 } );

		// A few pixels off the side's size: the area moves with the centred photo.
		const near = await boardPhotos(
			file,
			boards.slice( 0, 1 ),
			{ width: 44, height: 38 },
			decode
		);

		expect( near.area ).toEqual( { x: 12, y: 10, width: 20, height: 10 } );

		const far = await boardPhotos(
			file,
			boards.slice( 0, 1 ),
			{ width: 46, height: 40 },
			decode
		);

		expect( far.area ).toBeNull();

		const image = front.files[ 0 ]?.image as Pixels;

		expect( [ image.width, image.height ] ).toEqual( [ 40, 40 ] );
		expect( pixel( image, 3, 4 ) ).toEqual( [ 7, 0, 255, 255 ] );
		expect( pixel( image, 12, 4 )[ 3 ] ).toBe( 0 );

		const back = await boardPhotos( file, boards.slice( 2 ), null, decode );

		expect( back.area ).toBeNull();
		expect( pixel( back.files[ 0 ]?.image as Pixels, 20, 20 ) ).toEqual( [
			0, 0, 200, 128,
		] );
	} );

	it( 'names a colour whose layer has something it does not know', async () => {
		const file = await AffinityFile.open(
			affinity( [
				{
					name: 'doc.dat',
					bytes: tree(
						40,
						40,
						artboard(
							'Navy',
							0,
							placedImage( [ 'Zzzz', 0x03, u32( 4 ) ] )
						)
					),
				},
				PNG,
			] )
		);

		expect(
			( await boardPhotos( file, colorBoards( file ), null, decode ) )
				.warnings
		).toEqual( [ 'Navy' ] );
	} );

	it( 'reads the mb_ layers as from a PSD, also when hidden', async () => {
		const file = await AffinityFile.open(
			affinity( [
				{
					name: 'doc.dat',
					bytes: tree(
						60,
						50,
						placedImage( named( 'MB_Color' ) ),
						object( 'ShpN', [
							named( 'mb_print_area' ),
							hidden,
							box( 0, 0, 20, 10 ),
							moved( 1, 0, 5, 0, 1, 6 ),
						] ),
						placedImage( named( 'notes' ) )
					),
				},
				PNG,
			] )
		);
		const template = await affinityTemplate( file, decode );

		expect( template ).toMatchObject( {
			width: 60,
			height: 50,
			area: { x: 5, y: 6, width: 20, height: 10 },
		} );
		expect( Object.keys( template?.layers ?? {} ) ).toEqual( [ 'color' ] );
	} );

	it( 'makes a mockup of a placed document', async () => {
		const design = await embedded( 40, 20 );
		const file = await AffinityFile.open(
			affinity( [
				{
					name: 'doc.dat',
					bytes: tree(
						60,
						50,
						placedImage( named( 'Photo' ) ),
						placedDesign( 'Logo', moved( 1, 0, 30, 0, 1, 25 ) )
					),
				},
				PNG,
				design,
			] )
		);
		const scene = await affinityScene( file, decode );

		expect( scene.designs ).toHaveLength( 1 );
		expect( scene.warnings ).toEqual( [] );
		expect( scene.scene ).toMatchObject( { width: 60, height: 50 } );

		const without = await AffinityFile.open(
			affinity( [
				{ name: 'doc.dat', bytes: tree( 60, 50, placedImage() ) },
				PNG,
			] )
		);

		await expect( affinityScene( without, decode ) ).rejects.toMatchObject(
			{
				code: 'af_no_design',
			}
		);

		const many = await AffinityFile.open(
			affinity( [
				{
					name: 'doc.dat',
					bytes: tree(
						90,
						40,
						artboard( 'A', 0 ),
						artboard( 'B', 50 )
					),
				},
			] )
		);

		await expect( affinityScene( many, decode ) ).rejects.toMatchObject( {
			code: 'af_boards',
		} );
	} );

	it( 'cuts a design to its board', () => {
		expect( boxOf( [ -5, 2, 30, 2, 30, 60, -5, 60 ], 20, 50 ) ).toEqual( {
			x: 0,
			y: 2,
			width: 20,
			height: 48,
		} );
		expect( boxOf( [ 50, 0, 60, 0, 60, 9, 50, 9 ], 20, 50 ) ).toBeNull();
	} );
} );
