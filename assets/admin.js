/**
 * Step 1 of Tools > Fresh Install Setup: search, list, install one by one, upload zips one by one.
 *
 * Text from the server and WordPress.org is always inserted with textContent, never as HTML.
 *
 * @package FreshInstallSetup
 */

( function () {
	'use strict';

	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var settings = window.freshSetup || {};
	var root = document.getElementById( 'fresh-setup-step1' );

	if ( ! root ) {
		return;
	}

	var list = document.querySelector( '#fresh-setup-list tbody' );
	var log = document.getElementById( 'fresh-setup-log' );
	var results = document.getElementById( 'fresh-setup-search-results' );
	var searchType = document.getElementById( 'fresh-setup-search-type' );
	var searchTerm = document.getElementById( 'fresh-setup-search-term' );
	var activate = document.getElementById( 'fresh-setup-activate' );
	var files = document.getElementById( 'fresh-setup-files' );
	var busy = false;

	/**
	 * Posts to admin-ajax.php and returns the JSON data, or throws with a readable message.
	 *
	 * @param {Object|FormData} fields Fields.
	 * @return {Promise<Object>} Response data.
	 */
	function post( fields ) {
		var body = fields instanceof FormData ? fields : new FormData();
		if ( ! ( fields instanceof FormData ) ) {
			Object.keys( fields ).forEach( function ( key ) {
				body.append( key, fields[ key ] );
			} );
		}
		body.append( 'nonce', settings.nonce );

		return fetch( settings.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json().catch( function () {
					throw new Error( sprintf( __( 'The server answered with an error (HTTP %d). The file may be too large, or the request took too long.', 'fresh-install-setup' ), response.status ) );
				} );
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					throw new Error( json && json.data && json.data.message ? json.data.message : __( 'Something went wrong.', 'fresh-install-setup' ) );
				}
				return json.data;
			} );
	}

	/**
	 * Adds a line to the log.
	 *
	 * @param {string} type    success, info, warning or error.
	 * @param {string} message Plain text.
	 * @return {HTMLElement} The line.
	 */
	function addLog( type, message ) {
		var allowed = [ 'success', 'info', 'warning', 'error' ];
		var line = document.createElement( 'div' );
		line.className = 'notice inline notice-' + ( allowed.indexOf( type ) > -1 ? type : 'info' );
		var p = document.createElement( 'p' );
		p.textContent = message;
		line.appendChild( p );
		log.appendChild( line );
		return line;
	}

	function addEntries( entries ) {
		( entries || [] ).forEach( function ( entry ) {
			addLog( entry.type, entry.message );
		} );
	}

	function setBusy( state ) {
		busy = state;
		root.querySelectorAll( 'button' ).forEach( function ( button ) {
			button.disabled = state;
		} );
	}

	function findRow( type, slug ) {
		return list.querySelector( 'tr[data-type="' + type + '"][data-slug="' + CSS.escape( slug ) + '"]' );
	}

	function addRow( type, slug, name, status ) {
		if ( findRow( type, slug ) ) {
			return;
		}
		var row = document.createElement( 'tr' );
		row.dataset.type = type;
		row.dataset.slug = slug;
		row.dataset.name = name;

		var nameCell = document.createElement( 'td' );
		var strong = document.createElement( 'strong' );
		strong.textContent = name;
		nameCell.appendChild( strong );

		var typeCell = document.createElement( 'td' );
		typeCell.textContent = 'theme' === type ? __( 'Theme', 'fresh-install-setup' ) : __( 'Plugin', 'fresh-install-setup' );

		var statusCell = document.createElement( 'td' );
		statusCell.className = 'fresh-setup-status';
		statusCell.textContent = status || '';

		var removeCell = document.createElement( 'td' );
		var remove = document.createElement( 'button' );
		remove.type = 'button';
		remove.className = 'button-link fresh-setup-remove';
		remove.textContent = __( 'Remove', 'fresh-install-setup' );
		removeCell.appendChild( remove );

		row.append( nameCell, typeCell, statusCell, removeCell );
		list.appendChild( row );
	}

	function rows() {
		return Array.prototype.slice.call( list.querySelectorAll( 'tr' ) );
	}

	// Remove a row from the list.
	list.addEventListener( 'click', function ( event ) {
		if ( event.target.classList.contains( 'fresh-setup-remove' ) && ! busy ) {
			event.target.closest( 'tr' ).remove();
		}
	} );

	// Search WordPress.org.
	function search() {
		var term = searchTerm.value.trim();
		var type = searchType.value;
		results.textContent = '';
		if ( ! term ) {
			return;
		}
		var waiting = document.createElement( 'li' );
		waiting.textContent = __( 'Searching…', 'fresh-install-setup' );
		results.appendChild( waiting );

		post( { action: 'fresh_setup_search', type: type, term: term } )
			.then( function ( data ) {
				results.textContent = '';
				if ( ! data.results.length ) {
					var none = document.createElement( 'li' );
					none.textContent = __( 'Nothing found.', 'fresh-install-setup' );
					results.appendChild( none );
					return;
				}
				data.results.forEach( function ( item ) {
					var li = document.createElement( 'li' );
					var add = document.createElement( 'button' );
					add.type = 'button';
					add.className = 'button button-small';
					add.textContent = findRow( type, item.slug ) ? __( 'In list', 'fresh-install-setup' ) : __( 'Add', 'fresh-install-setup' );
					add.disabled = !! findRow( type, item.slug );
					add.addEventListener( 'click', function () {
						addRow( type, item.slug, item.name, item.status );
						add.textContent = __( 'In list', 'fresh-install-setup' );
						add.disabled = true;
					} );

					var name = document.createElement( 'strong' );
					name.textContent = item.name;
					var meta = document.createElement( 'span' );
					meta.className = 'fresh-setup-meta';
					meta.textContent = ' · ' + item.status + ( item.installs ? ' · ' + sprintf( __( '%s+ active installs', 'fresh-install-setup' ), item.installs.toLocaleString() ) : '' );
					var desc = document.createElement( 'div' );
					desc.className = 'fresh-setup-desc';
					desc.textContent = item.desc;

					li.append( add, ' ', name, meta, desc );
					results.appendChild( li );
				} );
			} )
			.catch( function ( error ) {
				results.textContent = '';
				var li = document.createElement( 'li' );
				li.textContent = error.message;
				results.appendChild( li );
			} );
	}

	document.getElementById( 'fresh-setup-search-button' ).addEventListener( 'click', search );
	searchTerm.addEventListener( 'keydown', function ( event ) {
		if ( 'Enter' === event.key ) {
			event.preventDefault();
			search();
		}
	} );

	// Install the list, one item per request.
	document.getElementById( 'fresh-setup-install-list' ).addEventListener( 'click', function () {
		var queue = rows();
		if ( ! queue.length || busy ) {
			return;
		}
		setBusy( true );
		log.textContent = '';

		var next = function () {
			var row = queue.shift();
			if ( ! row ) {
				addLog( 'info', __( 'Done. Reload the page to refresh step 2.', 'fresh-install-setup' ) );
				setBusy( false );
				return;
			}
			var status = row.querySelector( '.fresh-setup-status' );
			status.textContent = __( 'Installing…', 'fresh-install-setup' );

			post( {
				action: 'fresh_setup_install_one',
				type: row.dataset.type,
				slug: row.dataset.slug,
				name: row.dataset.name,
				activate: activate.checked ? '1' : '',
			} )
				.then( function ( data ) {
					addEntries( data.log );
					status.textContent = data.status;
				} )
				.catch( function ( error ) {
					addLog( 'error', row.dataset.name + ': ' + error.message );
					status.textContent = __( 'Failed', 'fresh-install-setup' );
				} )
				.then( next );
		};
		next();
	} );

	// Save the list as the default.
	document.getElementById( 'fresh-setup-save-list' ).addEventListener( 'click', function () {
		var items = rows().map( function ( row ) {
			return { type: row.dataset.type, slug: row.dataset.slug, name: row.dataset.name };
		} );
		post( { action: 'fresh_setup_save_list', list: JSON.stringify( items ) } )
			.then( function ( data ) {
				addLog( 'success', data.message );
			} )
			.catch( function ( error ) {
				addLog( 'error', error.message );
			} );
	} );

	// Upload zips, one file per request.
	document.getElementById( 'fresh-setup-upload' ).addEventListener( 'click', function () {
		var queue = Array.prototype.slice.call( files.files || [] );
		if ( busy ) {
			return;
		}
		if ( ! queue.length ) {
			addLog( 'warning', __( 'Choose one or more zip files first.', 'fresh-install-setup' ) );
			return;
		}
		setBusy( true );
		log.textContent = '';

		var next = function () {
			var file = queue.shift();
			if ( ! file ) {
				files.value = '';
				addLog( 'info', __( 'Done. Reload the page to refresh step 2.', 'fresh-install-setup' ) );
				setBusy( false );
				return;
			}
			var working = addLog( 'info', sprintf( __( 'Uploading %s…', 'fresh-install-setup' ), file.name ) );
			var body = new FormData();
			body.append( 'action', 'fresh_setup_upload_one' );
			body.append( 'activate', activate.checked ? '1' : '' );
			body.append( 'zip', file, file.name );

			post( body )
				.then( function ( data ) {
					working.remove();
					addEntries( data.log );
					if ( data.license ) {
						var line = addLog( 'info', sprintf( __( 'Enter the license key for %s:', 'fresh-install-setup' ), data.name ) + ' ' );
						var link = document.createElement( 'a' );
						link.href = data.license;
						link.target = '_blank';
						link.rel = 'noopener noreferrer';
						link.textContent = __( 'open its License screen', 'fresh-install-setup' );
						line.querySelector( 'p' ).appendChild( link );
					}
				} )
				.catch( function ( error ) {
					working.remove();
					addLog( 'error', file.name + ': ' + error.message );
				} )
				.then( next );
		};
		next();
	} );
}() );
