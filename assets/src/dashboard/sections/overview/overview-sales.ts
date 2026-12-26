/**
 * The Overview's sales (phase 90, ADR-154): the default period of
 * `GET /me/sales` (the last 30 days by day, as before) and the period of the
 * same length just before it, so every key figure is compared with
 * "previous period". Nothing is computed from other data: both periods come
 * from the same endpoint, and amounts stay decimal strings (compared as
 * BigInt units, never floats).
 */
import { getSales } from '../../api/sales';
import type { ApiResult } from '../../api/client';
import type {
	SalesCurrencyReport,
	SalesQuery,
	SalesReport,
} from '../../types/sales';
import { toUnits } from '../sales/chart-geometry';
import { shownSales } from '../sales/texts';

export interface OverviewSales {
	readonly current: SalesReport;
	/** The previous period; null when it could not be loaded. */
	readonly previous: SalesReport | null;
}

/** Fewer orders than this in the previous period is too small a base for a percentage. */
export const SMALL_BASE = 5;

const DAY = 86_400_000;

/**
 * A `YYYY-MM-DD` date moved by whole days (calendar arithmetic in UTC).
 *
 * @param date Date.
 * @param days Days to add (negative: back).
 */
function shift( date: string, days: number ): string {
	return new Date( Date.parse( `${ date }T00:00:00Z` ) + days * DAY )
		.toISOString()
		.slice( 0, 10 );
}

/**
 * The period of the same length that ends the day before `from`.
 *
 * @param from First day of the current period.
 * @param to   Last day of the current period.
 */
export function previousPeriod( from: string, to: string ): SalesQuery {
	const days =
		Math.round(
			( Date.parse( `${ to }T00:00:00Z` ) -
				Date.parse( `${ from }T00:00:00Z` ) ) /
				DAY
		) + 1;

	return {
		from: shift( from, -days ),
		to: shift( from, -1 ),
		interval: 'day',
	};
}

/**
 * Loads the default period, then the previous one. A failed previous period
 * only takes the comparison away.
 *
 * @param signal Abort signal.
 */
export async function loadOverviewSales(
	signal: AbortSignal
): Promise< ApiResult< OverviewSales > > {
	const current = await getSales( {}, signal );

	if ( ! current.ok ) {
		return current;
	}

	const previous = await getSales(
		previousPeriod( current.data.from, current.data.to ),
		signal
	);

	return {
		ok: true,
		data: {
			current: current.data,
			previous: previous.ok ? previous.data : null,
		},
	};
}

/**
 * The previous period's block of the same currency, when it can be
 * compared: the same number of days and the same VAT basis.
 *
 * @param entry    The current period's currency.
 * @param previous The previous period.
 */
export function comparable(
	entry: SalesCurrencyReport,
	previous: SalesReport | null
): SalesCurrencyReport | null {
	const match = previous?.currencies.find(
		( item ) => item.currency === entry.currency
	);

	if ( previous === null || previous === undefined ) {
		return null;
	}

	if ( match === undefined ) {
		// No sales at all in the previous period: zeros of the same basis.
		return {
			...entry,
			totals: {
				...entry.totals,
				netSales: '0.0000',
				sales: '0.0000',
				adjustments: '0.0000',
				units: 0,
				orders: 0,
				netSalesInclVat: entry.vatIncluded ? '0.0000' : null,
				salesInclVat: entry.vatIncluded ? '0.0000' : null,
				adjustmentsInclVat: entry.vatIncluded ? '0.0000' : null,
			},
			series: entry.series.map( ( point ) => ( {
				...point,
				netSales: '0.0000',
				netSalesInclVat: entry.vatIncluded ? '0.0000' : null,
				units: 0,
				orders: 0,
			} ) ),
			products: [],
			profit: null,
		};
	}

	return match.vatIncluded === entry.vatIncluded &&
		match.series.length === entry.series.length
		? match
		: null;
}

export type Delta =
	| { readonly kind: 'up' | 'down' | 'flat'; readonly percent: number }
	| { readonly kind: 'was' };

/**
 * The change from the previous value. A small or empty base gives "was",
 * never a large percentage.
 *
 * @param current  Current value (BigInt units or a count).
 * @param previous Previous value.
 * @param small    Whether the previous period is too small a base.
 */
export function delta(
	current: bigint,
	previous: bigint,
	small: boolean
): Delta {
	if ( small || previous <= 0n ) {
		return { kind: 'was' };
	}

	// Tenths of a percent with integer arithmetic, then whole percent.
	const tenths = ( ( current - previous ) * 1000n ) / previous;
	const percent = Math.round( Number( tenths ) / 10 );

	if ( percent === 0 ) {
		return { kind: 'flat', percent: 0 };
	}

	return { kind: percent > 0 ? 'up' : 'down', percent: Math.abs( percent ) };
}

/**
 * The shown sales amount of a block or a point in BigInt units.
 *
 * @param amounts                 Amounts.
 * @param amounts.netSales        Excl. VAT.
 * @param amounts.netSalesInclVat Incl. VAT, or null.
 * @param vatIncluded             Whether the currency's amounts include VAT.
 */
export function salesUnits(
	amounts: {
		readonly netSales: string;
		readonly netSalesInclVat: string | null;
	},
	vatIncluded: boolean
): bigint {
	return toUnits( shownSales( amounts, vatIncluded ) );
}
