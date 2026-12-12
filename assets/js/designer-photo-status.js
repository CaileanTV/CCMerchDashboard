/**
 * Keeps the bar of a base product's photos from the provider up to date
 * (how far the job is and about how long is left).
 *
 * Progressive enhancement: without this script the state shows when the
 * page is reloaded. The state comes from admin-ajax.php (action
 * merchboard_base_photo_status, nonce and capability checked server-side)
 * as HTML the server has escaped. When the job has ended, the page is
 * reloaded to show the photos. No build step and no dependencies.
 */
( function () {
	const config = window.merchboardPhotoStatus;
	const panel = document.getElementById( 'merchboard-photo-status' );
	const INTERVAL = 10000;

	if ( ! config || ! panel ) {
		return;
	}

	/**
	 * Fetches the state and looks again unless the job has ended.
	 */
	async function update() {
		const query = new URLSearchParams( {
			action: config.action,
			nonce: config.nonce,
			base: config.base,
		} );

		try {
			const response = await fetch( `${ config.url }?${ query }`, {
				credentials: 'same-origin',
			} );
			const answer = await response.json();

			if ( answer.success ) {
				panel.innerHTML = answer.data.html;

				if ( 'running' !== answer.data.state ) {
					window.location.reload();

					return;
				}
			}
		} catch {
			// A failed look is tried again at the next interval.
		}

		window.setTimeout( update, INTERVAL );
	}

	window.setTimeout( update, INTERVAL );
} )();
