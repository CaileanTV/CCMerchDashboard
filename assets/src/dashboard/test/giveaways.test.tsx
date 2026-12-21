import { afterEach, describe, expect, it, jest } from '@jest/globals';
import { act } from 'react';

import { parseGiveaways } from '../api/giveaways';
import { ConfigContext } from '../app/config-context';
import { RouterProvider } from '../app/router';
import { GiveawaysSection } from '../sections/community/GiveawaysSection';
import { mockApi, response } from '../testing/api';
import type { RecordedRequest, Route } from '../testing/api';
import { CONFIG, click, flush, render } from '../testing/helpers';
import type { Rendered } from '../testing/helpers';

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

const PATH = '/merchboard/v1/me/community/giveaways';

const LINK = 'https://shop.test/?merchboard_twitch=claim%3Aabc';

const GIVEAWAY = {
	id: 7,
	status: 'ready',
	mode: 'manual',
	funding: 'balance',
	product: 'Hoodie',
	cost: '199.0000',
	currency: 'DKK',
	window: 60,
	created_at: '2026-11-11 18:00:00',
	pay_url: null,
	gift: {
		status: 'won',
		winner: null,
		draws: 0,
		link: LINK,
		deadline: '2026-12-11 18:00:00',
	},
};

const STATE = {
	giveaways: [
		GIVEAWAY,
		{
			...GIVEAWAY,
			id: 6,
			mode: 'bot',
			gift: {
				...GIVEAWAY.gift,
				status: 'waiting',
				link: null,
				deadline: null,
			},
		},
	],
	products: [
		{
			id: 77,
			name: 'Hoodie',
			image: '',
			cost: '199.0000',
			currency: 'DKK',
			collection: null,
		},
		{
			id: 78,
			name: 'Beanie',
			image: '',
			cost: '900.0000',
			currency: 'DKK',
			collection: null,
		},
		{
			id: 79,
			name: 'Tee – Kill Steal',
			image: '',
			cost: '150.0000',
			currency: 'DKK',
			collection: { id: 90, name: 'Tee', free_choice_cost: null },
		},
	],
	available: '500.0000',
	limits: {
		window_min: 20,
		window_max: 180,
		window_default: 60,
		max_open: 20,
	},
	channel: { login: 'nova' },
	twitch: true,
	live: true,
};

let rendered: Rendered | null = null;

afterEach( () => {
	rendered?.unmount();
	rendered = null;
} );

async function show(
	routes: Readonly< Record< string, Route > >
): Promise< { container: HTMLElement; requests: RecordedRequest[] } > {
	const requests = mockApi( routes );
	rendered = render(
		<ConfigContext.Provider value={ CONFIG }>
			<RouterProvider>
				<GiveawaysSection />
			</RouterProvider>
		</ConfigContext.Provider>
	);
	await flush();
	await flush();

	return { container: rendered.container, requests };
}

function button( container: HTMLElement, text: string ): Element | null {
	return (
		Array.from( container.querySelectorAll( 'button' ) ).find(
			( candidate ) => candidate.textContent === text
		) ?? null
	);
}

async function choose( container: HTMLElement, id: string ): Promise< void > {
	const select = container.querySelector(
		'#merchboard-giveaway-product'
	) as HTMLSelectElement;

	act( () => {
		select.value = id;
		select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	} );
	await flush();
}

async function submit( container: HTMLElement ): Promise< void > {
	const form = container.querySelector( '.merchboard-community-form' );
	act( () => {
		form?.dispatchEvent(
			new Event( 'submit', { bubbles: true, cancelable: true } )
		);
	} );
	await flush();
	await flush();
}

describe( 'parseGiveaways', () => {
	it( 'reads the documented fields', () => {
		const parsed = parseGiveaways( { ...STATE, created: 7 } );

		expect( parsed?.created ).toBe( 7 );
		expect( parsed?.available ).toBe( '500.0000' );
		expect( parsed?.maxOpen ).toBe( 20 );
		expect( parsed?.channel ).toBe( 'nova' );
		expect( parsed?.giveaways[ 0 ] ).toEqual( {
			id: 7,
			status: 'ready',
			mode: 'manual',
			funding: 'balance',
			product: 'Hoodie',
			cost: '199.0000',
			currency: 'DKK',
			window: 60,
			createdAt: '2026-11-11 18:00:00',
			payUrl: null,
			gift: {
				status: 'won',
				winner: null,
				draws: 0,
				link: LINK,
				deadline: '2026-12-11 18:00:00',
			},
		} );
	} );

	it( 'refuses anything else', () => {
		expect(
			parseGiveaways( {
				...STATE,
				giveaways: [ { ...GIVEAWAY, status: 'lost' } ],
			} )
		).toBeNull();
		expect(
			parseGiveaways( {
				...STATE,
				giveaways: [ { ...GIVEAWAY, mode: 'raffle' } ],
			} )
		).toBeNull();
		expect(
			parseGiveaways( {
				...STATE,
				giveaways: [
					{
						...GIVEAWAY,
						gift: { ...GIVEAWAY.gift, link: 'javascript:alert(1)' },
					},
				],
			} )
		).toBeNull();
		expect( parseGiveaways( { ...STATE, available: 'lots' } ) ).toBeNull();
		expect(
			parseGiveaways( { ...STATE, channel: { login: '<b>' } } )
		).toBeNull();
	} );
} );

describe( 'Giveaways (ADR-110)', () => {
	it( 'creates a giveaway from the balance and shows the link to pass on', async () => {
		const { container, requests } = await show( {
			[ `GET ${ PATH }` ]: () => response( 200, STATE ),
			[ `POST ${ PATH }` ]: () =>
				response( 201, { ...STATE, created: 7 } ),
		} );

		expect( container.textContent ).toContain(
			'This is not Twitch gifting'
		);
		expect( container.textContent ).toContain( 'Link ready to pass on' );
		expect( container.textContent ).toContain(
			'Waiting for you to start it in the chat'
		);
		expect(
			(
				container.querySelector(
					'.merchboard-giveaway__link input'
				) as HTMLInputElement | null
			 )?.value
		).toBe( LINK );
		expect( button( container, 'Create giveaway' ) ).not.toBeNull();

		await choose( container, '77' );
		await submit( container );

		const created = requests.find(
			( request ) => request.method === 'POST'
		);
		expect( created?.data ).toEqual( {
			product_id: 77,
			mode: 'manual',
			funding: 'balance',
			window: 60,
		} );
		expect( container.textContent ).toContain(
			'Copy the link and pass it on to your winner.'
		);
	} );

	it( 'lets the creator choose the variant a mug covers up to (2.16.3)', async () => {
		const mug = {
			id: 80,
			name: 'Mug',
			image: '',
			cost: '99.0000',
			currency: 'DKK',
			collection: null,
			levels: [
				{ variation_id: 801, label: '11 oz', cost: '99.0000' },
				{ variation_id: 802, label: '15 oz', cost: '129.0000' },
			],
		};
		const withMug = { ...STATE, products: [ ...STATE.products, mug ] };
		const { container, requests } = await show( {
			[ `GET ${ PATH }` ]: () => response( 200, withMug ),
			[ `POST ${ PATH }` ]: () =>
				response( 201, { ...withMug, created: 7 } ),
		} );

		expect(
			container.querySelector( '#merchboard-giveaway-level' )
		).toBeNull();

		await choose( container, '80' );

		const level = container.querySelector(
			'#merchboard-giveaway-level'
		) as HTMLSelectElement;
		expect( level.textContent ).toContain( '15 oz' );

		act( () => {
			level.value = '802';
			level.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );
		await flush();
		await submit( container );

		expect(
			requests.find( ( request ) => request.method === 'POST' )?.data
		).toEqual( {
			product_id: 80,
			variation_id: 802,
			mode: 'manual',
			funding: 'balance',
			window: 60,
		} );
	} );

	it( 'pays in the shop when the balance does not cover the product', async () => {
		// A blocked tab: the creator pays with the button in the list instead.
		const open = jest.spyOn( window, 'open' ).mockReturnValue( null );
		const { container, requests } = await show( {
			[ `GET ${ PATH }` ]: () => response( 200, STATE ),
			[ `POST ${ PATH }` ]: () =>
				response( 409, {
					code: 'merchboard_giveaway_limit',
					message: 'Limit.',
					data: { status: 409 },
				} ),
		} );

		const select = container.querySelector(
			'#merchboard-giveaway-product'
		) as HTMLSelectElement;
		act( () => {
			select.value = '78';
			select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );
		await flush();

		const balance = container.querySelector(
			'#merchboard-giveaway-balance'
		) as HTMLInputElement;
		expect( balance.disabled ).toBe( true );
		expect(
			button( container, 'Create and pay in the shop' )
		).not.toBeNull();

		await submit( container );

		const created = requests.find(
			( request ) => request.method === 'POST'
		);
		expect( created?.data ).toMatchObject( {
			product_id: 78,
			funding: 'shop',
		} );
		expect( container.textContent ).toContain(
			'You have the most open giveaways allowed.'
		);
		open.mockRestore();
	} );

	it( 'has no product chosen and gives away the design chosen in a collection', async () => {
		const { container, requests } = await show( {
			[ 'GET ' + PATH ]: () => response( 200, STATE ),
			[ 'POST ' + PATH ]: () => response( 201, { ...STATE, created: 8 } ),
		} );
		const select = container.querySelector(
			'#merchboard-giveaway-product'
		) as HTMLSelectElement;

		expect( select.value ).toBe( '0' );
		await submit( container );
		expect(
			requests.some( ( request ) => request.method === 'POST' )
		).toBe( false );

		const group = select.querySelector( 'optgroup' );
		expect( group?.label ).toBe( 'Tee' );
		expect( group?.querySelector( 'option' )?.value ).toBe( '79' );

		await choose( container, '79' );
		expect(
			container.querySelector( '.merchboard-giveaway__chosen' )
				?.textContent
		).toBe( 'You give away: Tee – Kill Steal' );

		await submit( container );
		expect(
			requests.find( ( request ) => request.method === 'POST' )?.data
		).toMatchObject( { product_id: 79 } );
	} );

	it( 'gives a collection away with free choice as the collection, not as a product', async () => {
		const state = {
			...STATE,
			products: STATE.products.map( ( item ) =>
				item.collection === null
					? item
					: {
							...item,
							collection: {
								...item.collection,
								free_choice_cost: '150.0000',
							},
						}
			),
		};
		const { container, requests } = await show( {
			[ 'GET ' + PATH ]: () => response( 200, state ),
			[ 'POST ' + PATH ]: () => response( 201, { ...state, created: 8 } ),
		} );
		const group = container.querySelector( 'optgroup' );

		expect( group?.querySelector( 'option' )?.value ).toBe( '90' );
		expect(
			( container.querySelector( 'select' ) as HTMLSelectElement ).value
		).toBe( '0' );

		await choose( container, '90' );
		expect(
			container.querySelector( '.merchboard-giveaway__chosen' )
				?.textContent
		).toBe( 'You give away: Tee (free choice of design)' );

		await submit( container );
		const data = requests.find(
			( request ) => request.method === 'POST'
		)?.data;

		expect( data ).toMatchObject( { collection_id: 90 } );
		expect( data ).not.toHaveProperty( 'product_id' );
	} );

	it( 'starts a bot giveaway in the chat and cancels one', async () => {
		const { container, requests } = await show( {
			[ `GET ${ PATH }` ]: () => response( 200, STATE ),
			[ `POST ${ PATH }/6/start` ]: () =>
				response( 200, { ...STATE, started: 'not_live' } ),
			[ `POST ${ PATH }/7/cancel` ]: () =>
				response( 200, { ...STATE, giveaways: [] } ),
		} );

		click( button( container, 'Start in the chat' ) );
		await flush();
		await flush();
		expect( container.textContent ).toContain(
			'The giveaway can only start while you are live on Twitch.'
		);

		click( button( container, 'Cancel' ) );
		await flush();
		await flush();
		expect(
			requests.some(
				( request ) => request.path === `${ PATH }/7/cancel`
			)
		).toBe( true );
		expect( container.textContent ).toContain( 'No giveaways yet.' );
	} );

	it( 'opens the checkout in a new tab and keeps this page', async () => {
		const PAY = 'https://shop.test/?merchboard_giveaway_pay=9&_wpnonce=abc';
		const tab = {
			opener: {} as unknown,
			location: { href: '' },
			close: jest.fn(),
		};
		const open = jest
			.spyOn( window, 'open' )
			.mockReturnValue( tab as unknown as Window );
		const { container } = await show( {
			[ `GET ${ PATH }` ]: () => response( 200, STATE ),
			[ `POST ${ PATH }` ]: () =>
				response( 201, {
					...STATE,
					created: 9,
					giveaways: [
						{
							...GIVEAWAY,
							id: 9,
							status: 'awaiting_payment',
							funding: 'shop',
							pay_url: PAY,
							gift: null,
						},
					],
				} ),
		} );

		await choose( container, '77' );
		click( container.querySelector( '#merchboard-giveaway-shop' ) );
		await submit( container );

		expect( open ).toHaveBeenCalledWith( '', '_blank' );
		expect( tab.opener ).toBeNull();
		expect( tab.location.href ).toBe( PAY );
		expect( container.textContent ).toContain(
			'The checkout opened in a new tab.'
		);

		const pay = Array.from( container.querySelectorAll( 'a' ) ).find(
			( link ) => link.textContent === 'Pay in the shop'
		);
		expect( pay?.getAttribute( 'href' ) ).toBe( PAY );
		expect( pay?.getAttribute( 'target' ) ).toBe( '_blank' );
		expect( pay?.getAttribute( 'rel' ) ).toBe( 'noopener noreferrer' );
		open.mockRestore();
	} );
} );
