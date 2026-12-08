( function () {
	'use strict';

	var config = window.drworksAdmin;
	var button = document.getElementById( 'drworks-scan-button' );
	var status = document.getElementById( 'drworks-scan-status' );
	var progress = document.getElementById( 'drworks-progress' );

	if ( ! config || ! button ) {
		return;
	}

	function format( template, a, b ) {
		return template.replace( '%1$s', a ).replace( '%2$s', b );
	}

	function request( mode ) {
		var body = new URLSearchParams();
		body.set( 'action', config.action );
		body.set( 'nonce', config.nonce );
		body.set( 'mode', mode );

		return fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		} ).then( function ( response ) {
			if ( ! response.ok ) {
				throw new Error( 'HTTP ' + response.status );
			}
			return response.json();
		} ).then( function ( json ) {
			if ( ! json || ! json.success ) {
				throw new Error( 'Scan error' );
			}
			return json.data;
		} );
	}

	function update( data ) {
		var total = Math.max( data.total, 1 );
		progress.hidden = false;
		progress.value = Math.min( 100, Math.round( ( data.processed / total ) * 100 ) );
		status.textContent = format( config.i18n.progress, data.processed, data.total );
	}

	function loop() {
		return request( 'step' ).then( function ( data ) {
			update( data );
			if ( 'running' === data.status ) {
				return loop();
			}
			return data;
		} );
	}

	button.addEventListener( 'click', function () {
		button.disabled = true;
		status.textContent = config.i18n.working;

		request( 'start' ).then( function ( data ) {
			update( data );
			return loop();
		} ).then( function () {
			progress.value = 100;
			status.textContent = config.i18n.done;
			window.location.reload();
		} ).catch( function () {
			button.disabled = false;
			status.textContent = config.i18n.error;
		} );
	} );
}() );
