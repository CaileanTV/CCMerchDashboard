/**
 * Tests for mockups from a PSD with smart objects: the import and the drawing.
 */
import { describe, expect, it } from '@jest/globals';
import type { Layer, Psd } from 'ag-psd';

import { isBackdrop, levelsOf, sceneFromPsd } from '../../admin/psd-scene';
import { TemplateError } from '../../admin/psd-template';
import {
	FLAT_MESH,
	levelsTable,
	placed,
	renderScene,
	shownPart,
} from '../sections/designer/scene';
import type { Pixels, SceneDesign } from '../sections/designer/scene';

/**
 * An image of one colour.
 *
 * @param width  Width.
 * @param height Height.
 * @param rgba   Colour.
 */
function plain(
	width: number,
	height: number,
	rgba: [ number, number, number, number ]
): Pixels {
	const data = new Uint8ClampedArray( width * height * 4 );

	for ( let index = 0; index < width * height; index++ ) {
		data.set( rgba, index * 4 );
	}

	return { width, height, data };
}

/**
 * The colour of a pixel.
 *
 * @param image The image.
 * @param x     X.
 * @param y     Y.
 */
function pixel( image: Pixels, x: number, y: number ): number[] {
	const at = ( y * image.width + x ) * 4;

	return Array.from( image.data.subarray( at, at + 3 ) );
}

const DESIGN: SceneDesign = {
	type: 'design',
	end: 'start',
	width: 10,
	height: 10,
	quad: [ 2, 2, 8, 2, 8, 8, 2, 8 ],
	mesh: FLAT_MESH,
	mask: null,
};

/**
 * A layer of one colour.
 *
 * @param name  Name.
 * @param extra Other fields.
 */
function layer( name: string, extra: Partial< Layer > = {} ): Layer {
	const image = plain( 10, 10, [ 200, 100, 50, 255 ] );

	return {
		name,
		left: 0,
		top: 0,
		right: 10,
		bottom: 10,
		imageData: { ...image, colorSpace: 'srgb' } as ImageData,
		...extra,
	};
}

/**
 * A smart object with a design.
 *
 * @param name Its name.
 * @param warp Its warp.
 */
function smartObject(
	name: string,
	warp: NonNullable< Layer[ 'placedLayer' ] >[ 'warp' ] = { style: 'none' }
): Layer {
	return layer( name, {
		placedLayer: {
			id: 'x',
			type: 'raster',
			transform: [ 1, 1, 9, 1, 9, 9, 1, 9 ],
			width: 40,
			height: 20,
			warp,
		},
	} );
}

/**
 * A document of 10 × 10 px.
 *
 * @param children Its layers, bottom first.
 */
function psd( children: Layer[] ): Psd {
	return { width: 10, height: 10, bitsPerChannel: 8, children };
}

describe( 'a mockup scene', () => {
	it( 'shows the end of the print file its smart object stands for', () => {
		expect( shownPart( DESIGN, 300, 100 ) ).toEqual( {
			x: 0,
			y: 0,
			width: 100,
			height: 100,
		} );
		expect( shownPart( { ...DESIGN, end: 'end' }, 300, 100 ).x ).toBe(
			200
		);
		expect( shownPart( { ...DESIGN, end: 'middle' }, 300, 100 ).x ).toBe(
			100
		);
	} );

	it( 'never shows more than the print file has', () => {
		expect(
			shownPart( { ...DESIGN, width: 40, height: 10 }, 100, 100 )
		).toEqual( {
			x: 0,
			y: 37.5,
			width: 100,
			height: 25,
		} );
	} );

	it( 'puts a flat smart object on its transform', () => {
		expect( placed( DESIGN, 0, 0 ) ).toEqual( [ 2, 2 ] );
		expect( placed( DESIGN, 1, 1 ) ).toEqual( [ 8, 8 ] );
		expect( placed( DESIGN, 0.5, 0.5 ) ).toEqual( [ 5, 5 ] );
	} );

	it( 'draws the design on white, inside its mask', () => {
		const atlas = plain( 4, 4, [ 0, 0, 0, 255 ] );
		const scene = {
			width: 10,
			height: 10,
			steps: [
				{
					...DESIGN,
					mask: { x: 0, y: 0, width: 4, height: 4, left: 2, top: 2 },
				},
			],
		};
		const drawn = renderScene(
			scene,
			atlas,
			plain( 20, 20, [ 10, 200, 30, 255 ] )
		);

		expect( pixel( drawn, 3, 3 ) ).toEqual( [ 10, 200, 30 ] );
		expect( pixel( drawn, 7, 7 ) ).toEqual( [ 255, 255, 255 ] );
		expect( pixel( drawn, 0, 0 ) ).toEqual( [ 255, 255, 255 ] );
	} );

	it( 'blends a layer with its strength', () => {
		const scene = {
			width: 2,
			height: 2,
			steps: [
				{
					type: 'image' as const,
					rect: { x: 0, y: 0, width: 2, height: 2 },
					left: 0,
					top: 0,
					blend: 'multiply' as const,
					opacity: 0.5,
				},
			],
		};

		expect(
			pixel(
				renderScene(
					scene,
					plain( 2, 2, [ 0, 100, 255, 255 ] ),
					plain( 1, 1, [ 0, 0, 0, 0 ] )
				),
				0,
				0
			)
		).toEqual( [ 128, 178, 255 ] );
	} );

	it( 'lays Photoshop’s Levels over what is drawn, where its mask lets it (step 85.5)', () => {
		const levels = {
			type: 'levels' as const,
			black: 23,
			white: 242,
			gamma: 1,
			low: 0,
			high: 255,
			opacity: 1,
			mask: null,
		};
		const table = levelsTable( levels );

		expect( [
			table[ 0 ],
			table[ 23 ],
			table[ 100 ],
			table[ 242 ],
			table[ 255 ],
		] ).toEqual( [ 0, 0, 90, 255, 255 ] );
		expect(
			levelsTable( { ...levels, black: 0, white: 255, gamma: 2 } )[ 64 ]
		).toBe( 128 );

		// The atlas: grey on the top row, the mask (left column only) below.
		const atlas = plain( 2, 4, [ 100, 100, 100, 255 ] );

		atlas.data.set( [ 0, 0, 0, 255, 0, 0, 0, 0 ], 2 * 2 * 4 );
		atlas.data.set( [ 0, 0, 0, 255, 0, 0, 0, 0 ], 3 * 2 * 4 );

		const image = {
			type: 'image' as const,
			rect: { x: 0, y: 0, width: 2, height: 2 },
			left: 0,
			top: 0,
			blend: 'normal' as const,
			opacity: 1,
		};
		const drawn = renderScene(
			{
				width: 2,
				height: 2,
				steps: [
					image,
					{
						...levels,
						mask: {
							x: 0,
							y: 2,
							width: 2,
							height: 2,
							left: 0,
							top: 0,
						},
					},
				],
			},
			atlas,
			plain( 1, 1, [ 0, 0, 0, 0 ] )
		);

		expect( pixel( drawn, 0, 1 ) ).toEqual( [ 90, 90, 90 ] );
		expect( pixel( drawn, 1, 1 ) ).toEqual( [ 100, 100, 100 ] );

		const half = renderScene(
			{
				width: 2,
				height: 2,
				steps: [ image, { ...levels, opacity: 0.5, mask: null } ],
			},
			atlas,
			plain( 1, 1, [ 0, 0, 0, 0 ] )
		);

		expect( pixel( half, 1, 1 ) ).toEqual( [ 95, 95, 95 ] );
	} );

	it( 'leaves out the white document where the PSD has no pixels (ADR-114)', () => {
		// A product picture covering the left half: opaque red, half-covered at its edge column.
		const atlas = plain( 4, 2, [ 0, 0, 0, 0 ] );
		atlas.data.set( [ 200, 20, 20, 255 ], 0 );
		atlas.data.set( [ 200, 20, 20, 128 ], 4 );
		const scene = {
			width: 4,
			height: 1,
			steps: [
				{
					type: 'image' as const,
					rect: { x: 0, y: 0, width: 4, height: 1 },
					left: 0,
					top: 0,
					blend: 'normal' as const,
					opacity: 1,
				},
			],
		};
		const drawn = renderScene(
			scene,
			atlas,
			plain( 1, 1, [ 0, 0, 0, 0 ] ),
			true
		);

		expect( Array.from( drawn.data.slice( 0, 4 ) ) ).toEqual( [
			200, 20, 20, 255,
		] );
		// The half-covered edge keeps its own colour, without white mixed in.
		pixel( drawn, 1, 0 ).forEach( ( value, channel ) =>
			expect(
				Math.abs( value - ( [ 200, 20, 20 ][ channel ] ?? 0 ) )
			).toBeLessThanOrEqual( 1 )
		);
		expect( drawn.data[ 7 ] ).toBe( 128 );
		expect( drawn.data[ 11 ] ).toBe( 0 );
		// Without it: the same scene on white, as before.
		expect(
			pixel(
				renderScene( scene, atlas, plain( 1, 1, [ 0, 0, 0, 0 ] ) ),
				2,
				0
			)
		).toEqual( [ 255, 255, 255 ] );
	} );
} );

describe( 'the import of a mockup PSD', () => {
	it( 'keeps the PSD’s background as its own step, left out without background (ADR-114)', () => {
		const mug = layer( 'Mug', {
			left: 2,
			top: 2,
			right: 8,
			bottom: 8,
			imageData: {
				...plain( 6, 6, [ 40, 40, 160, 255 ] ),
				colorSpace: 'srgb',
			} as ImageData,
		} );
		const { scene, atlas } = sceneFromPsd(
			psd( [
				layer( 'Baggrund', {
					imageData: {
						...plain( 10, 10, [ 255, 255, 255, 255 ] ),
						colorSpace: 'srgb',
					} as ImageData,
				} ),
				mug,
				smartObject( 'Design' ),
			] )
		);

		expect( scene.steps[ 0 ] ).toMatchObject( {
			type: 'image',
			background: true,
		} );
		expect( scene.steps[ 1 ] ).not.toHaveProperty( 'background' );

		const drawn = renderScene(
			scene,
			atlas,
			plain( 1, 1, [ 0, 0, 0, 0 ] ),
			true
		);

		expect( drawn.data[ 3 ] ).toBe( 0 );
		expect( drawn.data[ ( 5 * 10 + 5 ) * 4 + 3 ] ).toBe( 255 );
		// With the white document the background is drawn as before.
		expect(
			pixel(
				renderScene( scene, atlas, plain( 1, 1, [ 0, 0, 0, 0 ] ) ),
				0,
				0
			)
		).toEqual( [ 255, 255, 255 ] );
	} );

	it( 'keeps an unnamed bottom layer only when it is one opaque colour over the whole document', () => {
		const sheet = layer( 'Layer 1' );

		expect(
			isBackdrop(
				sheet,
				{
					left: 0,
					top: 0,
					width: 10,
					height: 10,
					data: plain( 10, 10, [ 255, 255, 255, 255 ] ).data,
				},
				10,
				10
			)
		).toBe( true );
		expect(
			isBackdrop(
				sheet,
				{
					left: 2,
					top: 0,
					width: 8,
					height: 10,
					data: plain( 8, 10, [ 255, 255, 255, 255 ] ).data,
				},
				10,
				10
			)
		).toBe( false );
	} );
	it( 'keeps the order of the layers and each design’s end of the print', () => {
		const { scene, designs, atlas } = sceneFromPsd(
			psd( [
				layer( 'Base' ),
				smartObject( 'Venstre design' ),
				layer( 'Shade', { blendMode: 'multiply', fillOpacity: 0.25 } ),
				smartObject( 'Højre design' ),
				layer( 'Glass', { blendMode: 'darker color', opacity: 0.5 } ),
			] )
		);

		expect( designs ).toEqual( [ 'Venstre design', 'Højre design' ] );
		expect(
			scene.steps.map( ( step ) =>
				step.type === 'image' ? step.blend : step.type
			)
		).toEqual( [
			'normal',
			'design',
			'multiply',
			'design',
			'darker-color',
		] );
		expect( scene.steps[ 2 ] ).toMatchObject( { opacity: 0.25 } );
		expect( scene.steps[ 4 ] ).toMatchObject( { opacity: 0.5 } );
		expect( scene.steps[ 1 ] ).toMatchObject( { width: 40, height: 20 } );
		expect( atlas.width ).toBeGreaterThan( 9 );
	} );

	it( 'clips a design to the layer below it', () => {
		const { scene } = sceneFromPsd(
			psd( [
				layer( 'Mug Shape' ),
				layer( 'Right design', {
					...smartObject( 'Right design' ),
					clipping: true,
				} ),
			] )
		);

		expect( scene.steps[ 1 ] ).toMatchObject( {
			end: 'end',
			mask: { left: 0, top: 0, width: 10, height: 10 },
		} );
	} );

	it( 'leaves hidden layers out and names what it cannot redraw', () => {
		const { scene, warnings } = sceneFromPsd(
			psd( [
				layer( 'Hidden', { hidden: true, blendMode: 'multiply' } ),
				layer( 'Glow', {
					effects: { dropShadow: [ { enabled: true } ] },
				} as Partial< Layer > ),
				smartObject( 'Design' ),
			] )
		);

		expect( scene.steps ).toHaveLength( 2 );
		expect( warnings ).toEqual( [ 'Glow' ] );
	} );

	it( 'keeps a warp’s points in their own box', () => {
		const meshPoints = FLAT_MESH.flatMap( ( value, index ) =>
			index % 2 === 0
				? [
						{
							x: 100 + value * 200,
							y: 50 + ( FLAT_MESH[ index + 1 ] as number ) * 100,
						},
					]
				: []
		);
		const { scene } = sceneFromPsd(
			psd( [
				layer( 'Base' ),
				smartObject( 'Design', {
					style: 'custom',
					customEnvelopeWarp: { meshPoints },
				} ),
			] )
		);
		const step = scene.steps[ 1 ] as SceneDesign;

		expect( step.mesh[ 0 ] ).toBe( 0 );
		expect( step.mesh[ 30 ] ).toBe( 1 );
		expect( step.quad ).toEqual( [ 1, 1, 9, 1, 9, 9, 1, 9 ] );
	} );

	it( 'refuses a PSD without a design and a warp it cannot read', () => {
		const code = ( children: Layer[] ): string | null => {
			try {
				sceneFromPsd( psd( children ) );

				return null;
			} catch ( error ) {
				return error instanceof TemplateError ? error.code : 'other';
			}
		};

		expect( code( [ layer( 'Base' ) ] ) ).toBe( 'no_design' );
		expect( code( [ smartObject( 'Design', { style: 'arc' } ) ] ) ).toBe(
			'warp'
		);
	} );

	it( 'keeps a big document small', () => {
		const big = {
			...psd( [ smartObject( 'Design' ) ] ),
			width: 4000,
			height: 3000,
		};

		expect( sceneFromPsd( big ).scene ).toMatchObject( {
			width: 2000,
			height: 1500,
		} );
	} );

	it( 'reads a 16-bit document as 8 bits (step 85.5)', () => {
		const wide = new Uint16Array( 10 * 10 * 4 ).map( ( _, at ) =>
			at % 4 === 3 ? 65535 : 200 * 256
		);
		const { scene, atlas } = sceneFromPsd( {
			...psd( [
				layer( 'Base', {
					imageData: {
						width: 10,
						height: 10,
						data: wide,
					} as unknown as ImageData,
				} ),
				smartObject( 'Design' ),
			] ),
			bitsPerChannel: 16,
		} );

		expect(
			pixel(
				renderScene( scene, atlas, plain( 1, 1, [ 0, 0, 0, 0 ] ) ),
				0,
				0
			)
		).toEqual( [ 200, 200, 200 ] );
	} );

	it( 'applies a layer’s mask (step 85.5)', () => {
		// White on the left half: only that half of the layer is drawn.
		const mask = plain( 10, 10, [ 0, 0, 0, 255 ] );

		for ( let y = 0; y < 10; y++ ) {
			for ( let x = 0; x < 5; x++ ) {
				mask.data.set( [ 255, 255, 255, 255 ], ( y * 10 + x ) * 4 );
			}
		}

		const { scene, atlas } = sceneFromPsd(
			psd( [
				layer( 'Phone', {
					mask: {
						left: 0,
						top: 0,
						right: 10,
						bottom: 10,
						defaultColor: 0,
						imageData: { ...mask, colorSpace: 'srgb' } as ImageData,
					},
				} ),
				smartObject( 'Design' ),
			] )
		);
		const drawn = renderScene(
			scene,
			atlas,
			plain( 1, 1, [ 0, 0, 0, 0 ] ),
			true
		);

		expect( drawn.data[ ( 5 * 10 + 2 ) * 4 + 3 ] ).toBe( 255 );
		expect( drawn.data[ ( 5 * 10 + 8 ) * 4 + 3 ] ).toBe( 0 );
	} );

	it( 'keeps a Levels layer in groups that pass through as a step (step 85.5)', () => {
		const channel = {
			shadowInput: 23,
			highlightInput: 242,
			shadowOutput: 0,
			highlightOutput: 255,
			midtoneInput: 1,
		};
		const plainChannel = {
			shadowInput: 0,
			highlightInput: 255,
			shadowOutput: 0,
			highlightOutput: 255,
			midtoneInput: 1,
		};
		const levels = ( extra: Partial< Layer > = {} ): Layer => ( {
			name: 'Levels 1',
			adjustment: {
				type: 'levels',
				rgb: channel,
				red: plainChannel,
				green: plainChannel,
				blue: plainChannel,
			},
			...extra,
		} );
		const group = (
			blendMode: NonNullable< Layer[ 'blendMode' ] >
		): Layer => ( {
			name: 'Group 1',
			blendMode,
			children: [
				layer( 'Phone' ),
				smartObject( 'Design' ),
				levels( { opacity: 0.5 } ),
			],
		} );

		const passing = sceneFromPsd( psd( [ group( 'pass through' ) ] ) );

		expect( passing.warnings ).toEqual( [] );
		expect( passing.scene.steps.map( ( step ) => step.type ) ).toEqual( [
			'image',
			'design',
			'levels',
		] );
		expect( passing.scene.steps[ 2 ] ).toEqual( {
			type: 'levels',
			black: 23,
			white: 242,
			gamma: 1,
			low: 0,
			high: 255,
			opacity: 0.5,
			mask: null,
		} );

		// In a group of its own, or per channel, it cannot be redrawn.
		expect( sceneFromPsd( psd( [ group( 'normal' ) ] ) ).warnings ).toEqual(
			[ 'Levels 1' ]
		);
		expect(
			levelsOf(
				levels( {
					adjustment: {
						type: 'levels',
						rgb: channel,
						red: { ...plainChannel, shadowInput: 10 },
					},
				} )
			)
		).toBeNull();
		expect( levelsOf( layer( 'Phone' ) ) ).toBeNull();
	} );

	it( 'only clips to the provider’s coloured print area (ADR-149)', () => {
		const layers = (): Layer[] => [
			layer( 'Color Fill 1', {
				imageData: undefined,
				vectorFill: {
					type: 'color',
					color: { r: 255, g: 0, b: 0 },
				},
			} as unknown as Partial< Layer > ),
			{ ...smartObject( 'Design' ), clipping: true },
		];
		const centre = ( fillsAsMasks: boolean ): number[] => {
			const { scene, atlas } = sceneFromPsd( psd( layers() ), {
				fillsAsMasks,
			} );

			return pixel(
				renderScene( scene, atlas, plain( 1, 1, [ 0, 0, 0, 0 ] ) ),
				5,
				5
			);
		};

		// Drawn, a transparent print would show the red fill.
		expect( centre( false ) ).toEqual( [ 255, 0, 0 ] );
		expect( centre( true ) ).toEqual( [ 255, 255, 255 ] );
	} );

	it( 'keeps a scene at the side asked for (step 85.5)', () => {
		const big = {
			...psd( [ smartObject( 'Design' ) ] ),
			width: 4000,
			height: 3000,
		};

		expect( sceneFromPsd( big, { maxSide: 1200 } ).scene ).toMatchObject( {
			width: 1200,
			height: 900,
		} );
		// Never past the most a shop image needs.
		expect( sceneFromPsd( big, { maxSide: 5000 } ).scene.width ).toBe(
			2000
		);
	} );
} );
