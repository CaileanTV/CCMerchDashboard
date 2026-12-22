/**
 * Tests for the editor of a phone model's shape (phase 84, ADR-146).
 */
import { describe, expect, it } from '@jest/globals';

import {
	boxOf,
	drawingOf,
	movedDrawing,
	plainDrawing,
	roundedRect,
	shapeOf,
	type Model,
} from '../model-shapes';

const MODEL: Model = {
	size: 'iPhone 15 Pro',
	width_mm: 70,
	height_mm: 150,
	shape: null,
};

describe( 'shapes as rounded rectangles', () => {
	it( 'draws a rounded rectangle as shares of the print area', () => {
		const points = roundedRect(
			{ x: 7, y: 15, w: 56, h: 120, r: 0 },
			70,
			150
		);

		expect( points ).toEqual( [
			[ 0.9, 0.1 ],
			[ 0.9, 0.9 ],
			[ 0.1, 0.9 ],
			[ 0.1, 0.1 ],
		] );
	} );

	it( 'reads a stored shape back as the nearest rounded rectangles', () => {
		const box = { x: 7, y: 15, w: 56, h: 120, r: 8 };
		const read = boxOf( roundedRect( box, 70, 150 ), 70, 150 );

		expect( read.x ).toBeCloseTo( 7, 0 );
		expect( read.w ).toBeCloseTo( 56, 0 );
		expect( read.r ).toBeGreaterThan( 6 );
		expect( read.r ).toBeLessThan( 10 );
	} );

	it( 'keeps holes and the safe distance through a round trip', () => {
		const drawing = {
			...plainDrawing( 70, 150 ),
			holes: [ { x: 5, y: 5, w: 30, h: 30, r: 6 } ],
			safe: 4,
		};
		const shape = shapeOf( drawing, 70, 150 );
		const back = drawingOf(
			{ ...shape, source: 'manual', approved: true },
			70,
			150
		);

		expect( shape.holes ).toHaveLength( 1 );
		expect( shape.safe ).toBe( 4 );
		expect( back.holes[ 0 ]?.w ).toBeCloseTo( 30, 0 );
		expect( drawingOf( null, 70, 150 ) ).toEqual( plainDrawing( 70, 150 ) );
	} );

	it( "moves another model's drawing onto a larger model", () => {
		const other: Model = {
			...MODEL,
			size: 'iPhone 15 Pro Max',
			width_mm: 77,
			height_mm: 160,
		};
		const drawing = {
			...plainDrawing( 70, 150 ),
			holes: [
				{ x: 5, y: 5, w: 20, h: 20, r: 4 },
				{ x: 50, y: 5, w: 10, h: 10, r: 5 },
			],
		};
		const moved = movedDrawing( drawing, MODEL, other );

		expect( moved.outline.w ).toBeCloseTo( 77, 1 );
		expect( moved.outline.h ).toBeCloseTo( 160, 1 );
		expect( moved.holes[ 0 ]?.x ).toBe( 5 );
		expect( moved.holes[ 1 ]?.x ).toBe( 57 );
	} );
} );
