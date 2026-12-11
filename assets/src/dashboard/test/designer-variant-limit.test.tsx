/**
 * Tests for the most variants of one product and the long colour and size
 * lists (phase 78).
 */
import { afterEach, describe, expect, it, jest } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';

import { ProductPanel } from '../sections/designer/DesignerEditor';
import { variantCount } from '../api/designer';
import type { DesignerBase } from '../api/designer';

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

const COLORS = Array.from( { length: 14 }, ( _, index ) => ( {
	key: `c${ index }`,
	name: index === 3 ? 'Black / Acrylic' : `Frame ${ index }`,
	hex: '#111111',
} ) );

const BASE = {
	name: 'Frame',
	sizes: [ 'A4', 'A3' ],
	stitches: [],
	colors: COLORS,
	// Only c0 and c1 are made in A3.
	pairs: Object.fromEntries(
		COLORS.map( ( color, index ) => [
			color.key,
			index < 2 ? [ 'A4', 'A3' ] : [ 'A4' ],
		] )
	),
	maxVariations: 4,
} as unknown as DesignerBase;

/**
 * Renders the panel.
 *
 * @param colors   The chosen colours.
 * @param sizes    The chosen sizes.
 * @param onColors Called with the new colours.
 */
async function show(
	colors: readonly string[],
	sizes: readonly string[],
	onColors: ( value: readonly string[] ) => void = jest.fn()
): Promise< void > {
	const container = document.createElement( 'div' );

	document.body.append( container );

	await act( async () => {
		createRoot( container ).render(
			<ProductPanel
				base={ BASE }
				locale="da-DK"
				creator="Nova"
				title=""
				colors={ colors }
				sizes={ sizes }
				onTitle={ jest.fn() }
				onColors={ onColors }
				onSizes={ jest.fn() }
				stitch=""
				onStitch={ jest.fn() }
			/>
		);
		await Promise.resolve();
	} );
}

/**
 * A colour's checkbox by its name.
 *
 * @param name The colour's name.
 */
function box( name: string ): HTMLInputElement | undefined {
	const label = Array.from(
		document.querySelectorAll< HTMLLabelElement >( 'label' )
	).find( ( entry ) => entry.textContent === name );

	return label === undefined
		? undefined
		: ( document.getElementById( label.htmlFor ) as HTMLInputElement );
}

describe( 'the variants of a product', () => {
	afterEach( () => {
		document.body.replaceChildren();
	} );

	it( 'counts only the pairs that are made', () => {
		expect( variantCount( [ 'a', 'b' ], [ 'S', 'M' ], null ) ).toBe( 4 );
		expect(
			variantCount( [ 'a', 'b' ], [ 'S', 'M' ], {
				a: [ 'S', 'M' ],
				b: [ 'M', 'L' ],
			} )
		).toBe( 3 );
		expect( variantCount( [ 'x' ], [ 'S' ], { a: [ 'S' ] } ) ).toBe( 0 );
	} );

	it( 'shows the count and stops at the limit', async () => {
		await show( [ 'c0', 'c1' ], [ 'A4', 'A3' ] );

		expect( document.body.textContent ).toContain(
			'4 variants of at most 4'
		);
		// c2 adds A4: a fifth variant.
		expect( box( 'Frame 2' )?.disabled ).toBe( true );
		expect( box( 'Frame 0' )?.disabled ).toBe( false );
	} );

	it( 'allows a colour that adds no pair', async () => {
		await show( [ 'c0', 'c1', 'c2' ], [ 'A3' ] );

		expect( document.body.textContent ).toContain(
			'2 variants of at most 4'
		);
		expect( box( 'Frame 4' )?.disabled ).toBe( false );
	} );

	it( 'finds a colour by its name and selects none of the found', async () => {
		const onColors = jest.fn();

		await show( [ 'c3', 'c5' ], [ 'A4' ], onColors );

		const search = document.querySelector< HTMLInputElement >(
			'input[type="search"]'
		);

		expect( search ).not.toBeNull();

		await act( async () => {
			const setter = Object.getOwnPropertyDescriptor(
				HTMLInputElement.prototype,
				'value'
			)?.set;

			setter?.call( search, 'acrylic' );
			search?.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			await Promise.resolve();
		} );

		expect( box( 'Black / Acrylic' ) ).toBeDefined();
		expect( box( 'Frame 5' ) ).toBeUndefined();

		const none = Array.from(
			document.querySelectorAll< HTMLButtonElement >( 'button' )
		).find( ( button ) => button.textContent === 'Select none' );

		await act( async () => {
			none?.click();
			await Promise.resolve();
		} );

		expect( onColors ).toHaveBeenLastCalledWith( [ 'c5' ] );
	} );
} );
