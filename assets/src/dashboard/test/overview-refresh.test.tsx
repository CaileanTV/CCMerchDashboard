/**
 * The Overview of phase 90 (ADR-154): the band's discount code behind the
 * eye, "vs previous period", the best sellers, "Needs attention" and the
 * latest orders.
 */
import {
	afterEach,
	beforeEach,
	describe,
	expect,
	it,
	jest,
} from '@jest/globals';

import { App } from '../app/App';
import { previousPeriod } from '../sections/overview/overview-sales';
import { ME, PROFILE, listResponse, mockApi, response } from '../testing/api';
import type { RecordedRequest, Route } from '../testing/api';
import { CONFIG, click, flush, render, setUrl } from '../testing/helpers';
import type { Rendered } from '../testing/helpers';

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

const SALES = '/merchboard/v1/me/sales';
const PREVIOUS = `${ SALES }?from=2026-08-02&to=2026-08-31&interval=day`;
const CODE = '/merchboard/v1/me/discount-code';

const SECTIONS = {
	...CONFIG,
	sections: [
		...CONFIG.sections,
		{ id: 'designer', label: 'Designer', path: 'designer' },
		{ id: 'orders', label: 'Orders', path: 'orders' },
		{ id: 'profile', label: 'Profile', path: 'profile' },
	],
};

/** Text with Intl's non-breaking spaces as plain spaces. */
function plain( text: string | null | undefined ): string {
	return ( text ?? '' ).replace( /\s/gu, ' ' );
}

/**
 * A DKK block of September 2026 (or August for the previous period) with a
 * dense daily series and the totals on the last day.
 *
 * @param month         "08" or "09".
 * @param days          Days in the period.
 * @param totals        Net sales, units and orders.
 * @param totals.net    Net sales.
 * @param totals.units  Units.
 * @param totals.orders Orders.
 * @param products      Products of the period.
 */
function dkk(
	month: string,
	days: number,
	totals: { net: string; units: number; orders: number },
	products: readonly Record< string, unknown >[] = []
): Record< string, unknown > {
	const first = month === '08' ? 2 : 1;

	return {
		currency: 'DKK',
		totals: {
			net_sales: totals.net,
			sales: totals.net,
			adjustments: '0.0000',
			units: totals.units,
			orders: totals.orders,
			net_sales_incl_vat: totals.net,
			sales_incl_vat: totals.net,
			adjustments_incl_vat: '0.0000',
		},
		vat: { status: 'complete', missing_rows: 0 },
		series: Array.from( { length: days }, ( _value, index ) => {
			const day = `2026-${ month }-${ String( first + index ).padStart(
				2,
				'0'
			) }`;
			const last = index === days - 1;

			return {
				start: day,
				end: day,
				net_sales: last ? totals.net : '0.0000',
				net_sales_incl_vat: last ? totals.net : '0.0000',
				units: last ? totals.units : 0,
				orders: last ? totals.orders : 0,
			};
		} ),
		products,
		truncated: false,
		profit: null,
	};
}

function period(
	from: string,
	to: string,
	currencies: readonly Record< string, unknown >[]
): Route {
	return () =>
		response( 200, {
			from,
			to,
			interval: 'day',
			timezone: 'Europe/Copenhagen',
			currencies,
		} );
}

const SEPTEMBER = period( '2026-09-01', '2026-09-30', [
	dkk( '09', 30, { net: '1500.0000', units: 12, orders: 10 }, [
		{
			product_id: 7,
			name: 'Hoodie',
			net_sales: '600.0000',
			net_sales_incl_vat: '750.0000',
			units: 3,
		},
		{
			product_id: 5,
			name: 'Tour tee',
			net_sales: '900.0000',
			net_sales_incl_vat: '1125.0000',
			units: 9,
		},
		{
			product_id: 9,
			name: 'Returned cap',
			net_sales: '-50.0000',
			net_sales_incl_vat: '-62.5000',
			units: -1,
		},
	] ),
] );

const DESIGNER = {
	creator: 'Nova',
	bases: [],
	cliparts: [],
	uploads: [],
	fonts: [],
	deleted: [],
	limits: { max_upload_bytes: 1000, max_objects: 10, price_decimals: 2 },
	products: [
		{
			id: 1,
			base_id: 3,
			title: 'Nova tee',
			status: 'publish',
			state: 'in_shop',
			in_shop: true,
			updated_at: '2026-09-29T10:00:00Z',
		},
		{
			id: 2,
			base_id: 3,
			title: 'Nova hoodie',
			status: 'draft',
			state: 'rejected',
			in_shop: false,
			updated_at: '2026-09-28T10:00:00Z',
		},
		{
			id: 3,
			base_id: 3,
			title: 'Nova mug',
			status: 'draft',
			state: 'draft',
			in_shop: false,
			updated_at: '2026-09-30T10:00:00Z',
		},
	],
};

const LINE = {
	line_id: 4101,
	order_number: 'A-1041',
	date: '2026-09-15T08:30:00Z',
	status: 'processing',
	status_label: 'Processing',
	product_name: 'Tour tee',
	quantity: 2,
	refunded: false,
	counted: true,
	profit: { currency: 'DKK', status: 'complete', amount: '20.0000' },
	order_profit: { currency: 'DKK', status: 'complete', amount: '20.0000' },
	order_lines: 1,
};

describe( 'overview of phase 90', () => {
	let rendered: Rendered | null = null;
	let requests: RecordedRequest[] = [];

	beforeEach( () => {
		setUrl( '/creator-dashboard/' );
	} );

	afterEach( () => {
		rendered?.unmount();
		rendered = null;
	} );

	async function renderWith(
		routes: Readonly< Record< string, Route > >
	): Promise< HTMLElement > {
		requests = mockApi( {
			'GET /merchboard/v1/me': () => response( 200, ME ),
			'GET /merchboard/v1/me/profile': () => response( 200, PROFILE ),
			[ `GET ${ SALES }` ]: SEPTEMBER,
			...routes,
		} );
		rendered = render( <App config={ SECTIONS } /> );
		await flush();
		await flush();

		return rendered.container;
	}

	it( 'computes the period of the same length just before', () => {
		expect( previousPeriod( '2026-09-01', '2026-09-30' ) ).toEqual( {
			from: '2026-08-02',
			to: '2026-08-31',
			interval: 'day',
		} );
		expect( previousPeriod( '2026-03-01', '2026-03-07' ) ).toEqual( {
			from: '2026-02-22',
			to: '2026-02-28',
			interval: 'day',
		} );
	} );

	describe( 'discount code in the band', () => {
		it( 'is masked and never requested until the eye is pressed, and hidden again', async () => {
			const container = await renderWith( {
				[ `GET ${ CODE }` ]: () =>
					response( 200, { code: 'NOVA-2026' } ),
			} );
			const band = container.querySelector( '.merchboard-band' );
			const eye = band?.querySelector< HTMLButtonElement >(
				'.merchboard-band__eye-button'
			);

			expect( band?.textContent ).toContain( '••••••' );
			expect( band?.textContent ).not.toContain( 'NOVA-2026' );
			expect( eye?.getAttribute( 'aria-pressed' ) ).toBe( 'false' );
			expect( eye?.getAttribute( 'aria-label' ) ).toBe(
				'Show discount code'
			);
			expect(
				requests.some( ( request ) => request.path === CODE )
			).toBe( false );

			click( eye ?? null );
			await flush();

			expect( band?.querySelector( 'code' )?.textContent ).toBe(
				'NOVA-2026'
			);
			expect( eye?.getAttribute( 'aria-pressed' ) ).toBe( 'true' );
			expect( eye?.getAttribute( 'aria-label' ) ).toBe(
				'Hide discount code'
			);
			expect(
				requests.filter( ( request ) => request.path === CODE )
			).toHaveLength( 1 );

			click( eye ?? null );

			expect( band?.textContent ).not.toContain( 'NOVA-2026' );
			expect( band?.textContent ).toContain( '••••••' );
			expect( eye?.getAttribute( 'aria-pressed' ) ).toBe( 'false' );
		} );

		it( 'never creates a code: without one it points to the profile', async () => {
			const container = await renderWith( {
				[ `GET ${ CODE }` ]: () => response( 200, { code: null } ),
			} );

			click( container.querySelector( '.merchboard-band__eye-button' ) );
			await flush();

			expect(
				requests.some(
					( request ) =>
						request.path === CODE && request.method === 'POST'
				)
			).toBe( false );
			expect(
				container.querySelector( '.merchboard-band' )?.textContent
			).toContain( 'You have no discount code yet.' );
			expect(
				container
					.querySelector( '.merchboard-band__link' )
					?.getAttribute( 'href' )
			).toContain( 'profile' );
		} );

		it( 'leaves the code out when the shop has no route for it', async () => {
			const container = await renderWith( {} );

			click( container.querySelector( '.merchboard-band__eye-button' ) );
			await flush();

			expect(
				container.querySelector( '.merchboard-band__code' )
			).toBeNull();
		} );

		it( 'offers "Make a new design" when the designer is a section', async () => {
			const container = await renderWith( {} );
			const link = container.querySelector(
				'.merchboard-band .merchboard-button--on-band'
			);

			expect( link?.textContent ).toBe( 'Make a new design' );
			expect( link?.getAttribute( 'href' ) ).toContain( 'designer' );
		} );
	} );

	describe( 'vs previous period', () => {
		function deltas( container: HTMLElement ): string[] {
			return Array.from(
				container.querySelectorAll( '.merchboard-kpi__delta' )
			).map( ( line ) => plain( line.textContent ) );
		}

		it( 'compares every figure with the period before', async () => {
			const container = await renderWith( {
				[ `GET ${ PREVIOUS }` ]: period( '2026-08-02', '2026-08-31', [
					dkk( '08', 30, {
						net: '1000.0000',
						units: 12,
						orders: 8,
					} ),
				] ),
			} );

			expect( deltas( container ) ).toEqual( [
				'Up ↑ 50 % vs previous period',
				'Unchanged 0 % vs previous period',
				'Up ↑ 25 % vs previous period',
			] );
			expect(
				container.querySelector( '.merchboard-delta--up' )
			).not.toBeNull();
			expect(
				container.querySelectorAll( '.merchboard-kpi__spark' )
			).toHaveLength( 3 );
		} );

		it( 'says "was" on a small base, never a large percentage', async () => {
			const container = await renderWith( {
				[ `GET ${ PREVIOUS }` ]: period( '2026-08-02', '2026-08-31', [
					dkk( '08', 30, { net: '100.0000', units: 1, orders: 1 } ),
				] ),
			} );

			expect( deltas( container ) ).toEqual( [
				'was 100,00 kr.',
				'was 1',
				'was 1',
			] );
			expect( container.querySelector( '.merchboard-delta' ) ).toBeNull();
		} );

		it( 'shows the figures without a comparison when the previous period fails', async () => {
			const container = await renderWith( {
				[ `GET ${ PREVIOUS }` ]: () =>
					response( 500, { code: 'merchboard_internal_error' } ),
			} );

			expect( deltas( container ) ).toEqual( [] );
			expect(
				plain(
					container.querySelector( '.merchboard-kpi__value' )
						?.textContent
				)
			).toBe( '1.500,00 kr.' );
			expect(
				container.querySelector( '.merchboard-trend__previous' )
			).toBeNull();
		} );

		it( 'draws the previous period as a dashed line in the chart', async () => {
			const container = await renderWith( {
				[ `GET ${ PREVIOUS }` ]: period( '2026-08-02', '2026-08-31', [
					dkk( '08', 30, {
						net: '1000.0000',
						units: 12,
						orders: 8,
					} ),
				] ),
			} );
			const chart = container.querySelector( '.merchboard-trend' );

			expect( chart?.querySelectorAll( 'rect' ) ).toHaveLength( 1 );
			expect(
				chart
					?.querySelector( '.merchboard-trend__previous' )
					?.getAttribute( 'points' )
					?.split( ' ' )
			).toHaveLength( 30 );
			expect(
				chart?.querySelector( 'svg' )?.getAttribute( 'role' )
			).toBe( 'img' );
		} );
	} );

	it( 'lists the best sellers by units, without returns', async () => {
		const container = await renderWith( {} );

		expect(
			Array.from(
				container.querySelectorAll( '.merchboard-rank__name' )
			).map( ( name ) => name.textContent )
		).toEqual( [ 'Tour tee', 'Hoodie' ] );
		expect(
			plain(
				container.querySelector( '.merchboard-rank__sub' )?.textContent
			)
		).toBe( '1.125,00 kr.' );
	} );

	it( 'lists rejected designs and drafts with their action, newest first', async () => {
		const container = await renderWith( {
			'GET /merchboard/v1/me/designer': () => response( 200, DESIGNER ),
		} );
		const items = Array.from(
			container.querySelectorAll( '.merchboard-todo__item' )
		);

		expect(
			items.map( ( item ) => [
				item.querySelector( '.merchboard-todo__title' )?.textContent,
				item.querySelector( '.merchboard-badge' )?.textContent,
				item.querySelector( 'a' )?.textContent,
			] )
		).toEqual( [
			[ 'Nova mug', 'Draft', 'Continue' ],
			[ 'Nova hoodie', 'Rejected', 'Fix the design' ],
		] );
	} );

	it( 'shows the latest order lines with a link to Orders', async () => {
		const container = await renderWith( {
			'GET /merchboard/v1/me/orders?page=1&per_page=5': () =>
				listResponse( [ LINE ], 1, 1 ),
		} );
		const card = Array.from(
			container.querySelectorAll( '.merchboard-card' )
		).find(
			( element ) =>
				element.querySelector( 'h2' )?.textContent === 'Latest orders'
		);

		expect( card?.querySelector( 'tbody' )?.textContent ).toContain(
			'A-1041'
		);
		expect(
			card?.querySelector( '.merchboard-card__link' )?.textContent
		).toBe( 'All orders' );
	} );
} );
