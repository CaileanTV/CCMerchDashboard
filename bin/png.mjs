/* eslint-disable no-bitwise -- 16-bit samples and Paeth filters work on bytes. */
/**
 * PNG files without a library (step 85.5): the provider's Clear scenes are
 * read and the scene pack's atlases written with node's zlib only.
 */
import { deflateSync, inflateSync, crc32 } from 'node:zlib';

const SIGNATURE = Buffer.from( [ 137, 80, 78, 71, 13, 10, 26, 10 ] );

/**
 * The bytes a pixel takes per channel layout.
 *
 * @type {Object<number, number>}
 */
const CHANNELS = { 0: 1, 2: 3, 3: 1, 4: 2, 6: 4 };

/**
 * Paeth's predictor.
 *
 * @param {number} a Left.
 * @param {number} b Up.
 * @param {number} c Up left.
 * @return {number} Prediction.
 */
function paeth( a, b, c ) {
	const p = a + b - c;
	const pa = Math.abs( p - a );
	const pb = Math.abs( p - b );
	const pc = Math.abs( p - c );

	if ( pa <= pb && pa <= pc ) {
		return a;
	}

	return pb <= pc ? b : c;
}

/**
 * A PNG's pixels as RGBA, 8 bits a channel.
 *
 * @param {Buffer} buffer The file.
 * @return {{width: number, height: number, data: Uint8ClampedArray}} Pixels.
 */
export function decodePng( buffer ) {
	if ( ! buffer.subarray( 0, 8 ).equals( SIGNATURE ) ) {
		throw new Error( 'Not a PNG.' );
	}

	let at = 8;
	let header = null;
	let palette = null;
	let transparency = null;
	const parts = [];

	while ( at < buffer.length ) {
		const length = buffer.readUInt32BE( at );
		const type = buffer.toString( 'latin1', at + 4, at + 8 );
		const body = buffer.subarray( at + 8, at + 8 + length );

		if ( 'IHDR' === type ) {
			header = {
				width: body.readUInt32BE( 0 ),
				height: body.readUInt32BE( 4 ),
				depth: body[ 8 ],
				color: body[ 9 ],
				interlace: body[ 12 ],
			};
		} else if ( 'PLTE' === type ) {
			palette = body;
		} else if ( 'tRNS' === type ) {
			transparency = body;
		} else if ( 'IDAT' === type ) {
			parts.push( body );
		} else if ( 'IEND' === type ) {
			break;
		}

		at += 12 + length;
	}

	if (
		! header ||
		header.interlace !== 0 ||
		! CHANNELS[ header.color ] ||
		( header.depth !== 8 && header.depth !== 16 )
	) {
		throw new Error( 'Unsupported PNG.' );
	}

	const { width, height, depth, color } = header;
	const bytes = ( CHANNELS[ color ] * depth ) / 8;
	const stride = width * bytes;
	const raw = inflateSync( Buffer.concat( parts ) );
	const rows = new Uint8Array( stride * height );

	for ( let y = 0; y < height; y++ ) {
		const filter = raw[ y * ( stride + 1 ) ];
		const from = y * ( stride + 1 ) + 1;

		for ( let x = 0; x < stride; x++ ) {
			const value = raw[ from + x ];
			const left = x >= bytes ? rows[ y * stride + x - bytes ] : 0;
			const up = y > 0 ? rows[ ( y - 1 ) * stride + x ] : 0;
			const upLeft =
				x >= bytes && y > 0
					? rows[ ( y - 1 ) * stride + x - bytes ]
					: 0;
			let predicted = 0;

			if ( 1 === filter ) {
				predicted = left;
			} else if ( 2 === filter ) {
				predicted = up;
			} else if ( 3 === filter ) {
				predicted = ( left + up ) >> 1;
			} else if ( 4 === filter ) {
				predicted = paeth( left, up, upLeft );
			}

			rows[ y * stride + x ] = ( value + predicted ) & 255;
		}
	}

	const data = new Uint8ClampedArray( width * height * 4 );
	const step = depth / 8;

	for ( let index = 0; index < width * height; index++ ) {
		const sample = ( channel ) => rows[ index * bytes + channel * step ];
		let rgba;

		if ( 6 === color ) {
			rgba = [ sample( 0 ), sample( 1 ), sample( 2 ), sample( 3 ) ];
		} else if ( 2 === color ) {
			rgba = [ sample( 0 ), sample( 1 ), sample( 2 ), 255 ];
		} else if ( 4 === color ) {
			rgba = [ sample( 0 ), sample( 0 ), sample( 0 ), sample( 1 ) ];
		} else if ( 0 === color ) {
			rgba = [ sample( 0 ), sample( 0 ), sample( 0 ), 255 ];
		} else {
			const entry = rows[ index ];

			rgba = [
				palette?.[ entry * 3 ] ?? 0,
				palette?.[ entry * 3 + 1 ] ?? 0,
				palette?.[ entry * 3 + 2 ] ?? 0,
				transparency?.[ entry ] ?? 255,
			];
		}

		data.set( rgba, index * 4 );
	}

	return { width, height, data };
}

/**
 * A chunk of a PNG file.
 *
 * @param {string} type Its type.
 * @param {Buffer} body Its data.
 * @return {Buffer} The chunk.
 */
function chunk( type, body ) {
	const head = Buffer.alloc( 8 );
	const tail = Buffer.alloc( 4 );
	const named = Buffer.concat( [ Buffer.from( type, 'latin1' ), body ] );

	head.writeUInt32BE( body.length, 0 );
	head.write( type, 4, 'latin1' );
	tail.writeUInt32BE( crc32( named ), 0 );

	return Buffer.concat( [ head, body, tail ] );
}

/**
 * RGBA pixels as a PNG file: each row with the filter that leaves the
 * smallest sum, as libpng does.
 *
 * @param {{width: number, height: number, data: Uint8ClampedArray}} image Pixels.
 * @return {Buffer} The file.
 */
export function encodePng( { width, height, data } ) {
	const stride = width * 4;
	const out = Buffer.alloc( ( stride + 1 ) * height );
	const trial = Buffer.alloc( stride );

	for ( let y = 0; y < height; y++ ) {
		let best = Infinity;
		let chosen = 0;

		for ( let filter = 0; filter < 5; filter++ ) {
			let sum = 0;

			for ( let x = 0; x < stride; x++ ) {
				const value = data[ y * stride + x ];
				const left = x >= 4 ? data[ y * stride + x - 4 ] : 0;
				const up = y > 0 ? data[ ( y - 1 ) * stride + x ] : 0;
				const upLeft =
					x >= 4 && y > 0 ? data[ ( y - 1 ) * stride + x - 4 ] : 0;
				let predicted = 0;

				if ( 1 === filter ) {
					predicted = left;
				} else if ( 2 === filter ) {
					predicted = up;
				} else if ( 3 === filter ) {
					predicted = ( left + up ) >> 1;
				} else if ( 4 === filter ) {
					predicted = paeth( left, up, upLeft );
				}

				const byte = ( value - predicted ) & 255;

				trial[ x ] = byte;
				sum += byte < 128 ? byte : 256 - byte;
			}

			if ( sum < best ) {
				best = sum;
				chosen = filter;
				out[ y * ( stride + 1 ) ] = filter;
				trial.copy( out, y * ( stride + 1 ) + 1 );
			}
		}

		out[ y * ( stride + 1 ) ] = chosen;
	}

	const header = Buffer.alloc( 13 );

	header.writeUInt32BE( width, 0 );
	header.writeUInt32BE( height, 4 );
	header[ 8 ] = 8;
	header[ 9 ] = 6;

	return Buffer.concat( [
		SIGNATURE,
		chunk( 'IHDR', header ),
		chunk( 'IDAT', deflateSync( out, { level: 9 } ) ),
		chunk( 'IEND', Buffer.alloc( 0 ) ),
	] );
}
