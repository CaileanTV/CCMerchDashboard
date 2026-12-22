/**
 * Tests for a base product's third choice, e.g. a screen protector
 * (phase 81, ADR-143).
 */
import { afterEach, describe, expect, it, jest } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';

import { ProductPanel } from '../sections/designer/DesignerEditor';
import { offeredExtras, variantCount } from '../api/designer';
import type { DesignerBase, DesignerExtra } from '../api/designer';

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

const EXTRA: DesignerExtra = {
	name: 'Skærmbeskyttelse',
	creatorChooses: true,
	values: [
		{ key: 'without', name: 'Uden', price: '0.0000', sizes: null },
		{
			key: 'with',
			name: 'Med',
			price: '49.0000',
			sizes: [ 'iPhone 15' ],
		},
	],
};

/**
 * A phone case with the choice.
 *
 * @param extra The choice.
 */
function base( extra: DesignerExtra ): DesignerBase {
	return {
		name: 'Tough Case',
		sizes: [ 'iPhone 8', 'iPhone 15' ],
		stitches: [],
		colors: [ { key: 'glossy', name: 'Glossy', hex: '#ffffff' } ],
		currency: 'DKK',
		maxVariations: 2000,
		extra,
	} as unknown as DesignerBase;
}

/**
 * Renders the panel.
 *
 * @param extra    The choice.
 * @param extras   The ticked values; null for all.
 * @param onExtras Called with the new values.
 */
async function show(
	extra: DesignerExtra,
	extras: readonly string[] | null,
	onExtras: ( value: readonly string[] | null ) => void = jest.fn()
): Promise< void > {
	const container = document.createElement( 'div' );

	document.body.append( container );

	await act( async () => {
		createRoot( container ).render(
			<ProductPanel
				base={ base( extra ) }
				locale="da-DK"
				creator="Nova"
				title=""
				colors={ [ 'glossy' ] }
				sizes={ [ 'iPhone 8', 'iPhone 15' ] }
				extras={ extras }
				onExtras={ onExtras }
				onTitle={ jest.fn() }
				onColors={ jest.fn() }
				onSizes={ jest.fn() }
				stitch=""
				onStitch={ jest.fn() }
			/>
		);
		await Promise.resolve();
	} );
}

/**
 * A checkbox by the start of its label.
 *
 * @param start The label's start.
 */
function box( start: string ): HTMLInputElement | undefined {
	const label = Array.from(
		document.querySelectorAll< HTMLLabelElement >( 'label' )
	).find( ( entry ) => entry.textContent?.startsWith( start ) === true );

	return label === undefined
		? undefined
		: ( document.getElementById( label.htmlFor ) as HTMLInputElement );
}

describe( 'the third choice of a product', () => {
	afterEach( () => {
		document.body.replaceChildren();
	} );

	it( 'always offers the standard value and every value without the creator choosing', () => {
		expect( offeredExtras( EXTRA, [] ) ).toEqual( [ 'without' ] );
		expect( offeredExtras( EXTRA, null ) ).toEqual( [ 'without', 'with' ] );
		expect(
			offeredExtras( { ...EXTRA, creatorChooses: false }, [] )
		).toEqual( [ 'without', 'with' ] );
		expect( offeredExtras( null, null ) ).toEqual( [] );
	} );

	it( 'counts a size once per value it has', () => {
		const sizes = [ 'iPhone 8', 'iPhone 15' ];

		expect( variantCount( [ 'glossy' ], sizes, null, EXTRA, null ) ).toBe(
			3
		);
		expect( variantCount( [ 'glossy' ], sizes, null, EXTRA, [] ) ).toBe(
			2
		);
		expect( variantCount( [ 'glossy' ], sizes, null ) ).toBe( 2 );
	} );

	it( 'lets the creator tick the values with their price', async () => {
		const onExtras = jest.fn();

		await show( EXTRA, [], onExtras );

		expect( document.body.textContent ).toContain( 'Skærmbeskyttelse' );
		expect( document.body.textContent ).toContain(
			'2 variants of at most 2000'
		);
		expect( box( 'Uden' )?.disabled ).toBe( true );
		expect( box( 'Uden' )?.checked ).toBe( true );
		expect( box( 'Med' )?.checked ).toBe( false );
		expect( document.body.textContent ).toMatch( /Med \(\+.*49/ );

		await act( async () => {
			box( 'Med' )?.click();
			await Promise.resolve();
		} );

		expect( onExtras ).toHaveBeenLastCalledWith( [ 'without', 'with' ] );
	} );

	it( 'shows every value fixed when the creator does not choose', async () => {
		await show( { ...EXTRA, creatorChooses: false }, null );

		expect( box( 'Med' )?.checked ).toBe( true );
		expect( box( 'Med' )?.disabled ).toBe( true );
		expect( document.body.textContent ).toContain(
			'3 variants of at most 2000'
		);
	} );
} );
