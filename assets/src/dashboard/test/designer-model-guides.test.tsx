/**
 * Tests for a phone model's own template (phase 86, ADR-150).
 */
import { describe, expect, it, jest } from '@jest/globals';
import { act } from 'react';
import type { ReactElement } from 'react';
import { createRoot } from 'react-dom/client';

import { parseGuide } from '../api/designer';
import type { DesignerModel } from '../api/designer';
import { ModelControls, ModelOverlay } from '../sections/designer/ModelOverlay';

/** A Tough case's model with its striped template and the line on the right. */
const MODEL: DesignerModel = {
	size: 'iPhone 16',
	widthMm: 117.9,
	heightMm: 188,
	across: 1,
	down: 1,
	shape: null,
	guide: {
		asset: 41,
		line: { side: 'right', y: 0.5, length: 0.15 },
		edges: true,
	},
};

const FRAME = { x: 0, y: 0, width: 1, height: 1 };

/**
 * Renders a node.
 *
 * @param node The node.
 */
function show( node: ReactElement ): HTMLElement {
	const container = document.createElement( 'div' );

	document.body.append( container );
	act( () => createRoot( container ).render( node ) );

	return container;
}

describe( 'a model template', () => {
	it( 'is read with its line and stripes, and refused without an asset', () => {
		expect(
			parseGuide( {
				asset: 41,
				line: { side: 'left', y: 1.4, length: 0.2 },
				edges: true,
			} )
		).toEqual( {
			asset: 41,
			line: { side: 'left', y: 1, length: 0.2 },
			edges: true,
		} );
		expect(
			parseGuide( { asset: 41, line: { side: 'up' } } )?.line
		).toBeNull();
		expect( parseGuide( { asset: 0 } ) ).toBeNull();
		expect( parseGuide( null ) ).toBeNull();
	} );

	it( 'shows the template with both labels at its lines', () => {
		const container = show(
			<ModelOverlay
				model={ MODEL }
				frame={ FRAME }
				guide="data:image/png;base64,AA=="
			/>
		);

		expect( container.querySelector( 'img' )?.getAttribute( 'src' ) ).toBe(
			'data:image/png;base64,AA=='
		);
		expect( container.textContent ).toContain( 'Safe print area' );
		expect( container.textContent ).toContain( 'Edges of the case' );
		expect(
			container.querySelector(
				'.merchboard-product-designer__model-shade'
			)
		).toBeNull();
	} );

	it( 'leaves out a label without its line, and draws the outline until the image is loaded', () => {
		const clear = show(
			<ModelOverlay
				model={ {
					...MODEL,
					guide: { asset: 41, line: null, edges: false },
				} }
				frame={ FRAME }
				guide="data:image/png;base64,AA=="
			/>
		);

		expect( clear.textContent ).toBe( '' );

		const loading = show(
			<ModelOverlay model={ MODEL } frame={ FRAME } />
		);

		expect( loading.querySelector( 'img' ) ).toBeNull();
		expect(
			loading.querySelector( '.merchboard-product-designer__model-edge' )
		).not.toBeNull();
	} );

	it( 'has no checks', () => {
		const container = show(
			<ModelControls
				model={ MODEL }
				adjust={ undefined }
				checks={ [ 'hole', 'edge' ] }
				onBegin={ jest.fn() }
				onEnd={ jest.fn() }
				onChange={ jest.fn() }
			/>
		);

		expect( container.textContent ).not.toContain( '⚠' );
		expect( container.textContent ).not.toContain( '✓' );
		expect( container.textContent ).toContain( 'safe print area' );
	} );
} );
