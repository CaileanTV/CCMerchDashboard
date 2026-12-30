/**
 * What the base products form takes from an Affinity document (ADR-163), in
 * the administrator's browser:
 *
 * - the `mb_*` layers of a template, as from a PSD;
 * - or a photo per colour: an artboard named after its colour, with the side
 *   when the document has several ("Navy Forside");
 * - or a mockup whose design is a placed document.
 *
 * Only what lies below the placed design is drawn: a creator's logo in the
 * document never becomes part of a base product.
 */
import type { Layer, Psd } from 'ag-psd';

import type { Pixels } from '../dashboard/sections/designer/scene';
import { AffinityFile } from './affinity';
import type { AfBoard, AfLayer, Decode } from './affinity';
import { colorOfFile, fits, targetSize } from './color-photos';
import type { PhotoSize } from './color-photos';
import { sceneFromPsd } from './psd-scene';
import type { PsdScene } from './psd-scene';
import {
	LAYERS,
	MAX_PIXELS,
	PRINT_AREA_LAYER,
	printArea,
	TemplateError,
} from './psd-template';
import type { LayerKind, PrintArea, PsdTemplate, Rgba } from './psd-template';

/** An artboard with a photo of the product in one colour. */
export interface ColorBoard {
	readonly color: string;
	/** The side in the artboard's name, or ''. */
	readonly side: string;
	readonly board: AfBoard;
	readonly photo: readonly AfLayer[];
	readonly design: AfLayer | null;
}

/** What one side gets from the artboards. */
export interface BoardPhotos {
	readonly files: readonly { readonly color: string; readonly image: Rgba }[];
	readonly area: PrintArea | null;
	/** What could not be redrawn, by artboard. */
	readonly warnings: readonly string[];
}

function checkSize( { width, height }: AfBoard ): void {
	if (
		! ( width >= 1 && height >= 1 ) ||
		width > MAX_PIXELS ||
		height > MAX_PIXELS
	) {
		throw new TemplateError( 'size' );
	}
}

/**
 * The box of a design on its board, cut to the board.
 *
 * @param quad   Its corners.
 * @param width  The board's width.
 * @param height The board's height.
 */
export function boxOf(
	quad: readonly number[],
	width: number,
	height: number
): PrintArea | null {
	const across = quad.filter( ( _, index ) => index % 2 === 0 );
	const down = quad.filter( ( _, index ) => index % 2 === 1 );
	const left = Math.max( 0, Math.round( Math.min( ...across ) ) );
	const top = Math.max( 0, Math.round( Math.min( ...down ) ) );
	const right = Math.min( width, Math.round( Math.max( ...across ) ) );
	const bottom = Math.min( height, Math.round( Math.max( ...down ) ) );

	return right > left && bottom > top
		? { x: left, y: top, width: right - left, height: bottom - top }
		: null;
}

/**
 * The template of a document's `mb_*` layers, or null when it has none.
 *
 * @param file   The document.
 * @param decode Makes a placed picture's bytes into pixels.
 */
export async function affinityTemplate(
	file: AffinityFile,
	decode: Decode
): Promise< PsdTemplate | null > {
	for ( const board of file.boards() ) {
		const named = new Map(
			LAYERS.map( ( kind ) => [
				kind,
				file.layers( board, `mb_${ kind }` ),
			] )
		);

		if (
			! [ 'background' as const, 'color' as const ].some(
				( kind ) => ( named.get( kind ) ?? [] ).length > 0
			)
		) {
			continue;
		}

		checkSize( board );

		const layers: Partial< Record< LayerKind, Rgba > > = {};

		for ( const [ kind, found ] of named ) {
			if ( found.length > 0 ) {
				layers[ kind ] = await file.draw( board, found, decode );
			}
		}

		const [ area, ...more ] = file.layers( board, PRINT_AREA_LAYER );
		let box: PrintArea | null = null;

		if ( area?.kind === 'shape' && more.length === 0 ) {
			box = boxOf(
				( await file.frame( area ) ).quad,
				board.width,
				board.height
			);
		} else if ( area !== undefined ) {
			box = printArea(
				await file.draw( board, [ area, ...more ], decode )
			);
		}

		file.forget();

		return { width: board.width, height: board.height, layers, area: box };
	}

	return null;
}

/**
 * The artboards with a photo per colour. An artboard without a photo, such as
 * one with the print file, is left out.
 *
 * @param file The document.
 */
export function colorBoards( file: AffinityFile ): ColorBoard[] {
	return file
		.boards()
		.filter( ( board ) => board.artboard && board.name.trim() !== '' )
		.flatMap( ( board ) => {
			const layers = file.layers( board );
			const at = layers.findIndex(
				( layer ) => layer.kind === 'document'
			);
			const photo = ( at < 0 ? layers : layers.slice( 0, at ) ).filter(
				( layer ) => layer.kind === 'pixels' || layer.kind === 'image'
			);

			if ( photo.length === 0 ) {
				return [];
			}

			const name = board.name.normalize( 'NFC' ).trim();
			const color = colorOfFile( name );

			return [
				{
					color,
					side: name.slice( color.length ).trim(),
					board,
					photo,
					design: layers[ at ] ?? null,
				},
			];
		} );
}

/**
 * The sides the artboards show, in the document's order, each once.
 *
 * @param boards The artboards.
 */
export function sidesOf( boards: readonly ColorBoard[] ): string[] {
	const sides = new Map< string, string >();

	for ( const { side } of boards ) {
		if ( ! sides.has( side.toLowerCase() ) ) {
			sides.set( side.toLowerCase(), side );
		}
	}

	return [ ...sides.values() ];
}

/**
 * The photos of one side and the print area its design has. The first artboard
 * of a colour is used. Artboards may be a few pixels off each other: their
 * photos are centred on the side's size, and the print area moves with them.
 *
 * @param file     The document.
 * @param boards   The side's artboards.
 * @param stored   The size of the side's stored template, or null.
 * @param decode   Makes a placed picture's bytes into pixels.
 * @param progress Told how many are done.
 */
export async function boardPhotos(
	file: AffinityFile,
	boards: readonly ColorBoard[],
	stored: PhotoSize | null,
	decode: Decode,
	progress: ( done: number, all: number ) => void = () => undefined
): Promise< BoardPhotos > {
	const files: { color: string; image: Rgba }[] = [];
	const warnings: string[] = [];
	const seen = new Set< string >();
	const target = targetSize(
		boards
			.filter(
				( { color }, index ) =>
					boards.findIndex(
						( one ) =>
							one.color.toLowerCase() === color.toLowerCase()
					) === index
			)
			.map( ( { board } ) => board ),
		stored
	);
	let area: PrintArea | null = null;

	for ( const [
		index,
		{ color, board, photo, design },
	] of boards.entries() ) {
		progress( index, boards.length );

		if ( seen.has( color.toLowerCase() ) ) {
			continue;
		}

		checkSize( board );
		seen.add( color.toLowerCase() );

		if ( photo.some( ( layer ) => layer.loss ) ) {
			warnings.push( color );
		}

		files.push( { color, image: await file.draw( board, photo, decode ) } );
		file.forget();

		if (
			area === null &&
			design !== null &&
			target !== null &&
			fits( board, target )
		) {
			const { quad } = await file.frame( design );
			const across = Math.round( ( target.width - board.width ) / 2 );
			const down = Math.round( ( target.height - board.height ) / 2 );

			area = boxOf(
				quad.map(
					( value, at ) => value + ( at % 2 === 0 ? across : down )
				),
				target.width,
				target.height
			);
		}
	}

	return { files, area, warnings };
}

/**
 * A mockup whose design is a placed document: those with "design" in their
 * name, or all when none has it. A document with an artboard per colour is no
 * such mockup, as the scene is the same for every colour.
 *
 * @param file   The document.
 * @param decode Makes a placed picture's bytes into pixels.
 */
export async function affinityScene(
	file: AffinityFile,
	decode: Decode
): Promise< PsdScene > {
	const boards = file.boards();
	const [ board ] = boards;

	if ( board === undefined ) {
		throw new TemplateError( 'af_unreadable' );
	}

	if ( boards.length > 1 ) {
		throw new TemplateError( 'af_boards' );
	}

	checkSize( board );

	const layers = file.layers( board );
	const placed = layers.filter( ( layer ) => layer.kind === 'document' );
	const named = placed.filter( ( layer ) => /design/i.test( layer.name ) );
	const designs = new Set( named.length > 0 ? named : placed );
	const warnings = new Set< string >();
	const children: Layer[] = [];

	if ( designs.size === 0 ) {
		throw new TemplateError( 'af_no_design' );
	}

	for ( const layer of layers ) {
		if (
			layer.loss ||
			( designs.has( layer ) && layer.masks.length > 0 )
		) {
			warnings.add( layer.name );
		}

		if ( designs.has( layer ) ) {
			const { quad, width, height } = await file.frame( layer );

			children.push( {
				name: /design/i.test( layer.name )
					? layer.name
					: `Design ${ layer.name }`.trim(),
				placedLayer: {
					id: '',
					type: 'raster',
					transform: [ ...quad ],
					width,
					height,
				},
			} );
		} else if ( layer.kind === 'pixels' || layer.kind === 'image' ) {
			const image: Pixels = await file.draw( board, [ layer ], decode );

			children.push( {
				name: layer.name,
				left: 0,
				top: 0,
				imageData: {
					width: image.width,
					height: image.height,
					data: image.data as Uint8ClampedArray< ArrayBuffer >,
				},
			} );
		} else {
			warnings.add( layer.name );
		}
	}

	file.forget();

	const psd: Psd = { width: board.width, height: board.height, children };
	const scene = sceneFromPsd( psd );

	return {
		...scene,
		warnings: [ ...warnings, ...scene.warnings ].filter(
			( name ) => name !== ''
		),
	};
}
