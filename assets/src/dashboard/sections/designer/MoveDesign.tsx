/**
 * Phase 74 (ADR-133): an embroidered design, e.g. the text on a beanie, on
 * another product with the same kind of embroidery, e.g. a cap. It keeps its
 * size in millimetres, so the embroidery is the same and costs no new
 * digitization fee. Both ways:
 *
 * - "Use on another product": a new draft on the product chosen.
 * - "Get the design from another product": another of the creator's
 *   products' design into the draft that is open.
 */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import {
	getDesignerImportSources,
	getDesignerMoveTargets,
	importDesignerDesign,
	moveDesignerProduct,
} from '../../api/designer';
import type { ApiResult } from '../../api/client';
import type { DesignerBase, DesignerMoved } from '../../api/designer';
import { Alert } from '../../components/Alert';
import { Button } from '../../components/Button';
import { Dialog } from '../../components/Dialog';
import { Skeleton } from '../../components/Skeleton';

/** "to": use this design on another product; "from": get another's design. */
export type MoveDirection = 'to' | 'from';

export interface MoveDesignProps {
	/** The design. */
	readonly id: number;
	readonly title: string;
	readonly direction: MoveDirection;
	/** Called with the product to open: the new draft, or this one. */
	readonly onMoved: ( moved: DesignerMoved ) => void;
	readonly onClose: () => void;
}

/** A product to choose. */
interface Choice {
	readonly id: number;
	readonly label: string;
}

/**
 * Whether a design's base product has embroidered sides, and another offered
 * product has too: only then can a design go between them. The server
 * decides which ones (the same provider).
 *
 * @param bases  The offered base products.
 * @param baseId The design's base product.
 */
export function canMove(
	bases: readonly DesignerBase[],
	baseId: number
): boolean {
	// Phase 80: a target must be open to the creator; the design's own product may be closed.
	const stitched = bases.filter(
		( base ) =>
			( base.open !== false || base.id === baseId ) &&
			base.views.some( ( view ) => view.embroidery !== null )
	);

	return (
		stitched.some( ( base ) => base.id === baseId ) && stitched.length > 1
	);
}

/**
 * What the creator is told when the product opens.
 *
 * @param moved     The product and what did not come along as it was.
 * @param direction Which way the design went.
 */
export function movedNotice(
	moved: DesignerMoved,
	direction: MoveDirection = 'to'
): { tone: 'success' | 'info'; text: string } {
	const parts: string[] = [
		direction === 'to'
			? __(
					'The design is on the new product in the same size, so an embroidery you have paid for before costs no new fee. Check it and send it for approval.',
					'merchboard'
				)
			: __(
					'The design is here in the same size, so an embroidery you have paid for before costs no new fee. Check it and save.',
					'merchboard'
				),
	];

	if ( moved.dropped.length > 0 ) {
		parts.push(
			sprintf(
				/* translators: %s: side names, e.g. "Back, Left". */
				__(
					'Not on this product: %s. It has no more embroidered sides.',
					'merchboard'
				),
				moved.dropped.join( ', ' )
			)
		);
	}

	if ( moved.smaller.length > 0 ) {
		parts.push(
			sprintf(
				/* translators: %s: side names, e.g. "Front". */
				__(
					'Made more than 10 %% smaller to fit: %s. That is a new embroidery with its own fee.',
					'merchboard'
				),
				moved.smaller.join( ', ' )
			)
		);
	}

	return {
		tone:
			moved.dropped.length > 0 || moved.smaller.length > 0
				? 'info'
				: 'success',
		text: parts.join( ' ' ),
	};
}

/**
 * The products to choose between.
 *
 * @param id        The design.
 * @param direction Which way.
 */
async function choices(
	id: number,
	direction: MoveDirection
): Promise< ApiResult< Choice[] > > {
	if ( direction === 'to' ) {
		const result = await getDesignerMoveTargets( id );

		return result.ok
			? {
					ok: true,
					data: result.data.map( ( base ) => ( {
						id: base.id,
						label: base.name,
					} ) ),
				}
			: result;
	}

	const result = await getDesignerImportSources( id );

	return result.ok
		? {
				ok: true,
				data: result.data.map( ( product ) => ( {
					id: product.id,
					label: product.title,
				} ) ),
			}
		: result;
}

/**
 * The dialog.
 *
 * @param props           Props.
 * @param props.id        The design.
 * @param props.title     Its title.
 * @param props.direction Which way.
 * @param props.onMoved   Called with the product to open.
 * @param props.onClose   Closes the dialog.
 */
export function MoveDesign( props: MoveDesignProps ) {
	const { id, direction, onMoved } = props;
	const [ options, setOptions ] = useState< Choice[] | null >( null );
	const [ failed, setFailed ] = useState( false );
	const [ busy, setBusy ] = useState< number | null >( null );

	useEffect( () => {
		let current = true;

		void choices( id, direction ).then( ( result ) => {
			if ( ! current ) {
				return;
			}

			if ( result.ok ) {
				setOptions( result.data );
			} else {
				setFailed( true );
			}
		} );

		return () => {
			current = false;
		};
	}, [ id, direction ] );

	const choose = async ( other: number ) => {
		setBusy( other );
		setFailed( false );
		const result =
			direction === 'to'
				? await moveDesignerProduct( id, other )
				: await importDesignerDesign( id, other );
		setBusy( null );

		if ( result.ok ) {
			onMoved( result.data );
		} else {
			setFailed( true );
		}
	};

	let body;

	if ( options === null && ! failed ) {
		body = (
			<Skeleton label={ __( 'Loading the products…', 'merchboard' ) } />
		);
	} else if ( options !== null && options.length === 0 ) {
		body = (
			<p>
				{ direction === 'to'
					? __(
							'There is no other product with the same embroidery yet.',
							'merchboard'
						)
					: __(
							'You have no other design with the same embroidery yet.',
							'merchboard'
						) }
			</p>
		);
	} else {
		body = (
			<ul className="merchboard-product-designer__move-targets">
				{ ( options ?? [] ).map( ( option ) => (
					<li key={ option.id }>
						<Button
							variant="secondary"
							onClick={ () => void choose( option.id ) }
							isBusy={ busy === option.id }
							disabled={ busy !== null }
						>
							{ option.label }
						</Button>
					</li>
				) ) }
			</ul>
		);
	}

	return (
		<Dialog
			title={
				direction === 'to'
					? __( 'Use on another product', 'merchboard' )
					: __( 'Get the design from another product', 'merchboard' )
			}
			onClose={ props.onClose }
		>
			<p>
				{ direction === 'to'
					? sprintf(
							/* translators: %s: design title. */
							__(
								'"%s" becomes a new draft on the product you choose. The embroidery keeps its size in millimetres, so an embroidery you have paid for before costs no new fee. Printed sides and backgrounds do not come along.',
								'merchboard'
							),
							props.title
						)
					: __(
							'The embroidery of the design you choose comes onto this product in the same size in millimetres, so an embroidery you have paid for before costs no new fee. It replaces what is on the sides it lands on; your other sides and colour designs stay.',
							'merchboard'
						) }
			</p>
			{ failed ? (
				<Alert tone="danger">
					{ direction === 'to'
						? __(
								'The design could not be used on that product. Please try again.',
								'merchboard'
							)
						: __(
								'The design could not be fetched. Please try again.',
								'merchboard'
							) }
				</Alert>
			) : null }
			{ body }
		</Dialog>
	);
}
