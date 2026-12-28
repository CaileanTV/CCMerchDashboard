/**
 * Tests for the phone model of the main image (ADR-160).
 */
import { afterEach, describe, expect, it, jest } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';

import { draftSizes, mainModels } from '../api/designer';
import type { DesignerBase } from '../api/designer';
import { MainModel } from '../sections/designer/MainModel';

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

const BASE = {
	sizes: [ 'iPhone 15', 'iPhone 15 Pro', 'iPhone 16' ],
	everySize: true,
	pairs: null,
} as unknown as DesignerBase;

/**
 * Renders the choice and gives its list; null when there is none.
 *
 * @param base    The base product.
 * @param onSizes What a choice calls.
 */
function list(
	base: DesignerBase,
	onSizes = jest.fn()
): HTMLSelectElement | null {
	const container = document.createElement( 'div' );

	document.body.append( container );
	act( () =>
		createRoot( container ).render(
			<MainModel
				base={ base }
				colors={ [ 'glossy', 'matte' ] }
				sizes={ base.sizes }
				onSizes={ onSizes }
			/>
		)
	);

	return container.querySelector( 'select' );
}

describe( 'the phone model of the main image', () => {
	afterEach( () => {
		document.body.replaceChildren();
	} );

	it( 'stays first in a draft, with every other model after it', () => {
		expect( draftSizes( BASE, [ 'iPhone 16', 'iPhone 15' ] ) ).toEqual( [
			'iPhone 16',
			'iPhone 15',
			'iPhone 15 Pro',
		] );
		expect( draftSizes( BASE, [] ) ).toEqual( BASE.sizes );
	} );

	it( 'puts the chosen model first', () => {
		const onSizes = jest.fn();
		const select = list( BASE, onSizes )!;

		expect( select.value ).toBe( 'iPhone 15' );

		act( () => {
			select.value = 'iPhone 16';
			select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );

		expect( onSizes ).toHaveBeenCalledWith( [
			'iPhone 16',
			'iPhone 15',
			'iPhone 15 Pro',
		] );
	} );

	it( 'offers only models made in every chosen finish', () => {
		const base = {
			...BASE,
			pairs: {
				glossy: BASE.sizes,
				matte: [ 'iPhone 15', 'iPhone 16' ],
			},
		};

		expect( mainModels( base, [ 'glossy', 'matte' ] ) ).toEqual( [
			'iPhone 15',
			'iPhone 16',
		] );
		expect( list( base )?.options ).toHaveLength( 2 );
	} );

	it( 'is not on other products', () => {
		expect( list( { ...BASE, everySize: false } ) ).toBeNull();
	} );
} );
