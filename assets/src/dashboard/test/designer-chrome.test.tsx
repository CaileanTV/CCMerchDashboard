/**
 * Tests for the product designer's frame of phase 90: the "More" menu, the
 * Layers tool and the selected element's toolbar.
 */
import { afterEach, describe, expect, it, jest } from '@jest/globals';
import { act } from 'react';

import { ConfigContext } from '../app/config-context';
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

/**
 * A print file canvas (the mock runs after the module loaded).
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
	cliparts: [],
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

let rendered: Rendered | undefined;

/**
 * Opens the designer on a fresh copy of the draft.
 */
async function openEditor(): Promise< Rendered > {
	mockApi( {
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

	const tree = render(
		<ConfigContext.Provider value={ CONFIG }>
			<DesignerSection />
		</ConfigContext.Provider>
	);

	await flush();
	click(
		tree.container.querySelector< HTMLElement >(
			'[aria-label="Copy Tee as a new design"]'
		)
	);
	await flush();

	return tree;
}

/**
 * A button by its text.
 *
 * @param tree The rendered tree.
 * @param text Its text.
 */
function button( tree: Rendered, text: string ): HTMLButtonElement | null {
	return (
		Array.from( tree.container.querySelectorAll( 'button' ) ).find(
			( element ) => element.textContent === text
		) ?? null
	);
}

describe( 'the designer frame', () => {
	afterEach( () => {
		rendered?.unmount();
		rendered = undefined;
	} );

	it( 'keeps the rare actions in a menu that Escape closes', async () => {
		rendered = await openEditor();

		const toggle = rendered.container.querySelector< HTMLButtonElement >(
			'[aria-label="More actions"]'
		);
		const list = rendered.container.querySelector< HTMLElement >(
			'.merchboard-more__list'
		);

		expect( toggle?.getAttribute( 'aria-expanded' ) ).toBe( 'false' );
		expect( list?.hidden ).toBe( true );

		click( toggle );

		expect( toggle?.getAttribute( 'aria-expanded' ) ).toBe( 'true' );
		expect( list?.hidden ).toBe( false );
		expect(
			Array.from(
				list?.querySelectorAll( 'button' ) ?? [],
				( item ) => item.textContent
			)
		).toEqual( [ 'Copy design', 'Delete product' ] );

		act( () => {
			document.dispatchEvent(
				new KeyboardEvent( 'keydown', { key: 'Escape' } )
			);
		} );

		expect( list?.hidden ).toBe( true );
		expect( toggle?.ownerDocument.activeElement ).toBe( toggle );

		// Save and send stay in the bar itself.
		expect(
			button( rendered, 'Set price and send for approval' )
		).not.toBeNull();
		expect( button( rendered, 'Saved' ) ).not.toBeNull();
	} );

	it( 'gives layers their own tool with an icon and a named panel', async () => {
		rendered = await openEditor();

		const tabs = Array.from(
			rendered.container.querySelectorAll< HTMLButtonElement >(
				'button[role="tab"].merchboard-product-designer__tab'
			)
		);

		expect( tabs.map( ( tab ) => tab.textContent ) ).toContain( 'Layers' );
		expect(
			tabs.every( ( tab ) => tab.querySelector( 'svg' ) !== null )
		).toBe( true );

		click( tabs.find( ( tab ) => tab.textContent === 'Layers' ) ?? null );

		const panel =
			rendered.container.querySelector< HTMLElement >(
				'[role="tabpanel"]'
			);

		expect( panel?.getAttribute( 'aria-label' ) ).toBe( 'Layers' );
		expect( panel?.dataset.open ).toBe( 'true' );
		expect( panel?.querySelector( 'h3' )?.textContent ).toBe( 'Layers' );

		click( button( rendered, 'Close' ) );
		expect( panel?.dataset.open ).toBe( 'false' );
	} );

	it( 'shows a toolbar for the selected element that acts on it', async () => {
		rendered = await openEditor();

		expect(
			rendered.container.querySelector( '[role="toolbar"]' )
		).toBeNull();

		click(
			Array.from(
				rendered.container.querySelectorAll< HTMLElement >(
					'button[role="tab"]'
				)
			).find( ( tab ) => tab.textContent === 'Text' ) ?? null
		);
		await flush();
		click( button( rendered, 'Add text' ) );

		const toolbar =
			rendered.container.querySelector< HTMLElement >(
				'[role="toolbar"]'
			);

		expect( toolbar?.getAttribute( 'aria-label' ) ).toBe(
			'Selected element'
		);
		await flush();
		expect( toolbar?.textContent ).toContain( 'Text' );

		click(
			toolbar?.querySelector< HTMLElement >(
				'[aria-label="Duplicate"]'
			) ?? null
		);
		await flush();
		click(
			Array.from(
				rendered.container.querySelectorAll< HTMLElement >(
					'button[role="tab"]'
				)
			).find( ( tab ) => tab.textContent === 'Layers' ) ?? null
		);
		await flush();

		expect(
			rendered.container.querySelectorAll(
				'.merchboard-product-designer__layers li'
			)
		).toHaveLength( 2 );

		click(
			rendered.container.querySelector< HTMLElement >(
				'[role="toolbar"] [aria-label="Delete"]'
			)
		);
		await flush();

		expect(
			rendered.container.querySelector( '[role="toolbar"]' )
		).toBeNull();
		expect(
			rendered.container.querySelectorAll(
				'.merchboard-product-designer__layers li'
			)
		).toHaveLength( 1 );
	} );
} );
