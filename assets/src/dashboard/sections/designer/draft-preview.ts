/**
 * The small picture of a draft for its card in "My designs" (phase 65): the
 * product image the editor draws, made small after each save. Only the
 * creator sees it.
 */

/** The longest side of the picture (the server's DRAFT_PREVIEW_PIXELS). */
export const DRAFT_PREVIEW_PIXELS = 480;

/** JPEG quality of the picture. */
const QUALITY = 0.85;

/**
 * A `data:` URL as a blob, or null.
 *
 * @param url The URL.
 */
function blobOf( url: string ): Blob | null {
	const match = /^data:(image\/(?:png|jpeg));base64,(.+)$/.exec( url );

	if ( match === null ) {
		return null;
	}

	try {
		const bytes = atob( match[ 2 ] ?? '' );
		const data = new Uint8Array( bytes.length );

		for ( let index = 0; index < bytes.length; index++ ) {
			data[ index ] = bytes.charCodeAt( index );
		}

		return new Blob( [ data ], { type: match[ 1 ] ?? 'image/png' } );
	} catch {
		return null;
	}
}

/**
 * A drawn image as a JPEG on white of at most DRAFT_PREVIEW_PIXELS on its
 * longest side, or null where the browser cannot make one.
 *
 * @param url The image as a `data:` URL.
 */
export async function smallJpeg( url: string ): Promise< Blob | null > {
	const image = blobOf( url );

	if ( image === null || typeof createImageBitmap !== 'function' ) {
		return null;
	}

	try {
		const bitmap = await createImageBitmap( image );
		const factor = Math.min(
			1,
			DRAFT_PREVIEW_PIXELS / Math.max( bitmap.width, bitmap.height )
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
