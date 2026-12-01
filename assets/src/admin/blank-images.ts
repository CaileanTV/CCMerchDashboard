/**
 * The pictures of the blank products for the creators' catalog (phase 65):
 * the administrator's browser draws every side of a base product in every
 * colour without a design, as the designer draws it, and sends each picture
 * on its own. Creators only load the finished pictures.
 *
 * On a base product's page the missing and older pictures are made when the
 * page opens (after a save); "Make all pictures again" makes them all. On the
 * list, one button makes the missing pictures of every base product.
 */
import { __, sprintf } from '@wordpress/i18n';

import { parseView } from '../dashboard/api/designer';
import type { DesignerView } from '../dashboard/api/designer';
import {
	composeMockup,
	composeScene,
} from '../dashboard/sections/designer/mockup';
import {
	colorLayersOf,
	layersOf,
} from '../dashboard/sections/designer/side-layers';

/** JPEG quality of a picture. */
const QUALITY = 0.88;

export interface BlankSlot {
	readonly key: string;
	/** The colour (`#rrggbb`). */
	readonly color: string;
	/** The longest side of the picture. */
	readonly size: number;
	readonly view: DesignerView;
	/** Missing, or drawn from an older template. */
	readonly stale: boolean;
}

export interface BlankJob {
	readonly version: number;
	/** The template's files: admin URL by asset id. */
	readonly urls: Readonly< Record< string, string > >;
	readonly slots: readonly BlankSlot[];
}

/**
 * A job, or null when it is not one.
 *
 * @param data The JSON answer's data.
 */
export function parseBlankJob( data: unknown ): BlankJob | null {
	if ( typeof data !== 'object' || data === null ) {
		return null;
	}

	const { version, urls, slots } = data as Record< string, unknown >;

	if (
		typeof version !== 'number' ||
		typeof urls !== 'object' ||
		urls === null ||
		! Array.isArray( slots )
	) {
		return null;
	}

	const parsed: BlankSlot[] = [];

	for ( const slot of slots ) {
		const { key, color, size, view, stale } = ( slot ?? {} ) as Record<
			string,
			unknown
		>;
		const side = parseView( view );

		if (
			typeof key !== 'string' ||
			typeof color !== 'string' ||
			! /^#[0-9a-f]{6}$/.test( color ) ||
			typeof size !== 'number' ||
			side === null
		) {
			return null;
		}

		parsed.push( { key, color, size, view: side, stale: stale === true } );
	}

	return {
		version,
		urls: Object.fromEntries(
			Object.entries( urls ).filter(
				( entry ): entry is [ string, string ] =>
					typeof entry[ 1 ] === 'string'
			)
		),
		slots: parsed,
	};
}

/**
 * A side drawn at a smaller size: the same template in fewer pixels, never
 * with stitches (there is no design to stitch).
 *
 * @param view    The side.
 * @param maxSide The longest side.
 */
export function scaledView(
	view: DesignerView,
	maxSide: number
): DesignerView {
	const factor = Math.min( 1, maxSide / Math.max( view.width, view.height ) );

	return {
		...view,
		embroidery: null,
		width: Math.max( 1, Math.floor( view.width * factor ) ),
		height: Math.max( 1, Math.floor( view.height * factor ) ),
		area: {
			x: view.area.x * factor,
			y: view.area.y * factor,
			width: view.area.width * factor,
			height: view.area.height * factor,
		},
	};
}

/**
 * An image as a JPEG on white of at most `maxSide` on its longest side.
 *
 * @param image   The image.
 * @param maxSide The longest side.
 */
async function jpegOf( image: Blob, maxSide: number ): Promise< Blob | null > {
	try {
		const bitmap = await createImageBitmap( image );
		const factor = Math.min(
			1,
			maxSide / Math.max( bitmap.width, bitmap.height )
		);
		const canvas = document.createElement( 'canvas' );
		canvas.width = Math.max( 1, Math.floor( bitmap.width * factor ) );
		canvas.height = Math.max( 1, Math.floor( bitmap.height * factor ) );
		const context = canvas.getContext( '2d' );

		if ( context === null ) {
			return null;
		}

		context.fillStyle = '#ffffff';
		context.fillRect( 0, 0, canvas.width, canvas.height );
		context.imageSmoothingQuality = 'high';
		context.drawImage( bitmap, 0, 0, canvas.width, canvas.height );
		bitmap.close();

		return await new Promise( ( resolve ) =>
			canvas.toBlob( resolve, 'image/jpeg', QUALITY )
		);
	} catch {
		return null;
	}
}

/**
 * Draws one picture: the side in the colour without a design, or null.
 *
 * @param job  The job.
 * @param slot The picture.
 */
export async function drawBlank(
	job: BlankJob,
	slot: BlankSlot,
	url: ( id: number ) => Promise< string | null > = ( id ) =>
		Promise.resolve( job.urls[ id ] ?? null )
): Promise< Blob | null > {
	// No design: an empty print file.
	const print = document.createElement( 'canvas' );
	print.width = 2;
	print.height = 2;

	try {
		if ( slot.view.scene !== null ) {
			const atlas = await url( slot.view.scene.asset );
			const scene =
				atlas === null
					? null
					: await composeScene( slot.view.scene, atlas, print );

			return scene === null ? null : jpegOf( scene, slot.size );
		}

		const own = await layersOf( url, slot.view );
		const colored =
			own === null
				? null
				: await colorLayersOf(
						url,
						slot.view,
						own,
						slot.key.split( ':' ).at( -1 ) ?? ''
					);

		return colored === null
			? null
			: await composeMockup(
					scaledView( slot.view, slot.size ),
					colored,
					slot.color,
					print
				);
	} catch {
		return null;
	}
}

/**
 * The template layers of a job, each fetched once and kept as an object URL
 * for all its pictures (review 65: the files are sent `no-store`). Without
 * object URLs (or when a fetch fails) the admin URL is used as it is.
 *
 * @param job The job.
 */
function layerCache( job: BlankJob ): {
	url: ( id: number ) => Promise< string | null >;
	release: () => void;
} {
	const known = new Map< number, Promise< string | null > >();
	const made: string[] = [];

	const url = ( id: number ): Promise< string | null > => {
		const source = job.urls[ id ];

		if ( source === undefined ) {
			return Promise.resolve( null );
		}

		if ( typeof URL.createObjectURL !== 'function' ) {
			return Promise.resolve( source );
		}

		const cached = known.get( id );

		if ( cached !== undefined ) {
			return cached;
		}

		const loaded = fetch( source, { credentials: 'same-origin' } )
			.then( async ( response ) => {
				if ( ! response.ok ) {
					return source;
				}

				const object = URL.createObjectURL( await response.blob() );
				made.push( object );

				return object;
			} )
			.catch( () => source );

		known.set( id, loaded );

		return loaded;
	};

	return {
		url,
		release: () =>
			made.forEach( ( object ) => URL.revokeObjectURL( object ) ),
	};
}

/**
 * Sends a request and reads the plugin's JSON answer.
 *
 * @param url  The admin URL.
 * @param init The request.
 */
async function request(
	url: string,
	init: RequestInit = {}
): Promise< { reason: string | null; data: unknown } > {
	let response: Response;

	try {
		response = await fetch( url, { credentials: 'same-origin', ...init } );
	} catch {
		return { reason: 'network', data: null };
	}

	let body: unknown = null;

	try {
		body = await response.json();
	} catch {
		body = null;
	}

	const answer =
		typeof body === 'object' && body !== null
			? ( body as { success?: unknown; data?: unknown } )
			: {};

	if ( response.ok && answer.success === true ) {
		return { reason: null, data: answer.data };
	}

	const reason =
		typeof answer.data === 'object' &&
		answer.data !== null &&
		typeof ( answer.data as { reason?: unknown } ).reason === 'string'
			? ( answer.data as { reason: string } ).reason
			: `http_${ response.status }`;

	return { reason, data: null };
}

/**
 * A readable text for why a picture was not made.
 *
 * @param reason The code.
 */
export function reasonText( reason: string ): string {
	switch ( reason ) {
		case 'draw':
			return __(
				'A picture could not be drawn (a layer could not be loaded, or the browser ran out of memory).',
				'merchboard'
			);
		case 'design_stale':
			return __(
				'The base product changed while the pictures were made. Open its page again.',
				'merchboard'
			);
		case 'base_retired':
			return __( 'The base product is retired.', 'merchboard' );
		case 'file_too_large':
			return __(
				'A picture is larger than the server accepts (upload limit).',
				'merchboard'
			);
		case 'network':
			return __(
				'The server did not answer (network or timeout).',
				'merchboard'
			);
		default:
			return __( 'A technical error occurred.', 'merchboard' );
	}
}

export interface BlankUrls {
	readonly job: string;
	readonly upload: string;
}

/**
 * Makes a base product's pictures: reads its job, draws and sends each one
 * that is missing or older (or every one).
 *
 * @param urls     The base product's URLs.
 * @param all      Every picture, also the made ones.
 * @param progress Called before each picture with the number done and all.
 * @return The pictures made and why the others failed.
 */
export async function makeBlanks(
	urls: BlankUrls,
	all: boolean,
	progress: ( done: number, total: number ) => void
): Promise< { made: number; reasons: string[] } > {
	const answer = await request( urls.job );
	const job = answer.reason === null ? parseBlankJob( answer.data ) : null;

	if ( job === null ) {
		return { made: 0, reasons: [ answer.reason ?? 'error' ] };
	}

	const todo = job.slots.filter( ( slot ) => all || slot.stale );
	const layers = layerCache( job );
	const reasons: string[] = [];
	let made = 0;

	for ( const [ index, slot ] of todo.entries() ) {
		progress( index, todo.length );

		const jpeg = await drawBlank( job, slot, layers.url );

		if ( jpeg === null ) {
			reasons.push( 'draw' );
			continue;
		}

		const body = new FormData();
		body.append( 'key', slot.key );
		body.append( 'version', String( job.version ) );
		body.append(
			'file',
			new File( [ jpeg ], 'blank.jpg', { type: 'image/jpeg' } )
		);

		const sent = await request( urls.upload, { method: 'POST', body } );

		if ( sent.reason === null ) {
			made++;
		} else {
			reasons.push( sent.reason );

			// A changed base product: the rest would be refused too.
			if ( sent.reason === 'design_stale' ) {
				break;
			}
		}
	}

	layers.release();

	return { made, reasons };
}

/**
 * The URLs of a holder: its own, or the list's (`data-bases`).
 *
 * @param holder The holder.
 */
function holderUrls( holder: HTMLElement ): BlankUrls[] {
	if ( holder.dataset.bases !== undefined ) {
		try {
			const list: unknown = JSON.parse( holder.dataset.bases );

			return Array.isArray( list )
				? list.filter(
						( item ): item is BlankUrls =>
							typeof item === 'object' &&
							item !== null &&
							typeof ( item as BlankUrls ).job === 'string' &&
							typeof ( item as BlankUrls ).upload === 'string'
					)
				: [];
		} catch {
			return [];
		}
	}

	return holder.dataset.job !== undefined &&
		holder.dataset.upload !== undefined
		? [ { job: holder.dataset.job, upload: holder.dataset.upload } ]
		: [];
}

/**
 * Wires a holder (`data-merchboard-blank-images`): its status line, its
 * button and, with `data-auto`, a run when the page opens.
 *
 * @param holder The holder.
 */
export function attachBlankImages( holder: HTMLElement ): void {
	const status = holder.querySelector< HTMLElement >(
		'[data-merchboard-blank-status]'
	);
	const button = holder.querySelector< HTMLButtonElement >(
		'[data-merchboard-blank-redo]'
	);
	const bases = holderUrls( holder );
	const say = ( text: string ) => {
		if ( status !== null ) {
			status.textContent = text;
		}
	};
	let running = false;

	const run = async ( all: boolean ) => {
		if ( running || bases.length === 0 ) {
			return;
		}

		running = true;

		if ( button !== null ) {
			button.disabled = true;
		}

		let made = 0;
		const reasons: string[] = [];

		for ( const [ index, urls ] of bases.entries() ) {
			const result = await makeBlanks( urls, all, ( done, total ) =>
				say(
					bases.length > 1
						? sprintf(
								/* translators: 1: base product number, 2: base products, 3: picture number, 4: pictures. */
								__(
									'Base product %1$d of %2$d: picture %3$d of %4$d…',
									'merchboard'
								),
								index + 1,
								bases.length,
								done + 1,
								total
							)
						: sprintf(
								/* translators: 1: picture number, 2: pictures. */
								__( 'Picture %1$d of %2$d…', 'merchboard' ),
								done + 1,
								total
							)
				)
			);

			made += result.made;
			reasons.push( ...result.reasons );
		}

		const why = Array.from( new Set( reasons ) )
			.map( reasonText )
			.join( ' ' );

		say(
			reasons.length === 0
				? sprintf(
						/* translators: %d: number of pictures. */
						__(
							'%d pictures made. The catalog is up to date.',
							'merchboard'
						),
						made
					)
				: sprintf(
						/* translators: 1: pictures made, 2: pictures that failed, 3: why. */
						__(
							'%1$d pictures made, %2$d failed: %3$s',
							'merchboard'
						),
						made,
						reasons.length,
						why
					)
		);

		if ( button !== null ) {
			button.disabled = false;
		}

		running = false;
	};

	button?.addEventListener( 'click', () => {
		void run( holder.dataset.bases === undefined );
	} );

	if ( holder.dataset.auto === '1' ) {
		void run( false );
	}
}
