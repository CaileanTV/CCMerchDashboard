/**
 * The finished product before a design is sent: real photos of the saved
 * draft, so the creator can judge sizes and placement. The print files are
 * sent first, then the photos are polled. Who makes them is never named here.
 */
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { fetchPreview, startPreview } from '../../api/designer';
import type { DesignerPreview, DesignerView } from '../../api/designer';
import { Alert } from '../../components/Alert';
import { Dialog } from '../../components/Dialog';

/** Milliseconds between two looks at the photos. */
const POLL_MS = 3000;

/** Looks before giving up: five minutes, for one provider handles the file first (ADR-102). */
const MAX_POLLS = 100;

export interface FinishedProductProps {
	readonly product: number;
	readonly views: readonly DesignerView[];
	/** Saves the draft and sends its files; a reason when it fails. */
	readonly prepare: () => Promise< string | null >;
	/** Draws the photos here instead, of a model (step 85.5); null when they cannot be drawn. */
	readonly draw:
		| ( (
				model?: string
		  ) => Promise< DesignerPreview[ 'images' ] | null > )
		| undefined;
	/** Whether an embroidered side is drawn by the browser (ADR-085, ADR-127). */
	readonly stitched?: boolean;
	/** Phase 83: the sizes to choose the photographed one from, e.g. phone models; none for no choice. */
	readonly models?: readonly string[] | undefined;
	/** Phase 83: the size photographed first; the draft's first without. */
	readonly model?: string | undefined;
	readonly onClose: () => void;
}

/**
 * The text of a failed preview.
 *
 * @param reason The refusal's reason.
 */
function failure( reason: string | undefined ): string {
	switch ( reason ) {
		case 'design_empty':
			return __( 'Add something to your product first.', 'merchboard' );
		case 'preview_quota':
			return __(
				'You have made the most photos for today. Please try again tomorrow. You can still send your design.',
				'merchboard'
			);
		case 'preview_busy':
			return __(
				'We can only make a limited number of photos a minute. Please try again in a minute.',
				'merchboard'
			);
		default:
			return __(
				'The photos could not be made. You can still send your design, and we will look at it.',
				'merchboard'
			);
	}
}

/**
 * The dialog with the photos.
 *
 * @param props Props.
 */
export function FinishedProduct( props: FinishedProductProps ) {
	const { product, views, prepare, draw, onClose } = props;
	const [ images, setImages ] = useState< DesignerPreview[ 'images' ] >( [] );
	const [ error, setError ] = useState< string | null >( null );
	const [ busy, setBusy ] = useState( true );
	const [ model, setModel ] = useState( props.model ?? props.models?.[ 0 ] );

	useEffect( () => {
		let current = true;

		setImages( [] );
		setError( null );
		setBusy( true );
		const wait = () =>
			new Promise( ( resolve ) => setTimeout( resolve, POLL_MS ) );
		const fail = ( reason: string | undefined ) => {
			if ( current ) {
				setError( failure( reason ) );
				setBusy( false );
			}
		};
		const run = async () => {
			if ( draw !== undefined ) {
				const drawn = await draw( model );

				if ( drawn === null || drawn.length === 0 ) {
					fail( drawn === null ? undefined : 'design_empty' );
				} else if ( current ) {
					setImages( drawn );
					setBusy( false );
				}

				return;
			}

			const refused = await prepare();

			if ( refused !== null ) {
				fail( refused );

				return;
			}

			const started = current
				? await startPreview( product, undefined, model )
				: null;

			if ( started !== null && ! started.ok ) {
				fail( started.error.reason );

				return;
			}

			for ( let poll = 0; current && poll < MAX_POLLS; poll++ ) {
				await wait();

				if ( ! current ) {
					return;
				}

				const state = await fetchPreview( product );

				if ( ! state.ok ) {
					fail( state.error.reason );

					return;
				}

				if ( state.data.status === 'done' ) {
					if ( current ) {
						setImages( state.data.images );
						setBusy( false );
					}

					return;
				}

				if ( state.data.status !== 'pending' ) {
					fail( undefined );

					return;
				}
			}

			fail( undefined );
		};

		void run();

		return () => {
			current = false;
		};
		// Runs once for each time the dialog is opened, and for each model chosen (phase 83).
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ model ] );

	// A photo the administrator chose belongs to the product, not to a side; a view is named (step 57.22).
	const name = ( image: DesignerPreview[ 'images' ][ number ] ) =>
		image.label ??
		views.find( ( view ) => view.key === image.side )?.name ??
		null;

	return (
		<Dialog
			title={ __( 'Your finished product', 'merchboard' ) }
			onClose={ onClose }
			closeLabel={ __( 'Close', 'merchboard' ) }
		>
			{ props.models !== undefined && props.models.length > 1 ? (
				<p className="merchboard-product-designer__finished-model">
					<label htmlFor="merchboard-finished-model">
						{ __( 'Model', 'merchboard' ) }
					</label>{ ' ' }
					<select
						id="merchboard-finished-model"
						value={ model ?? props.models[ 0 ] }
						disabled={ busy }
						onChange={ ( event ) => setModel( event.target.value ) }
					>
						{ props.models.map( ( item ) => (
							<option key={ item } value={ item }>
								{ item }
							</option>
						) ) }
					</select>
				</p>
			) : null }
			{ busy ? (
				<p
					className="merchboard-product-designer__working"
					role="status"
				>
					<span
						className="merchboard-product-designer__spinner"
						aria-hidden="true"
					/>
					{ __(
						'We are making photos of your finished product. It usually takes less than a minute…',
						'merchboard'
					) }
				</p>
			) : null }
			{ error === null ? null : <Alert tone="danger">{ error }</Alert> }
			{ ! busy && error === null && images.length === 0 ? (
				<Alert>
					{ __(
						'There are no photos of the finished product for this product. Your own previews in the designer show how it will look.',
						'merchboard'
					) }
				</Alert>
			) : null }
			{ ! busy && error === null && images.length > 0 ? (
				<>
					<p>
						{ __(
							'These are photos of your saved design in its first colour. Check sizes and placement before you send it. A part without a design is white.',
							'merchboard'
						) }
					</p>
					{ props.stitched === true ? (
						<p className="merchboard-product-designer__hint">
							{ __(
								'The embroidery is drawn and only a guide: before it is stitched, the design is turned into an embroidery file, so the finished embroidery is simpler, with fewer details and thicker lines.',
								'merchboard'
							) }
						</p>
					) : null }
					<div className="merchboard-product-designer__finished">
						{ images.map( ( image, index ) => (
							<figure
								key={ `${ image.side }-${ image.color }-${ index }` }
							>
								<img
									src={ image.url }
									alt={
										name( image ) ??
										__(
											'Your finished product',
											'merchboard'
										)
									}
								/>
								{ name( image ) === null ? null : (
									<figcaption>{ name( image ) }</figcaption>
								) }
							</figure>
						) ) }
					</div>
				</>
			) : null }
		</Dialog>
	);
}
