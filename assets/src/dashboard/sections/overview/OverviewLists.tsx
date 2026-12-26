import { __, sprintf } from '@wordpress/i18n';

import { getDesigner } from '../../api/designer';
import type { DesignerProductSummary } from '../../api/designer';
import { getOrders } from '../../api/orders';
import { useConfig } from '../../app/config-context';
import { Link } from '../../app/router';
import { ApiErrorState } from '../../components/ApiErrorState';
import { Card } from '../../components/Card';
import { EmptyState } from '../../components/EmptyState';
import { Skeleton } from '../../components/Skeleton';
import { Table } from '../../components/Table';
import type { TableColumn } from '../../components/Table';
import { useApi } from '../../hooks/useApi';
import type { OrderLine } from '../../types/orders';
import type { SalesCurrencyReport } from '../../types/sales';
import { toUnits } from '../sales/chart-geometry';
import { countText, moneyText } from '../sales/format';
import { shownSales } from '../sales/texts';

/** How many entries each list on the Overview shows. */
const LIMIT = 5;

/**
 * The path of a section the creator has, or undefined.
 *
 * @param sections The creator's sections.
 * @param id       Section id.
 */
function sectionPath(
	sections: readonly { readonly id: string; readonly path: string }[],
	id: string
): string | undefined {
	return sections.find( ( section ) => section.id === id )?.path;
}

export interface BestSellersProps {
	readonly entry: SalesCurrencyReport;
	readonly locale: string;
}

/**
 * The period's best sellers (phase 90): the products of `GET /me/sales`,
 * most units first (then the larger amount), with a slim bar of their share
 * of the units. Only names, units and amounts the response already has.
 *
 * @param props        Props.
 * @param props.entry  The currency's current period.
 * @param props.locale WordPress locale.
 */
export function BestSellers( { entry, locale }: BestSellersProps ) {
	const products = [ ...entry.products ]
		.filter( ( product ) => product.units > 0 )
		.sort( ( a, b ) => {
			if ( a.units !== b.units ) {
				return b.units - a.units;
			}

			const left = toUnits( shownSales( a, entry.vatIncluded ) );
			const right = toUnits( shownSales( b, entry.vatIncluded ) );

			if ( left === right ) {
				return 0;
			}

			return left > right ? -1 : 1;
		} )
		.slice( 0, LIMIT );
	const top = products[ 0 ]?.units ?? 0;

	if ( products.length === 0 ) {
		return (
			<p className="merchboard-overview__quiet">
				{ __( 'No products sold in the period.', 'merchboard' ) }
			</p>
		);
	}

	return (
		<ol className="merchboard-rank">
			{ products.map( ( product ) => (
				<li
					key={ `${ product.productId }:${ product.name }` }
					className="merchboard-rank__item"
				>
					<span className="merchboard-rank__name">
						{ product.name }
					</span>
					<span className="merchboard-rank__value">
						{ sprintf(
							/* translators: %s: number of units. */
							__( '%s pcs.', 'merchboard' ),
							countText( product.units, locale )
						) }
					</span>
					<span className="merchboard-rank__sub">
						{ moneyText(
							shownSales( product, entry.vatIncluded ),
							entry.currency,
							locale
						) }
					</span>
					<span className="merchboard-rank__share" aria-hidden="true">
						<span
							style={ {
								width: `${ top > 0 ? Math.max( 4, Math.round( ( product.units / top ) * 100 ) ) : 0 }%`,
							} }
						/>
					</span>
				</li>
			) ) }
		</ol>
	);
}

/**
 * Whether a design needs the creator: rejected, or a draft not yet sent.
 *
 * @param product The design.
 */
function needsAction( product: DesignerProductSummary ): boolean {
	return product.state === 'rejected' || product.state === 'draft';
}

/**
 * "Needs attention" (phase 90): designs that were rejected or are still
 * drafts, newest first, each with its action beside it. The designs come
 * from `GET /me/designer`, only when the designer is one of the creator's
 * sections. Missing master data stays the notice above the page.
 */
export function NeedsAction() {
	const { sections } = useConfig();
	const designer = sectionPath( sections, 'designer' );

	if ( designer === undefined ) {
		return null;
	}

	return <DesignActions path={ designer } />;
}

function DesignActions( { path }: { readonly path: string } ) {
	const { state, retry } = useApi( getDesigner );

	let content;

	if ( state.status === 'loading' ) {
		content = (
			<Skeleton label={ __( 'Loading…', 'merchboard' ) } lines={ 3 } />
		);
	} else if ( state.status === 'error' ) {
		content = <ApiErrorState error={ state.error } onRetry={ retry } />;
	} else {
		const items = state.data.products
			.filter( needsAction )
			.sort( ( a, b ) => b.updatedAt.localeCompare( a.updatedAt ) )
			.slice( 0, LIMIT );

		content =
			items.length === 0 ? (
				<p className="merchboard-overview__quiet">
					{ __( 'Nothing needs your attention.', 'merchboard' ) }
				</p>
			) : (
				<ul className="merchboard-todo">
					{ items.map( ( product ) => {
						const rejected = product.state === 'rejected';

						return (
							<li
								key={ product.id }
								className="merchboard-todo__item"
							>
								<span className="merchboard-todo__text">
									<span className="merchboard-todo__title">
										{ product.title === ''
											? __(
													'Untitled design',
													'merchboard'
												)
											: product.title }
									</span>
									<span
										className={
											rejected
												? 'merchboard-badge merchboard-badge--danger'
												: 'merchboard-badge'
										}
									>
										{ rejected
											? __( 'Rejected', 'merchboard' )
											: __( 'Draft', 'merchboard' ) }
									</span>
								</span>
								<Link
									to={ path }
									className="merchboard-button merchboard-button--sm merchboard-button--secondary"
								>
									{ rejected
										? __( 'Fix the design', 'merchboard' )
										: __( 'Continue', 'merchboard' ) }
								</Link>
							</li>
						);
					} ) }
				</ul>
			);
	}

	return (
		<Card
			title={ __( 'Needs attention', 'merchboard' ) }
			actions={
				<Link to={ path } className="merchboard-card__link">
					{ __( 'My designs', 'merchboard' ) }
				</Link>
			}
		>
			{ content }
		</Card>
	);
}

/**
 * An order line's date in the site's language and the viewer's time zone.
 *
 * @param iso    ISO 8601 date from the API.
 * @param locale WordPress locale.
 */
function dateText( iso: string, locale: string ): string {
	try {
		return new Intl.DateTimeFormat( locale.replace( '_', '-' ), {
			day: 'numeric',
			month: 'short',
		} ).format( new Date( iso ) );
	} catch {
		return iso.slice( 0, 10 );
	}
}

const loadLatest = ( signal: AbortSignal ) => getOrders( 1, LIMIT, signal );

/**
 * The latest order lines (phase 90): the first page of `GET /me/orders`,
 * newest first, with a link to Orders. Only shown when Orders is one of the
 * creator's sections.
 */
export function LatestOrders() {
	const { sections, locale } = useConfig();
	const orders = sectionPath( sections, 'orders' );

	if ( orders === undefined ) {
		return null;
	}

	return <LatestOrderLines path={ orders } locale={ locale } />;
}

function LatestOrderLines( {
	path,
	locale,
}: {
	readonly path: string;
	readonly locale: string;
} ) {
	const { state, retry } = useApi( loadLatest );
	const columns: readonly TableColumn< OrderLine >[] = [
		{
			key: 'order',
			header: __( 'Order', 'merchboard' ),
			render: ( line ) => line.orderNumber,
		},
		{
			key: 'date',
			header: __( 'Date', 'merchboard' ),
			render: ( line ) => (
				<time dateTime={ line.date }>
					{ dateText( line.date, locale ) }
				</time>
			),
		},
		{
			key: 'product',
			header: __( 'Product', 'merchboard' ),
			render: ( line ) =>
				line.productName === ''
					? __( 'Unnamed product', 'merchboard' )
					: line.productName,
		},
		{
			key: 'quantity',
			header: __( 'Quantity', 'merchboard' ),
			render: ( line ) => line.quantity,
			align: 'end',
		},
		{
			key: 'status',
			header: __( 'Status', 'merchboard' ),
			render: ( line ) => (
				<span className="merchboard-badge">{ line.statusLabel }</span>
			),
		},
	];

	let content;

	if ( state.status === 'error' ) {
		content = <ApiErrorState error={ state.error } onRetry={ retry } />;
	} else {
		content = (
			<Table
				caption={ __( 'Latest orders', 'merchboard' ) }
				captionHidden
				columns={ columns }
				rows={ state.status === 'success' ? state.data.items : [] }
				rowKey={ ( line ) => String( line.lineId ) }
				loading={ state.status === 'loading' }
				loadingLabel={ __( 'Loading orders…', 'merchboard' ) }
				empty={
					<EmptyState
						title={ __( 'No orders yet.', 'merchboard' ) }
					/>
				}
			/>
		);
	}

	return (
		<Card
			title={ __( 'Latest orders', 'merchboard' ) }
			actions={
				<Link to={ path } className="merchboard-card__link">
					{ __( 'All orders', 'merchboard' ) }
				</Link>
			}
		>
			{ content }
		</Card>
	);
}
