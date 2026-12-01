/**
 * Tests for the pictures of the blank products the administrator's browser
 * makes (phase 65).
 */
import { afterEach, describe, expect, it, jest } from '@jest/globals';

import { makeBlanks, parseBlankJob, scaledView } from '../blank-images';
import { parseView } from '../../dashboard/api/designer';

// jsdom has no canvas: the drawing is recorded and gives a stand-in JPEG.
const mockDrawn: { width: number; color: string; layers: unknown }[] = [];

jest.mock( '../../dashboard/sections/designer/mockup', () => ( {
	composeMockup: ( ...args: unknown[] ) => {
		mockDrawn.push( {
			width: ( args[ 0 ] as { width: number } ).width,
			color: args[ 2 ] as string,
			layers: args[ 1 ],
		} );

		return Promise.resolve( new Blob( [ 'x' ], { type: 'image/jpeg' } ) );
	},
	composeScene: () =>
		Promise.resolve( new Blob( [ 'x' ], { type: 'image/jpeg' } ) ),
} ) );

const VIEW = {
	key: 'front',
	name: 'Front',
	width: 2000,
	height: 1000,
	layers: { color: 7, 'background:black': 8 },
	area: { x: 500, y: 200, width: 1000, height: 600 },
	print_width: 3543,
	print_height: 4724,
	dpi: 300,
};

const JOB = {
	version: 3,
	urls: {
		7: '/wp-admin/admin-post.php?asset=7',
		8: '/wp-admin/admin-post.php?asset=8',
	},
	slots: [
		{
			key: 'front:black',
			color: '#111111',
			size: 1000,
			view: VIEW,
			stale: false,
		},
		{
			key: 'front:sand',
			color: '#d8c8a8',
			size: 1000,
			view: VIEW,
			stale: true,
		},
		{
			key: '_card:front:sand',
			color: '#d8c8a8',
			size: 480,
			view: VIEW,
			stale: true,
		},
	],
};

/**
 * A JSON answer of the plugin.
 *
 * @param body   The body.
 * @param status The HTTP status.
 */
function answer( body: unknown, status = 200 ): Response {
	return {
		ok: status < 400,
		status,
		json: () => Promise.resolve( body ),
	} as unknown as Response;
}

describe( 'the pictures of the blank products', () => {
	afterEach( () => {
		mockDrawn.length = 0;
	} );

	it( 'reads a job and refuses a malformed one', () => {
		const job = parseBlankJob( JOB );

		expect( job?.version ).toBe( 3 );
		expect( job?.slots.map( ( slot ) => slot.key ) ).toEqual( [
			'front:black',
			'front:sand',
			'_card:front:sand',
		] );
		expect( job?.slots[ 0 ]?.view.backgrounds ).toEqual( { black: 8 } );
		expect(
			parseBlankJob( { ...JOB, slots: [ { key: 'x' } ] } )
		).toBeNull();
		expect( parseBlankJob( null ) ).toBeNull();
	} );

	it( 'draws a side smaller with the print area in the same place', () => {
		const view = parseView( VIEW );

		expect( view ).not.toBeNull();

		const small = scaledView( view!, 480 );

		expect( [ small.width, small.height ] ).toEqual( [ 480, 240 ] );
		expect( small.area ).toEqual( {
			x: 120,
			y: 48,
			width: 240,
			height: 144,
		} );
		expect( small.embroidery ).toBeNull();
	} );

	it( 'makes the missing and older pictures and sends each with the version', async () => {
		const sent: FormData[] = [];
		const fetched = jest.fn( ( url: unknown, init?: RequestInit ) => {
			if ( String( url ).includes( 'job' ) ) {
				return Promise.resolve(
					answer( { success: true, data: JOB } )
				);
			}

			sent.push( init?.body as FormData );

			return Promise.resolve( answer( { success: true } ) );
		} );
		global.fetch = fetched as unknown as typeof fetch;

		const steps: number[] = [];
		const result = await makeBlanks(
			{ job: '/job', upload: '/upload' },
			false,
			( done ) => steps.push( done )
		);

		expect( result ).toEqual( { made: 2, reasons: [] } );
		expect( steps ).toEqual( [ 0, 1 ] );
		expect( sent.map( ( body ) => body.get( 'key' ) ) ).toEqual( [
			'front:sand',
			'_card:front:sand',
		] );
		expect( sent.every( ( body ) => body.get( 'version' ) === '3' ) ).toBe(
			true
		);
		// Sand has no photo of its own: the tinted mask, at the slot's size.
		expect( mockDrawn.map( ( item ) => item.width ) ).toEqual( [
			1000, 480,
		] );
		expect( mockDrawn[ 0 ]?.color ).toBe( '#d8c8a8' );
		expect( mockDrawn[ 0 ]?.layers ).toEqual( {
			color: '/wp-admin/admin-post.php?asset=7',
		} );
	} );

	it( "uses a colour's own photo, and stops when the base product changed", async () => {
		global.fetch = jest.fn( ( url: unknown ) =>
			Promise.resolve(
				String( url ).includes( 'job' )
					? answer( { success: true, data: JOB } )
					: answer(
							{
								success: false,
								data: { reason: 'design_stale' },
							},
							422
						)
			)
		) as unknown as typeof fetch;

		const result = await makeBlanks(
			{ job: '/job', upload: '/upload' },
			true,
			() => {}
		);

		expect( result ).toEqual( { made: 0, reasons: [ 'design_stale' ] } );
		expect( mockDrawn ).toHaveLength( 1 );
		expect( mockDrawn[ 0 ]?.layers ).toEqual( {
			background: '/wp-admin/admin-post.php?asset=8',
		} );
	} );

	it( 'reports a job the server refuses', async () => {
		global.fetch = jest.fn( () =>
			Promise.resolve(
				answer(
					{ success: false, data: { reason: 'base_retired' } },
					409
				)
			)
		) as unknown as typeof fetch;

		expect(
			await makeBlanks(
				{ job: '/job', upload: '/upload' },
				false,
				() => {}
			)
		).toEqual( { made: 0, reasons: [ 'base_retired' ] } );
	} );
} );
