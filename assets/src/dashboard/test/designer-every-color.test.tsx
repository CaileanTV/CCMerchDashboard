/**
 * Tests for a phone case's finishes, which are always all chosen (ADR-157).
 */
import { afterEach, describe, expect, it, jest } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';

import { ProductPanel } from '../sections/designer/DesignerEditor';
import { draftColors, draftSizes } from '../api/designer';
import type { DesignerBase } from '../api/designer';

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

/**
 * A product with two finishes.
 *
 * @param everyColor Whether every one is always chosen.
 */
function base( everyColor: boolean ): DesignerBase {
	return {
		name: 'Tough Case',
		sizes: [ 'iPhone 15' ],
		stitches: [],
		colors: [
			{ key: 'glossy', name: 'Glossy', hex: '#ffffff' },
			{ key: 'matte', name: 'Matte', hex: '#eeeeee' },
		],
		colorLabel: '',
		currency: 'DKK',
		maxVariations: 2000,
		everyColor,
	} as unknown as DesignerBase;
}

/**
 * Renders the panel and gives its checkboxes.
 *
 * @param product The base product.
 * @param colors  The chosen colours.
 */
async function boxes(
	product: DesignerBase,
	colors: readonly string[]
): Promise< HTMLInputElement[] > {
	const container = document.createElement( 'div' );

	document.body.append( container );

	await act( async () => {
		createRoot( container ).render(
			<ProductPanel
				base={ product }
				locale="da-DK"
				creator="Nova"
				title=""
				colors={ colors }
				sizes={ [ 'iPhone 15' ] }
				onTitle={ jest.fn() }
				onColors={ jest.fn() }
				onSizes={ jest.fn() }
				stitch=""
				onStitch={ jest.fn() }
			/>
		);
		await Promise.resolve();
	} );

	return Array.from(
		container.querySelectorAll< HTMLInputElement >(
			'fieldset input[type="checkbox"]'
		)
	).slice( 0, 2 );
}

describe( 'the finishes of a phone case', () => {
	afterEach( () => {
		document.body.replaceChildren();
	} );

	it( 'gives a draft from before the finishes it lacks, last', () => {
		expect( draftColors( base( true ), [ 'matte' ] ) ).toEqual( [
			'matte',
			'glossy',
		] );
		expect( draftColors( base( false ), [ 'matte' ] ) ).toEqual( [
			'matte',
		] );
	} );

	it( 'shows every finish ticked and locked', async () => {
		const found = await boxes( base( true ), [ 'glossy', 'matte' ] );

		expect( found.map( ( box ) => [ box.checked, box.disabled ] ) ).toEqual(
			[
				[ true, true ],
				[ true, true ],
			]
		);
		expect( document.body.textContent ).toContain(
			'Phone cases always come in all of these'
		);
	} );

	it( 'has no choice of models: every one is always included', async () => {
		const product = {
			...base( true ),
			sizes: [ 'iPhone 15', 'iPhone 15 Pro' ],
			everySize: true,
		};

		expect( draftSizes( product, [ 'iPhone 15' ] ) ).toEqual(
			product.sizes
		);
		expect(
			draftSizes( { ...product, everySize: false }, [ 'iPhone 15' ] )
		).toEqual( [ 'iPhone 15' ] );

		await boxes( product, [ 'glossy', 'matte' ] );

		expect(
			document.body.querySelectorAll( 'input[type="checkbox"]' )
		).toHaveLength( 2 );
		expect( document.body.textContent ).toContain( 'for all 2 models' );
	} );

	it( 'leaves the colours of other products to the creator', async () => {
		const found = await boxes( base( false ), [ 'glossy' ] );

		expect( found.map( ( box ) => [ box.checked, box.disabled ] ) ).toEqual(
			[
				[ true, false ],
				[ false, false ],
			]
		);
		expect( document.body.textContent ).not.toContain(
			'Phone cases always'
		);
	} );
} );
