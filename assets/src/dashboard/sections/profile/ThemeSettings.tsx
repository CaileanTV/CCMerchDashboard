import { useCallback, useId, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { ApiErrorState } from '../../components/ApiErrorState';
import { Card } from '../../components/Card';
import { Toast } from '../../components/Toast';
import { useThemePreference } from '../../hooks/useThemePreference';
import { THEMES, isTheme, readTheme, themeLabel } from '../../theme/themes';
import type { ThemeChoice } from '../../theme/themes';

/** Option value for "follow the device" (no explicit theme). */
const SYSTEM = 'system';

/** The cards in display order: the themes, then following the device. */
const CHOICES: readonly string[] = [ ...THEMES, SYSTEM ];

/**
 * The name of a card.
 *
 * @param value Theme or SYSTEM.
 */
function choiceLabel( value: string ): string {
	return isTheme( value )
		? themeLabel( value )
		: __( 'Follow your device', 'merchboard' );
}

/**
 * The user's dashboard theme (ADR-154): three cards as native radio buttons,
 * Light, Dark and Follow your device, each with a small picture of the theme.
 * A choice is applied at once and saved with `PATCH /me/preferences`; a failed
 * save restores the saved theme and shows the standard error with a retry.
 * The current choice comes from the server-rendered `data-theme` on <html>.
 */
export function ThemeSettings() {
	const [ toast, setToast ] = useState< string | null >( null );
	const dismissToast = useCallback( () => setToast( null ), [] );
	const onSaved = useCallback(
		() => setToast( __( 'Theme saved.', 'merchboard' ) ),
		[]
	);
	const [ initial ] = useState( () => readTheme() );
	const { selected, error, choose, retry } = useThemePreference(
		initial,
		onSaved
	);
	const name = useId();
	const helpId = `${ name }-help`;
	const current = selected ?? SYSTEM;

	return (
		<Card title={ __( 'Appearance', 'merchboard' ) }>
			{ error !== null && (
				<ApiErrorState error={ error } onRetry={ retry } />
			) }
			<fieldset className="merchboard-themes" aria-describedby={ helpId }>
				<legend className="merchboard-field__label">
					{ __( 'Theme', 'merchboard' ) }
				</legend>
				<div className="merchboard-themes__cards">
					{ CHOICES.map( ( value ) => (
						<label
							key={ value }
							className="merchboard-theme-card"
							htmlFor={ `${ name }-${ value }` }
						>
							<input
								id={ `${ name }-${ value }` }
								type="radio"
								className="merchboard-theme-card__input"
								name={ name }
								value={ value }
								checked={ current === value }
								onChange={ () => {
									const choice: ThemeChoice = isTheme( value )
										? value
										: null;
									choose( choice );
								} }
							/>
							<span
								className={ `merchboard-theme-card__picture merchboard-theme-card__picture--${ value }` }
								aria-hidden="true"
							>
								<span />
								<span />
							</span>
							<span className="merchboard-theme-card__name">
								{ choiceLabel( value ) }
							</span>
						</label>
					) ) }
				</div>
				<p id={ helpId } className="merchboard-field__help">
					{ __(
						'Follow your device uses light or dark as set on your device.',
						'merchboard'
					) }
				</p>
			</fieldset>
			<Toast message={ toast } onDismiss={ dismissToast } />
		</Card>
	);
}
