/**
 * Tests for an embroidered design on another product (phase 74): which
 * designs offer it, the dialog both ways and what the creator is told.
 */
import { afterEach, describe, expect, it, jest } from '@jest/globals';

import type { DesignerBase, DesignerMoved } from '../api/designer';
import {
	canMove,
	isLinkedCover,
	MoveDesign,
	movedNotice,
} from '../sections/designer/MoveDesign';
import { mockApi, response } from '../testing/api';
import { flush, render } from '../testing/helpers';
import type { Rendered } from '../testing/helpers';

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

/**
 * A base product with the embroidery of its sides.
 *
 * @param id         Id.
 * @param embroidery Whether its side is embroidered.
 */
function base( id: number, embroidery: boolean ): DesignerBase {
	return {
		id,
		views: [ { embroidery: embroidery ? { max: 6, threads: [] } : null } ],
	} as unknown as DesignerBase;
}

const moved = ( dropped: string[], smaller: string[] ): DesignerMoved =>
	( { product: {}, dropped, smaller } ) as unknown as DesignerMoved;

describe( 'Use on another product', () => {
	let rendered: Rendered | null = null;

	afterEach( () => {
		rendered?.unmount();
		rendered = null;
	} );

	it( 'is offered only for embroidery that another product has too', () => {
		expect( canMove( [ base( 1, true ), base( 2, true ) ], 1 ) ).toBe(
			true
		);
		expect( canMove( [ base( 1, true ), base( 2, false ) ], 1 ) ).toBe(
			false
		);
		expect( canMove( [ base( 1, false ), base( 2, true ) ], 1 ) ).toBe(
			false
		);
	} );

	it( 'is offered only onto products open to the creator (phase 80)', () => {
		const closed = { ...base( 2, true ), open: false } as DesignerBase;
		const own = { ...base( 1, true ), open: false } as DesignerBase;

		expect( canMove( [ base( 1, true ), closed ], 1 ) ).toBe( false );
		expect( canMove( [ own, base( 2, true ) ], 1 ) ).toBe( true );
	} );

	it( 'tells the creator what was left out or made smaller', () => {
		expect( movedNotice( moved( [], [] ) ).tone ).toBe( 'success' );

		const notice = movedNotice( moved( [ 'Right' ], [ 'Front' ] ), 'from' );

		expect( notice.tone ).toBe( 'info' );
		expect( notice.text ).toContain(
			'The design is here in the same size'
		);
		expect( notice.text ).toContain( 'Not on this product: Right.' );
		expect( notice.text ).toContain(
			'Made more than 10 % smaller to fit: Front.'
		);
	} );

	it( 'lists the products of both directions', async () => {
		const requests = mockApi( {
			'GET /merchboard/v1/me/designer/products/7/move': () =>
				response( 200, { bases: [ { id: 3, name: 'Cap' } ] } ),
			'GET /merchboard/v1/me/designer/products/7/import': () =>
				response( 200, { products: [] } ),
		} );

		rendered = render(
			<MoveDesign
				id={ 7 }
				title="Beanie"
				direction="to"
				onMoved={ () => undefined }
				onClose={ () => undefined }
			/>
		);
		await flush();

		const dialog = document.querySelector( '[role="dialog"]' );

		expect( dialog?.textContent ).toContain( 'Use on another product' );
		expect( dialog?.querySelector( 'li button' )?.textContent ).toBe(
			'Cap'
		);

		rendered.unmount();
		rendered = render(
			<MoveDesign
				id={ 7 }
				title="Beanie"
				direction="from"
				onMoved={ () => undefined }
				onClose={ () => undefined }
			/>
		);
		await flush();

		expect(
			document.querySelector( '[role="dialog"]' )?.textContent
		).toContain( 'You have no other design with the same embroidery yet.' );
		expect( requests.map( ( request ) => request.path ) ).toEqual( [
			'/merchboard/v1/me/designer/products/7/move',
			'/merchboard/v1/me/designer/products/7/import',
		] );
	} );

	it( 'is offered between covers the administrator linked (phase 87)', () => {
		const cover = ( id: number, group: string, open = true ) =>
			( {
				...base( id, false ),
				coverGroup: group,
				open,
			} ) as DesignerBase;

		expect( canMove( [ cover( 1, 'a1' ), cover( 2, 'a1' ) ], 1 ) ).toBe(
			true
		);
		expect(
			isLinkedCover( [ cover( 1, 'a1' ), cover( 2, 'b2' ) ], 1 )
		).toBe( false );
		expect( isLinkedCover( [ cover( 1, '' ), cover( 2, '' ) ], 1 ) ).toBe(
			false
		);
		expect(
			isLinkedCover( [ cover( 1, 'a1' ), cover( 2, 'a1', false ) ], 1 )
		).toBe( false );
		expect( canMove( [ cover( 1, 'a1' ), base( 2, true ) ], 1 ) ).toBe(
			false
		);
	} );

	it( 'tells about a cover that it fills the other one', async () => {
		const notice = movedNotice( moved( [], [] ), 'to', true );

		expect( notice.tone ).toBe( 'success' );
		expect( notice.text ).toContain( 'is on the new cover and fills it' );
		expect(
			movedNotice( moved( [ 'Back' ], [] ), 'from', true ).text
		).toContain( 'Not on this cover: Back.' );

		mockApi( {
			'GET /merchboard/v1/me/designer/products/7/import': () =>
				response( 200, { products: [] } ),
		} );

		rendered = render(
			<MoveDesign
				id={ 7 }
				title="Tough"
				direction="from"
				cover
				onMoved={ () => undefined }
				onClose={ () => undefined }
			/>
		);
		await flush();

		const text = document.querySelector( '[role="dialog"]' )?.textContent;

		expect( text ).toContain( 'scaled to fill it' );
		expect( text ).toContain(
			'You have no other design on this cover or a linked one yet.'
		);
		expect( text ).not.toContain( 'embroidery' );
	} );
} );
