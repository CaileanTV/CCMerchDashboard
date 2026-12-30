/**
 * Reads an Affinity document (.af) in the administrator's browser (ADR-163).
 * The format is not published; this follows what the owner's own files hold,
 * and refuses what it does not know. The file is never uploaded.
 *
 * - The container is a list of inner files behind a chain of tables, one per
 *   save; the header names the newest. Only the parts that are used are read,
 *   so a file of several hundred MB costs little memory.
 * - `doc.dat` is a tree of tagged fields whose names are stored backwards.
 *   Reading stops after the document's layers; what follows is the editor's.
 * - A painted layer is a grid of 256 × 256 tiles per channel; a placed image
 *   is the whole PNG or JPEG; a placed document is an .af of its own.
 */
import { decompress } from 'fzstd';

import type { Pixels } from '../dashboard/sections/designer/scene';
import { TemplateError } from './psd-template';

/** The first bytes of an Affinity file. */
const MAGIC = [ 0x00, 0xff, 0x4b, 0x41 ];

/** A tile's side. */
const TILE = 256;

/** A document tree larger than this is refused. */
const MAX_TREE = 268435456;

/** Bytes of the value types with a fixed length. */
const FIXED: Readonly< Record< number, number > > = {
	0x01: 1,
	0x02: 2,
	0x03: 4,
	0x04: 8,
	0x05: 8,
	0x07: 4,
	0x08: 8,
	0x09: 4,
	0x0a: 8,
	0x17: 16,
	0x21: 16,
	0x24: 16,
	0x26: 32,
	0x28: 48,
	0x29: 1,
	0x2a: 4,
	0x2f: 4,
	0x34: 4,
	0x38: 4,
	0x44: 16,
	0x48: 20,
};

/** x' = a·x + b·y + tx, y' = c·x + d·y + ty. */
export type Matrix = readonly [
	number,
	number,
	number,
	number,
	number,
	number,
];

const IDENTITY: Matrix = [ 1, 0, 0, 0, 1, 0 ];

type Value =
	| null
	| number
	| string
	| Uint8Array
	| readonly number[]
	| readonly Value[]
	| AfNode;

/** An object of the document's tree. */
export interface AfNode {
	/** Its class first, then the classes it extends when the file says so. */
	readonly classes: string[];
	readonly fields: Map< string, Value >;
}

interface InnerFile {
	readonly offset: number;
	readonly size: number;
	readonly stored: number;
	readonly packing: number;
}

/** A picture's bytes made into pixels: the browser's work, given by the caller. */
export type Decode = ( bytes: Uint8Array ) => Promise< Pixels >;

/** One layer of a board, bottom first. */
export interface AfLayer {
	readonly kind: 'pixels' | 'image' | 'document' | 'shape' | 'other';
	readonly name: string;
	/** With the opacity of its groups. */
	readonly opacity: number;
	/** From the layer's own pixels to the board's. */
	readonly matrix: Matrix;
	/** Its masks and its groups', with their matrix to the board. */
	readonly masks: readonly {
		readonly node: AfNode;
		readonly matrix: Matrix;
	}[];
	/** Whether something about it cannot be redrawn. */
	readonly loss: boolean;
	readonly node: AfNode;
}

/** An artboard, or the whole document when it has none. */
export interface AfBoard {
	readonly name: string;
	readonly width: number;
	readonly height: number;
	readonly artboard: boolean;
	readonly nodes: readonly AfNode[];
	/** From the document to the board. */
	readonly matrix: Matrix;
}

function unreadable(): TemplateError {
	return new TemplateError( 'af_unreadable' );
}

/**
 * The first matrix after the second.
 *
 * @param outer Applied last.
 * @param inner Applied first.
 */
export function multiply( outer: Matrix, inner: Matrix ): Matrix {
	return [
		outer[ 0 ] * inner[ 0 ] + outer[ 1 ] * inner[ 3 ],
		outer[ 0 ] * inner[ 1 ] + outer[ 1 ] * inner[ 4 ],
		outer[ 0 ] * inner[ 2 ] + outer[ 1 ] * inner[ 5 ] + outer[ 2 ],
		outer[ 3 ] * inner[ 0 ] + outer[ 4 ] * inner[ 3 ],
		outer[ 3 ] * inner[ 1 ] + outer[ 4 ] * inner[ 4 ],
		outer[ 3 ] * inner[ 2 ] + outer[ 4 ] * inner[ 5 ] + outer[ 5 ],
	];
}

function inverse( m: Matrix ): Matrix {
	const det = m[ 0 ] * m[ 4 ] - m[ 1 ] * m[ 3 ];

	if ( Math.abs( det ) < 1e-12 ) {
		throw unreadable();
	}

	const a = m[ 4 ] / det;
	const b = -m[ 1 ] / det;
	const c = -m[ 3 ] / det;
	const d = m[ 0 ] / det;

	return [
		a,
		b,
		-( a * m[ 2 ] + b * m[ 5 ] ),
		c,
		d,
		-( c * m[ 2 ] + d * m[ 5 ] ),
	];
}

function isNode( value: Value | undefined ): value is AfNode {
	return (
		typeof value === 'object' &&
		value !== null &&
		'fields' in value &&
		'classes' in value
	);
}

function nodeOf( node: AfNode, name: string ): AfNode | null {
	const value = node.fields.get( name );

	return isNode( value ) ? value : null;
}

function nodesOf( node: AfNode, name: string ): AfNode[] {
	const value = node.fields.get( name );

	return Array.isArray( value )
		? ( value as readonly Value[] ).filter( isNode )
		: [];
}

function numberOf( node: AfNode, name: string, fallback: number ): number {
	const value = node.fields.get( name );

	return typeof value === 'number' ? value : fallback;
}

function textOf( node: AfNode, name: string ): string {
	const value = node.fields.get( name );

	return typeof value === 'string' ? value : '';
}

function numbersOf(
	node: AfNode,
	name: string,
	length: number
): number[] | null {
	const value = node.fields.get( name );

	return Array.isArray( value ) &&
		value.length === length &&
		value.every( ( item ) => Number.isFinite( item ) )
		? ( value as number[] )
		: null;
}

function matrixOf( node: AfNode ): Matrix {
	return (
		( numbersOf( node, 'Xfrm', 6 ) as unknown as Matrix | null ) ?? IDENTITY
	);
}

/**
 * Reads the tagged tree of `doc.dat`.
 */
class TreeReader {
	private at = 16;

	private readonly view: DataView;

	private readonly objects = new Map< number, AfNode >();

	private readonly text = new TextDecoder();

	public constructor( private readonly bytes: Uint8Array ) {
		this.view = new DataView(
			bytes.buffer,
			bytes.byteOffset,
			bytes.byteLength
		);
	}

	/**
	 * The document: the fields after it are the editor's own.
	 */
	public document(): AfNode {
		for (;;) {
			const type = this.byte();

			if ( type === 0 ) {
				throw unreadable();
			}

			const name = this.tag();
			const value = this.value( type );

			if ( name === 'DocR' && isNode( value ) ) {
				return value;
			}
		}
	}

	private take( length: number ): number {
		const from = this.at;

		if ( length < 0 || from + length > this.bytes.length ) {
			throw unreadable();
		}

		this.at += length;

		return from;
	}

	private byte(): number {
		return this.view.getUint8( this.take( 1 ) );
	}

	private count(): number {
		return this.view.getUint32( this.take( 4 ), true );
	}

	/** A name, stored backwards. */
	private tag(): string {
		const from = this.take( 4 );

		return String.fromCharCode(
			this.view.getUint8( from + 3 ),
			this.view.getUint8( from + 2 ),
			this.view.getUint8( from + 1 ),
			this.view.getUint8( from )
		);
	}

	private string(): string {
		const length = this.count();
		const from = this.take( length );

		return this.text.decode( this.bytes.subarray( from, from + length ) );
	}

	private fields( node: AfNode ): AfNode {
		for (;;) {
			const type = this.byte();

			if ( type === 0 ) {
				return node;
			}

			const name = this.tag();

			node.fields.set( name, this.value( type ) );
		}
	}

	private object(): Value {
		const state = this.byte();

		if ( state === 0 ) {
			return null;
		}

		const id = this.count();

		if ( state === 2 ) {
			return this.objects.get( id ) ?? null;
		}

		if ( state !== 1 ) {
			throw unreadable();
		}

		const node: AfNode = { classes: [], fields: new Map() };

		this.objects.set( id, node );

		// 0: a class seen for the first time, with its own fields; 1: a known one, which ends the list; 2: no more.
		for ( let next = this.byte(); next !== 2; next = this.byte() ) {
			if ( next > 1 ) {
				throw unreadable();
			}

			node.classes.push( this.tag() );

			if ( next === 1 ) {
				break;
			}

			this.take( 2 );
			this.fields( node );
		}

		return this.fields( node );
	}

	private value( type: number ): Value {
		if ( type >= 0x80 ) {
			return this.list( type - 0x80 );
		}

		switch ( type ) {
			case 0x31:
				return this.object();
			case 0x32: {
				if ( this.byte() === 0 ) {
					return null;
				}

				const name = this.tag();

				this.take( 2 );

				return this.fields( { classes: [ name ], fields: new Map() } );
			}
			case 0x33:
				this.take( 4 );

				return this.string();
			case 0x2b:
				return this.string();
			case 0x2c: {
				const short = this.view.getUint16( this.take( 2 ), true );
				const from = this.take( short );

				return this.bytes.subarray( from, from + short );
			}
			case 0x2d: {
				const long = this.count();
				const from = this.take( long );

				return this.bytes.subarray( from, from + long );
			}
		}

		const length = FIXED[ type ];

		if ( length === undefined ) {
			throw unreadable();
		}

		const from = this.take( length );
		const each = (
			size: number,
			read: ( at: number ) => number
		): number[] =>
			Array.from( { length: length / size }, ( _, index ) =>
				read( from + index * size )
			);

		switch ( type ) {
			case 0x01:
			case 0x29:
				return this.view.getUint8( from );
			case 0x02:
			case 0x2a:
				return this.view.getUint16( from, true );
			case 0x03:
				return this.view.getUint32( from, true );
			case 0x07:
				return this.view.getInt32( from, true );
			case 0x09:
				return this.view.getFloat32( from, true );
			case 0x0a:
				return this.view.getFloat64( from, true );
			case 0x17:
				return each( 4, ( at ) => this.view.getInt32( at, true ) );
			case 0x24:
			case 0x26:
			case 0x28:
				return each( 8, ( at ) => this.view.getFloat64( at, true ) );
			default:
				return this.bytes.subarray( from, from + length );
		}
	}

	private list( type: number ): Value {
		const first = this.count();

		if ( type === 0x01 ) {
			const from = this.take( first );

			return this.bytes.subarray( from, from + first );
		}

		// Texts name the length of them all first, then how many.
		if ( type === 0x2b ) {
			return this.many( this.count(), () => this.string() );
		}

		if ( type === 0x2a ) {
			this.take( 2 );

			return this.many( first, () =>
				this.view.getUint16( this.take( 2 ), true )
			);
		}

		if ( type === 0x32 ) {
			const name = this.tag();

			this.take( 2 );

			return this.many( first, () =>
				this.byte() === 0
					? null
					: this.fields( { classes: [ name ], fields: new Map() } )
			);
		}

		return this.many( first, () => this.value( type ) );
	}

	private many( count: number, read: () => Value ): Value[] {
		// Every item takes at least a byte: a wrong count is not looped over.
		if ( count > this.bytes.length - this.at ) {
			throw unreadable();
		}

		return Array.from( { length: count }, read );
	}
}

/** The fields a layer may have and still be drawn as it looks. */
const PLAIN_FIELDS = new Set(
	[
		'ShpB|Shpe|TrCn|TrAn|TrFP|TrFV|Xfrm|SrBx|SrPB|PasT|Desc',
		'TagC|Visi|Opac|FOpc|FiEf|Edtb|MEtb|XCfg|ExIn|ExFn|Data',
		'AncD|GooP|deco|Frst|Scnd|TWSt|TWBo|CLiT|avin|Chld|AdCh',
		'BFCr|BFFl|LICr|LILn|LIFl|IsVF|Ctrl|Anch|ClrF|OCRc|DfId',
		'DrwO|CnOf|CnML|CnJn|CnCp|CnFm|CnCl|ComO|Opts|phrp|Bitm',
		'BitR|BitI|CMsk|ProT|Unpr|WRot|Lati|Long|Roll|FOV |Psp*',
		'ExtE|IRDS|IRFN|Flsz|MfTm|FTyN|RPth|Stat|FTyp|IPlc|AlUp',
		'XmpC|AltL|ExtL|SIdx|IsMs|AIdx|ODPI|OHDP|FCac|FPro|RDPI',
		'ExtT|ResT|StkU|uPro|StAu|ClFm|ICCP|FWrO|DTWa',
	]
		.join( '|' )
		.split( '|' )
);

/**
 * Whether a layer has an effect that is on, or a field this reader has not
 * met, such as a blend mode.
 *
 * @param node The layer.
 */
function hasLoss( node: AfNode ): boolean {
	return (
		nodesOf( node, 'FiEf' ).some(
			( effect ) => numberOf( effect, 'Enab', 1 ) === 1
		) ||
		[ ...node.fields.keys() ].some( ( name ) => ! PLAIN_FIELDS.has( name ) )
	);
}

const KINDS: Readonly< Record< string, AfLayer[ 'kind' ] > > = {
	Rstr: 'pixels',
	ImgN: 'image',
	EmbN: 'document',
	ShpN: 'shape',
};

/** A point's colour: writes red, green, blue and alpha (0–255). */
type Sampler = ( x: number, y: number, into: Float64Array ) => void;

/**
 * An open Affinity file.
 */
export class AffinityFile {
	private readonly tiles = new Map< string, Uint8Array >();

	private constructor(
		private readonly source: Blob,
		private readonly files: ReadonlyMap< string, InnerFile >,
		private readonly root: AfNode
	) {}

	/**
	 * Opens a file.
	 *
	 * @param source The file, or the part of one that holds a placed document.
	 */
	public static async open( source: Blob ): Promise< AffinityFile > {
		const files = await AffinityFile.table( source );
		const entry = files.get( 'doc.dat' );

		if ( entry === undefined || entry.size > MAX_TREE ) {
			throw unreadable();
		}

		return new AffinityFile(
			source,
			files,
			new TreeReader(
				await AffinityFile.inner( source, entry )
			).document()
		);
	}

	/**
	 * The inner files by name, after every save.
	 *
	 * @param source The file.
	 */
	private static async table(
		source: Blob
	): Promise< Map< string, InnerFile > > {
		const part = async ( from: number, length: number ) =>
			new DataView(
				await source
					.slice( from, Math.min( source.size, from + length ) )
					.arrayBuffer()
			);
		const large = ( view: DataView, at: number ) =>
			Number( view.getBigUint64( at, true ) );
		const word = ( view: DataView, at: number ) =>
			String.fromCharCode(
				...Array.from( { length: 4 }, ( _, index ) =>
					view.getUint8( at + index )
				)
			);

		try {
			const head = await part( 0, 32 );

			if (
				MAGIC.some(
					( value, index ) => head.getUint8( index ) !== value
				) ||
				word( head, 12 ) !== '#Inf'
			) {
				throw unreadable();
			}

			// The newest table names the one before it: they are read oldest first.
			const chain: number[] = [];

			for ( let at = large( head, 16 ); at > 0; ) {
				if ( chain.includes( at ) || chain.length > 10000 ) {
					throw unreadable();
				}

				const start = await part( at, 12 );

				if ( word( start, 0 ) !== '#FT4' ) {
					throw unreadable();
				}

				chain.unshift( at );
				at = large( start, 4 );
			}

			const names = new Map< number, string >();
			const found = new Map< number, InnerFile >();

			for ( const from of chain ) {
				const count = ( await part( from + 44, 4 ) ).getUint32(
					0,
					true
				);
				const view = await part( from + 59, count * 128 + 64 );
				let at = 0;

				for ( let index = 0; index < count; index++ ) {
					const id = view.getUint32( at, true );
					const state = view.getUint8( at + 4 );

					at += 5;

					if ( state === 2 ) {
						found.delete( id );
						continue;
					}

					if ( state > 1 ) {
						throw unreadable();
					}

					found.set( id, {
						offset: large( view, at ),
						size: large( view, at + 8 ),
						stored: large( view, at + 16 ),
						packing: view.getUint8( at + 28 ),
					} );
					at += 37;

					if ( state === 0 ) {
						const length = view.getUint16( at, true );

						names.set(
							id,
							new TextDecoder().decode(
								new Uint8Array( view.buffer, at + 2, length )
							)
						);
						at += 2 + length;
					} else if ( ! names.has( id ) ) {
						names.set( id, 'doc.dat' );
					}
				}
			}

			return new Map(
				[ ...found ].map( ( [ id, entry ] ) => [
					names.get( id ) ?? '',
					entry,
				] )
			);
		} catch ( error ) {
			throw error instanceof TemplateError ? error : unreadable();
		}
	}

	/**
	 * An inner file, unpacked.
	 *
	 * @param source The file.
	 * @param entry  Where it is.
	 */
	private static async inner(
		source: Blob,
		entry: InnerFile
	): Promise< Uint8Array > {
		// "#Fil" stands before it.
		const from = entry.offset + 4;
		const stored = new Uint8Array(
			await source.slice( from, from + entry.stored ).arrayBuffer()
		);
		const packing = entry.packing % 0x40;
		let bytes: Uint8Array = stored;

		if (
			stored.length !== entry.stored ||
			( packing !== 0 && packing !== 2 )
		) {
			throw unreadable();
		}

		if ( packing === 2 ) {
			try {
				bytes = decompress( stored );
			} catch {
				throw unreadable();
			}
		}

		if ( bytes.length !== entry.size ) {
			throw unreadable();
		}

		// Each byte is stored as its difference from the one before.
		if ( entry.packing >= 0x40 ) {
			for ( let index = 1; index < bytes.length; index++ ) {
				bytes[ index ] =
					( bytes[ index ] as number ) +
					( bytes[ index - 1 ] as number );
			}
		}

		return bytes;
	}

	/**
	 * The size of the document in px.
	 */
	public get size(): { readonly width: number; readonly height: number } {
		const [ width = 0, height = 0 ] =
			numbersOf( this.root, 'DfSz', 2 ) ?? [];

		return { width, height };
	}

	/**
	 * The visible artboards, or the document itself when it has none.
	 */
	public boards(): AfBoard[] {
		const boards: AfBoard[] = [];
		const pages = nodesOf( this.root, 'Chld' );
		const visit = ( nodes: readonly AfNode[], matrix: Matrix ): void => {
			for ( const node of nodes ) {
				if ( numberOf( node, 'Visi', 1 ) === 0 ) {
					continue;
				}

				const own = multiply( matrix, matrixOf( node ) );
				const box = numbersOf( node, 'ShpB', 4 );

				if (
					node.classes[ 0 ] === 'ShpN' &&
					nodeOf( node, 'phrp' ) !== null &&
					box !== null
				) {
					const [ left = 0, top = 0, right = 0, bottom = 0 ] = box;

					boards.push( {
						name: textOf( node, 'Desc' ),
						width: Math.round( right - left ),
						height: Math.round( bottom - top ),
						artboard: true,
						nodes: nodesOf( node, 'Chld' ),
						matrix: [ 1, 0, -left, 0, 1, -top ],
					} );
				} else if ( node.classes[ 0 ] === 'Grup' ) {
					visit( nodesOf( node, 'Chld' ), own );
				}
			}
		};

		pages.forEach( ( page ) =>
			visit( nodesOf( page, 'Chld' ), matrixOf( page ) )
		);

		if ( boards.length > 0 ) {
			return boards;
		}

		const { width, height } = this.size;
		const [ page ] = pages;

		return page === undefined
			? []
			: [
					{
						name: '',
						width: Math.round( width ),
						height: Math.round( height ),
						artboard: false,
						nodes: nodesOf( page, 'Chld' ),
						matrix: matrixOf( page ),
					},
				];
	}

	/**
	 * The visible layers of a board, bottom first.
	 *
	 * @param board The board.
	 * @param named Only what lies in the layer or group of this name (any case), also when hidden.
	 */
	public layers( board: AfBoard, named?: string ): AfLayer[] {
		const found: AfLayer[] = [];
		const visit = (
			nodes: readonly AfNode[],
			matrix: Matrix,
			opacity: number,
			masks: AfLayer[ 'masks' ],
			inside: boolean
		): void => {
			for ( const node of nodes ) {
				const name = textOf( node, 'Desc' );
				const wanted =
					inside ||
					name.trim().toLowerCase() === named?.toLowerCase();

				// A layer asked for by name counts though it is hidden.
				if (
					numberOf( node, 'Visi', 1 ) === 0 &&
					( named === undefined || inside )
				) {
					continue;
				}

				const own = multiply( matrix, matrixOf( node ) );
				const share =
					opacity *
					numberOf( node, 'Opac', 1 ) *
					numberOf( node, 'FOpc', 1 );
				const added = nodesOf( node, 'AdCh' ).filter(
					( child ) => numberOf( child, 'Visi', 1 ) !== 0
				);
				const cut = added.filter(
					( child ) => child.classes[ 0 ] === 'MRst'
				);
				const all = [
					...masks,
					...cut.map( ( child ) => ( {
						node: child,
						matrix: multiply( own, matrixOf( child ) ),
					} ) ),
				];
				const loss = hasLoss( node ) || cut.length < added.length;
				const children = nodesOf( node, 'Chld' );

				if ( node.classes[ 0 ] === 'Grup' ) {
					if ( wanted && loss ) {
						found.push( {
							kind: 'other',
							name,
							opacity: share,
							matrix: own,
							masks: all,
							loss,
							node,
						} );
					}

					visit( children, own, share, all, wanted );
					continue;
				}

				if ( wanted ) {
					found.push( {
						kind: KINDS[ node.classes[ 0 ] ?? '' ] ?? 'other',
						name,
						opacity: share,
						matrix: own,
						masks: all,
						// Layers inside a layer are cut to it, which is not redrawn.
						loss: loss || children.length > 0,
						node,
					} );
				} else {
					visit( children, own, share, all, false );
				}
			}
		};

		visit( board.nodes, board.matrix, 1, [], named === undefined );

		return found;
	}

	/**
	 * The corners of a placed document or a shape on the board: top left, top
	 * right, bottom right, bottom left; and its own size.
	 *
	 * @param layer The layer.
	 */
	public async frame( layer: AfLayer ): Promise< {
		readonly quad: readonly number[];
		readonly width: number;
		readonly height: number;
	} > {
		let box: readonly number[];

		if ( layer.kind === 'document' ) {
			const place = this.placed( layer.node );
			const entry = this.files.get( place );

			if ( entry === undefined ) {
				throw new TemplateError( 'af_layer', layer.name );
			}

			// Its bytes: "#Fil", eight of its own, then an .af. The middle of the page is its origin.
			const from = entry.offset + 12;
			const { width, height } = (
				await AffinityFile.open(
					this.source.slice( from, from + entry.stored - 8 )
				)
			).size;

			box = [ -width / 2, -height / 2, width / 2, height / 2 ];
		} else {
			box = numbersOf( layer.node, 'ShpB', 4 ) ?? [];
		}

		const [ left = 0, top = 0, right = 0, bottom = 0 ] = box;

		if ( ! ( right > left && bottom > top ) ) {
			throw new TemplateError( 'af_layer', layer.name );
		}

		const m = layer.matrix;

		return {
			quad: [
				[ left, top ],
				[ right, top ],
				[ right, bottom ],
				[ left, bottom ],
			].flatMap( ( [ x = 0, y = 0 ] ) => [
				m[ 0 ] * x + m[ 1 ] * y + m[ 2 ],
				m[ 3 ] * x + m[ 4 ] * y + m[ 5 ],
			] ),
			width: right - left,
			height: bottom - top,
		};
	}

	/**
	 * Draws layers on a transparent picture of the board, in a normal blend.
	 *
	 * @param board  The board.
	 * @param layers The layers, bottom first.
	 * @param decode Makes a placed picture's bytes into pixels.
	 */
	public async draw(
		board: AfBoard,
		layers: readonly AfLayer[],
		decode: Decode
	): Promise< Pixels > {
		const { width, height } = board;
		const data = new Uint8ClampedArray( width * height * 4 );
		const color = new Float64Array( 4 );
		const cover = new Float64Array( 4 );

		for ( const layer of layers ) {
			if ( layer.opacity <= 0 ) {
				continue;
			}

			const paint = resampled(
				await this.sampler( layer, board, decode ),
				layer.matrix
			);
			const masks: Sampler[] = [];

			for ( const mask of layer.masks ) {
				masks.push(
					resampled(
						await this.channels( mask.node, mask.matrix, board, 1 ),
						mask.matrix
					)
				);
			}

			for ( let y = 0; y < height; y++ ) {
				for ( let x = 0; x < width; x++ ) {
					paint( x, y, color );

					let top =
						( ( color[ 3 ] as number ) / 255 ) * layer.opacity;

					for ( const mask of masks ) {
						if ( top === 0 ) {
							break;
						}

						mask( x, y, cover );
						top *= ( cover[ 0 ] as number ) / 255;
					}

					if ( top === 0 ) {
						continue;
					}

					const at = ( y * width + x ) * 4;
					const below = ( data[ at + 3 ] as number ) / 255;
					const alpha = top + below * ( 1 - top );

					for ( let channel = 0; channel < 3; channel++ ) {
						data[ at + channel ] =
							( ( color[ channel ] as number ) * top +
								( data[ at + channel ] as number ) *
									below *
									( 1 - top ) ) /
							alpha;
					}

					data[ at + 3 ] = alpha * 255;
				}
			}
		}

		return { width, height, data };
	}

	private async sampler(
		layer: AfLayer,
		board: AfBoard,
		decode: Decode
	): Promise< Sampler > {
		if ( layer.kind === 'pixels' ) {
			return this.channels( layer.node, layer.matrix, board, 4 );
		}

		const bitmap = nodeOf( layer.node, 'Bitm' );
		const entry =
			layer.kind === 'image' && bitmap !== null
				? this.files.get( textOf( bitmap, 'Bckg' ) )
				: undefined;

		if ( entry === undefined ) {
			throw new TemplateError( 'af_layer', layer.name );
		}

		const { width, height, data } = await decode(
			picture(
				await AffinityFile.inner( this.source, entry ),
				layer.name
			)
		);

		return ( x, y, into ) => {
			const inside = x >= 0 && y >= 0 && x < width && y < height;
			const at = ( y * width + x ) * 4;

			for ( let channel = 0; channel < 4; channel++ ) {
				into[ channel ] = inside
					? ( data[ at + channel ] as number )
					: 0;
			}
		};
	}

	/**
	 * The channels of a painted layer or a mask, with the tiles a board needs.
	 *
	 * @param node   The layer or mask.
	 * @param matrix From its pixels to the board.
	 * @param board  The board.
	 * @param wanted How many channels: 4 for colour with alpha, 1 for a mask.
	 */
	private async channels(
		node: AfNode,
		matrix: Matrix,
		board: AfBoard,
		wanted: 1 | 4
	): Promise< Sampler > {
		const bitmap = nodeOf( node, 'Bitm' );

		// 0 is RGB with alpha and 6 a mask, both with 8 bits.
		if (
			bitmap === null ||
			numberOf( bitmap, 'Frmt', -1 ) !== ( wanted === 4 ? 0 : 6 )
		) {
			throw new TemplateError( 'af_depth', textOf( node, 'Desc' ) );
		}

		const back = inverse( matrix );
		const corners = [
			[ 0, 0 ],
			[ board.width, 0 ],
			[ 0, board.height ],
			[ board.width, board.height ],
		].map( ( [ x = 0, y = 0 ] ) => [
			back[ 0 ] * x + back[ 1 ] * y + back[ 2 ],
			back[ 3 ] * x + back[ 4 ] * y + back[ 5 ],
		] );
		const across = corners.map( ( corner ) => corner[ 0 ] ?? 0 );
		const down = corners.map( ( corner ) => corner[ 1 ] ?? 0 );
		const first = {
			x: Math.floor( Math.min( ...across ) / TILE ) - 1,
			y: Math.floor( Math.min( ...down ) / TILE ) - 1,
		};
		const last = {
			x: Math.floor( Math.max( ...across ) / TILE ) + 1,
			y: Math.floor( Math.max( ...down ) / TILE ) + 1,
		};
		const grids: {
			readonly columns: number;
			readonly states: Uint8Array;
			readonly tiles: ReadonlyMap< number, Uint8Array >;
		}[] = [];

		for ( let channel = 1; channel <= wanted; channel++ ) {
			const columns = numberOf( bitmap, `TWi${ channel }`, 0 );
			const states = bitmap.fields.get( `Sta${ channel }` );
			const blocks = nodesOf( bitmap, `Idx${ channel }` );
			const tiles = new Map< number, Uint8Array >();

			// A channel without tiles is empty.
			if ( ! ( states instanceof Uint8Array ) || columns < 1 ) {
				grids.push( { columns: 1, states: new Uint8Array(), tiles } );
				continue;
			}

			let next = 0;

			for ( let cell = 0; cell < states.length; cell++ ) {
				const state = states[ cell ];

				// 0 and 1: nothing. 2: full. 4: a tile of its own, in this order.
				if ( state === undefined || state <= 2 ) {
					continue;
				}

				const block = state === 4 ? blocks[ next++ ] : undefined;

				if ( block === undefined ) {
					throw new TemplateError(
						'af_layer',
						textOf( node, 'Desc' )
					);
				}

				const x = cell % columns;
				const y = Math.floor( cell / columns );

				if (
					x >= first.x &&
					x <= last.x &&
					y >= first.y &&
					y <= last.y
				) {
					tiles.set(
						cell,
						await this.tile( textOf( block, 'Data' ) )
					);
				}
			}

			grids.push( { columns, states, tiles } );
		}

		return ( x, y, into ) => {
			const column = Math.floor( x / TILE );
			const row = Math.floor( y / TILE );

			grids.forEach( ( { columns, states, tiles }, channel ) => {
				let value = 0;

				if ( column >= 0 && row >= 0 && column < columns ) {
					const cell = row * columns + column;
					const state = states[ cell ];

					if ( state === 2 ) {
						value = 255;
					} else if ( state === 4 ) {
						value =
							tiles.get( cell )?.[
								( y - row * TILE ) * TILE + x - column * TILE
							] ?? 0;
					}
				}

				into[ channel ] = value;
			} );
		};
	}

	private async tile( name: string ): Promise< Uint8Array > {
		const known = this.tiles.get( name );

		if ( known !== undefined ) {
			return known;
		}

		const entry = this.files.get( name );

		if ( entry === undefined || entry.size !== TILE * TILE ) {
			throw new TemplateError( 'af_depth' );
		}

		const bytes = await AffinityFile.inner( this.source, entry );

		this.tiles.set( name, bytes );

		return bytes;
	}

	/**
	 * Forgets the tiles read, when a board is done.
	 */
	public forget(): void {
		this.tiles.clear();
	}

	/**
	 * The inner file of a placed document.
	 *
	 * @param node The layer.
	 */
	private placed( node: AfNode ): string {
		const bitmap = nodeOf( node, 'Bitm' );
		const holder = bitmap === null ? null : nodeOf( bitmap, 'EmCn' );

		return holder === null ? '' : textOf( holder, 'EmbC' );
	}
}

/**
 * Whether a file is an Affinity document.
 *
 * @param file The file.
 */
export async function isAffinity( file: Blob ): Promise< boolean > {
	const head = new Uint8Array( await file.slice( 0, 4 ).arrayBuffer() );

	return MAGIC.every( ( value, index ) => head[ index ] === value );
}

/**
 * The PNG or JPEG in a placed image's inner file, which has a short head.
 *
 * @param bytes The inner file.
 * @param name  The layer's name.
 */
function picture( bytes: Uint8Array, name: string ): Uint8Array {
	const signatures = [
		[ 0x89, 0x50, 0x4e, 0x47 ],
		[ 0xff, 0xd8, 0xff ],
	];

	for ( let at = 0; at < Math.min( 256, bytes.length ); at++ ) {
		if (
			signatures.some( ( signature ) =>
				signature.every(
					( value, index ) => bytes[ at + index ] === value
				)
			)
		) {
			return bytes.subarray( at );
		}
	}

	throw new TemplateError( 'af_layer', name );
}

/**
 * A layer's colours at the board's pixels. Moved only: the pixel itself. Else
 * the mean of a grid of points in the pixel, so a large photo made small stays
 * smooth.
 *
 * @param sampler The layer's own pixels.
 * @param matrix  From them to the board.
 */
function resampled( sampler: Sampler, matrix: Matrix ): Sampler {
	if (
		Math.abs( matrix[ 0 ] - 1 ) < 1e-6 &&
		Math.abs( matrix[ 4 ] - 1 ) < 1e-6 &&
		Math.abs( matrix[ 1 ] ) < 1e-6 &&
		Math.abs( matrix[ 3 ] ) < 1e-6
	) {
		const left = Math.round( matrix[ 2 ] );
		const top = Math.round( matrix[ 5 ] );

		return ( x, y, into ) => sampler( x - left, y - top, into );
	}

	const back = inverse( matrix );
	const step = Math.max(
		Math.hypot( back[ 0 ], back[ 3 ] ),
		Math.hypot( back[ 1 ], back[ 4 ] )
	);
	const points = Math.min( 8, Math.max( 2, Math.ceil( step ) ) );
	const one = new Float64Array( 4 );

	return ( x, y, into ) => {
		let red = 0;
		let green = 0;
		let blue = 0;
		let alpha = 0;

		for ( let row = 0; row < points; row++ ) {
			for ( let column = 0; column < points; column++ ) {
				const atX = x + ( column + 0.5 ) / points;
				const atY = y + ( row + 0.5 ) / points;

				one.fill( 0 );
				one[ 3 ] = 255;
				sampler(
					Math.floor( back[ 0 ] * atX + back[ 1 ] * atY + back[ 2 ] ),
					Math.floor( back[ 3 ] * atX + back[ 4 ] * atY + back[ 5 ] ),
					one
				);

				const share = one[ 3 ] as number;

				red += ( one[ 0 ] as number ) * share;
				green += ( one[ 1 ] as number ) * share;
				blue += ( one[ 2 ] as number ) * share;
				alpha += share;
			}
		}

		into[ 0 ] = alpha === 0 ? 0 : red / alpha;
		into[ 1 ] = alpha === 0 ? 0 : green / alpha;
		into[ 2 ] = alpha === 0 ? 0 : blue / alpha;
		into[ 3 ] = alpha / ( points * points );
	};
}
