/*
 * Questions → Queue: drag rows to reorder; the hidden order[] inputs follow the rows. Until the
 * order is saved, the Up next tab has a dot and leaving the page asks first.
 */
jQuery( function ( $ ) {
	const $queue = $( '.pq-queue' );
	if ( ! $queue.length ) {
		return;
	}
	const $tab = $( '#pq-tab-next-tab' );
	let changed = false;

	const mark = () => $tab.toggleClass( 'wpf-tabs__tab--changed', changed );

	$queue.sortable( {
		handle: '.pq-row__handle',
		axis: 'y',
		placeholder: 'pq-row pq-row--placeholder',
		update() {
			changed = true;
			$queue.addClass( 'pq-queue--changed' );
			mark();
		},
	} );
	// The tabs clear the dot when anything is typed: they don't watch forms inside a tab.
	$( '#pq-queue-tabs' ).on( 'wpf-tabs:change', mark );

	$queue.closest( 'form' ).on( 'submit', () => {
		changed = false;
	} );
	window.addEventListener( 'beforeunload', ( e ) => {
		if ( changed ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );
} );
