/* Questions → Help: copy the site details. */
( function () {
	const box = document.getElementById( 'pq-help-details' );
	const button = document.getElementById( 'pq-help-copy' );
	const status = document.getElementById( 'pq-help-copied' );
	if ( ! box || ! button || ! status ) {
		return;
	}
	button.addEventListener( 'click', async () => {
		try {
			await navigator.clipboard.writeText( box.value );
			status.textContent = window.pulseQuestionHelp.copied;
		} catch ( e ) {
			// No clipboard access (such as a site without https): leave it selected to copy by hand.
			box.focus();
			box.select();
			status.textContent = window.pulseQuestionHelp.manual;
		}
	} );
}() );
