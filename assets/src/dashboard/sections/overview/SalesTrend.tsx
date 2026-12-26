import { __, sprintf } from '@wordpress/i18n';

import type { SalesCurrencyReport } from '../../types/sales';
import { HEIGHT, SLOT, chartGeometry } from '../sales/chart-geometry';
import { dayText, moneyText } from '../sales/format';
import { salesLabel, shownSales } from '../sales/texts';

export interface SalesTrendProps {
	readonly entry: SalesCurrencyReport;
	/** The previous period of the same length and VAT basis, or null. */
	readonly previous: SalesCurrencyReport | null;
	readonly locale: string;
}

/**
 * The Overview's sales per day (phase 90, ADR-154): a column per day of the
 * period from a zero baseline (ADR-041), and the previous period of the same
 * length as a dashed grey line on the same scale. Each column names its day
 * and amount on hover; the Sales section has the same figures as a table.
 *
 * @param props          Props.
 * @param props.entry    The currency's current period.
 * @param props.previous The previous period, or null.
 * @param props.locale   WordPress locale.
 */
export function SalesTrend( { entry, previous, locale }: SalesTrendProps ) {
	const days = entry.series.length;
	const current = entry.series.map( ( point ) =>
		shownSales( point, entry.vatIncluded )
	);
	const before =
		previous?.series.map( ( point ) =>
			shownSales( point, previous.vatIncluded )
		) ?? [];
	// One scale for both periods, so the line and the columns compare.
	const geometry = chartGeometry( [ ...current, ...before ] );
	const columns = geometry.columns.filter(
		( column ) => column.index < days
	);
	const line = before
		.map( ( _amount, index ) => {
			const column = geometry.columns.find(
				( item ) => item.index === days + index
			);
			let y = geometry.baseline;

			if ( column !== undefined ) {
				y = column.negative ? column.y + column.height : column.y;
			}

			return `${ index * SLOT + SLOT / 2 },${ y }`;
		} )
		.join( ' ' );
	const first = entry.series[ 0 ];
	const last = entry.series[ days - 1 ];
	const max =
		geometry.maxIndex === null
			? null
			: [ ...current, ...before ][ geometry.maxIndex ];

	return (
		<figure className="merchboard-trend">
			<figcaption className="merchboard-trend__caption">
				<span className="merchboard-trend__label">
					{ sprintf(
						/* translators: %s: "Sales (incl. VAT)" or "Net sales (excl. VAT)". */
						__( '%s per day', 'merchboard' ),
						salesLabel( entry.vatIncluded )
					) }
				</span>
				<span className="merchboard-trend__legend" aria-hidden="true">
					<span>
						<i className="merchboard-trend__key" />
						{ __( 'This period', 'merchboard' ) }
					</span>
					{ previous !== null && (
						<span>
							<i className="merchboard-trend__key merchboard-trend__key--previous" />
							{ __( 'Previous period', 'merchboard' ) }
						</span>
					) }
				</span>
			</figcaption>
			<div className="merchboard-trend__plot">
				{ max !== null && max !== undefined && (
					<span className="merchboard-trend__max" aria-hidden="true">
						{ moneyText( max, entry.currency, locale ) }
					</span>
				) }
				<svg
					className="merchboard-trend__svg"
					viewBox={ `0 0 ${ days * SLOT } ${ HEIGHT }` }
					preserveAspectRatio="none"
					role="img"
					aria-label={ sprintf(
						/* translators: 1: first day, 2: last day. */
						__(
							'Sales per day from %1$s to %2$s. The Sales page has the figures as a table.',
							'merchboard'
						),
						first === undefined
							? ''
							: dayText( first.start, locale ),
						last === undefined ? '' : dayText( last.end, locale )
					) }
				>
					<line
						className="merchboard-trend__baseline"
						x1="0"
						x2={ days * SLOT }
						y1={ geometry.baseline }
						y2={ geometry.baseline }
						vectorEffect="non-scaling-stroke"
					/>
					{ columns.map( ( column ) => {
						const point = entry.series[ column.index ];

						return (
							<rect
								key={ column.index }
								className={
									column.negative
										? 'merchboard-trend__column merchboard-trend__column--negative'
										: 'merchboard-trend__column'
								}
								x={ column.x }
								y={ column.y }
								width={ column.width }
								height={ column.height }
							>
								{ point !== undefined && (
									<title>
										{ `${ dayText(
											point.start,
											locale
										) }: ${ moneyText(
											shownSales(
												point,
												entry.vatIncluded
											),
											entry.currency,
											locale
										) }` }
									</title>
								) }
							</rect>
						);
					} ) }
					{ previous !== null && line !== '' && (
						<polyline
							className="merchboard-trend__previous"
							points={ line }
							vectorEffect="non-scaling-stroke"
						/>
					) }
				</svg>
			</div>
			{ first !== undefined && last !== undefined && (
				<div className="merchboard-trend__axis" aria-hidden="true">
					<span>{ dayText( first.start, locale ) }</span>
					<span>{ dayText( last.end, locale ) }</span>
				</div>
			) }
		</figure>
	);
}
