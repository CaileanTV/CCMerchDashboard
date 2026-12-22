/**
 * Tests for the phone models' scenes (step 85.5, ADR-149): which chosen
 * models get an image of their own, and how many files a design sends.
 */
import { describe, expect, it, jest } from '@jest/globals';

import type { DesignerView } from '../api/designer';
import { sceneModels, submissionSize } from '../sections/designer/submission';
import type { DesignDocument } from '../sections/designer/design-model';

jest.mock( '../sections/designer/stitch-surface', () => ( {
	STITCH_PX_PER_MM: 9.2,
	STITCH_SURFACE: 'data:image/jpeg;base64,',
} ) );

const SCENE = {
	width: 1200,
	height: 1200,
	steps: [],
	asset: 9,
	name: 'FS',
};

/**
 * A model of the model side.
 *
 * @param size   The model.
 * @param scenes Whether it has a scene.
 */
const model = ( size: string, scenes: boolean ) => ( {
	size,
	widthMm: 80,
	heightMm: 160,
	across: 0.9,
	down: 0.95,
	shape: null,
	scenes: scenes ? [ SCENE ] : [],
} );

const VIEW = {
	key: 'back',
	colors: [],
	sizes: [],
	scene: null,
	embroidery: null,
	models: [
		model( 'iPhone 17', true ),
		model( 'iPhone 16', false ),
		model( 'iPhone 15', true ),
	],
} as unknown as DesignerView;

const DESIGN = {
	version: 1,
	sides: { back: [ { id: 'a' } ] },
} as unknown as DesignDocument;

describe( 'the phone models’ scenes', () => {
	it( 'gives each chosen model with a scene its own image, in the base product’s order', () => {
		expect(
			sceneModels( VIEW, [ 'iPhone 15', 'iPhone 17', 'iPhone 16' ] ).map(
				( item ) => item.size
			)
		).toEqual( [ 'iPhone 17', 'iPhone 15' ] );
		expect( sceneModels( VIEW, [ 'iPhone 16' ] ) ).toEqual( [] );
		expect(
			sceneModels( { ...VIEW, models: null } as unknown as DesignerView, [
				'iPhone 17',
			] )
		).toEqual( [] );
	} );

	it( 'counts a model’s image per colour among the files sent', () => {
		// The print file and the mockup of each colour, then each model's image per colour.
		expect( submissionSize( DESIGN, [ 'clear' ], [ VIEW ] ) ).toBe( 2 );
		expect(
			submissionSize(
				DESIGN,
				[ 'clear' ],
				[ VIEW ],
				[ 'iPhone 17', 'iPhone 15', 'iPhone 16' ]
			)
		).toBe( 4 );
		expect(
			submissionSize(
				DESIGN,
				[ 'clear', 'black' ],
				[ VIEW ],
				[ 'iPhone 17' ]
			)
		).toBe( 5 );
	} );
} );
