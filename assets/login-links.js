/* Pulse Question log-in links: each points at one plain address for the whole site, so search
 * engines don't find a log-in address per question. When a visitor uses one (click, tap, middle
 * click, keyboard or "copy link"), this adds the page to come back to from data-pq-back. */
( function () {
	const prepare = ( event ) => {
		const target = event.target;
		const link = target && target.closest ? target.closest( 'a[data-pq-back]' ) : null;
		if ( ! link || link.dataset.pqReady ) {
			return;
		}
		const url = new URL( link.href, window.location.href );
		url.searchParams.delete( 'pulse_question_return' );
		url.searchParams.set( 'redirect_to', link.dataset.pqBack );
		link.href = url.toString();
		link.dataset.pqReady = '1';
	};
	[ 'pointerdown', 'focusin', 'click' ].forEach( ( type ) => document.addEventListener( type, prepare, true ) );
} )();
