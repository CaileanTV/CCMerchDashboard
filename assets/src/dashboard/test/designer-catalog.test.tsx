/**
 * Tests for the creators' catalog of base products (phase 65): the pictures
 * of the blank products the administrator's browser made, the product page
 * and starting a design from it. Nothing is drawn in the creator's browser.
 */
import { afterEach, describe, expect, it, jest } from '@jest/globals';
import { act } from 'react';

import { parseOverview } from '../api/designer';
import { ConfigContext } from '../app/config-context';
import { forgetBlankImages } from '../sections/designer/blank';
import { DesignerSection } from '../sections/designer/DesignerSection';
import { mockApi, response } from '../testing/api';
import { CONFIG, click, flush, render } from '../testing/helpers';
import type { Rendered } from '../testing/helpers';

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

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

// Any drawing is recorded: the catalog must not draw.
const mockDrawn: string[] = [];

jest.mock( '../sections/designer/mockup', () => ( {
	composeMockup: () => {
		mockDrawn.push( 'mockup' );

		return Promise.resolve( new Blob( [ 'x' ], { type: 'image/jpeg' } ) );
	},
	composeScene: () => {
		mockDrawn.push( 'scene' );

		return Promise.resolve( new Blob( [ 'x' ], { type: 'image/jpeg' } ) );
	},
	pngOf: () => Promise.resolve( new Blob( [ 'x' ], { type: 'image/png' } ) ),
} ) );

const BASE = {
	id: 3,
	name: 'Organic tee',
	description: 'Soft organic cotton.',
	base_price: '149.9500',
	extra_side_price: '40.0000',
	small_side_price: '0.0000',
	size_prices: { XS: '129.9500' },
	currency: 'DKK',
	default_color: 'white',
	catalog_image: null,
	blank_images: {
		card: 40,
		sides: { 'front:white': 41, 'front:black': 42, 'back:black': 43 },
	},
	colors: [
		{ key: 'black', name: 'Black', hex: '#111111' },
		{ key: 'white', name: 'White', hex: '#ffffff' },
	],
	sizes: [ 'XS', 'S', 'M' ],
	version: 2,
	views: [
		{
			key: 'front',
			name: 'Front',
			width: 2000,
			height: 2000,
			layers: { color: 7 },
			area: { x: 500, y: 400, width: 1000, height: 1200 },
			print_width: 3543,
			print_height: 4724,
			dpi: 300,
		},
		{
			key: 'back',
			name: 'Back',
			width: 2000,
			height: 2000,
			layers: { color: 7 },
			area: { x: 500, y: 400, width: 1000, height: 1200 },
			print_width: 3543,
			print_height: 4724,
			dpi: 300,
			colors: [ 'black' ],
		},
	],
};

const OVERVIEW = {
	bases: [ BASE ],
	cliparts: [],
	uploads: [],
	fonts: [],
	products: [],
	limits: {
		max_upload_bytes: 26214400,
		max_uploads: 200,
		max_objects: 100,
		price_decimals: 2,
	},
};

const DRAFT = {
	number: 1,
	title: 'Organic tee',
	description: '',
	// As the server makes it: the colour chosen on the product page.
	colors: [ 'black' ],
	sizes: [ 'S' ],
	design: { version: 1, sides: [] },
	profit_kind: 'fixed',
	profit_value: '0.0000',
	price: '149.9500',
	base_version: 2,
	updated_at: '2026-12-01T10:00:00+00:00',
};

/**
 * A file the asset route sends.
 *
 * @param type MIME type.
 */
function file( type: string ) {
	return {
		...response( 200, {}, { 'Content-Type': type } ),
		blob: () => Promise.resolve( new Blob( [ 'jpg' ], { type } ) ),
	};
}

/**
 * The asset routes of the made pictures.
 */
function pictures() {
	return Object.fromEntries(
		[ 40, 41, 42, 43 ].map( ( id ) => [
			`GET /merchboard/v1/me/designer/assets/${ id }`,
			() => file( 'image/jpeg' ),
		] )
	);
}

describe( 'the catalog of base products', () => {
	let rendered: Rendered | null = null;

	afterEach( () => {
		rendered?.unmount();
		rendered = null;
		mockDrawn.length = 0;
		forgetBlankImages();
	} );

	it( 'reads the start colour, the catalog image and the made pictures, and refuses others', () => {
		const base = parseOverview( {
			...OVERVIEW,
			bases: [
				{
					...BASE,
					catalog_image: { id: 30, mime: 'image/jpeg' },
				},
			],
		} )?.bases[ 0 ];

		expect( base?.defaultColor ).toBe( 'white' );
		expect( base?.catalogImage ).toEqual( { id: 30, mime: 'image/jpeg' } );
		expect( base?.blankImages.card ).toBe( 40 );
		expect( base?.blankImages.sides[ 'back:black' ] ).toBe( 43 );

		const odd = parseOverview( {
			...OVERVIEW,
			bases: [
				{
					...BASE,
					default_color: 'pink',
					catalog_image: { id: 30, mime: 'image/svg+xml' },
					blank_images: {
						card: 'x',
						sides: { 'front:white': 0, 'Front White': 4 },
					},
				},
			],
		} )?.bases[ 0 ];

		expect( odd?.defaultColor ).toBe( '' );
		expect( odd?.catalogImage ).toBeNull();
		expect( odd?.blankImages ).toEqual( { card: null, sides: {} } );
	} );

	it( 'shows a card with the made picture and draws nothing', async () => {
		const requests = mockApi( {
			'GET /merchboard/v1/me/designer': () => response( 200, OVERVIEW ),
			...pictures(),
		} );

		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await settle();

		const card = rendered.container.querySelector(
			'.merchboard-product-designer__base-card'
		);

		expect( card?.textContent ).toContain( 'Organic tee' );
		// The lowest price: a size's own when it is lower.
		expect( card?.textContent ).toContain( '129,95' );
		expect( card?.textContent ).toContain( '2 colours' );
		expect( card?.querySelector( 'img' )?.getAttribute( 'src' ) ).toMatch(
			/^data:image\/jpeg;base64,/
		);
		expect(
			requests
				.map( ( request ) => request.path )
				.filter( ( path ) => path.includes( '/assets/' ) )
		).toEqual( [ '/merchboard/v1/me/designer/assets/40' ] );
		expect( mockDrawn ).toEqual( [] );
	} );

	it( "shows the administrator's own image before the made picture", async () => {
		const requests = mockApi( {
			'GET /merchboard/v1/me/designer': () =>
				response( 200, {
					...OVERVIEW,
					bases: [
						{
							...BASE,
							catalog_image: { id: 30, mime: 'image/jpeg' },
						},
					],
				} ),
			'GET /merchboard/v1/me/designer/assets/30': () =>
				file( 'image/jpeg' ),
		} );

		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await settle();

		expect(
			rendered.container
				.querySelector( '.merchboard-product-designer__base-card img' )
				?.getAttribute( 'src' )
		).toMatch( /^data:image\/jpeg;base64,/ );
		expect(
			requests.filter( ( request ) =>
				request.path.endsWith( '/assets/40' )
			)
		).toHaveLength( 0 );
	} );

	it( 'shows the name while no picture is made', async () => {
		mockApi( {
			'GET /merchboard/v1/me/designer': () =>
				response( 200, {
					...OVERVIEW,
					bases: [ { ...BASE, blank_images: null } ],
				} ),
		} );

		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await settle();

		const card = rendered.container.querySelector(
			'.merchboard-product-designer__base-card'
		);

		expect( card?.querySelector( 'img' ) ).toBeNull();
		expect(
			card?.querySelector( '.merchboard-product-designer__base-no-image' )
				?.textContent
		).toBe( 'Organic tee' );
		expect( mockDrawn ).toEqual( [] );
	} );

	it( 'opens the product page, switches colour and starts a design in it', async () => {
		const requests = mockApi( {
			'GET /merchboard/v1/me/designer': () => response( 200, OVERVIEW ),
			...pictures(),
			'POST /merchboard/v1/me/designer/products': () =>
				response( 201, {
					id: 6,
					base_id: 3,
					in_shop: false,
					draft: DRAFT,
				} ),
		} );

		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await flush();
		click(
			rendered.container.querySelector< HTMLButtonElement >(
				'.merchboard-product-designer__base-card'
			)
		);
		await settle();

		const page = rendered.container.querySelector(
			'.merchboard-product-designer__base-detail'
		);
		const text = page?.textContent ?? '';

		expect( text ).toContain( 'Soft organic cotton.' );
		expect( text ).toContain( 'XS, S, M' );
		expect( text ).toContain( 'Base price, XS' );
		expect( text ).toContain( 'Each further large print area' );
		expect( text ).not.toContain( 'Each further small print area' );
		// White has the front only; the back belongs to black.
		const thumbs = () =>
			Array.from(
				rendered?.container.querySelectorAll(
					'.merchboard-product-designer__base-thumb'
				) ?? []
			).map( ( thumb ) => thumb.getAttribute( 'aria-label' ) );

		expect( thumbs() ).toEqual( [ 'Front' ] );
		expect(
			page
				?.querySelector(
					'.merchboard-product-designer__base-large img'
				)
				?.getAttribute( 'alt' )
		).toBe( 'Organic tee in White – Front' );
		expect(
			requests.filter( ( request ) => request.method === 'POST' )
		).toHaveLength( 0 );

		click(
			rendered.container.querySelector< HTMLInputElement >(
				'input[type="radio"][value="black"]'
			)
		);
		await settle();

		expect( thumbs() ).toEqual( [ 'Front', 'Back' ] );
		// Black's pictures are loaded; each picture once.
		const loaded = requests
			.map( ( request ) => request.path )
			.filter( ( path ) => path.includes( '/assets/' ) );

		expect( loaded ).toEqual(
			expect.arrayContaining( [
				'/merchboard/v1/me/designer/assets/42',
				'/merchboard/v1/me/designer/assets/43',
			] )
		);
		expect( new Set( loaded ).size ).toBe( loaded.length );
		expect( mockDrawn ).toEqual( [] );

		click(
			Array.from( rendered.container.querySelectorAll( 'button' ) ).find(
				( element ) => element.textContent === 'Start designing'
			) ?? null
		);
		await flush();

		expect(
			requests.find( ( request ) => request.method === 'POST' )?.data
		).toEqual( { base_id: 3, color: 'black' } );
		// The editor shows the colour the creator looked at.
		expect(
			rendered.container
				.querySelector( 'button[aria-label="Black"]' )
				?.getAttribute( 'aria-pressed' )
		).toBe( 'true' );
	} );

	it( "shows each colour's own photos from the provider (phase 70)", async () => {
		const requests = mockApi( {
			'GET /merchboard/v1/me/designer': () =>
				response( 200, {
					...OVERVIEW,
					bases: [
						{
							...BASE,
							provider_photos: {
								start: 'white',
								colors: {
									black: [ { id: 60, label: 'Flat lay' } ],
									white: [ { id: 50, label: 'Angled' } ],
								},
							},
						},
					],
				} ),
			...pictures(),
			'GET /merchboard/v1/me/designer/assets/50': () =>
				file( 'image/jpeg' ),
			'GET /merchboard/v1/me/designer/assets/60': () =>
				file( 'image/jpeg' ),
		} );

		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await settle();

		// The card shows the start colour's first photo, not another colour's.
		expect(
			requests
				.map( ( request ) => request.path )
				.filter( ( path ) => path.includes( '/assets/' ) )
		).toEqual( [ '/merchboard/v1/me/designer/assets/50' ] );

		click(
			rendered.container.querySelector< HTMLButtonElement >(
				'.merchboard-product-designer__base-card'
			)
		);
		await settle();
		click(
			rendered.container.querySelector< HTMLInputElement >(
				'input[type="radio"][value="black"]'
			)
		);
		await settle();

		expect(
			Array.from(
				rendered.container.querySelectorAll(
					'.merchboard-product-designer__base-thumb'
				)
			).map( ( thumb ) => thumb.getAttribute( 'aria-label' ) )
		).toEqual( [ 'Flat lay' ] );
		expect( mockDrawn ).toEqual( [] );
	} );

	it( "shows the provider's photos in the colours that have them and the drawn sides in the others", async () => {
		const requests = mockApi( {
			'GET /merchboard/v1/me/designer': () =>
				response( 200, {
					...OVERVIEW,
					bases: [
						{
							...BASE,
							provider_photos: {
								start: 'white',
								colors: {
									white: [
										{ id: 50, label: 'Angled' },
										{ id: 51, label: '' },
									],
									// Not a colour of the base product: left out.
									pink: [ { id: 70, label: 'Pink' } ],
								},
							},
						},
					],
				} ),
			...pictures(),
			'GET /merchboard/v1/me/designer/assets/50': () =>
				file( 'image/jpeg' ),
			'GET /merchboard/v1/me/designer/assets/51': () =>
				file( 'image/jpeg' ),
		} );

		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await settle();

		// The card shows the provider's first photo, not the drawn card picture.
		const loaded = () =>
			requests
				.map( ( request ) => request.path )
				.filter( ( path ) => path.includes( '/assets/' ) );

		expect( loaded() ).toEqual( [
			'/merchboard/v1/me/designer/assets/50',
		] );

		click(
			rendered.container.querySelector< HTMLButtonElement >(
				'.merchboard-product-designer__base-card'
			)
		);
		await settle();

		const thumbs = () =>
			Array.from(
				rendered?.container.querySelectorAll(
					'.merchboard-product-designer__base-thumb'
				) ?? []
			).map( ( thumb ) => thumb.getAttribute( 'aria-label' ) );

		expect( thumbs() ).toEqual( [ 'Angled', 'Photo 2' ] );
		expect(
			rendered.container
				.querySelector( '.merchboard-product-designer__base-large img' )
				?.getAttribute( 'alt' )
		).toBe( 'Organic tee in White – Angled' );

		click(
			rendered.container.querySelector< HTMLInputElement >(
				'input[type="radio"][value="black"]'
			)
		);
		await settle();

		expect( thumbs() ).toEqual( [ 'Front', 'Back' ] );
		expect( mockDrawn ).toEqual( [] );
	} );

	it( "shows a model's own photo when one is chosen (phase 82)", async () => {
		const requests = mockApi( {
			'GET /merchboard/v1/me/designer': () =>
				response( 200, {
					...OVERVIEW,
					bases: [
						{
							...BASE,
							provider_photos: {
								start: 'white',
								colors: {
									white: [ { id: 50, label: 'Angled' } ],
								},
							},
							model_photos: {
								white: [
									{ key: 'S', label: 'S', id: 60 },
									{
										key: 'M\u001fmed',
										label: 'M – Lomme: Med',
										id: 61,
									},
								],
								// Not a colour of the base product: left out.
								pink: [ { key: 'S', label: 'S', id: 70 } ],
							},
						},
					],
				} ),
			...pictures(),
			'GET /merchboard/v1/me/designer/assets/50': () =>
				file( 'image/jpeg' ),
			'GET /merchboard/v1/me/designer/assets/61': () =>
				file( 'image/jpeg' ),
		} );

		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await settle();

		click(
			rendered.container.querySelector< HTMLButtonElement >(
				'.merchboard-product-designer__base-card'
			)
		);
		await settle();

		const select = rendered.container.querySelector< HTMLSelectElement >(
			'.merchboard-product-designer__base-model select'
		);
		const alt = () =>
			rendered?.container
				.querySelector( '.merchboard-product-designer__base-large img' )
				?.getAttribute( 'alt' );

		expect(
			Array.from( select?.options ?? [] ).map( ( option ) => option.text )
		).toEqual( [ '(the pictures)', 'S', 'M – Lomme: Med' ] );

		act( () => {
			if ( select !== null ) {
				select.value = 'M\u001fmed';
				select.dispatchEvent(
					new Event( 'change', { bubbles: true } )
				);
			}
		} );
		await settle();

		expect( alt() ).toBe( 'Organic tee in White – M – Lomme: Med' );
		expect( requests.map( ( request ) => request.path ) ).toContain(
			'/merchboard/v1/me/designer/assets/61'
		);

		// A thumbnail shows its picture again.
		click(
			rendered.container.querySelector< HTMLButtonElement >(
				'.merchboard-product-designer__base-thumb'
			)
		);
		await settle();

		expect( alt() ).toBe( 'Organic tee in White – Angled' );
		expect( select?.value ).toBe( '' );

		// A colour without photos per model has no choice.
		click(
			rendered.container.querySelector< HTMLInputElement >(
				'input[type="radio"][value="black"]'
			)
		);
		await settle();

		expect(
			rendered.container.querySelector(
				'.merchboard-product-designer__base-model'
			)
		).toBeNull();
	} );

	it( 'goes back to the catalog without starting anything', async () => {
		const requests = mockApi( {
			'GET /merchboard/v1/me/designer': () => response( 200, OVERVIEW ),
		} );

		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await flush();
		click(
			rendered.container.querySelector< HTMLButtonElement >(
				'.merchboard-product-designer__base-card'
			)
		);
		await flush();
		click(
			Array.from( rendered.container.querySelectorAll( 'button' ) ).find(
				( element ) => element.textContent === '← Back to the catalog'
			) ?? null
		);
		await flush();

		expect(
			rendered.container.querySelector(
				'.merchboard-product-designer__base-catalog'
			)
		).not.toBeNull();
		expect(
			requests.filter( ( request ) => request.method !== 'GET' )
		).toHaveLength( 0 );
	} );
} );

describe( 'my designs', () => {
	let rendered: Rendered | null = null;

	afterEach( () => {
		rendered?.unmount();
		rendered = null;
		mockDrawn.length = 0;
		forgetBlankImages();
	} );

	it( "opens on the creator's designs, each with its picture or its product's", async () => {
		const requests = mockApi( {
			'GET /merchboard/v1/me/designer': () =>
				response( 200, {
					...OVERVIEW,
					products: [
						{
							id: 5,
							base_id: 3,
							title: 'Stream tee',
							status: 'approved',
							state: 'in_shop',
							in_shop: true,
							image: 'image/jpeg',
							updated_at: '2026-12-01T10:00:00+00:00',
						},
						{
							id: 6,
							base_id: 3,
							title: 'New tee',
							status: 'draft',
							state: 'draft',
							in_shop: false,
							image: null,
							updated_at: '2026-12-01T11:00:00+00:00',
						},
					],
				} ),
			'GET /merchboard/v1/me/designer/products/5/card': () =>
				file( 'image/jpeg' ),
			...pictures(),
		} );

		rendered = render(
			<ConfigContext.Provider value={ CONFIG }>
				<DesignerSection />
			</ConfigContext.Provider>
		);
		await settle();

		const cards = Array.from(
			rendered.container.querySelectorAll(
				'.merchboard-product-designer__design-card'
			)
		);

		expect(
			rendered.container.querySelector(
				'button[role="tab"][aria-selected="true"]'
			)?.textContent
		).toContain( 'My designs' );
		expect( cards.map( ( card ) => card.textContent ) ).toEqual( [
			expect.stringContaining( 'Stream teeIn the shop' ),
			expect.stringContaining( 'New teeDraft' ),
		] );
		expect(
			cards.map( ( card ) =>
				card.querySelector( 'img' )?.getAttribute( 'src' )
			)
		).toEqual( [
			expect.stringMatching( /^data:image\/jpeg;base64,/ ),
			expect.stringMatching( /^data:image\/jpeg;base64,/ ),
		] );
		// The draft without a picture of its own shows its product's card picture.
		expect(
			requests
				.map( ( request ) => request.path )
				.filter(
					( path ) =>
						path.includes( '/card' ) || path.includes( '/assets/' )
				)
		).toEqual(
			expect.arrayContaining( [
				'/merchboard/v1/me/designer/products/5/card',
				'/merchboard/v1/me/designer/assets/40',
			] )
		);
		expect( mockDrawn ).toEqual( [] );
	} );
} );

/**
 * A print file canvas (the mocks run after the module loaded).
 */
function mockCanvas(): HTMLCanvasElement {
	return document.createElement( 'canvas' );
}

/**
 * Waits until the pictures are fetched and read: the file readers take a
 * turn of the event loop.
 */
async function settle(): Promise< void > {
	for ( let round = 0; round < 6; round++ ) {
		await act( async () => {
			await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
		} );
	}
}
