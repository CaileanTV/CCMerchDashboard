/**
 * The creators' catalog of base products (phase 65): a card per product with
 * a picture of the blank product, its name, its lowest price and its colours.
 * A card opens the product page; nothing is started before that.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import type { DesignerBase } from '../../api/designer';
import { moneyText } from '../sales/format';
import { cardImage } from './blank';

/** The colours a card shows; the rest are counted. */
const CARD_COLORS = 8;

export type ImageState =
	| { readonly status: 'loading' }
	| { readonly status: 'ready'; readonly url: string }
	| { readonly status: 'failed' };

/**
 * An image that is loaded or drawn: loading, ready or failed. A new key loads
 * it again.
 *
 * @param key  What the image shows; null for nothing.
 * @param load Loads it.
 */
export function useImage(
	key: string | null,
	load: () => Promise< string | null >
): ImageState {
	const loader = useRef( load );
	loader.current = load;
	const [ state, setState ] = useState< ImageState >( { status: 'loading' } );

	useEffect( () => {
		let live = true;

		if ( key === null ) {
			setState( { status: 'failed' } );

			return undefined;
		}

		setState( { status: 'loading' } );
		void loader.current().then( ( url ) => {
			if ( live ) {
				setState(
					url === null
						? { status: 'failed' }
						: { status: 'ready', url }
				);
			}
		} );

		return () => {
			live = false;
		};
	}, [ key ] );

	return state;
}

/**
 * A picture of a product, a placeholder while it is drawn, or the name when
 * it cannot be drawn.
 *
 * @param props       Props.
 * @param props.state The image.
 * @param props.alt   What it shows.
 * @param props.name  The product's name, shown without a picture.
 */
export function ProductImage( props: {
	readonly state: ImageState;
	readonly alt: string;
	readonly name: string;
} ) {
	const { state } = props;

	if ( state.status === 'ready' ) {
		return <img src={ state.url } alt={ props.alt } />;
	}

	const className = `merchboard-product-designer__base-no-image${
		state.status === 'loading' ? ' is-loading' : ''
	}`;

	// A decorative picture (the card names the product) stays out of the way.
	if ( props.alt === '' ) {
		return (
			<span className={ className } aria-hidden="true">
				{ state.status === 'loading' ? null : props.name }
			</span>
		);
	}

	return (
		<span
			className={ className }
			role="img"
			aria-label={
				state.status === 'loading'
					? __( 'The picture is loading…', 'merchboard' )
					: props.alt
			}
		>
			{ state.status === 'loading' ? null : props.name }
		</span>
	);
}

/**
 * The lowest base price of a product: its own, or a size's that is lower.
 *
 * @param base The base product.
 */
export function lowestPrice( base: DesignerBase ): string {
	return Object.values( base.sizePrices ).reduce(
		( lowest, price ) =>
			Number( price ) < Number( lowest ) ? price : lowest,
		base.basePrice
	);
}

/**
 * A card.
 *
 * @param props        Props.
 * @param props.base   The base product.
 * @param props.locale Locale.
 * @param props.onOpen Opens its product page.
 */
function BaseCard( props: {
	readonly base: DesignerBase;
	readonly locale: string;
	readonly onOpen: ( base: DesignerBase ) => void;
} ) {
	const { base, locale } = props;
	const image = useImage(
		`${ base.id }:${ base.catalogImage?.id ?? 0 }:${ base.providerPhotos?.photos[ 0 ]?.id ?? 0 }:${ base.blankImages.card ?? 0 }`,
		() => cardImage( base )
	);
	const more = base.colors.length - CARD_COLORS;

	return (
		<button
			type="button"
			className="merchboard-product-designer__base-card"
			onClick={ () => props.onOpen( base ) }
		>
			<span className="merchboard-product-designer__base-card-image">
				<ProductImage state={ image } alt="" name={ base.name } />
			</span>
			<span className="merchboard-product-designer__base-card-name">
				{ base.name }
			</span>
			<span className="merchboard-product-designer__base-card-price">
				{ sprintf(
					/* translators: %s: the lowest base price. */
					__( 'From %s', 'merchboard' ),
					moneyText( lowestPrice( base ), base.currency, locale )
				) }
			</span>
			{ base.colors.length === 0 ? null : (
				<span className="merchboard-product-designer__base-card-colors">
					<span className="merchboard-visually-hidden">
						{ sprintf(
							/* translators: %d: number of colours. */
							_n(
								'%d colour',
								'%d colours',
								base.colors.length,
								'merchboard'
							),
							base.colors.length
						) }
					</span>
					{ base.colors.slice( 0, CARD_COLORS ).map( ( color ) => (
						<span
							key={ color.key }
							className="merchboard-product-designer__base-dot"
							style={ { background: color.hex } }
							title={ color.name }
							aria-hidden="true"
						/>
					) ) }
					{ more > 0 ? (
						<span aria-hidden="true">
							{ sprintf(
								/* translators: %d: colours not shown. */
								__( '+%d', 'merchboard' ),
								more
							) }
						</span>
					) : null }
				</span>
			) }
		</button>
	);
}

/**
 * The catalog.
 *
 * @param props        Props.
 * @param props.bases  The base products.
 * @param props.locale Locale.
 * @param props.onOpen Opens a product page.
 */
export function BaseCatalog( props: {
	readonly bases: readonly DesignerBase[];
	readonly locale: string;
	readonly onOpen: ( base: DesignerBase ) => void;
} ) {
	return (
		<ul className="merchboard-product-designer__base-catalog">
			{ props.bases.map( ( base ) => (
				<li key={ base.id }>
					<BaseCard
						base={ base }
						locale={ props.locale }
						onOpen={ props.onOpen }
					/>
				</li>
			) ) }
		</ul>
	);
}
