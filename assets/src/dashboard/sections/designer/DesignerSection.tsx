/**
 * The section "Designer" (phase 30, step 30.8, ADR-080): the creator's
 * designs and the products they can design on; opening a design starts the
 * editor. Shown only while the administrator has switched the designer on.
 */
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import {
	copyDesignerProduct,
	createDesignerProduct,
	deleteDesignerProduct,
	getDesigner,
	getDesignerProduct,
	purgeDesign,
} from '../../api/designer';
import type { DesignerOverview, DesignerProduct } from '../../api/designer';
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
import type { EditorNotice } from './DesignerEditor';
import { isLinkedCover, MoveDesign, movedNotice } from './MoveDesign';
import { MyDesigns } from './MyDesigns';
import { ProductWishes } from './ProductWishes';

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
	// Phase 74: the design being used on another product, and what the opened editor says.
	const [ moving, setMoving ] = useState< {
		readonly id: number;
		readonly title: string;
		/** Phase 87: a cover's design. */
		readonly cover: boolean;
	} | null >( null );
	const [ editorNotice, setEditorNotice ] = useState< EditorNotice | null >(
		null
	);
	// A product opened again with a notice gets a fresh editor (its design changed on the server).
	const [ opened, setOpened ] = useState( 0 );
	// Phase 65: the base product whose page is open, and the colour the editor starts in.
	const [ viewing, setViewing ] = useState< number | null >( null );
	const [ startColor, setStartColor ] = useState< string | null >( null );
	// Phase 65: the tab shown; null until the creator chooses one.
	const [ tab, setTab ] = useState< 'designs' | 'catalog' | 'wishes' | null >(
		null
	);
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
		const result = await createDesignerProduct( baseId, colorKey );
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
					key={ `${ open.id }:${ opened }` }
					overview={ overview }
					product={ open }
					locale={ locale }
					onBack={ () => {
						setEditorNotice( null );
						setOpen( null );
						load();
					} }
					onOverview={ setOverview }
					onProduct={ ( next, shown ) => {
						setStartColor( null );
						setEditorNotice( shown ?? null );

						if ( shown !== undefined ) {
							setOpened( ( count ) => count + 1 );
						}

						setOpen( next );
					} }
					onDelete={ ( title ) =>
						setDeleting( {
							id: open.id,
							title,
							inShop: open.inShop,
						} )
					}
					{ ...( startColor === null ? {} : { startColor } ) }
					{ ...( editorNotice === null
						? {}
						: { notice: editorNotice } ) }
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

	// Phase 65: "My designs" first when there are any, else the catalog.
	const shownTab =
		tab ?? ( overview.products.length > 0 ? 'designs' : 'catalog' );
	const tabs = [
		{ id: 'designs', label: __( 'My designs', 'merchboard' ) },
		{ id: 'catalog', label: __( 'Catalog', 'merchboard' ) },
		// Phase 75: wishes for new blank products.
		{ id: 'wishes', label: __( 'Product wishes', 'merchboard' ) },
	] as const;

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
			<div
				className="merchboard-product-designer__section-tabs"
				role="tablist"
				aria-label={ __( 'Designer', 'merchboard' ) }
			>
				{ tabs.map( ( entry, index ) => (
					<button
						key={ entry.id }
						type="button"
						role="tab"
						id={ `merchboard-designer-tab-${ entry.id }` }
						aria-selected={ shownTab === entry.id }
						aria-controls="merchboard-designer-tabpanel"
						tabIndex={ shownTab === entry.id ? 0 : -1 }
						className="merchboard-product-designer__section-tab"
						onClick={ () => setTab( entry.id ) }
						onKeyDown={ ( event ) => {
							// The arrow keys move between the tabs (WAI-ARIA tabs).
							if (
								event.key !== 'ArrowRight' &&
								event.key !== 'ArrowLeft'
							) {
								return;
							}

							event.preventDefault();
							const next =
								tabs[
									( index +
										( event.key === 'ArrowRight'
											? 1
											: -1 ) +
										tabs.length ) %
										tabs.length
								];

							if ( next !== undefined ) {
								setTab( next.id );
								event.currentTarget.parentElement
									?.querySelector< HTMLButtonElement >(
										`#merchboard-designer-tab-${ next.id }`
									)
									?.focus();
							}
						} }
					>
						{ entry.label }
						{ entry.id === 'designs' &&
						overview.products.length > 0 ? (
							<span className="merchboard-product-designer__count">
								{ overview.products.length }
							</span>
						) : null }
					</button>
				) ) }
			</div>
			<div
				id="merchboard-designer-tabpanel"
				role="tabpanel"
				aria-labelledby={ `merchboard-designer-tab-${ shownTab }` }
			>
				{ shownTab === 'wishes' ? (
					<ProductWishes locale={ locale } />
				) : null }
				{ shownTab === 'designs' ? (
					<Card title={ __( 'My designs', 'merchboard' ) }>
						{ overview.products.length === 0 ? (
							<EmptyState
								title={ __( 'No designs yet.', 'merchboard' ) }
								description={ __(
									'Choose a product in the catalog and design it.',
									'merchboard'
								) }
								action={
									<Button
										onClick={ () => setTab( 'catalog' ) }
									>
										{ __(
											'Open the catalog',
											'merchboard'
										) }
									</Button>
								}
							/>
						) : (
							<MyDesigns
								products={ overview.products }
								bases={ overview.bases }
								busy={ busy }
								onOpen={ ( id ) => void edit( id ) }
								onCopy={ ( id ) => void copy( id ) }
								onMove={ ( product ) =>
									setMoving( {
										id: product.id,
										title: product.title,
										cover: isLinkedCover(
											overview.bases,
											product.baseId
										),
									} )
								}
								onDelete={ ( product ) =>
									setDeleting( {
										id: product.id,
										title: product.title,
										inShop: product.inShop,
									} )
								}
							/>
						) }
					</Card>
				) : null }
				{ shownTab === 'catalog' ? (
					<Card title={ __( 'Design a new product', 'merchboard' ) }>
						{ overview.bases.every(
							( base ) => base.open === false
						) ? (
							<EmptyState
								title={ __(
									'No products to design yet.',
									'merchboard'
								) }
							/>
						) : (
							<BaseCatalog
								bases={ overview.bases.filter(
									( base ) => base.open !== false
								) }
								locale={ locale }
								onOpen={ ( base ) => {
									setNotice( null );
									setViewing( base.id );
								} }
							/>
						) }
					</Card>
				) : null }
			</div>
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
			{ moving === null ? null : (
				<MoveDesign
					id={ moving.id }
					title={ moving.title }
					direction="to"
					cover={ moving.cover }
					onClose={ () => setMoving( null ) }
					onMoved={ ( moved ) => {
						setMoving( null );
						setStartColor( null );
						setEditorNotice(
							movedNotice( moved, 'to', moving.cover )
						);
						setOpen( moved.product );
						load();
					} }
				/>
			) }
			{ confirm }
		</div>
	);
}
