import {
	afterEach,
	beforeEach,
	describe,
	expect,
	it,
	jest,
} from '@jest/globals';

import { act } from 'react';

import { parseProduct } from '../api/products';
import { App } from '../app/App';
import { ConfigContext } from '../app/config-context';
import { ProductsSection } from '../sections/products/ProductsSection';
import { ME, PROFILE, listResponse, mockApi, response } from '../testing/api';
import type { Route } from '../testing/api';
import {
	CONFIG,
	ORIGIN,
	click,
	flush,
	render,
	setUrl,
} from '../testing/helpers';
import type { Rendered } from '../testing/helpers';

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

// The card has its own test and its own request (collections.test.tsx).
jest.mock( '../sections/products/CollectionsCard', () => ( {
	__esModule: true,
	CollectionsCard: () => null,
} ) );

const FIRST = '/merchboard/v1/me/products?page=1&per_page=20';
const SECOND = '/merchboard/v1/me/products?page=2&per_page=20';

const TEE = {
	id: 12,
	name: 'Tour tee',
	status: 'publish',
	price: {
		min: '149.00',
		max: '149.00',
		currency: 'DKK',
		tax: 'store_setting',
	},
	stock_status: 'instock',
	image: {
		url: `${ ORIGIN }/wp-content/uploads/tee-150x150.jpg`,
		alt: 'Tour tee',
	},
	profit: [ { currency: 'DKK', status: 'complete', amount: '29.8000' } ],
};

const HOODIE = {
	id: 13,
	name: 'Hoodie',
	status: 'private',
	price: {
		min: '199.50',
		max: '300',
		currency: 'DKK',
		tax: 'store_setting',
	},
	stock_status: 'onbackorder',
	image: null,
	profit: [ { currency: 'DKK', status: 'incomplete', amount: null } ],
};

const CAP = {
	id: 14,
	name: 'Cap',
	status: 'publish',
	price: null,
	stock_status: 'outofstock',
	image: null,
	profit: null,
};

/** An amount as the dashboard formats it (site locale da_DK, DKK). */
function money( amount: string ): string {
	return new Intl.NumberFormat( 'da-DK', {
		style: 'currency',
		currency: 'DKK',
	} ).format( Number( amount ) );
}

let rendered: Rendered | null = null;

afterEach( () => {
	rendered?.unmount();
	rendered = null;
} );

async function show(
	routes: Readonly< Record< string, Route > >
): Promise< { container: HTMLElement; paths: () => string[] } > {
	const requests = mockApi( routes );
	rendered = render(
		<ConfigContext.Provider value={ CONFIG }>
			<ProductsSection />
		</ConfigContext.Provider>
	);
	await flush();

	return {
		container: rendered.container,
		paths: () => requests.map( ( r ) => r.path ),
	};
}

/**
 * Each product card as its name, its facts and its action (phase 90).
 *
 * @param container The rendered tree.
 */
function rows( container: HTMLElement ): string[][] {
	return Array.from(
		container.querySelectorAll( '.merchboard-product-card' )
	).map( ( card ) => [
		card.querySelector( 'h3' )?.textContent ?? '',
		...Array.from( card.querySelectorAll( 'dd' ) ).map(
			( dd ) => dd.textContent ?? ''
		),
		card.querySelector( '.merchboard-product-card__actions' )
			?.textContent ?? '',
	] );
}

describe( 'parseProduct', () => {
	it( 'accepts the documented product and maps it to the internal type', () => {
		expect( parseProduct( TEE ) ).toEqual( {
			id: 12,
			name: 'Tour tee',
			status: 'publish',
			price: {
				min: '149.00',
				max: '149.00',
				currency: 'DKK',
				tax: 'store_setting',
			},
			stockStatus: 'instock',
			image: {
				url: `${ ORIGIN }/wp-content/uploads/tee-150x150.jpg`,
				alt: 'Tour tee',
			},
			profit: [
				{ currency: 'DKK', status: 'complete', amount: '29.8000' },
			],
			designer: false,
			removalPending: false,
			collection: null,
		} );
		expect(
			parseProduct( { ...TEE, collection: { id: 10, name: 'Tees' } } )
				?.collection
		).toBe( 'Tees' );
		expect( parseProduct( CAP )?.price ).toBeNull();
		expect(
			parseProduct( { ...CAP, stock_status: null } )?.stockStatus
		).toBeNull();
	} );

	it( 'drops an image that is not on this origin', () => {
		expect(
			parseProduct( {
				...TEE,
				image: { url: 'https://cdn.example/tee.jpg', alt: 'Tour tee' },
			} )?.image
		).toBeNull();
	} );

	it.each( [
		[ 'not an object', 'Tour tee' ],
		[ 'missing id', { ...TEE, id: undefined } ],
		[ 'id 0', { ...TEE, id: 0 } ],
		[ 'id as string', { ...TEE, id: '12' } ],
		[ 'empty name', { ...TEE, name: '' } ],
		[ 'unknown status', { ...TEE, status: 'draft' } ],
		[ 'unknown stock status', { ...TEE, stock_status: 'preorder' } ],
		[ 'missing stock status', { ...TEE, stock_status: undefined } ],
		[ 'price as a number', { ...TEE, price: 149 } ],
		[ 'float amounts', { ...TEE, price: { ...TEE.price, min: 149.5 } } ],
		[
			'HTML amount',
			{ ...TEE, price: { ...TEE.price, min: '<b>149</b>' } },
		],
		[ 'other tax basis', { ...TEE, price: { ...TEE.price, tax: 'incl' } } ],
		[ 'bad currency', { ...TEE, price: { ...TEE.price, currency: 'kr' } } ],
		[ 'image without alt', { ...TEE, image: { url: TEE.image.url } } ],
	] )( 'rejects a malformed product (%s)', ( _case, body ) => {
		expect( parseProduct( body ) ).toBeNull();
	} );
} );

describe( 'Products section', () => {
	it( 'renders the first page: name, image, status, price as sent and stock', async () => {
		const { container, paths } = await show( {
			[ `GET ${ FIRST }` ]: () =>
				listResponse( [ TEE, HOODIE, CAP ], 3, 1 ),
		} );

		expect( paths() ).toEqual( [ FIRST ] );
		expect( container.querySelector( 'h2' )?.textContent ).toBe(
			'Your products'
		);
		expect(
			container
				.querySelector( 'ul.merchboard-product-grid' )
				?.getAttribute( 'aria-label' )
		).toBe( 'Your products' );
		expect(
			Array.from(
				container
					.querySelector( '.merchboard-product-card' )
					?.querySelectorAll( 'dt' ) ?? [],
				( dt ) => dt.textContent
			)
		).toEqual( [ 'Status', 'Price', 'Stock', 'Profit' ] );
		expect( rows( container ) ).toEqual( [
			[
				'Tour tee',
				'Published',
				'149.00 DKK',
				'In stock',
				money( '29.8000' ),
				'✕',
			],
			[
				'Hoodie',
				'Private',
				'199.50–300 DKK',
				'On backorder',
				'Incomplete',
				'✕',
			],
			[ 'Cap', 'Published', 'No price', 'Out of stock', 'No sales', '✕' ],
		] );
	} );

	it( 'shows the image with its alt text, and an accessible fallback without one', async () => {
		const { container } = await show( {
			[ `GET ${ FIRST }` ]: () => listResponse( [ TEE, HOODIE ], 2, 1 ),
		} );
		const image = container.querySelector( 'img' );
		const fallback = container.querySelector(
			'.merchboard-product__image--none'
		);

		expect( image?.getAttribute( 'src' ) ).toBe( TEE.image.url );
		expect( image?.getAttribute( 'alt' ) ).toBe( 'Tour tee' );
		expect( container.querySelectorAll( 'img' ) ).toHaveLength( 1 );
		expect( fallback?.getAttribute( 'role' ) ).toBe( 'img' );
		expect( fallback?.getAttribute( 'aria-label' ) ).toBe( 'No image' );
	} );

	it( 'shows no ids, no tax label and no HTML', async () => {
		const { container } = await show( {
			[ `GET ${ FIRST }` ]: () =>
				listResponse( [ { ...TEE, name: '<b>Tee</b>' } ], 1, 1 ),
		} );
		const text = container.textContent ?? '';

		expect(
			container.querySelector( '.merchboard-product-grid b' )
		).toBeNull();
		expect( text ).toContain( '<b>Tee</b>' );
		expect( text ).not.toContain( '12' );
		expect( text.toLowerCase() ).not.toContain( 'tax' );
		expect( text.toLowerCase() ).not.toContain( 'moms' );
	} );

	it( 'loads the next page through the shared pagination', async () => {
		const { container, paths } = await show( {
			[ `GET ${ FIRST }` ]: () => listResponse( [ TEE ], 21, 2 ),
			[ `GET ${ SECOND }` ]: () => listResponse( [ CAP ], 21, 2 ),
		} );

		expect(
			container.querySelector( 'nav' )?.getAttribute( 'aria-label' )
		).toBe( 'Product pages' );
		expect(
			container.querySelector( '.merchboard-pagination__status' )
				?.textContent
		).toBe( 'Page 1 of 2' );

		click( container.querySelectorAll( 'nav button' )[ 1 ] ?? null );

		expect(
			Array.from( container.querySelectorAll( 'nav button' ) ).map(
				( button ) => ( button as HTMLButtonElement ).disabled
			)
		).toEqual( [ true, true ] );
		await flush();

		expect( paths() ).toEqual( [ FIRST, SECOND ] );
		expect( rows( container ) ).toEqual( [
			[ 'Cap', 'Published', 'No price', 'Out of stock', 'No sales', '✕' ],
		] );
		expect(
			container.querySelector( '.merchboard-pagination__status' )
				?.textContent
		).toBe( 'Page 2 of 2' );
	} );

	it( 'shows a loading placeholder first, not the empty state', () => {
		mockApi( {
			[ `GET ${ FIRST }` ]: () => new Promise( () => undefined ),
		} );
		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<ProductsSection />
			</ConfigContext.Provider>
		);

		expect(
			rendered.container.querySelector( '[role="status"]' )?.textContent
		).toBe( 'Loading products…' );
		expect( rendered.container.textContent ).not.toContain(
			'You have no products yet.'
		);
	} );

	it( 'shows the empty state without products', async () => {
		const { container } = await show( {
			[ `GET ${ FIRST }` ]: () => listResponse( [], 0, 0 ),
		} );

		expect( container.textContent ).toContain(
			'You have no products yet.'
		);
		expect(
			container.querySelector( '.merchboard-product-grid' )
		).toBeNull();
		expect( container.querySelector( 'nav' ) ).toBeNull();
	} );

	it( 'shows the API error without the server text and retries', async () => {
		let calls = 0;
		const { container } = await show( {
			[ `GET ${ FIRST }` ]: () => {
				calls++;

				return calls === 1
					? response( 500, {
							code: 'merchboard_internal_error',
							message: 'SQL syntax error near products',
						} )
					: listResponse( [ TEE ], 1, 1 );
			},
		} );

		expect( container.textContent ).toContain( 'Something went wrong.' );
		expect( container.textContent ).not.toContain( 'SQL' );

		click( container.querySelector( 'button' ) );
		await flush();

		expect( rows( container )[ 0 ]?.[ 0 ] ).toBe( 'Tour tee' );
	} );

	it( 'treats a malformed product as an invalid response', async () => {
		const { container } = await show( {
			[ `GET ${ FIRST }` ]: () =>
				listResponse( [ TEE, { ...TEE, id: 'x' } ], 2, 1 ),
		} );

		expect( container.textContent ).toContain( 'Something went wrong.' );
		expect(
			container.querySelector( '.merchboard-product-grid' )
		).toBeNull();
	} );
} );

describe( 'A request to remove a product', () => {
	const REQUEST = 'POST /merchboard/v1/me/products/12/removal-request';
	const cross = ( container: HTMLElement ) =>
		container.querySelector< HTMLButtonElement >(
			'button[aria-label="Delete Tour tee"]'
		);

	it( 'is offered on a legacy product only', async () => {
		const { container } = await show( {
			[ `GET ${ FIRST }` ]: () =>
				listResponse( [ TEE, { ...HOODIE, designer: true } ], 2, 1 ),
		} );

		expect(
			container.querySelectorAll( 'button[title="Delete product"]' )
		).toHaveLength( 1 );
		expect( cross( container ) ).not.toBeNull();
	} );

	it( 'shows that a request is waiting', async () => {
		const { container } = await show( {
			[ `GET ${ FIRST }` ]: () =>
				listResponse( [ { ...TEE, removal_pending: true } ], 1, 1 ),
		} );

		expect( cross( container ) ).toBeNull();
		expect( container.textContent ).toContain(
			'Deletion awaiting handling'
		);
	} );

	it( 'is sent after the confirmation and the list follows', async () => {
		let sent = false;
		const { container, paths } = await show( {
			[ `GET ${ FIRST }` ]: () =>
				listResponse( [ { ...TEE, removal_pending: sent } ], 1, 1 ),
			[ REQUEST ]: () => {
				sent = true;

				return response( 200, { removal_pending: true } );
			},
		} );

		click( cross( container ) );
		await flush();

		expect( document.body.textContent ).toContain(
			'We do not delete the product automatically.'
		);
		expect(
			paths().filter( ( path ) => path.includes( 'removal-request' ) )
		).toHaveLength( 0 );

		const field = document.querySelector< HTMLInputElement >(
			'.merchboard-dialog input'
		);

		act( () => {
			Object.getOwnPropertyDescriptor(
				HTMLInputElement.prototype,
				'value'
			)?.set?.call( field, 'delete' );
			field?.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );

		const send = Array.from( document.querySelectorAll( 'button' ) ).find(
			( button ) => button.textContent === 'Send request'
		);

		click( send ?? null );
		await flush();
		await flush();

		expect(
			paths().filter( ( path ) => path.includes( 'removal-request' ) )
		).toHaveLength( 1 );
		expect( document.querySelector( '.merchboard-dialog' ) ).toBeNull();
		expect( container.textContent ).toContain(
			'Deletion awaiting handling'
		);
	} );
} );

describe( 'Products in the dashboard', () => {
	beforeEach( () => {
		setUrl( '/creator-dashboard/products/' );
	} );

	it( 'mounts through the section registry when the server sends the section', async () => {
		mockApi( {
			'GET /merchboard/v1/me': () => response( 200, ME ),
			'GET /merchboard/v1/me/profile': () => response( 200, PROFILE ),
			[ `GET ${ FIRST }` ]: () => listResponse( [ TEE ], 1, 1 ),
		} );
		rendered = render(
			<App
				config={ {
					...CONFIG,
					sections: [
						...CONFIG.sections,
						{ id: 'products', label: 'Products', path: 'products' },
					],
				} }
			/>
		);
		await flush();

		expect( rendered.container.querySelector( 'h1' )?.textContent ).toBe(
			'Products'
		);
		expect(
			rendered.container.querySelector( '.merchboard-product-card h3' )
				?.textContent
		).toBe( 'Tour tee' );
	} );

	it( 'is not shown when the server does not send the section', async () => {
		mockApi( {
			'GET /merchboard/v1/me': () => response( 200, ME ),
		} );
		rendered = render( <App config={ CONFIG } /> );
		await flush();

		expect( rendered.container.querySelector( 'h1' )?.textContent ).toBe(
			'Page not found'
		);
		expect(
			rendered.container.querySelector( '.merchboard-product-grid' )
		).toBeNull();
	} );
} );
