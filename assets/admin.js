( function () {
	'use strict';

	var form = document.getElementById( 'ispcs-form' );
	if ( ! form || ! window.ISPCS ) {
		return;
	}
	var cfg = window.ISPCS;
	var btn = document.getElementById( 'ispcs-start' );
	var box = document.getElementById( 'ispcs-progress' );
	var bar = box.querySelector( '.ispcs-bar i' );
	var status = box.querySelector( '.ispcs-status' );

	form.querySelectorAll( '[data-sel]' ).forEach( function ( link ) {
		link.addEventListener( 'click', function () {
			var mode = link.getAttribute( 'data-sel' );
			form.querySelectorAll( 'input[name="items[]"]' ).forEach( function ( cb ) {
				cb.checked = 'all' === mode || ( 'active' === mode && '1' === cb.getAttribute( 'data-active' ) );
			} );
		} );
	} );

	function post( action, extra ) {
		var data = new FormData();
		data.append( 'action', action );
		data.append( '_ajax_nonce', cfg.nonce );
		( extra || [] ).forEach( function ( pair ) {
			data.append( pair[ 0 ], pair[ 1 ] );
		} );
		return fetch( cfg.ajax, { method: 'POST', body: data, credentials: 'same-origin' } ).then( function ( r ) {
			return r.json().catch( function () {
				throw new Error( cfg.i18n.failed );
			} );
		} ).then( function ( json ) {
			if ( ! json || ! json.success ) {
				throw new Error( json && json.data && json.data.message ? json.data.message : cfg.i18n.failed );
			}
			return json.data;
		} );
	}

	function show( pos, total ) {
		var pct = total ? Math.round( ( pos / total ) * 100 ) : 100;
		bar.style.width = pct + '%';
		status.textContent = cfg.i18n.progress.replace( '%1$s', pos.toLocaleString() ).replace( '%2$s', total.toLocaleString() );
	}

	function fail( err ) {
		status.textContent = err.message || cfg.i18n.failed;
		box.classList.add( 'ispcs-error' );
		btn.disabled = false;
	}

	function step() {
		post( 'ispcs_step' ).then( function ( d ) {
			show( d.pos, d.total );
			if ( d.done ) {
				window.location.href = cfg.done;
			} else {
				step();
			}
		} ).catch( fail );
	}

	form.addEventListener( 'submit', function ( e ) {
		e.preventDefault();
		var items = [].slice.call( form.querySelectorAll( 'input[name="items[]"]:checked' ) ).map( function ( cb ) {
			return [ 'items[]', cb.value ];
		} );
		if ( ! items.length ) {
			window.alert( cfg.i18n.none );
			return;
		}
		btn.disabled = true;
		box.hidden = false;
		box.classList.remove( 'ispcs-error' );
		bar.style.width = '0';
		status.textContent = cfg.i18n.starting;
		items.push( [ 'target', document.getElementById( 'ispcs-target' ).value ] );
		post( 'ispcs_start', items ).then( function ( d ) {
			show( 0, d.total );
			step();
		} ).catch( fail );
	} );
}() );
