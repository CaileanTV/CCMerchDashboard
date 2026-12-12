/**
 * The "Production location" choice of Prodigi's variants (step 79.3, ADR-139).
 *
 * Progressive enhancement: without this script the tick boxes work and the
 * order is the one shown. With it, the arrows move a location up or down
 * (the order is the priority), "Choose all" and "Clear" tick or untick every
 * location, and a form without a ticked location is not sent (the server
 * refuses it too). On the import list the choice filters the products at
 * once: each product's count of usable variants follows the choice, a
 * product without any is hidden, and the choice goes with the product
 * picked. Every text comes from the page (translated there). No build step
 * and no dependencies.
 */
( function () {
	/**
	 * The ticked locations, in the list's order.
	 *
	 * @param {HTMLElement} picker The fieldset.
	 * @return {string[]} Codes.
	 */
	function chosen( picker ) {
		return Array.from(
			picker.querySelectorAll( 'input[name="prodigi_regions[]"]:checked' )
		).map( ( box ) => box.value );
	}

	/**
	 * The chosen mode.
	 *
	 * @param {HTMLElement} picker The fieldset.
	 * @return {string} `only` or `prefer`.
	 */
	function mode( picker ) {
		const box = picker.querySelector(
			'input[name="prodigi_region_mode"]:checked'
		);

		return box && 'prefer' === box.value ? 'prefer' : 'only';
	}

	/**
	 * How many variants can be used under a choice.
	 *
	 * @param {Object<string, number>} counts  Variants by their locations joined by a space.
	 * @param {string[]}               regions The chosen locations.
	 * @param {string}                 how     `only` or `prefer`.
	 * @return {number} The count.
	 */
	function usable( counts, regions, how ) {
		let sum = 0;

		Object.keys( counts ).forEach( ( places ) => {
			const made = '' === places ? [] : places.split( ' ' );

			if (
				'prefer' === how ||
				0 === made.length ||
				made.some( ( place ) => regions.includes( place ) )
			) {
				sum += Number( counts[ places ] ) || 0;
			}
		} );

		return sum;
	}

	/**
	 * Filters the import list by the choice.
	 *
	 * @param {HTMLElement} picker The fieldset.
	 */
	function filter( picker ) {
		const list = document.getElementById( picker.dataset.filter || '' );

		if ( ! list ) {
			return;
		}

		const regions = chosen( picker );
		const how = mode( picker );
		const format = list.dataset.count || '%1$d / %2$d';
		let shown = 0;

		list.querySelectorAll( 'li[data-places]' ).forEach( ( card ) => {
			let counts = {};

			try {
				counts = JSON.parse( card.dataset.places || '{}' );
			} catch {
				counts = {};
			}

			const count = usable( counts, regions, how );
			const label = card.querySelector( '[data-usable]' );
			const link = card.querySelector( 'a[href]' );

			card.hidden = 0 === count;
			shown += card.hidden ? 0 : 1;

			if ( label ) {
				label.textContent = format
					.replace( '%1$d', String( count ) )
					.replace( '%2$d', card.dataset.total || '0' );
			}

			if ( link ) {
				const url = new URL( link.href, window.location.href );

				url.searchParams.delete( 'prodigi_regions[]' );
				regions.forEach( ( place ) =>
					url.searchParams.append( 'prodigi_regions[]', place )
				);
				url.searchParams.set( 'prodigi_region_mode', how );
				link.href = url.toString();
			}
		} );

		const none = list.nextElementSibling;

		if ( none && none.hasAttribute( 'data-none-shown' ) ) {
			none.hidden = shown > 0;
		}
	}

	/**
	 * Shows or clears the message of an empty choice.
	 *
	 * @param {HTMLElement} picker The fieldset.
	 * @return {boolean} Whether a location is ticked.
	 */
	function check( picker ) {
		const error = picker.querySelector(
			'.merchboard-prodigi-regions-error'
		);
		const ok = chosen( picker ).length > 0;

		if ( error ) {
			error.textContent = ok ? '' : picker.dataset.empty || '';
			error.hidden = ok;
		}

		return ok;
	}

	document
		.querySelectorAll( 'fieldset.merchboard-prodigi-regions' )
		.forEach( ( picker ) => {
			const changed = () => {
				check( picker );
				filter( picker );
			};

			picker.addEventListener( 'click', ( event ) => {
				const button = event.target.closest( 'button' );

				if ( ! button || ! picker.contains( button ) ) {
					return;
				}

				const row = button.closest( 'li' );

				if ( button.dataset.move && row ) {
					const other =
						'up' === button.dataset.move
							? row.previousElementSibling
							: row.nextElementSibling;

					if ( other ) {
						if ( 'up' === button.dataset.move ) {
							other.before( row );
						} else {
							other.after( row );
						}

						button.focus();
					}
				} else if ( button.dataset.all || button.dataset.clear ) {
					picker
						.querySelectorAll( 'input[name="prodigi_regions[]"]' )
						.forEach( ( box ) => {
							box.checked = Boolean( button.dataset.all );
						} );
				} else {
					return;
				}

				changed();
			} );
			picker.addEventListener( 'change', changed );

			const form = picker.closest( 'form' );

			if ( form ) {
				form.addEventListener( 'submit', ( event ) => {
					if ( ! check( picker ) ) {
						event.preventDefault();
						picker.scrollIntoView( { block: 'center' } );
					}
				} );
			}

			filter( picker );
		} );
} )();
