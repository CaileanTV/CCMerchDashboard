/**
 * The phone model the product's main image shows (ADR-160): the first of the
 * design's sizes. Every model is made; this only decides the photo.
 */
import { useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { mainModels, withMainModel } from '../../api/designer';
import type { DesignerBase } from '../../api/designer';

export interface MainModelProps {
	readonly base: DesignerBase;
	readonly colors: readonly string[];
	readonly sizes: readonly string[];
	readonly onSizes: ( value: readonly string[] ) => void;
	/** While the photos of the model shown are being made. */
	readonly disabled?: boolean;
}

/**
 * The choice; nothing on other products or with one model.
 *
 * @param props Props.
 */
export function MainModel( props: MainModelProps ) {
	const { base, colors, sizes, onSizes } = props;
	const id = useId();
	const main = sizes[ 0 ] ?? '';
	const offered = mainModels( base, colors );
	// The stored one is always shown, also when a finish does not have it.
	const models = offered.includes( main )
		? offered
		: base.sizes.filter(
				( size ) => size === main || offered.includes( size )
			);

	if ( base.everySize !== true || models.length < 2 ) {
		return null;
	}

	return (
		<div className="merchboard-field">
			<label className="merchboard-field__label" htmlFor={ id }>
				{ __( 'Phone model on the main image', 'merchboard' ) }
			</label>
			<select
				id={ id }
				className="merchboard-input"
				value={ main }
				disabled={ props.disabled === true }
				onChange={ ( event ) =>
					onSizes( withMainModel( base, event.target.value ) )
				}
			>
				{ models.map( ( size ) => (
					<option key={ size } value={ size }>
						{ size }
					</option>
				) ) }
			</select>
		</div>
	);
}
