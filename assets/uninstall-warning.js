/**
 * Settings: the red mark on the Uninstall tab, and the question before saving with its box ticked.
 * The dialog says which form, field and tab it's about.
 */
( function () {
	var warning = document.querySelector( '.pq-warning' );
	var form = warning && document.getElementById( warning.dataset.form );
	var box = form && form.querySelector( '[name="' + warning.dataset.field + '"]' );
	var tabs = warning && document.getElementById( warning.dataset.tabs );
	var tab = warning && document.getElementById( warning.dataset.tab + '-tab' );
	if ( ! box || ! tabs || ! tab ) {
		return;
	}

	var mark = tab.querySelector( '.wpf-tabs__attention' );
	if ( mark ) {
		mark.title = warning.dataset.mark;
		mark.setAttribute( 'aria-label', warning.dataset.mark );
	}
	function showMark() {
		tab.classList.toggle( 'wpf-tabs__tab--attention', box.checked );
	}
	box.addEventListener( 'change', showMark );
	showMark(); // The browser can restore a tick after a reload.

	var answered = false;
	// While capturing, so the tabs don't count a save that's stopped here.
	document.addEventListener( 'submit', function ( e ) {
		if ( e.target !== form || answered || ! box.checked ) {
			return;
		}
		e.preventDefault();
		e.stopPropagation();
		if ( warning.showModal ) {
			if ( ! warning.open ) {
				warning.showModal();
			}
		} else if ( window.confirm( warning.querySelector( 'h2' ).textContent ) ) {
			save();
		}
	}, true );

	function save() {
		answered = true;
		form.querySelector( '[type="submit"]:not([form])' ).click();
		answered = false; // If the browser stopped the save, ask again next time.
	}

	// Back to the box they were asked about, with nothing saved.
	function goBack() {
		tabs.dispatchEvent( new CustomEvent( 'wpf-tabs:open', { detail: { id: warning.dataset.tab } } ) );
		setTimeout( function () { box.focus(); } );
	}
	warning.addEventListener( 'cancel', goBack ); // Escape.

	warning.addEventListener( 'click', function ( e ) {
		var button = e.target.closest( '[data-answer]' );
		if ( ! button ) {
			return;
		}
		warning.close();
		if ( 'back' === button.dataset.answer ) {
			goBack();
			return;
		}
		if ( 'keep' === button.dataset.answer ) {
			box.checked = false;
			box.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
		save();
	} );
} )();
