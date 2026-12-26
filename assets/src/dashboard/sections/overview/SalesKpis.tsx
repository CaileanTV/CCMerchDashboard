import { __, sprintf } from '@wordpress/i18n';

import type { ApiError } from '../../api/client';
import { useConfig } from '../../app/config-context';
import { Link } from '../../app/router';
import { ApiErrorState } from '../../components/ApiErrorState';
import { Card } from '../../components/Card';
import { EmptyState } from '../../components/EmptyState';
import { ProfitLegend } from '../../components/ProfitValue';
import { Skeleton } from '../../components/Skeleton';
import type { ApiState } from '../../hooks/useApi';
import { SalesFigures } from '../sales/SalesFigures';
import { dayText } from '../sales/format';
import {
	salesExplanation,
	notAvailableText,
	perCurrencyNote,
} from '../sales/texts';
import { BestSellers } from './OverviewLists';
import { SalesTrend } from './SalesTrend';
import { comparable } from './overview-sales';
import type { OverviewSales } from './overview-sales';

/**
 * Whether the error means the shop has no sales route (no WooCommerce).
 *
 * @param error API error.
 */
function noRoute( error: ApiError ): boolean {
	return error.kind === 'not_found' && error.code === 'rest_no_route';
}

function Figures( { sales }: { readonly sales: OverviewSales } ) {
	const { locale } = useConfig();
	const summary = sales.current;
	const several = summary.currencies.length > 1;

	return (
		<>
			<p className="merchboard-overview__period">
				{ sprintf(
					/* translators: 1: first day, 2: last day (both included). */
					__( 'Last 30 days: %1$s – %2$s', 'merchboard' ),
					dayText( summary.from, locale ),
					dayText( summary.to, locale )
				) }
			</p>
			<p className="merchboard-overview__explanation">
				{ salesExplanation() }
			</p>
			{ summary.currencies.length === 0 && (
				<EmptyState
					title={ __(
						'No sales in the last 30 days.',
						'merchboard'
					) }
					description={ __(
						'Sales of your products will appear here.',
						'merchboard'
					) }
				/>
			) }
			{ several && (
				<p className="merchboard-overview__explanation">
					{ perCurrencyNote() }
				</p>
			) }
			{ summary.currencies.map( ( entry ) => {
				const trend = {
					current: entry,
					previous: comparable( entry, sales.previous ),
				};

				return several ? (
					<section
						key={ entry.currency }
						className="merchboard-kpi-currency"
						aria-labelledby={ `merchboard-kpi-${ entry.currency }` }
					>
						<h3
							id={ `merchboard-kpi-${ entry.currency }` }
							className="merchboard-kpi-currency__title"
						>
							{ entry.currency }
						</h3>
						<SalesFigures
							entry={ entry }
							locale={ locale }
							labelLevel="h4"
							withProfit
							trend={ trend }
						/>
					</section>
				) : (
					<SalesFigures
						key={ entry.currency }
						entry={ entry }
						locale={ locale }
						labelLevel="h3"
						withProfit
						trend={ trend }
					/>
				);
			} ) }
			{ summary.currencies.length > 0 && (
				<>
					<p className="merchboard-overview__explanation">
						{ __(
							'Profit applies to the same 30 days as the sales figures.',
							'merchboard'
						) }
					</p>
					<ProfitLegend />
				</>
			) }
		</>
	);
}

export interface OverviewSalesProps {
	readonly state: ApiState< OverviewSales >;
	readonly retry: () => void;
}

/**
 * The Overview's key figures (ADR-040 pkt. 12, 14): net sales, units,
 * orders and the creator's profit (ADR-050) of the default period from
 * `GET /me/sales`, one set per currency and never summed across currencies,
 * each with "vs previous period" (phase 90) from the period before it.
 * Incomplete or unknown profit is never shown as an amount. Without
 * WooCommerce the route does not exist (404 `rest_no_route`); that is not an
 * error but "not available".
 *
 * @param props       Props.
 * @param props.state The Overview's sales.
 * @param props.retry Loads them again.
 */
export function SalesKpis( { state, retry }: OverviewSalesProps ) {
	if ( state.status === 'loading' ) {
		return (
			<Skeleton
				label={ __( 'Loading key figures…', 'merchboard' ) }
				lines={ 2 }
			/>
		);
	}

	if ( state.status === 'error' ) {
		if ( noRoute( state.error ) ) {
			return <EmptyState title={ notAvailableText() } />;
		}

		return <ApiErrorState error={ state.error } onRetry={ retry } />;
	}

	return <Figures sales={ state.data } />;
}

/**
 * The sales per day and the best sellers beside it (phase 90), one pair per
 * currency. Nothing while the key figures load or fail: they say so.
 *
 * @param props       Props.
 * @param props.state The Overview's sales.
 */
export function SalesDetails( {
	state,
}: {
	readonly state: ApiState< OverviewSales >;
} ) {
	const { locale, sections } = useConfig();
	const salesPath = sections.find(
		( section ) => section.id === 'sales'
	)?.path;

	if ( state.status !== 'success' ) {
		return null;
	}

	const several = state.data.current.currencies.length > 1;

	return (
		<>
			{ state.data.current.currencies.map( ( entry ) => (
				<div
					key={ entry.currency }
					className="merchboard-overview__pair"
				>
					<Card
						title={
							several
								? sprintf(
										/* translators: %s: currency code. */
										__(
											'Sales per day (%s)',
											'merchboard'
										),
										entry.currency
									)
								: __( 'Sales per day', 'merchboard' )
						}
						{ ...( salesPath === undefined
							? {}
							: {
									actions: (
										<Link
											to={ salesPath }
											className="merchboard-card__link"
										>
											{ __( 'See sales', 'merchboard' ) }
										</Link>
									),
								} ) }
					>
						<SalesTrend
							entry={ entry }
							previous={ comparable(
								entry,
								state.data.previous
							) }
							locale={ locale }
						/>
					</Card>
					<Card
						title={
							several
								? sprintf(
										/* translators: %s: currency code. */
										__( 'Best sellers (%s)', 'merchboard' ),
										entry.currency
									)
								: __( 'Best sellers', 'merchboard' )
						}
					>
						<BestSellers entry={ entry } locale={ locale } />
					</Card>
				</div>
			) ) }
		</>
	);
}
