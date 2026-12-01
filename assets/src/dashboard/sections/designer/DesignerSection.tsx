/**
 * The section "Designer" (phase 30, step 30.8, ADR-080): the creator's
 * designs and the products they can design on; opening a design starts the
 * editor. Shown only while the administrator has switched the designer on.
 */
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import {
	copyDesignerProduct,
	createDesignerProduct,
	deleteDesignerProduct,
	getDesigner,
	getDesignerProduct,
	purgeDesign,
} from '../../api/designer';
import type {
	DesignerOverview,
	DesignerProduct,
	DesignerProductSummary,
} from '../../api/designer';
import type { ApiError } from '../../api/client';
import { useConfig } from '../../app/config-context';
import { ApiErrorState } from '../../components/ApiErrorState';
import { Alert } from '../../components/Alert';
import { Button } from '../../components/Button';
import { Card } from '../../components/Card';
import { EmptyState } from '../../components/EmptyState';
import { Skeleton } from '../../components/Skeleton';
import { BaseCatalog } from './BaseCatalog';
import { BaseDetail } from './BaseDetail';
import { ConfirmDelete } from './ConfirmDelete';
import { DeletedDesigns } from './DeletedDesigns';
import { DesignerEditor } from './DesignerEditor';

/**
 * A design's state in words. A change of a product in the shop does not make
 * it a draft.
 *
 * @param product The design.
 */
function statusLabel( product: DesignerProductSummary ): string {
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

/**
 * The section.
 */
export function DesignerSection() {
	const { locale } = useConfig();
	const [ overview, setOverview ] = useState< DesignerOverview | null >(
		null
	);
	const [ error, setError ] = useState< ApiError | null >( null );
	const [ open, setOpen ] = useState< DesignerProduct | null >( null );
	const [ busy, setBusy ] = useState< number | null >( null );
	const [ notice, setNotice ] = useState< string | null >( null );
	// Phase 65: the base product whose page is open, and the colour the editor starts in.
	const [ viewing, setViewing ] = useState< number | null >( null );
	const [ startColor, setStartColor ] = useState< string | null >( null );
	const [ deleting, setDeleting ] = useState< {
		readonly id: number;
		readonly title: string;
		readonly inShop: boolean;
		readonly permanent?: boolean;
	} | null >( null );

	const load = useCallback( ( signal?: AbortSignal ) => {
		setError( null );
		void getDesigner( signal ).then( ( result ) => {
			if ( signal?.aborted ) {
				return;
			}

			if ( result.ok ) {
				setOverview( result.data );
			} else {
				setError( result.error );
			}
		} );
	}, [] );

	useEffect( () => {
		const controller = new AbortController();
		load( controller.signal );

		return () => controller.abort();
	}, [ load ] );

	const start = async ( baseId: number, colorKey: string | null ) => {
		setBusy( baseId );
		setNotice( null );
		const result = await createDesignerProduct( baseId );
		setBusy( null );

		if ( result.ok ) {
			setViewing( null );
			setStartColor( colorKey );
			setOpen( result.data );
			load();
		} else {
			setNotice(
				__(
					'The design could not be started. Please try again.',
					'merchboard'
				)
			);
		}
	};

	const copy = async ( id: number ) => {
		setStartColor( null );
		setBusy( id );
		setNotice( null );
		const result = await copyDesignerProduct( id );
		setBusy( null );

		if ( result.ok ) {
			setOpen( result.data );
			load();
		} else {
			setNotice(
				__(
					'The design could not be copied. Please try again.',
					'merchboard'
				)
			);
		}
	};

	const edit = async ( id: number ) => {
		setStartColor( null );
		setBusy( id );
		const result = await getDesignerProduct( id );
		setBusy( null );

		if ( result.ok ) {
			setOpen( result.data );
		} else {
			setNotice(
				__(
					'The design could not be opened. Please try again.',
					'merchboard'
				)
			);
		}
	};

	const remove = async (
		id: number,
		permanent: boolean
	): Promise< boolean > => {
		const result = await ( permanent
			? purgeDesign( id )
			: deleteDesignerProduct( id ) );

		if ( result.ok ) {
			setOverview( result.data );
			setDeleting( null );
			setOpen( null );
		}

		return result.ok;
	};

	const confirm =
		deleting === null ? null : (
			<ConfirmDelete
				title={ deleting.title }
				inShop={ deleting.inShop }
				permanent={ deleting.permanent === true }
				onConfirm={ () =>
					remove( deleting.id, deleting.permanent === true )
				}
				onClose={ () => setDeleting( null ) }
			/>
		);

	if ( error !== null ) {
		return <ApiErrorState error={ error } onRetry={ () => load() } />;
	}

	if ( overview === null ) {
		return (
			<Skeleton label={ __( 'Loading the designer…', 'merchboard' ) } />
		);
	}

	if ( open !== null ) {
		return (
			<div className="merchboard-product-designer__page">
				<DesignerEditor
					key={ open.id }
					overview={ overview }
					product={ open }
					locale={ locale }
					onBack={ () => {
						setOpen( null );
						load();
					} }
					onOverview={ setOverview }
					onProduct={ setOpen }
					onDelete={ ( title ) =>
						setDeleting( {
							id: open.id,
							title,
							inShop: open.inShop,
						} )
					}
					{ ...( startColor === null ? {} : { startColor } ) }
				/>
				{ confirm }
			</div>
		);
	}

	const shownBase =
		viewing === null
			? undefined
			: overview.bases.find( ( base ) => base.id === viewing );

	if ( shownBase !== undefined ) {
		return (
			<div className="merchboard-product-designer__page">
				{ notice === null ? null : (
					<Alert tone="danger">{ notice }</Alert>
				) }
				<BaseDetail
					base={ shownBase }
					locale={ locale }
					busy={ busy === shownBase.id }
					onBack={ () => {
						setNotice( null );
						setViewing( null );
					} }
					onStart={ ( colorKey ) =>
						void start( shownBase.id, colorKey )
					}
				/>
			</div>
		);
	}

	return (
		<div className="merchboard-product-designer__page">
			{ notice === null ? null : <Alert tone="danger">{ notice }</Alert> }
			{ /* The owner's wish 2026-11-03: designs can be collected in one product by us. */ }
			<Alert tone="info">
				{ __(
					'Would you like some of your designs collected in one product, so customers choose between them instead of finding several products (for example several T-shirt designs)? Contact us, and we will put them together in one product. This works for every kind of product.',
					'merchboard'
				) }
			</Alert>
			<Card title={ __( 'My designs', 'merchboard' ) }>
				{ overview.products.length === 0 ? (
					<EmptyState
						title={ __( 'No designs yet.', 'merchboard' ) }
						description={ __(
							'Choose a product below and design it.',
							'merchboard'
						) }
					/>
				) : (
					<ul className="merchboard-product-designer__products">
						{ overview.products.map( ( product ) => (
							<li key={ product.id }>
								<span>
									<strong>{ product.title }</strong>
									{ ' · ' }
									{ statusLabel( product ) }
								</span>
								<span className="merchboard-product-designer__actions">
									<Button
										size="sm"
										onClick={ () =>
											void edit( product.id )
										}
										isBusy={ busy === product.id }
									>
										{ product.status === 'draft'
											? __( 'Edit', 'merchboard' )
											: __( 'Open', 'merchboard' ) }
									</Button>
									<Button
										size="sm"
										variant="secondary"
										onClick={ () =>
											void copy( product.id )
										}
										disabled={ busy === product.id }
										aria-label={ sprintf(
											/* translators: %s: design title. */ __(
												'Copy %s as a new design',
												'merchboard'
											),
											product.title
										) }
									>
										{ __( 'Copy design', 'merchboard' ) }
									</Button>
									<Button
										size="sm"
										variant="ghost"
										onClick={ () =>
											setDeleting( {
												id: product.id,
												title: product.title,
												inShop: product.inShop,
											} )
										}
										aria-label={ sprintf(
											/* translators: %s: design title. */ __(
												'Delete %s',
												'merchboard'
											),
											product.title
										) }
										title={ __(
											'Delete product',
											'merchboard'
										) }
									>
										✕
									</Button>
								</span>
							</li>
						) ) }
					</ul>
				) }
			</Card>
			<Card title={ __( 'Design a new product', 'merchboard' ) }>
				{ overview.bases.length === 0 ? (
					<EmptyState
						title={ __(
							'No products to design yet.',
							'merchboard'
						) }
					/>
				) : (
					<BaseCatalog
						bases={ overview.bases }
						locale={ locale }
						onOpen={ ( base ) => {
							setNotice( null );
							setViewing( base.id );
						} }
					/>
				) }
			</Card>
			<DeletedDesigns
				designs={ overview.deleted }
				onPurge={ ( design ) =>
					setDeleting( {
						id: design.id,
						title: design.title,
						inShop: design.inShop,
						permanent: true,
					} )
				}
			/>
			{ confirm }
		</div>
	);
}
