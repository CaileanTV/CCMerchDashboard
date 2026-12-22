/**
 * Tests for phone models on a model side (phase 84, ADR-146).
 */
import { describe, expect, it } from '@jest/globals';

import type { DesignerModel } from '../api/designer';
import {
	adjustOf,
	checksOf,
	clamped,
	frameOf,
	isFill,
	movedOnto,
	plainOutline,
	withAdjust,
} from '../sections/designer/model-frames';
import {
	newText,
	parseDesign,
	type DesignDocument,
	type DesignObject,
} from '../sections/designer/design-model';

/** A model that fills the side, with a camera hole at the top left. */
const MODEL: DesignerModel = {
	size: 'iPhone 15 Pro',
	widthMm: 70,
	heightMm: 150,
	across: 1,
	down: 1,
	shape: {
		outline: [
			[ 0.1, 0.05 ],
			[ 0.9, 0.05 ],
			[ 0.9, 0.95 ],
			[ 0.1, 0.95 ],
		],
		holes: [
			[
				[ 0.15, 0.08 ],
				[ 0.45, 0.08 ],
				[ 0.45, 0.25 ],
				[ 0.15, 0.25 ],
			],
		],
		safe: 3,
	},
};

/** A narrower model of the same side. */
const NARROW: DesignerModel = {
	...MODEL,
	size: 'iPhone 8',
	across: 0.9,
	shape: null,
};

/**
 * A text object of 100 × 40 px.
 *
 * @param x Centre across, px.
 * @param y Centre down, px.
 */
function text( x: number, y: number ): DesignObject {
	return {
		...newText( 1000, 400, 'Inter', 'Hi' ),
		id: `t${ x }x${ y }`,
		x,
		y,
		width: 100,
		height: 40,
	};
}

describe( 'frames', () => {
	it( 'fills the model, centred, unless zoomed and moved', () => {
		expect( frameOf( NARROW ) ).toEqual( {
			x: 0.05,
			y: 0,
			width: 0.9,
			height: 1,
		} );
		expect( frameOf( MODEL, { zoom: 2, x: 0.1, y: 0.3 } ) ).toEqual( {
			x: 0,
			y: 0.05,
			width: 0.5,
			height: 0.5,
		} );
	} );

	it( 'keeps an adjustment on the print area and drops "Fill"', () => {
		expect( clamped( MODEL, { zoom: 2, x: 0.1, y: 0.3 } ) ).toEqual( {
			zoom: 2,
			x: 0.25,
			y: 0.3,
		} );
		expect( isFill( { zoom: 1, x: 0.5, y: 0.5 } ) ).toBe( true );

		const part = parseDesign( { version: 1, sides: { front: [] } } )!;
		const zoomed = withAdjust( part, 'front', MODEL.size, {
			zoom: 1.5,
			x: 0.4,
			y: 0.5,
		} );

		expect( adjustOf( zoomed, 'front', MODEL.size ) ).toEqual( {
			zoom: 1.5,
			x: 0.4,
			y: 0.5,
		} );
		expect(
			withAdjust( zoomed, 'front', MODEL.size, null ).models
		).toBeUndefined();
		expect(
			parseDesign( JSON.parse( JSON.stringify( zoomed ) ) )?.models
		).toEqual( zoomed.models );
	} );

	it( 'draws a plain outline for a model without a shape', () => {
		const outline = plainOutline();

		expect( outline ).toHaveLength( 20 );
		expect( Math.min( ...outline.map( ( [ x ] ) => x ) ) ).toBeCloseTo(
			0,
			3
		);
	} );
} );

describe( 'checks', () => {
	it( 'finds text under the camera hole and past the safe distance', () => {
		// The side is 700 × 1500 px; the hole is at 105–315 × 120–375 px.
		expect(
			checksOf( [ text( 200, 250 ) ], MODEL, undefined, 700, 1500 )
		).toEqual( [ 'hole' ] );
		expect(
			checksOf( [ text( 100, 750 ) ], MODEL, undefined, 700, 1500 )
		).toEqual( [ 'edge' ] );
		expect(
			checksOf( [ text( 350, 750 ) ], MODEL, undefined, 700, 1500 )
		).toEqual( [] );
	} );

	it( "uses the provider's safe area when the shape has one", () => {
		// Step 85.4: the safe area is 0.3–0.7 across; 350 px is inside it, 250 px is not.
		const withPath: DesignerModel = {
			...MODEL,
			shape: MODEL.shape && {
				...MODEL.shape,
				safePath: [
					[ 0.3, 0.3 ],
					[ 0.7, 0.3 ],
					[ 0.7, 0.9 ],
					[ 0.3, 0.9 ],
				],
			},
		};

		expect(
			checksOf( [ text( 350, 750 ) ], withPath, undefined, 700, 1500 )
		).toEqual( [] );
		expect(
			checksOf( [ text( 250, 750 ) ], withPath, undefined, 700, 1500 )
		).toEqual( [ 'edge' ] );
	} );

	it( 'lets a background that covers the frame pass', () => {
		const photo = {
			...text( 350, 750 ),
			type: 'image',
			width: 700,
			height: 1500,
		} as DesignObject;

		expect( checksOf( [ photo ], MODEL, undefined, 700, 1500 ) ).toEqual(
			[]
		);
	} );
} );

describe( 'drafts from before the merge', () => {
	const view = {
		key: 'front',
		printWidth: 1000,
		printHeight: 2000,
		merged: {
			width: 500,
			height: 1000,
			link: 'shape:front',
			keys: [ 'front', 'front-2' ],
			prints: {
				front: [ 500, 1000 ],
				'front-2': [ 400, 1000 ],
			} as Record< string, readonly [ number, number ] >,
			version: 5,
		},
	};

	it( 'moves the shared design onto the model side', () => {
		const design = parseDesign( {
			version: 1,
			sides: { front: [ text( 1, 1 ) ], 'front-2': [ text( 2, 2 ) ] },
			formats: {
				shared: {
					'shape:front': {
						width: 500,
						height: 1000,
						objects: [ text( 250, 500 ) ],
					},
				},
				links: { front: 'shape:front', 'front-2': 'shape:front' },
				fit: {},
			},
		} ) as DesignDocument;
		const moved = movedOnto( design, [ view ], 4 );

		expect( Object.keys( moved.sides ) ).toEqual( [ 'front' ] );
		expect( moved.sides.front?.[ 0 ] ).toMatchObject( {
			x: 500,
			y: 1000,
			scaleX: 2,
		} );
		expect( moved.formats ).toBeUndefined();
	} );

	it( "adapts another side's own design from that side's print size", () => {
		const design = parseDesign( {
			version: 1,
			sides: { front: [], 'front-2': [ text( 200, 500 ) ] },
		} ) as DesignDocument;
		const moved = movedOnto( design, [ view ], 4 );

		// 400 × 1000 filled into 1000 × 2000: scale 2.5, centred.
		expect( Object.keys( moved.sides ) ).toEqual( [ 'front' ] );
		expect( moved.sides.front?.[ 0 ] ).toMatchObject( {
			x: 500,
			y: 1000,
			scaleX: 2.5,
		} );
	} );

	it( 'leaves a draft saved since as it is', () => {
		const design = parseDesign( {
			version: 1,
			sides: { front: [ text( 1, 1 ) ] },
		} ) as DesignDocument;

		expect( design ).not.toBeNull();
		expect( movedOnto( design, [ view ], 5 ) ).toBe( design );
		expect( movedOnto( design, [ view ], undefined ) ).toBe( design );
	} );
} );
