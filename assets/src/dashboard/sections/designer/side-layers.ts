/**
 * The template layers of a side, as the submission (ADR-080) and the
 * catalog's blank products (phase 65) draw them.
 */
import type { DesignerView, LayerKind } from '../../api/designer';

/** A file as a `data:` URL, or null. */
export type ImageLookup = ( id: number ) => Promise< string | null >;

export type SideLayers = Partial< Record< LayerKind, string > >;

/**
 * The template layers of a side, or null when one cannot be read.
 *
 * @param image The files.
 * @param view  The side.
 */
export async function layersOf(
	image: ImageLookup,
	view: DesignerView
): Promise< SideLayers | null > {
	const layers: SideLayers = {};

	for ( const [ kind, id ] of Object.entries( view.layers ) as [
		LayerKind,
		number,
	][] ) {
		const url = await image( id );

		if ( url === null ) {
			return null;
		}

		layers[ kind ] = url;
	}

	return layers;
}

/**
 * A side's layers in a colour: its own background replaces the background
 * and the tinted mask. Null when that background cannot be read.
 *
 * @param image    The files.
 * @param view     The side.
 * @param layers   The side's layers.
 * @param colorKey The colour.
 */
export async function colorLayersOf(
	image: ImageLookup,
	view: DesignerView,
	layers: SideLayers,
	colorKey: string
): Promise< SideLayers | null > {
	const own = view.backgrounds[ colorKey ];
	const ownUrl = own === undefined ? null : await image( own );

	if ( own !== undefined && ownUrl === null ) {
		return null;
	}

	if ( ownUrl === null ) {
		return layers;
	}

	const colorLayers = { ...layers, background: ownUrl };

	delete colorLayers.color;

	return colorLayers;
}
