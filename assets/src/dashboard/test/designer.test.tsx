/**
 * Tests for the product designer's model and API (phase 30, steps 30.8–30.9).
 */
import { afterEach, describe, expect, it, jest } from '@jest/globals';
import { act } from 'react';

import { parseOverview, parseProduct } from '../api/designer';
import { ConfigContext } from '../app/config-context';
import { DesignerSection } from '../sections/designer/DesignerSection';
import { mockApi, response } from '../testing/api';
import { CONFIG, click, flush, render } from '../testing/helpers';
import type { Rendered } from '../testing/helpers';
import {
	EMPTY_DESIGN,
	extraAreas,
	extraTotal,
	fitted,
	moveObject,
	newImage,
	newShape,
	newText,
	objectsOf,
	parseDesign,
	quotePrice,
	updateObject,
	usedSides,
	withObjects,
} from '../sections/designer/design-model';

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

// jsdom has no canvas: the editor gets a stand-in for the Fabric stage and
// the rendering of the submission's files.
jest.mock( '../sections/designer/fabric-stage', () => ( {
	FabricStage: class {
		setView(): void {}
		render(): Promise< void > {
			return Promise.resolve();
		}
		select(): void {}
		dispose(): void {}
	},
	renderPrintFile: () => Promise.resolve( mockCanvas() ),
} ) );

jest.mock( '../sections/designer/mockup', () => ( {
	// The sixth argument asks for an image without background.
	composeMockup: ( ...args: unknown[] ) =>
		Promise.resolve(
			mockBlob( args[ 5 ] === true ? 'image/png' : 'image/jpeg' )
		),
	pngOf: () => Promise.resolve( mockBlob( 'image/png' ) ),
} ) );

/**
 * A rendered image (the mocks run after the module loaded).
 *
 * @param type MIME type.
 */
function mockBlob( type: string ): Blob {
	return new Blob( [ 'x' ], { type } );
}

/**
 * A print file canvas.
 */
function mockCanvas(): HTMLCanvasElement {
	return document.createElement( 'canvas' );
}

const OVERVIEW = {
	bases: [
		{
			id: 3,
			name: 'Organic tee',
			description: '',
			base_price: '149.9500',
			extra_side_price: '0.0000',
			small_side_price: '0.0000',
			currency: 'DKK',
			colors: [ { key: 'black', name: 'Black', hex: '#111111' } ],
			sizes: [ 'S', 'M' ],
			version: 2,
			views: [
				{
					key: 'front',
					name: 'Front',
					width: 1000,
					height: 1000,
					layers: { color: 7 },
					area: { x: 250, y: 200, width: 500, height: 600 },
					print_width: 3543,
					print_height: 4724,
					dpi: 300,
				},
			],
		},
	],
	cliparts: [
		{ id: 9, name: 'Star', width: 32, height: 32, mime: 'image/png' },
	],
	uploads: [],
	fonts: [
		{ family: 'Roboto', category: 'sans-serif', weights: [ 400, 700 ] },
	],
	products: [
		{
			id: 5,
			base_id: 3,
			title: 'Tee',
			status: 'draft',
			in_shop: false,
			updated_at: '2026-10-29T10:00:00+00:00',
		},
	],
	limits: {
		max_upload_bytes: 26214400,
		max_uploads: 200,
		max_objects: 100,
		price_decimals: 2,
	},
};

describe( 'the designer API', () => {
	it( 'accepts the overview and refuses anything off', () => {
		const overview = parseOverview( OVERVIEW );

		expect( overview?.bases[ 0 ]?.views[ 0 ]?.layers ).toEqual( {
			color: 7,
		} );
		expect( overview?.bases[ 0 ]?.views[ 0 ]?.printWidth ).toBe( 3543 );
		expect( overview?.bases[ 0 ]?.views[ 0 ]?.backgrounds ).toEqual( {} );
		expect( overview?.bases[ 0 ]?.views[ 0 ]?.flat ).toBe( false );
		expect(
			parseOverview( {
				...OVERVIEW,
				bases: [
					{
						...OVERVIEW.bases[ 0 ],
						views: [
							{ ...OVERVIEW.bases[ 0 ]?.views[ 0 ], flat: true },
						],
					},
				],
			} )?.bases[ 0 ]?.views[ 0 ]?.flat
		).toBe( true );
		expect(
			parseOverview( {
				...OVERVIEW,
				bases: [
					{
						...OVERVIEW.bases[ 0 ],
						views: [
							{
								...OVERVIEW.bases[ 0 ]?.views[ 0 ],
								layers: { color: 7, 'background:black': 8 },
							},
						],
					},
				],
			} )?.bases[ 0 ]?.views[ 0 ]
		).toMatchObject( { layers: { color: 7 }, backgrounds: { black: 8 } } );
		// The cutout of ADR-099 is a layer like the others.
		expect(
			parseOverview( {
				...OVERVIEW,
				bases: [
					{
						...OVERVIEW.bases[ 0 ],
						views: [
							{
								...OVERVIEW.bases[ 0 ]?.views[ 0 ],
								layers: { color: 7, cutout: 9 },
							},
						],
					},
				],
			} )?.bases[ 0 ]?.views[ 0 ]?.layers
		).toEqual( { color: 7, cutout: 9 } );
		expect( overview?.fonts ).toEqual( [
			{ family: 'Roboto', weights: [ 400, 700 ] },
		] );
		expect( overview?.priceDecimals ).toBe( 2 );
		expect(
			parseOverview( {
				...OVERVIEW,
				cliparts: [
					{
						id: 9,
						name: 'x',
						width: 1,
						height: 1,
						mime: 'text/html',
					},
				],
			} )
		).toBeNull();
		expect(
			parseOverview( {
				...OVERVIEW,
				bases: [
					{
						...OVERVIEW.bases[ 0 ],
						colors: [ { key: 'x', name: 'X', hex: 'red' } ],
					},
				],
			} )
		).toBeNull();
		expect(
			parseOverview( {
				...OVERVIEW,
				limits: { ...OVERVIEW.limits, price_decimals: 9 },
			} )
		).toBeNull();
	} );

	it( 'reads a draft, also one never saved', () => {
		const product = parseProduct( {
			id: 5,
			base_id: 3,
			in_shop: false,
			draft: {
				number: 1,
				title: 'Tee',
				description: '',
				colors: [ 'black' ],
				sizes: [ 'S' ],
				design: { version: 1, sides: [] },
				profit_kind: 'fixed',
				profit_value: '0.0000',
				price: '149.9500',
				base_version: 2,
				updated_at: '2026-10-29T10:00:00+00:00',
			},
		} );

		expect( product?.draft?.design ).toEqual( EMPTY_DESIGN );
		expect(
			parseProduct( {
				id: 5,
				base_id: 3,
				in_shop: false,
				draft: { title: 'x' },
			} )
		).toBeNull();
		expect(
			parseProduct( { id: 5, base_id: 3, in_shop: true, draft: null } )
				?.draft
		).toBeNull();
	} );

	it( 'reads the version waiting for approval', () => {
		const waiting = parseProduct( {
			id: 5,
			base_id: 3,
			in_shop: false,
			draft: null,
			pending: {
				number: 1,
				title: 'Tee',
				price: '179.9400',
				submitted_at: '2026-10-29T10:00:00+00:00',
			},
		} );

		expect( waiting?.pending ).toEqual( {
			number: 1,
			title: 'Tee',
			price: '179.9400',
			submittedAt: '2026-10-29T10:00:00+00:00',
		} );
		expect(
			parseProduct( {
				id: 5,
				base_id: 3,
				in_shop: false,
				draft: null,
				pending: { number: 0, title: 'Tee' },
			} )
		).toBeNull();
	} );
} );

describe( 'the design model', () => {
	it( 'fills or fits an element to the print file, upright and centred (ADR-102)', () => {
		const image = {
			...newImage( 9, 4000, 2000, 3000, 2000 ),
			x: 10,
			y: 20,
			angle: 33,
			flipX: true,
		};
		const fill = fitted( image, 3000, 2000, 'fill' );
		const fit = fitted( image, 3000, 2000, 'fit' );

		expect( [ fill.x, fill.y, fill.angle ] ).toEqual( [ 1500, 1000, 0 ] );
		// The wide image covers the height and spills over the sides.
		expect( [ fill.scaleX, fill.scaleY ] ).toEqual( [ 1, 1 ] );
		// Fit shows it whole: the width is the limit.
		expect( [ fit.scaleX, fit.scaleY ] ).toEqual( [ 0.75, 0.75 ] );
		expect( [ fit.x, fit.y, fit.angle ] ).toEqual( [ 1500, 1000, 0 ] );

		const tall = { ...image, width: 1000, height: 3000 };

		expect( fitted( tall, 3000, 2000, 'fill' ).scaleX ).toBe( 3 );
		expect( fitted( tall, 3000, 2000, 'fit' ).scaleX ).toBeCloseTo(
			0.6666,
			4
		);
		// Rounded outwards for fill and inwards for fit.
		const odd = { ...image, width: 3, height: 3 };

		expect( fitted( odd, 100, 100, 'fill' ).scaleX ).toBe( 33.3334 );
		expect( fitted( odd, 100, 100, 'fit' ).scaleX ).toBe( 33.3333 );
		// Never past the server's largest scale: a tiny image fills as far as it may.
		expect( fitted( odd, 1000, 1000, 'fill' ).scaleX ).toBe( 100 );
		// Mirroring is the element's own and stays.
		expect( 'flipX' in fill ).toBe( false );
	} );

	it( 'creates objects in the middle of the print file and keeps them valid', () => {
		const text = newText( 3543, 4724, 'Roboto', 'Hello' );
		const shape = newShape( 'ellipse', 3543, 4724 );
		const image = newImage( 9, 4000, 2000, 3543, 4724 );

		expect( [ text.x, text.y ] ).toEqual( [ 1772, 2362 ] );
		expect( text.font ).toBe( 'Roboto' );
		expect( shape.fill ).toBe( '#000000' );
		expect( image.scaleX ).toBeCloseTo( 0.4429, 3 );
		expect( text.id ).not.toBe( shape.id );

		const design = withObjects( EMPTY_DESIGN, 'front', [
			text,
			shape,
			image,
		] );
		expect( parseDesign( JSON.parse( JSON.stringify( design ) ) ) ).toEqual(
			design
		);
		expect(
			parseDesign( {
				version: 1,
				sides: { front: [ { ...text, fill: 'red' } ] },
			} )
		).toBeNull();
		expect( parseDesign( { version: 2, sides: {} } ) ).toBeNull();
	} );

	it( 'orders, changes and removes objects per side', () => {
		const a = newShape( 'rect', 100, 100 );
		const b = newShape( 'triangle', 100, 100 );
		const c = newShape( 'ellipse', 100, 100 );
		let design = withObjects( EMPTY_DESIGN, 'front', [ a, b, c ] );

		expect(
			moveObject( objectsOf( design, 'front' ), a.id, 1 ).map(
				( item ) => item.id
			)
		).toEqual( [ b.id, a.id, c.id ] );
		expect( moveObject( objectsOf( design, 'front' ), c.id, 1 ) ).toBe(
			objectsOf( design, 'front' )
		);
		expect(
			updateObject( objectsOf( design, 'front' ), b.id, {
				hidden: true,
			} )[ 1 ]?.hidden
		).toBe( true );

		expect( usedSides( design ) ).toEqual( [ 'front' ] );
		expect(
			usedSides(
				withObjects( design, 'back', [ { ...a, hidden: true } ] )
			)
		).toEqual( [ 'front' ] );

		design = withObjects( design, 'front', [] );
		expect( design.sides ).toEqual( {} );
		expect( usedSides( design ) ).toEqual( [] );
		expect( objectsOf( design, 'back' ) ).toEqual( [] );
	} );

	it( 'quotes the customer price like the server', () => {
		expect( quotePrice( '149.9500', 'percent', '20', 2 ) ).toBe( 179.94 );
		expect( quotePrice( '150.0000', 'fixed', '49,995', 2 ) ).toBe( 200 );
		expect( quotePrice( '149.1000', 'fixed', '50', 0 ) ).toBe( 200 );
		expect( quotePrice( '150.0000', 'percent', '20', 2, 50 ) ).toBe( 240 );
		expect( quotePrice( '150.0000', 'fixed', '10', 2, 100 ) ).toBe( 260 );
		expect( quotePrice( '150.0000', 'fixed', '10', 2, 0 ) ).toBe( 160 );
		expect( quotePrice( '150.0000', 'fixed', '10', 2 ) ).toBe( 160 );
		expect( quotePrice( '150.0000', 'fixed', '-1', 2 ) ).toBeNull();
		expect( quotePrice( '150.0000', 'fixed', '', 2 ) ).toBe( 150 );
		expect( quotePrice( '150.0000', 'percent', ' ', 2 ) ).toBe( 150 );
		expect( quotePrice( '150.0000', 'fixed', 'abc', 2 ) ).toBeNull();
	} );

	it( 'includes the most expensive area and prices the others as large or small', () => {
		const side = ( key: string, small = false, sizes: string[] = [] ) => ( {
			key,
			name: key,
			small,
			sizes,
		} );
		const views = [
			side( 'front' ),
			side( 'back' ),
			side( 'sleeve', true ),
			side( 'neck', true ),
		];
		const used = ( ...keys: string[] ) =>
			keys.reduce(
				( design, key ) =>
					withObjects( design, key, [
						newShape( 'rect', 300, 300 ),
					] ),
				EMPTY_DESIGN
			);
		const total = ( ...keys: string[] ) =>
			extraTotal(
				extraAreas( views, used( ...keys ), [], '50.0000', '20.0000' )
			);

		expect( total( 'front', 'sleeve' ) ).toBe( 20 );
		expect( total( 'front', 'back' ) ).toBe( 50 );
		expect( total( 'front', 'back', 'sleeve' ) ).toBe( 70 );
		expect( total( 'sleeve' ) ).toBe( 0 );
		expect( total( 'sleeve', 'neck' ) ).toBe( 20 );
		expect(
			extraAreas(
				views,
				used( 'sleeve', 'front' ),
				[],
				'50.0000',
				'20.0000'
			).map( ( area ) => area.key )
		).toEqual( [ 'sleeve' ] );
		// Equal prices: the same as one included area and the rest at the price.
		expect(
			extraTotal(
				extraAreas(
					views,
					used( 'front', 'back', 'sleeve' ),
					[],
					'50.0000',
					'50.0000'
				)
			)
		).toBe( 100 );

		// Sides per size: the size that costs most.
		const sized = [
			side( 'front-s', false, [ 'S' ] ),
			side( 'sleeve-s', true, [ 'S' ] ),
			side( 'front-l', false, [ 'L' ] ),
			side( 'back-l', false, [ 'L' ] ),
		];
		const design = used( 'front-s', 'sleeve-s', 'front-l', 'back-l' );

		expect(
			extraTotal(
				extraAreas( sized, design, [ 'S', 'L' ], '50.0000', '20.0000' )
			)
		).toBe( 50 );
		expect(
			extraTotal(
				extraAreas( sized, design, [ 'S' ], '50.0000', '20.0000' )
			)
		).toBe( 20 );
	} );
} );

describe( 'DesignerSection', () => {
	let rendered: Rendered | null = null;

	afterEach( () => {
		rendered?.unmount();
		rendered = null;
	} );

	it( 'lists the designs, starts one and saves its draft', async () => {
		const draft = {
			number: 1,
			title: 'Organic tee',
			description: '',
			colors: [ 'black' ],
			sizes: [ 'S', 'M' ],
			design: { version: 1, sides: [] },
			profit_kind: 'fixed',
			profit_value: '0.0000',
			price: '149.9500',
			base_version: 2,
			updated_at: '2026-10-29T10:00:00+00:00',
		};
		const requests = mockApi( {
			'GET /merchboard/v1/me/designer': () => response( 200, OVERVIEW ),
			'POST /merchboard/v1/me/designer/products': () =>
				response( 201, { id: 6, base_id: 3, in_shop: false, draft } ),
			'PATCH /merchboard/v1/me/designer/products/6': ( request ) =>
				response( 200, {
					id: 6,
					base_id: 3,
					in_shop: false,
					draft: {
						...draft,
						title: ( request.data as { title: string } ).title,
						profit_kind: 'percent',
						profit_value: '20.0000',
						price: '179.9400',
					},
				} ),
		} );

		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await flush();

		const text = rendered.container.textContent ?? '';
		// Phase 65: "My designs" is the first tab while there are designs.
		expect( text ).toContain( 'Tee' );
		expect( text ).toContain( 'Draft' );
		expect( text ).not.toContain( 'Organic tee' );
		// Above "My designs": designs can be collected in one product (the owner's wish 2026-11-03).
		expect( text ).toContain(
			'Contact us, and we will put them together in one product.'
		);

		click(
			Array.from(
				rendered.container.querySelectorAll( 'button[role="tab"]' )
			).find( ( element ) => element.textContent === 'Catalog' ) ?? null
		);
		await flush();
		expect( rendered.container.textContent ).toContain( 'Organic tee' );

		// Phase 65: a card opens the product page; only "Start designing" makes a draft.
		click(
			rendered.container.querySelector< HTMLButtonElement >(
				'.merchboard-product-designer__base-card'
			)
		);
		await flush();
		expect(
			requests.filter( ( request ) => request.method === 'POST' )
		).toHaveLength( 0 );
		click(
			Array.from( rendered.container.querySelectorAll( 'button' ) ).find(
				( element ) => element.textContent === 'Start designing'
			) ?? null
		);
		await flush();

		const title = rendered.container.querySelector< HTMLInputElement >(
			'input[maxlength="60"]'
		);
		expect( title?.value ).toBe( 'Organic tee' );
		expect( rendered.container.textContent ).toContain(
			'Customer price incl. VAT'
		);

		await act( async () => {
			const setter = Object.getOwnPropertyDescriptor(
				HTMLInputElement.prototype,
				'value'
			)?.set;
			setter?.call( title, 'Stream tee' );
			title?.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );

		// The customer's price and what happens after sending are always in
		// view; the profit is set on sending (phase 90).
		expect(
			rendered.container.querySelector(
				'.merchboard-product-designer__price-line'
			)?.textContent
		).toContain( 'You have not set your own profit yet' );
		expect( rendered.container.textContent ).not.toContain(
			'Price and profit'
		);
		expect( rendered.container.textContent ).toContain(
			'The finished mockups are made automatically before we can approve your design.'
		);

		click(
			Array.from( rendered.container.querySelectorAll( 'button' ) ).find(
				( element ) => element.textContent === 'Save draft'
			) ?? null
		);
		await flush();

		const saved = requests.find(
			( request ) => request.method === 'PATCH'
		);
		expect( saved?.data ).toMatchObject( {
			title: 'Stream tee',
			colors: [ 'black' ],
			sizes: [ 'S', 'M' ],
			profit_kind: 'fixed',
			design: { version: 1, sides: {} },
		} );
		expect( rendered.container.textContent ).toContain(
			'Your design is saved.'
		);
	} );

	it( 'saves a name another product has once the creator confirms it (ADR-124)', async () => {
		const draft = {
			number: 1,
			title: 'Organic tee',
			description: '',
			colors: [ 'black' ],
			sizes: [ 'S', 'M' ],
			design: { version: 1, sides: [] },
			profit_kind: 'fixed',
			profit_value: '0.0000',
			price: '149.9500',
			base_version: 2,
			updated_at: '2026-10-29T10:00:00+00:00',
		};
		const requests = mockApi( {
			'GET /merchboard/v1/me/designer': () => response( 200, OVERVIEW ),
			'POST /merchboard/v1/me/designer/products': () =>
				response( 201, { id: 6, base_id: 3, in_shop: false, draft } ),
			'PATCH /merchboard/v1/me/designer/products/6': ( request ) =>
				( request.data as { same_name: boolean } ).same_name
					? response( 200, {
							id: 6,
							base_id: 3,
							in_shop: false,
							draft,
						} )
					: response( 400, {
							code: 'merchboard_designer_refused',
							data: { reason: 'design_name_taken' },
						} ),
		} );

		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await flush();
		const labelled = ( label: string ) =>
			Array.from(
				rendered?.container.querySelectorAll( 'button' ) ?? []
			).find( ( element ) => element.textContent === label ) ?? null;

		click( labelled( 'Catalog' ) );
		await flush();
		click(
			rendered.container.querySelector< HTMLButtonElement >(
				'.merchboard-product-designer__base-card'
			)
		);
		await flush();
		click( labelled( 'Start designing' ) );
		await flush();

		const title = rendered.container.querySelector< HTMLInputElement >(
			'input[maxlength="60"]'
		);
		await act( async () => {
			Object.getOwnPropertyDescriptor(
				HTMLInputElement.prototype,
				'value'
			)?.set?.call( title, 'Stream tee' );
			title?.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		click( labelled( 'Save draft' ) );
		await flush();

		expect( rendered.container.textContent ).toContain(
			'A product with this name already exists.'
		);
		expect( requests.filter( ( r ) => r.method === 'PATCH' ) ).toHaveLength(
			1
		);

		click( labelled( 'Use the same name' ) );
		await flush();

		const patches = requests.filter( ( r ) => r.method === 'PATCH' );
		expect(
			patches.map(
				( r ) => ( r.data as { same_name: boolean } ).same_name
			)
		).toEqual( [ false, true ] );
		expect( rendered.container.textContent ).toContain(
			'Your design is saved with the same name as another product.'
		);

		// The confirmed name stays confirmed for the next save.
		click( labelled( 'Save draft' ) );
		await flush();
		expect(
			requests.filter( ( r ) => r.method === 'PATCH' ).at( -1 )?.data
		).toMatchObject( { same_name: true } );
	} );

	it( 'loads a clipart the draft kept after it left the library, by its own type', async () => {
		const requests = mockApi( {
			'GET /merchboard/v1/me/designer': () => response( 200, OVERVIEW ),
			'POST /merchboard/v1/me/designer/products/5/copy': () =>
				response( 201, {
					id: 9,
					base_id: 3,
					in_shop: false,
					draft: {
						number: 1,
						title: 'Organic tee Tee (copy)',
						description: '',
						colors: [ 'black' ],
						sizes: [ 'S' ],
						design: {
							version: 1,
							sides: {
								front: [
									{
										...newImage( 11, 40, 30, 3543, 4724 ),
										id: 'kept',
									},
								],
							},
						},
						profit_kind: 'fixed',
						profit_value: '0.0000',
						price: '149.9500',
						base_version: 2,
						updated_at: '2026-11-07T10:00:00+00:00',
					},
					assets: [
						{
							id: 11,
							name: 'Old star',
							width: 40,
							height: 30,
							mime: 'image/jpeg',
						},
					],
				} ),
			'GET /merchboard/v1/me/designer/assets/11': () => ( {
				...response( 200, {}, { 'Content-Type': 'image/jpeg' } ),
				blob: () =>
					Promise.resolve(
						new Blob( [ 'jpg' ], { type: 'image/jpeg' } )
					),
			} ),
		} );

		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await flush();

		click(
			rendered.container.querySelector< HTMLElement >(
				'[aria-label="Copy Tee as a new design"]'
			)
		);
		await flush();
		await flush();

		expect(
			requests.some(
				( request ) =>
					request.path === '/merchboard/v1/me/designer/assets/11'
			)
		).toBe( true );
	} );

	it( 'copies a design as a new draft and opens it', async () => {
		const requests = mockApi( {
			'GET /merchboard/v1/me/designer': () => response( 200, OVERVIEW ),
			'POST /merchboard/v1/me/designer/products/5/copy': () =>
				response( 201, {
					id: 9,
					base_id: 3,
					in_shop: false,
					draft: {
						number: 1,
						title: 'Organic tee Tee (copy)',
						description: '',
						colors: [ 'black' ],
						sizes: [ 'S' ],
						design: { version: 1, sides: [] },
						profit_kind: 'fixed',
						profit_value: '0.0000',
						price: '149.9500',
						base_version: 2,
						updated_at: '2026-11-07T10:00:00+00:00',
					},
				} ),
		} );

		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await flush();

		click(
			rendered.container.querySelector< HTMLElement >(
				'[aria-label="Copy Tee as a new design"]'
			)
		);
		await flush();

		expect(
			requests.some(
				( request ) =>
					request.method === 'POST' &&
					request.path ===
						'/merchboard/v1/me/designer/products/5/copy'
			)
		).toBe( true );
		expect(
			rendered.container.querySelector< HTMLInputElement >(
				'input[maxlength="60"]'
			)?.value
		).toContain( 'Tee (copy)' );
	} );

	it( 'sends a draft with its files for approval and withdraws it', async () => {
		const draft = {
			number: 1,
			title: 'Organic tee',
			description: '',
			colors: [ 'black' ],
			sizes: [ 'S', 'M' ],
			design: {
				version: 1,
				sides: {
					front: [
						{
							type: 'rect',
							id: 'r1',
							x: 100,
							y: 100,
							width: 50,
							height: 50,
							angle: 0,
							scaleX: 1,
							scaleY: 1,
							flipX: false,
							flipY: false,
							opacity: 1,
							locked: false,
							hidden: false,
							fill: '#000000',
							stroke: null,
							strokeWidth: 0,
							radius: 0,
						},
					],
				},
			},
			profit_kind: 'fixed',
			profit_value: '0.0000',
			price: '149.9500',
			base_version: 2,
			updated_at: '2026-10-29T10:00:00+00:00',
		};
		const product = { id: 5, base_id: 3, in_shop: false, draft };
		const waiting = {
			...product,
			draft: null,
			pending: {
				number: 1,
				title: 'Organic tee',
				price: '149.9500',
				submitted_at: '2026-10-29T10:00:00+00:00',
			},
		};
		let layer = true;
		const requests = mockApi( {
			'GET /merchboard/v1/me/designer': () => response( 200, OVERVIEW ),
			'GET /merchboard/v1/me/designer/products/5': () =>
				response( 200, product ),
			'PATCH /merchboard/v1/me/designer/products/5': () =>
				response( 200, product ),
			'GET /merchboard/v1/me/designer/assets/7': () =>
				layer
					? {
							...response(
								200,
								{},
								{ 'Content-Type': 'image/png' }
							),
							blob: () =>
								Promise.resolve(
									new Blob( [ 'png' ], { type: 'image/png' } )
								),
						}
					: response( 404, {} ),
			'POST /merchboard/v1/me/designer/products/5/files': () =>
				response( 200, product ),
			'POST /merchboard/v1/me/designer/products/5/submit': () =>
				response( 200, waiting ),
			'POST /merchboard/v1/me/designer/products/5/withdraw': () =>
				response( 200, { ...product, draft: { ...draft, number: 2 } } ),
		} );

		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await flush();
		click( button( rendered, 'Edit' ) );
		await flush();
		click( button( rendered, 'Set price and send for approval' ) );
		expect( document.body.textContent ).toContain( 'sent with 2 images' );

		// The price and profit are set in the dialog (phase 90).
		expect(
			document.querySelector( '[role="dialog"]' )?.textContent
		).toContain( 'Price and profit' );

		// The profit is 0: "Back and set a profit" sends nothing and goes to the field (ADR-098).
		const before0 = requests.length;
		click( dialogButton( 'Send' ) );
		expect(
			document.querySelector( '[role="dialog"] h2' )?.textContent
		).toBe( 'Send without profit?' );
		click( dialogButton( 'Back and set a profit' ) );
		await flush();
		expect(
			document.querySelector( '[role="dialog"] h2' )?.textContent
		).toBe( 'Set price and send for approval' );
		expect( requests.length ).toBe( before0 );
		const profitField = document.querySelector(
			'[role="dialog"] input[inputmode="decimal"]'
		);
		expect( profitField ).not.toBeNull();
		expect( profitField?.ownerDocument.activeElement ).toBe( profitField );

		click( dialogButton( 'Send' ) );
		click( dialogButton( 'Yes, send without profit' ) );
		await flush();
		await flush();

		const sent = requests.filter( ( request ) =>
			request.path.endsWith( '/files' )
		);
		expect(
			sent.map( ( request ) =>
				( request.body as FormData ).get( 'slot' )
			)
		).toEqual( [ 'print:front', 'mockup:front:black' ] );
		// A side with a colour mask gets a shop image without background (ADR-114).
		expect(
			( ( sent[ 1 ]?.body as FormData ).get( 'file' ) as File ).name
		).toBe( 'mockup-front.png' );
		expect(
			requests.map( ( request ) => request.method + ' ' + request.path )
		).toContain( 'POST /merchboard/v1/me/designer/products/5/submit' );
		expect( rendered.container.textContent ).toContain(
			'waits for our approval'
		);

		click( button( rendered, 'Withdraw and edit' ) );
		await flush();
		expect(
			button( rendered, 'Set price and send for approval' )
		).not.toBeNull();

		// A template layer that cannot be fetched: nothing is sent.
		layer = false;
		rendered.unmount();
		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await flush();
		click( button( rendered, 'Edit' ) );
		await flush();
		const before = requests.length;
		click( button( rendered, 'Set price and send for approval' ) );
		click( dialogButton( 'Send' ) );
		click( dialogButton( 'Yes, send without profit' ) );
		await flush();
		expect( rendered.container.textContent ).toContain(
			'could not be drawn in this browser'
		);
		expect(
			requests
				.slice( before )
				.some( ( request ) => request.path.endsWith( '/files' ) )
		).toBe( false );
	} );

	it( 'shows a product in the shop, starts a change and shows a rejection note', async () => {
		const draft = {
			number: 3,
			title: 'Tee',
			description: '',
			colors: [ 'black' ],
			sizes: [ 'S' ],
			design: { version: 1, sides: [] },
			profit_kind: 'fixed',
			profit_value: '0.0000',
			price: '149.9500',
			base_version: 2,
			updated_at: '2026-10-29T10:00:00+00:00',
		};
		const live = { number: 1, title: 'Tee', price: '179.9400' };
		mockApi( {
			'GET /merchboard/v1/me/designer': () => response( 200, OVERVIEW ),
			'GET /merchboard/v1/me/designer/products/5': () =>
				response( 200, {
					id: 5,
					base_id: 3,
					in_shop: true,
					draft: null,
					live,
				} ),
			'POST /merchboard/v1/me/designer/products/5/change': () =>
				response( 200, {
					id: 5,
					base_id: 3,
					in_shop: true,
					draft,
					live,
					rejection: {
						number: 2,
						note: 'Use a sharper logo.',
						decided_at: '2026-10-29T11:00:00+00:00',
					},
				} ),
		} );

		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await flush();
		click( button( rendered, 'Edit' ) );
		await flush();

		expect( rendered.container.textContent ).toContain(
			'Tee is in the shop'
		);
		click( button( rendered, 'Make a change' ) );
		await flush();

		const text = rendered.container.textContent ?? '';
		expect( text ).toContain( 'You are changing a product in the shop' );
		expect( text ).toContain( 'Use a sharper logo.' );
		expect(
			button( rendered, 'Set price and send for approval' )
		).not.toBeNull();
	} );

	it( "lets the administrator send in the creator's name while viewing as the creator", async () => {
		mockApi( {
			'GET /merchboard/v1/me/designer': () => response( 200, OVERVIEW ),
			'GET /merchboard/v1/me/designer/products/5': () =>
				response( 200, {
					id: 5,
					base_id: 3,
					in_shop: false,
					draft: {
						number: 1,
						title: 'Tee',
						description: '',
						colors: [ 'black' ],
						sizes: [ 'S' ],
						design: { version: 1, sides: [] },
						profit_kind: 'fixed',
						profit_value: '0.0000',
						price: '149.9500',
						base_version: 2,
						updated_at: '2026-10-29T10:00:00+00:00',
					},
				} ),
		} );

		rendered = render(
			<ConfigContext.Provider
				value={ { ...CONFIG, impersonating: true } }
			>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await flush();
		click( button( rendered, 'Edit' ) );
		await flush();

		// Phase 64 (owner's decision 2026-12-01): sending is allowed and logged with the administrator.
		expect(
			button( rendered, 'Set price and send for approval' )
		).not.toBeNull();
		expect( rendered.container.textContent ).toContain(
			"sent in the creator's name and logged as sent by you"
		);
		// Version 3.0.1 (owner's decision 2026-12-27): deleting too.
		expect( button( rendered, 'Delete product' ) ).not.toBeNull();
	} );
} );

/**
 * A button in the open dialog by its text (the dialog is outside the tree).
 *
 * @param text Its text.
 */
function dialogButton( text: string ): HTMLElement | null {
	return (
		Array.from(
			document.querySelectorAll< HTMLElement >( '[role="dialog"] button' )
		).find( ( element ) => element.textContent === text ) ?? null
	);
}

/**
 * A button by its text.
 *
 * @param rendered The rendered tree.
 * @param text     Its text.
 */
function button( rendered: Rendered, text: string ): HTMLElement | null {
	return (
		Array.from( rendered.container.querySelectorAll( 'button' ) ).find(
			( element ) => element.textContent === text
		) ?? null
	);
}
