/**
 * Tests for the list of sides a product with many format sides gets (phase 78).
 */
import { describe, expect, it, jest } from '@jest/globals';

import { SIDE_BUTTONS, sideOption } from '../sections/designer/DesignerEditor';
import { shapeOf } from '../sections/designer/format-designs';

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

const side = {
	name: 'Format 3',
	sizes: [ 'A4', 'A3', 'A2', '30x40cm', '40x50cm', '50x70cm', '60x80cm' ],
	format: { width: 2480, height: 3508 },
	printWidth: 2480,
	printHeight: 3508,
};

describe( 'a side in the list of sides', () => {
	it( 'is a list only beyond a few sides', () => {
		expect( SIDE_BUTTONS ).toBe( 8 );
	} );

	it( 'names the side, its shape and the chosen sizes it prints', () => {
		expect( sideOption( side, [ 'A3', 'A2', 'XL' ] ) ).toBe(
			`Format 3 (${ shapeOf( side ) } · A3, A2)`
		);
	} );

	it( 'shortens a long list of sizes', () => {
		expect( sideOption( side, side.sizes ) ).toBe(
			`Format 3 (${ shapeOf( side ) } · A4, A3, A2, 30x40cm, 40x50cm, 50x70cm, …)`
		);
	} );

	it( 'is only the name without chosen sizes or for a plain side', () => {
		expect( sideOption( side, [] ) ).toBe( 'Format 3' );
		expect(
			sideOption(
				{ name: 'Front', sizes: [], printWidth: 10, printHeight: 10 },
				[ 'M' ]
			)
		).toBe( 'Front' );
		expect(
			sideOption(
				{
					name: 'Back',
					sizes: [ 'M' ],
					printWidth: 10,
					printHeight: 10,
				},
				[ 'M' ]
			)
		).toBe( 'Back (M)' );
	} );
} );
