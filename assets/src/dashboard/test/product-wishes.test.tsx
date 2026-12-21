import { afterEach, describe, expect, it, jest } from '@jest/globals';
import { act } from 'react';

import { parseWishes } from '../api/wishes';
import { ProductWishes } from '../sections/designer/ProductWishes';
import { mockApi, response } from '../testing/api';
import type { RecordedRequest, Route } from '../testing/api';
import { click, flush, render } from '../testing/helpers';
import type { Rendered } from '../testing/helpers';

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

const PATH = '/merchboard/v1/me/designer/wishes';

const WISH = {
	id: 3,
	product_type: 'Zip hoodie',
	description: 'A heavy zip hoodie with a print on the back.',
	link: 'https://example.com/hoodie',
	has_image: true,
	status: 'making',
	note: 'We are looking for a supplier.',
	product: null,
	created_at: '2026-12-08T10:00:00+00:00',
};

const STATE = { available: true, limit: 5, wishes: [ WISH ] };

let rendered: Rendered | null = null;

afterEach( () => {
	rendered?.unmount();
	rendered = null;
} );

async function show(
	routes: Readonly< Record< string, Route > >
): Promise< { container: HTMLElement; requests: RecordedRequest[] } > {
	const requests = mockApi( routes );
	rendered = render( <ProductWishes locale="da_DK" /> );
	await flush();

	return { container: rendered.container, requests };
}

function button( text: string ): HTMLButtonElement {
	const found = Array.from( document.querySelectorAll( 'button' ) ).find(
		( item ) => item.textContent?.trim() === text
	);

	if ( found === undefined ) {
		throw new Error( `No button: ${ text }` );
	}

	return found;
}

async function type( selector: string, value: string ): Promise< void > {
	const field = document.querySelector( selector ) as
		HTMLInputElement | HTMLTextAreaElement;
	const prototype =
		field instanceof HTMLTextAreaElement
			? HTMLTextAreaElement.prototype
			: HTMLInputElement.prototype;

	act( () => {
		Object.getOwnPropertyDescriptor( prototype, 'value' )?.set?.call(
			field,
			value
		);
		field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	} );
	await flush();
}

describe( 'parseWishes', () => {
	it( 'reads the documented fields', () => {
		expect( parseWishes( STATE )?.wishes[ 0 ] ).toEqual( {
			id: 3,
			productType: 'Zip hoodie',
			description: 'A heavy zip hoodie with a print on the back.',
			link: 'https://example.com/hoodie',
			hasImage: true,
			status: 'making',
			note: 'We are looking for a supplier.',
			product: null,
			createdAt: '2026-12-08T10:00:00+00:00',
		} );
	} );

	it( 'refuses anything else', () => {
		expect( parseWishes( {} ) ).toBeNull();
		expect(
			parseWishes( { ...STATE, wishes: [ { ...WISH, status: 'lost' } ] } )
		).toBeNull();
		expect(
			parseWishes( { ...STATE, wishes: [ { ...WISH, link: 3 } ] } )
		).toBeNull();
	} );
} );

describe( 'Product wishes (ADR-135)', () => {
	it( "shows the creator's own wishes with our answer", async () => {
		const { container } = await show( {
			[ `GET ${ PATH }` ]: () => response( 200, STATE ),
		} );

		expect( container.textContent ).toContain( 'Zip hoodie' );
		expect( container.textContent ).toContain( 'Being made' );
		expect( container.textContent ).toContain(
			'We are looking for a supplier.'
		);
		expect( container.textContent ).toContain( 'With image' );

		const more = container.querySelector(
			'.merchboard-product-wishes__more a'
		);
		expect( more?.getAttribute( 'href' ) ).toBe(
			'https://ccmerch.alltextiles.dk/da/home'
		);
		expect( more?.getAttribute( 'target' ) ).toBe( '_blank' );
		expect( container.textContent ).toContain(
			'These are not all the products we can make.'
		);
	} );

	it( 'sends a wish as a form with its fields', async () => {
		const { container, requests } = await show( {
			[ `GET ${ PATH }` ]: () =>
				response( 200, { ...STATE, wishes: [] } ),
			[ `POST ${ PATH }` ]: () =>
				response( 201, {
					...STATE,
					wishes: [ { ...WISH, id: 4, status: 'new', note: null } ],
				} ),
		} );

		expect( button( 'Send wish' ).disabled ).toBe( true );
		await type( 'input[type="text"]', 'Zip hoodie' );
		await type( 'textarea', 'A heavy zip hoodie.' );
		click( button( 'Send wish' ) );
		await flush();

		const sent = requests.find( ( item ) => item.method === 'POST' )?.body;

		expect( sent ).toBeInstanceOf( FormData );
		expect( ( sent as FormData ).get( 'product_type' ) ).toBe(
			'Zip hoodie'
		);
		expect( ( sent as FormData ).get( 'description' ) ).toBe(
			'A heavy zip hoodie.'
		);
		expect( ( sent as FormData ).get( 'file' ) ).toBeNull();
		expect( container.textContent ).toContain(
			'Thank you! Your wish is sent.'
		);
		expect( container.ownerDocument.activeElement?.textContent ).toContain(
			'Thank you! Your wish is sent.'
		);
		expect( container.textContent ).toContain( 'Sent' );
	} );

	it( 'explains a refusal', async () => {
		const { container } = await show( {
			[ `GET ${ PATH }` ]: () => response( 200, STATE ),
			[ `POST ${ PATH }` ]: () =>
				response( 429, {
					code: 'merchboard_designer_refused',
					message: 'Refused.',
					data: { status: 429, reason: 'wish_limit' },
				} ),
		} );

		await type( 'input[type="text"]', 'Cap' );
		await type( 'textarea', 'A cap.' );
		click( button( 'Send wish' ) );
		await flush();

		expect( container.textContent ).toContain(
			'You have sent as many wishes as you can today.'
		);
		expect( button( 'Send wish' ).disabled ).toBe( true );
	} );

	it( 'cannot send when the daily limit is reached', async () => {
		const { container } = await show( {
			[ `GET ${ PATH }` ]: () =>
				response( 200, { ...STATE, available: false } ),
		} );

		await type( 'input[type="text"]', 'Cap' );
		await type( 'textarea', 'A cap.' );

		expect( button( 'Send wish' ).disabled ).toBe( true );
		expect( container.textContent ).toContain(
			'You can send 5 wishes a day.'
		);
	} );
} );
