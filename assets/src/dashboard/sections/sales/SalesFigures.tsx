import { __, _x, sprintf } from '@wordpress/i18n';
import type { ReactNode } from 'react';

import { ProfitValue } from '../../components/ProfitValue';
import type {
	SalesCurrencyReport,
	SalesCurrencyTotals,
} from '../../types/sales';
import { SMALL_BASE, delta, salesUnits } from '../overview/overview-sales';
import type { Delta } from '../overview/overview-sales';
import { chartGeometry } from './chart-geometry';
import { countText, moneyText } from './format';
import { missingVatNote, salesLabel, shownSales } from './texts';

/**
 * The change from the previous period under a key figure: a chip with the
 * direction and percent, or "was …" on a small base.
 *
 * @param props          Props.
 * @param props.change   The change.
 * @param props.previous The previous value as text.
 */
function DeltaLine( {
	change,
	previous,
}: {
	readonly change: Delta;
	readonly previous: string;
} ) {
	if ( change.kind === 'was' ) {
		return (
			<p className="merchboard-kpi__delta">
				{ sprintf(
					/* translators: %s: the previous period's value. */
					__( 'was %s', 'merchboard' ),
					previous
				) }
			</p>
		);
	}

	let direction: string = _x(
		'Unchanged',
		'change from the previous period',
		'merchboard'
	);

	if ( change.kind === 'up' ) {
		direction = _x( 'Up', 'change from the previous period', 'merchboard' );
	} else if ( change.kind === 'down' ) {
		direction = _x(
			'Down',
			'change from the previous period',
			'merchboard'
		);
	}

	let arrow = '';

	if ( change.kind === 'up' ) {
		arrow = '↑ ';
	} else if ( change.kind === 'down' ) {
		arrow = '↓ ';
	}

	return (
		<p className="merchboard-kpi__delta">
			<span
				className={ `merchboard-delta merchboard-delta--${ change.kind }` }
				title={ sprintf(
					/* translators: %s: the previous period's value. */
					__( 'Previous period: %s', 'merchboard' ),
					previous
				) }
			>
				<span className="merchboard-visually-hidden">
					{ direction }{ ' ' }
				</span>
				<span aria-hidden="true">{ arrow }</span>
				{ sprintf(
					/* translators: %d: change in percent. */
					__( '%d %%', 'merchboard' ),
					change.percent
				) }
			</span>{ ' ' }
			{ __( 'vs previous period', 'merchboard' ) }
		</p>
	);
}

/**
 * A row of small columns, one per day, the last one solid. Decorative: the
 * figure above it is the value.
 *
 * @param props         Props.
 * @param props.amounts Amounts per day as decimal strings.
 */
function Sparkline( { amounts }: { readonly amounts: readonly string[] } ) {
	const geometry = chartGeometry( amounts );
	const last = amounts.length - 1;

	return (
		<svg
			className="merchboard-kpi__spark"
			viewBox={ `0 0 ${ geometry.width } ${ geometry.height }` }
			preserveAspectRatio="none"
			aria-hidden="true"
			focusable="false"
		>
			{ geometry.columns.map( ( column ) => (
				<rect
					key={ column.index }
					className={
						column.index === last
							? 'merchboard-kpi__spark-last'
							: undefined
					}
					x={ column.x }
					y={ column.y }
					width={ column.width }
					height={ column.height }
				/>
			) ) }
		</svg>
	);
}

/**
 * A count as a four-decimal amount, for the chart geometry.
 *
 * @param value Count.
 */
function countAmount( value: number ): string {
	return `${ value }.0000`;
}

export interface SalesFiguresProps {
	readonly entry: SalesCurrencyTotals;
	readonly locale: string;
	/** Heading level of the labels, under the surrounding heading. */
	readonly labelLevel: 'h3' | 'h4';
	/** Also show the period's profit (ADR-050); the Sales section and the Overview do. */
	readonly withProfit?: boolean;
	/**
	 * The Overview (phase 90): the period's days for the small columns and
	 * the previous period for "vs previous period" (null: no comparison).
	 */
	readonly trend?: {
		readonly current: SalesCurrencyReport;
		readonly previous: SalesCurrencyReport | null;
	};
}

/**
 * The key figures of one currency (ADR-040 pkt. 14, ADR-053): sales incl.
 * VAT (excl. VAT, labelled and explained, when a row lacks its stored VAT),
 * units and orders, exactly as the API sends them, and with `withProfit` the
 * creator's profit as a separate figure. Used by the Overview and the Sales
 * section, both with the profit.
 */
export function SalesFigures( {
	entry,
	locale,
	labelLevel,
	withProfit = false,
	trend,
}: SalesFiguresProps ) {
	const Label = labelLevel;
	const previous = trend?.previous ?? null;
	const small = previous !== null && previous.totals.orders < SMALL_BASE;
	const series = trend?.current.series ?? [];
	const figures: {
		id: string;
		label: string;
		value: ReactNode;
		change?: ReactNode;
		spark?: readonly string[];
	}[] = [
		{
			id: 'net-sales',
			label: salesLabel( entry.vatIncluded ),
			value: moneyText(
				shownSales( entry.totals, entry.vatIncluded ),
				entry.currency,
				locale
			),
			...( previous === null
				? {}
				: {
						change: (
							<DeltaLine
								change={ delta(
									salesUnits(
										entry.totals,
										entry.vatIncluded
									),
									salesUnits(
										previous.totals,
										previous.vatIncluded
									),
									small
								) }
								previous={ moneyText(
									shownSales(
										previous.totals,
										previous.vatIncluded
									),
									entry.currency,
									locale
								) }
							/>
						),
					} ),
			...( series.length > 1
				? {
						spark: series.map( ( point ) =>
							shownSales( point, entry.vatIncluded )
						),
					}
				: {} ),
		},
		{
			id: 'units',
			label: __( 'Units', 'merchboard' ),
			value: countText( entry.totals.units, locale ),
			...( previous === null
				? {}
				: {
						change: (
							<DeltaLine
								change={ delta(
									BigInt( entry.totals.units ),
									BigInt( previous.totals.units ),
									small
								) }
								previous={ countText(
									previous.totals.units,
									locale
								) }
							/>
						),
					} ),
			...( series.length > 1
				? {
						spark: series.map( ( point ) =>
							countAmount( point.units )
						),
					}
				: {} ),
		},
		{
			id: 'orders',
			label: __( 'Orders', 'merchboard' ),
			value: countText( entry.totals.orders, locale ),
			...( previous === null
				? {}
				: {
						change: (
							<DeltaLine
								change={ delta(
									BigInt( entry.totals.orders ),
									BigInt( previous.totals.orders ),
									small
								) }
								previous={ countText(
									previous.totals.orders,
									locale
								) }
							/>
						),
					} ),
			...( series.length > 1
				? {
						spark: series.map( ( point ) =>
							countAmount( point.orders )
						),
					}
				: {} ),
		},
	];

	if ( withProfit ) {
		// Separate from the sales figures: the creator's realized profit,
		// never an amount when incomplete or unknown.
		figures.push( {
			id: 'profit',
			label: __( 'Profit', 'merchboard' ),
			value: <ProfitValue profit={ entry.profit } />,
		} );
	}

	return (
		<>
			{ ! entry.vatIncluded && (
				<p className="merchboard-sales__vat-note">
					{ missingVatNote() }
				</p>
			) }
			<ul className="merchboard-kpi-grid">
				{ figures.map( ( figure ) => (
					<li
						key={ figure.id }
						className={ `merchboard-card merchboard-kpi merchboard-kpi--${ figure.id }` }
					>
						<Label className="merchboard-kpi__label">
							{ figure.label }
						</Label>
						<p className="merchboard-kpi__value">
							{ figure.value }
						</p>
						{ figure.change }
						{ figure.spark !== undefined && (
							<Sparkline amounts={ figure.spark } />
						) }
					</li>
				) ) }
			</ul>
		</>
	);
}
