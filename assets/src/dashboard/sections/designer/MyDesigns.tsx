/**
 * "My designs" (phase 65): a card per design with its picture, name and
 * state. A design with mockups shows its main image; a draft the small
 * picture its last save drew, else the blank product of its base product.
 */
import { __, sprintf } from '@wordpress/i18n';

import { designCardUrl } from '../../api/designer';
import type { DesignerBase, DesignerProductSummary } from '../../api/designer';
import { Button } from '../../components/Button';
import { ProductImage, useImage } from './BaseCatalog';
import { cardImage, cardPhoto } from './blank';
import { canMove } from './MoveDesign';

/**
 * A design's state in words. A change of a product in the shop does not make
 * it a draft.
 *
 * @param product The design.
 */
export function statusLabel( product: DesignerProductSummary ): string {
	switch ( product.state ) {
		case 'in_shop':
			return product.change
				? __( 'In the shop · change in progress', 'merchboard' )
				: __( 'In the shop', 'merchboard' );
		case 'hidden':
			return __( 'Not in the shop', 'merchboard' );
		case 'waiting':
			return __( 'Waiting for approval', 'merchboard' );
		case 'approved':
			return __(
				'Approved · in the shop when you go live',
				'merchboard'
			);
		case 'rejected':
			return __( 'Rejected', 'merchboard' );
		case 'retired':
			return __( 'Taken out of the shop', 'merchboard' );
		default:
			return __( 'Draft', 'merchboard' );
	}
}

export interface MyDesignsProps {
	readonly products: readonly DesignerProductSummary[];
	readonly bases: readonly DesignerBase[];
	/** The design being opened or copied. */
	readonly busy: number | null;
	readonly onOpen: ( id: number ) => void;
	readonly onCopy: ( id: number ) => void;
	/** "Use on another product" (phase 74); only for embroidered designs. */
	readonly onMove?: ( product: DesignerProductSummary ) => void;
	readonly onDelete: ( product: DesignerProductSummary ) => void;
}

/**
 * A design's card.
 *
 * @param props          Props.
 * @param props.product  The design.
 * @param props.base     Its base product, when it is still offered.
 * @param props.busy     Whether it is being opened or copied.
 * @param props.onOpen   Opens it.
 * @param props.onCopy   Copies it.
 * @param props.onMove   Uses it on another product.
 * @param props.onDelete Asks to delete it.
 */
function DesignCard( props: {
	readonly product: DesignerProductSummary;
	readonly base: DesignerBase | undefined;
	readonly busy: boolean;
	readonly onOpen: () => void;
	readonly onCopy: () => void;
	readonly onMove?: () => void;
	readonly onDelete: () => void;
} ) {
	const { product, base } = props;
	const image = useImage(
		`${ product.id }:${ product.imageKey ?? '' }:${ base?.catalogImage?.id ?? 0 }:${ base === undefined ? 0 : ( cardPhoto( base )?.id ?? 0 ) }:${ base?.blankImages.card ?? 0 }`,
		async () => {
			const own =
				product.image === null
					? null
					: await designCardUrl( product.id, product.image );

			return own ?? ( base === undefined ? null : cardImage( base ) );
		}
	);

	return (
		<div className="merchboard-product-designer__design-card">
			<button
				type="button"
				className="merchboard-product-designer__design-open"
				onClick={ props.onOpen }
				disabled={ props.busy }
			>
				<span className="merchboard-product-designer__base-card-image">
					<ProductImage
						state={ image }
						alt=""
						name={ product.title }
					/>
				</span>
				<span className="merchboard-product-designer__base-card-name">
					{ product.title }
				</span>
				<span className="merchboard-product-designer__base-card-price">
					{ statusLabel( product ) }
				</span>
			</button>
			<span className="merchboard-product-designer__actions">
				<Button
					size="sm"
					onClick={ props.onOpen }
					isBusy={ props.busy }
				>
					{ product.status === 'draft'
						? __( 'Edit', 'merchboard' )
						: __( 'Open', 'merchboard' ) }
				</Button>
				{ /* Phase 80: no new design on a product no longer open to the creator. */ }
				{ base?.open === false ? null : (
					<Button
						size="sm"
						variant="secondary"
						onClick={ props.onCopy }
						disabled={ props.busy }
						aria-label={ sprintf(
							/* translators: %s: design title. */
							__( 'Copy %s as a new design', 'merchboard' ),
							product.title
						) }
					>
						{ __( 'Copy design', 'merchboard' ) }
					</Button>
				) }
				{ props.onMove === undefined ? null : (
					<Button
						size="sm"
						variant="secondary"
						onClick={ props.onMove }
						disabled={ props.busy }
						aria-label={ sprintf(
							/* translators: %s: design title. */
							__( 'Use %s on another product', 'merchboard' ),
							product.title
						) }
					>
						{ __( 'Use on another product', 'merchboard' ) }
					</Button>
				) }
				<Button
					size="sm"
					variant="ghost"
					onClick={ props.onDelete }
					aria-label={ sprintf(
						/* translators: %s: design title. */
						__( 'Delete %s', 'merchboard' ),
						product.title
					) }
					title={ __( 'Delete product', 'merchboard' ) }
				>
					✕
				</Button>
			</span>
		</div>
	);
}

/**
 * The creator's designs.
 *
 * @param props Props.
 */
export function MyDesigns( props: MyDesignsProps ) {
	return (
		<ul className="merchboard-product-designer__base-catalog">
			{ props.products.map( ( product ) => (
				<li key={ product.id }>
					<DesignCard
						product={ product }
						base={ props.bases.find(
							( base ) => base.id === product.baseId
						) }
						busy={ props.busy === product.id }
						onOpen={ () => props.onOpen( product.id ) }
						onCopy={ () => props.onCopy( product.id ) }
						{ ...( props.onMove !== undefined &&
						canMove( props.bases, product.baseId )
							? {
									onMove: () => props.onMove?.( product ),
								}
							: {} ) }
						onDelete={ () => props.onDelete( product ) }
					/>
				</li>
			) ) }
		</ul>
	);
}
