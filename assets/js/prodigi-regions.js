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
 * picked.
 *
 * A base product's SKU table (step 79.3a): the script shows it a page at a
 * time, searches and filters it, keeps the count of what is in use and each
 * row's status, refuses to save with nothing in use, and sends the SKUs
 * switched on or off by hand as one JSON field. Without it, "Follow the
 * production location again" still works and saving is refused by the
 * server. Every text comes from the page (translated there). No build step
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

	/**
	 * A row's status from its tick box and the production location.
	 *
	 * @param {HTMLTableRowElement} row The row.
	 * @return {string} used, on-hand, off-place or off-hand.
	 */
	function status( row ) {
		const box = row.querySelector( 'input[type="checkbox"]' );
		const byPlace = '1' === row.dataset.placeOff;

		if ( box && box.checked ) {
			return byPlace ? 'on-hand' : 'used';
		}

		return byPlace ? 'off-place' : 'off-hand';
	}

	document
		.querySelectorAll( 'div.merchboard-prodigi-skus' )
		.forEach( ( table ) => {
			const rows = Array.from( table.querySelectorAll( 'tr[data-sku]' ) );
			const page = Number( table.dataset.page ) || 200;
			const search = table.querySelector( '[data-search]' );
			const which = table.querySelector( '[data-status]' );
			const place = table.querySelector( '[data-place]' );
			const more = table.querySelector( '[data-more]' );
			const counter = table.querySelector( '[data-counter] strong' );
			const error = table.querySelector(
				'.merchboard-prodigi-skus-error'
			);
			let labels = {};
			let limit = page;

			try {
				labels = JSON.parse( table.dataset.labels || '{}' );
			} catch {
				labels = {};
			}

			const matches = ( row ) => {
				const text = search ? search.value.trim().toLowerCase() : '';

				if ( text && ! ( row.dataset.search || '' ).includes( text ) ) {
					return false;
				}

				const state = status( row );
				const wanted = which ? which.value : '';
				const at = place ? place.value : '';

				if (
					( 'in' === wanted &&
						'used' !== state &&
						'on-hand' !== state ) ||
					( 'out' === wanted &&
						'off-place' !== state &&
						'off-hand' !== state ) ||
					( wanted &&
						'in' !== wanted &&
						'out' !== wanted &&
						wanted !== state )
				) {
					return false;
				}

				return (
					! at ||
					( row.dataset.places || '' ).split( ' ' ).includes( at )
				);
			};

			const show = () => {
				let found = 0;

				rows.forEach( ( row ) => {
					const hit = matches( row );

					row.hidden = ! hit || found >= limit;
					found += hit ? 1 : 0;
				} );

				if ( more ) {
					more.hidden = found <= limit;
				}
			};

			const count = () => {
				let skus = 0;
				let variants = 0;
				let all = 0;

				rows.forEach( ( row ) => {
					const state = status( row );
					const cell = row.querySelector( '[data-status-text]' );
					const size = Number( row.dataset.variants ) || 0;

					all += size;

					if ( 'used' === state || 'on-hand' === state ) {
						skus += 1;
						variants += size;
					}

					if ( cell && labels[ state ] ) {
						cell.textContent = labels[ state ];
					}
				} );

				if ( counter ) {
					counter.textContent = ( table.dataset.count || '' )
						.replace( '%1$d', String( skus ) )
						.replace( '%2$d', String( rows.length ) )
						.replace( '%3$d', String( variants ) )
						.replace( '%4$d', String( all ) );
				}

				if ( error && skus > 0 ) {
					error.hidden = true;
				}

				return skus;
			};

			[ search, which, place ].forEach( ( control ) => {
				if ( control ) {
					control.addEventListener( 'input', () => {
						limit = page;
						show();
					} );
				}
			} );

			if ( more ) {
				more.addEventListener( 'click', () => {
					limit += page;
					show();
				} );
			}

			table.addEventListener( 'change', ( event ) => {
				if ( event.target.matches( 'tr[data-sku] input' ) ) {
					count();
				}
			} );

			const form = table.closest( 'form' );

			if ( form ) {
				form.addEventListener( 'submit', ( event ) => {
					if ( event.submitter && 'reset' === event.submitter.name ) {
						return;
					}

					if ( 0 === count() ) {
						event.preventDefault();

						if ( error ) {
							error.querySelector( 'p' ).textContent =
								table.dataset.empty || '';
							error.hidden = false;
							error.scrollIntoView( { block: 'center' } );
						}

						return;
					}

					const own = { on: [], off: [] };

					rows.forEach( ( row ) => {
						const state = status( row );

						if ( 'on-hand' === state ) {
							own.on.push( row.dataset.sku );
						} else if ( 'off-hand' === state ) {
							own.off.push( row.dataset.sku );
						}
					} );

					form.elements.prodigi_skus.value = JSON.stringify( own );
				} );
			}

			count();
			show();
		} );
} )();
