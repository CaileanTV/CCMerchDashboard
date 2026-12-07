/**
 * The pictures of the blank products in the creators' catalog (phase 65).
 * The administrator's browser draws them once (admin/blank-images.ts); here
 * they are only loaded, and kept until the page is reloaded. Nothing is
 * drawn in the creator's browser.
 */
import { designerAssetUrl } from '../../api/designer';
import type {
	DesignerBase,
	DesignerView,
	ProviderPhoto,
} from '../../api/designer';

const images = new Map< string, Promise< string | null > >();

/**
 * The colour the catalog shows a base product in: the administrator's
 * default, else the first colour; null without colours.
 *
 * @param base The base product.
 */
export function startColor( base: DesignerBase ): string | null {
	return base.colors.some( ( color ) => color.key === base.defaultColor )
		? base.defaultColor
		: ( base.colors[ 0 ]?.key ?? null );
}

/**
 * The sides of a base product that belong to a colour (ADR-115).
 *
 * @param base     The base product.
 * @param colorKey The colour.
 */
export function sidesFor(
	base: DesignerBase,
	colorKey: string
): readonly DesignerView[] {
	return base.views.filter(
		( view ) => view.colors.length === 0 || view.colors.includes( colorKey )
	);
}

/**
 * An image asset as a `data:` URL, loaded once; null when it cannot be read
 * (it is tried again the next time).
 *
 * @param key        What it is.
 * @param asset      The asset.
 * @param asset.id   Asset id.
 * @param asset.mime Its type.
 */
function loaded(
	key: string,
	asset: { readonly id: number; readonly mime: string }
): Promise< string | null > {
	const known = images.get( key );

	if ( known !== undefined ) {
		return known;
	}

	const url = designerAssetUrl( asset ).then( ( result ) => {
		if ( result === null ) {
			images.delete( key );
		}

		return result;
	} );

	images.set( key, url );

	return url;
}

/**
 * The administrator's catalog image of a base product as a `data:` URL, or
 * null without one or when it cannot be read.
 *
 * @param base The base product.
 */
export function catalogImage( base: DesignerBase ): Promise< string | null > {
	return base.catalogImage === null
		? Promise.resolve( null )
		: loaded( `catalog:${ base.catalogImage.id }`, base.catalogImage );
}

/**
 * The blank product on a side in a colour as a `data:` URL, or null when no
 * picture is made yet.
 *
 * @param base     The base product.
 * @param viewKey  The side.
 * @param colorKey The colour.
 */
export function sideImage(
	base: DesignerBase,
	viewKey: string,
	colorKey: string
): Promise< string | null > {
	const id = base.blankImages.sides[ `${ viewKey }:${ colorKey }` ];

	return id === undefined
		? Promise.resolve( null )
		: loaded( `blank:${ id }`, { id, mime: 'image/jpeg' } );
}

/**
 * One of the provider's photos of the blank product as a `data:` URL, or
 * null (phase 65).
 *
 * @param id The photo's asset.
 */
export function photoImage( id: number ): Promise< string | null > {
	return loaded( `photo:${ id }`, { id, mime: 'image/jpeg' } );
}

/**
 * The image of a base product's card: the administrator's catalog image,
 * else the provider's first photo in the start colour, else the card's
 * picture of the blank product; null when there is none.
 *
 * @param base The base product.
 */
export async function cardImage(
	base: DesignerBase
): Promise< string | null > {
	const own = await catalogImage( base );
	const photo = cardPhoto( base );
	const fromProvider =
		own === null && photo !== undefined
			? await photoImage( photo.id )
			: null;
	const card = base.blankImages.card;

	if ( own !== null || fromProvider !== null || card === null ) {
		return own ?? fromProvider;
	}

	return loaded( `blank:${ card }`, { id: card, mime: 'image/jpeg' } );
}

/**
 * The provider's photo on a base product's card: the first in the start
 * colour (phase 70); undefined without one.
 *
 * @param base The base product.
 */
export function cardPhoto( base: DesignerBase ): ProviderPhoto | undefined {
	return base.providerPhotos?.colors[ startColor( base ) ?? '' ]?.[ 0 ];
}

/**
 * Forgets every image (tests).
 */
export function forgetBlankImages(): void {
	images.clear();
}
