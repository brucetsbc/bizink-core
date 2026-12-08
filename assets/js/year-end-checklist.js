(function () {
	'use strict';

	function ready( fn ) {
		if ( document.readyState !== 'loading' ) {
			fn();
		} else {
			document.addEventListener( 'DOMContentLoaded', fn );
		}
	}

	ready( function () {
		document.querySelectorAll( '.bz-ye' ).forEach( initChecklist );
	} );

	function initChecklist( root ) {
		var storageKey = root.dataset.storageKey || 'bz_ye';
		var restUrl    = root.dataset.restUrl;
		var nonce      = root.dataset.nonce;
		var year       = root.dataset.year;

		var state = loadState();

		function loadState() {
			try {
				var raw = window.localStorage.getItem( storageKey );
				return raw ? JSON.parse( raw ) : {};
			} catch ( e ) {
				return {};
			}
		}

		function saveState() {
			try {
				window.localStorage.setItem( storageKey, JSON.stringify( state ) );
			} catch ( e ) {
				// localStorage unavailable (private window, blocked site data, etc.) - progress just won't persist.
			}
		}

		if ( ! state.filters ) {
			state.filters = {};
		}
		if ( ! state.items ) {
			state.items = {};
		}

		var pills = root.querySelectorAll( '.bz-ye-pill' );
		pills.forEach( function ( pill ) {
			var key = pill.dataset.filter;
			if ( typeof state.filters[ key ] === 'boolean' ) {
				pill.setAttribute( 'aria-pressed', state.filters[ key ] ? 'true' : 'false' );
			} else {
				state.filters[ key ] = 'true' === pill.getAttribute( 'aria-pressed' );
			}
			pill.addEventListener( 'click', function () {
				var on = 'true' !== pill.getAttribute( 'aria-pressed' );
				pill.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				state.filters[ key ] = on;
				saveState();
				applyFilters();
				updateProgress();
			} );
		} );

		var items = root.querySelectorAll( '.bz-ye-item' );
		items.forEach( function ( item ) {
			var id       = item.dataset.id;
			var check    = item.querySelector( '.bz-ye-check' );
			var naToggle = item.querySelector( '.bz-ye-na-toggle' );
			var saved    = state.items[ id ] || {};

			check.checked = !! saved.done;
			item.classList.toggle( 'is-done', check.checked );
			item.classList.toggle( 'is-na', !! saved.na );

			check.addEventListener( 'change', function () {
				state.items[ id ] = state.items[ id ] || {};
				state.items[ id ].done = check.checked;
				item.classList.toggle( 'is-done', check.checked );
				saveState();
				updateProgress();
			} );

			naToggle.addEventListener( 'click', function () {
				state.items[ id ] = state.items[ id ] || {};
				var on = ! item.classList.contains( 'is-na' );
				state.items[ id ].na = on;
				item.classList.toggle( 'is-na', on );
				saveState();
				updateProgress();
			} );
		} );

		function applyFilters() {
			items.forEach( function ( item ) {
				var tag     = item.dataset.tag;
				var visible = ! tag || false !== state.filters[ tag ];
				item.classList.toggle( 'bz-ye-hidden', ! visible );
			} );
		}

		function itemDone( item ) {
			var check = item.querySelector( '.bz-ye-check' );
			return check.checked || item.classList.contains( 'is-na' );
		}

		function updateProgress() {
			var totalAll = 0;
			var doneAll  = 0;

			root.querySelectorAll( '.bz-ye-group' ).forEach( function ( group ) {
				var visibleItems = Array.prototype.slice.call( group.querySelectorAll( '.bz-ye-item' ) )
					.filter( function ( item ) { return ! item.classList.contains( 'bz-ye-hidden' ); } );
				var done = visibleItems.filter( itemDone ).length;
				var countEl = group.querySelector( '.bz-ye-group-count' );
				if ( countEl ) {
					countEl.textContent = done + ' / ' + visibleItems.length;
				}
				totalAll += visibleItems.length;
				doneAll  += done;
			} );

			var doneEl  = root.querySelector( '.bz-ye-done-n' );
			var totalEl = root.querySelector( '.bz-ye-total-n' );
			var fillEl  = root.querySelector( '.bz-ye-progress-fill' );
			if ( doneEl ) {
				doneEl.textContent = doneAll;
			}
			if ( totalEl ) {
				totalEl.textContent = totalAll;
			}
			if ( fillEl ) {
				fillEl.style.width = ( totalAll ? Math.round( ( doneAll / totalAll ) * 100 ) : 0 ) + '%';
			}
		}

		var nameEl     = root.querySelector( '.bz-ye-name' );
		var emailEl    = root.querySelector( '.bz-ye-email' );
		var businessEl = root.querySelector( '.bz-ye-business' );
		var notesEl    = root.querySelector( '.bz-ye-notes' );

		if ( nameEl ) {
			nameEl.value = state.name || '';
			nameEl.addEventListener( 'input', function () { state.name = nameEl.value; saveState(); } );
		}
		if ( emailEl ) {
			emailEl.value = state.email || '';
			emailEl.addEventListener( 'input', function () { state.email = emailEl.value; saveState(); } );
		}
		if ( businessEl ) {
			businessEl.value = state.business || '';
			businessEl.addEventListener( 'input', function () { state.business = businessEl.value; saveState(); } );
		}
		if ( notesEl ) {
			notesEl.value = state.notes || '';
			notesEl.addEventListener( 'input', function () { state.notes = notesEl.value; saveState(); } );
		}

		function buildSummary() {
			var lines = [];
			root.querySelectorAll( '.bz-ye-group' ).forEach( function ( group ) {
				var groupName = group.querySelector( 'h3' ).textContent;
				var visibleItems = Array.prototype.slice.call( group.querySelectorAll( '.bz-ye-item' ) )
					.filter( function ( item ) { return ! item.classList.contains( 'bz-ye-hidden' ); } );
				if ( ! visibleItems.length ) {
					return;
				}
				var done = visibleItems.filter( itemDone ).length;
				lines.push( groupName + ': ' + done + '/' + visibleItems.length + ' done' );
				visibleItems.forEach( function ( item ) {
					if ( ! itemDone( item ) ) {
						lines.push( '  - outstanding: ' + item.querySelector( '.bz-ye-item-title' ).textContent );
					} else if ( item.classList.contains( 'is-na' ) ) {
						lines.push( '  - not applicable: ' + item.querySelector( '.bz-ye-item-title' ).textContent );
					}
				} );
			} );
			return lines.join( '\n' );
		}

		var submitBtn = root.querySelector( '.bz-ye-submit' );
		var errorEl   = root.querySelector( '.bz-ye-submit-error' );
		var formEl    = root.querySelector( '.bz-ye-done-form' );
		var thanksEl  = root.querySelector( '.bz-ye-thanks' );
		var editAgain = root.querySelector( '.bz-ye-edit-again' );
		var honeypot  = root.querySelector( '.bz-ye-hp' );

		if ( submitBtn ) {
			submitBtn.addEventListener( 'click', function () {
				submitBtn.disabled = true;
				errorEl.hidden = true;

				fetch( restUrl, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify( {
						name: nameEl ? nameEl.value : '',
						email: emailEl ? emailEl.value : '',
						business: businessEl ? businessEl.value : '',
						notes: notesEl ? notesEl.value : '',
						summary: buildSummary(),
						year: year,
						nonce: nonce,
						website: honeypot ? honeypot.value : '',
					} ),
				} )
					.then( function ( res ) {
						if ( ! res.ok ) {
							throw new Error( 'bad response' );
						}
						formEl.hidden = true;
						thanksEl.hidden = false;
					} )
					.catch( function () {
						errorEl.hidden = false;
						submitBtn.disabled = false;
					} );
			} );
		}

		if ( editAgain ) {
			editAgain.addEventListener( 'click', function () {
				thanksEl.hidden = true;
				formEl.hidden = false;
				submitBtn.disabled = false;
			} );
		}

		applyFilters();
		updateProgress();
	}
}() );
