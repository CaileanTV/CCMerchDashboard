/**
 * A base product's page in the creators' catalog (phase 65): the blank
 * product on each of its sides in the chosen colour, its colours, sizes and
 * prices. Only "Start designing" creates a draft.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import type { DesignerBase } from '../../api/designer';
import { Alert } from '../../components/Alert';
import { Button } from '../../components/Button';
import { Card } from '../../components/Card';
import { moneyText } from '../sales/format';
import { catalogImage, sideImage, sidesFor, startColor } from './blank';
import { ProductImage, useImage } from './BaseCatalog';

/** The administrator's catalog image among the pictures. */
const OWN = '_catalog';

export interface BaseDetailProps {
	readonly base: DesignerBase;
	readonly locale: string;
	/** Whether the draft is being created. */
	readonly busy: boolean;
	readonly onBack: () => void;
	/** Creates the draft; the colour the creator looked at. */
	readonly onStart: ( colorKey: string | null ) => void;
}

/**
 * The picture of a side (or the administrator's image) in a colour.
 *
 * @param base     The base product.
 * @param shown    A side key, or OWN.
 * @param colorKey The colour.
 */
function pictureOf(
	base: DesignerBase,
	shown: string,
	colorKey: string | null
): Promise< string | null > {
	if ( shown === OWN ) {
		return catalogImage( base );
	}

	return colorKey === null
		? Promise.resolve( null )
		: sideImage( base, shown, colorKey );
}

/**
 * What a picture shows: its asset, so a new picture is loaded again.
 *
 * @param base     The base product.
 * @param shown    A side key, or OWN.
 * @param colorKey The colour.
 */
function pictureKey(
	base: DesignerBase,
	shown: string,
	colorKey: string | null
): string {
	return shown === OWN
		? `own:${ base.catalogImage?.id ?? 0 }`
		: `side:${ shown }:${ colorKey ?? '' }:${
				base.blankImages.sides[ `${ shown }:${ colorKey ?? '' }` ] ?? 0
			}`;
}

/**
 * A thumbnail that shows a picture large.
 *
 * @param props          Props.
 * @param props.base     The base product.
 * @param props.shown    A side key, or OWN.
 * @param props.colorKey The colour.
 * @param props.label    What it shows.
 * @param props.current  Whether it is the large picture.
 * @param props.onChoose Shows it large.
 */
function Thumb( props: {
	readonly base: DesignerBase;
	readonly shown: string;
	readonly colorKey: string | null;
	readonly label: string;
	readonly current: boolean;
	readonly onChoose: () => void;
} ) {
	const { base, shown, colorKey } = props;
	const image = useImage( pictureKey( base, shown, colorKey ), () =>
		pictureOf( base, shown, colorKey )
	);

	return (
		<button
			type="button"
			className="merchboard-product-designer__base-thumb"
			aria-pressed={ props.current }
			aria-label={ props.label }
			onClick={ props.onChoose }
		>
			<ProductImage state={ image } alt="" name={ props.label } />
		</button>
	);
}

/**
 * The product page.
 *
 * @param props Props.
 */
export function BaseDetail( props: BaseDetailProps ) {
	const { base, locale } = props;
	const page = useRef< HTMLDivElement | null >( null );
	const [ colorKey, setColorKey ] = useState< string | null >( () =>
		startColor( base )
	);

	// The page opens where the card was: the focus (and the view) moves to its top.
	useEffect( () => {
		page.current?.focus();
	}, [] );
	const sides = colorKey === null ? base.views : sidesFor( base, colorKey );
	const [ shown, setShown ] = useState< string >(
		() =>
			( base.catalogImage === null ? undefined : OWN ) ??
			sides[ 0 ]?.key ??
			OWN
	);
	const color = base.colors.find( ( item ) => item.key === colorKey );
	const shownSide = sides.find( ( view ) => view.key === shown );

	// A side the new colour does not have gives way to its first side.
	useEffect( () => {
		if ( shown !== OWN && shownSide === undefined && sides[ 0 ] ) {
			setShown( sides[ 0 ].key );
		}
	}, [ shown, shownSide, sides ] );

	const large = useImage( pictureKey( base, shown, colorKey ), () =>
		pictureOf( base, shown, colorKey )
	);
	const alt =
		shown === OWN || shownSide === undefined
			? base.name
			: sprintf(
					/* translators: 1: product, 2: colour, 3: side. */
					__( '%1$s in %2$s – %3$s', 'merchboard' ),
					base.name,
					color?.name ?? '',
					shownSide.name
				);
	const money = ( amount: string ) =>
		moneyText( amount, base.currency, locale );
	const sizePrices = Object.entries( base.sizePrices );

	return (
		<div
			className="merchboard-product-designer__base-detail"
			ref={ page }
			tabIndex={ -1 }
			role="region"
			aria-label={ base.name }
		>
			<p>
				<Button variant="ghost" size="sm" onClick={ props.onBack }>
					{ __( '← Back to the catalog', 'merchboard' ) }
				</Button>
			</p>
			<Card title={ base.name }>
				<div className="merchboard-product-designer__base-detail-body">
					<div className="merchboard-product-designer__base-gallery">
						<div className="merchboard-product-designer__base-large">
							<ProductImage
								state={ large }
								alt={ alt }
								name={ base.name }
							/>
						</div>
						<div
							className="merchboard-product-designer__base-thumbs"
							role="group"
							aria-label={ __( 'Pictures', 'merchboard' ) }
						>
							{ base.catalogImage === null ? null : (
								<Thumb
									base={ base }
									shown={ OWN }
									colorKey={ colorKey }
									label={ __(
										'Product picture',
										'merchboard'
									) }
									current={ shown === OWN }
									onChoose={ () => setShown( OWN ) }
								/>
							) }
							{ sides.map( ( view ) => (
								<Thumb
									key={ view.key }
									base={ base }
									shown={ view.key }
									colorKey={ colorKey }
									label={ view.name }
									current={ shown === view.key }
									onChoose={ () => setShown( view.key ) }
								/>
							) ) }
						</div>
					</div>
					<div className="merchboard-product-designer__base-facts">
						{ base.description === '' ? null : (
							<p className="merchboard-product-designer__base-text">
								{ base.description }
							</p>
						) }
						{ base.colors.length === 0 ? null : (
							<fieldset className="merchboard-product-designer__base-colors">
								<legend>
									{ base.colorLabel === ''
										? __( 'Colours', 'merchboard' )
										: base.colorLabel }
								</legend>
								{ base.colors.map( ( item ) => (
									<label
										key={ item.key }
										htmlFor={ `merchboard-base-${ base.id }-color-${ item.key }` }
									>
										<input
											id={ `merchboard-base-${ base.id }-color-${ item.key }` }
											type="radio"
											name={ `merchboard-base-${ base.id }-color` }
											value={ item.key }
											checked={ item.key === colorKey }
											onChange={ () =>
												setColorKey( item.key )
											}
										/>
										<span
											className="merchboard-product-designer__base-dot"
											style={ { background: item.hex } }
											aria-hidden="true"
										/>
										{ item.name }
									</label>
								) ) }
							</fieldset>
						) }
						{ base.sizes.length === 0 ? null : (
							<p>
								<strong>{ __( 'Sizes', 'merchboard' ) }</strong>
								{ ': ' }
								{ base.sizes.join( ', ' ) }
							</p>
						) }
						<dl className="merchboard-product-designer__base-prices">
							<div>
								<dt>{ __( 'Base price', 'merchboard' ) }</dt>
								<dd>{ money( base.basePrice ) }</dd>
							</div>
							{ sizePrices.map( ( [ size, price ] ) => (
								<div key={ size }>
									<dt>
										{ sprintf(
											/* translators: %s: size. */
											__(
												'Base price, %s',
												'merchboard'
											),
											size
										) }
									</dt>
									<dd>{ money( price ) }</dd>
								</div>
							) ) }
							{ Number( base.extraSidePrice ) > 0 ? (
								<div>
									<dt>
										{ __(
											'Each further large print area',
											'merchboard'
										) }
									</dt>
									<dd>+{ money( base.extraSidePrice ) }</dd>
								</div>
							) : null }
							{ Number( base.smallSidePrice ) > 0 ? (
								<div>
									<dt>
										{ __(
											'Each further small print area',
											'merchboard'
										) }
									</dt>
									<dd>+{ money( base.smallSidePrice ) }</dd>
								</div>
							) : null }
						</dl>
						{ base.note === '' ? null : (
							<div className="merchboard-product-designer__note">
								<Alert tone="info">{ base.note }</Alert>
							</div>
						) }
						<p>
							<Button
								onClick={ () => props.onStart( colorKey ) }
								isBusy={ props.busy }
							>
								{ __( 'Start designing', 'merchboard' ) }
							</Button>
						</p>
					</div>
				</div>
			</Card>
		</div>
	);
}
