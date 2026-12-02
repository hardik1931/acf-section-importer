/**
 * Flexible Content Layout Importer for ACF — Layout Usage + Find & Replace screens
 * (vanilla JS, no dependencies). Loaded only on those two screens.
 *
 * The server re-validates everything and re-computes every change before saving;
 * this file only drives the UI.
 */
( function () {
	'use strict';

	const C = window.ACFSI || {};
	const BATCH = 20;

	/* ------------------------------------------------------------------
	 * Helpers (same conventions as admin.js)
	 * ---------------------------------------------------------------- */

	const $ = ( sel, el = document ) => el.querySelector( sel );
	const $$ = ( sel, el = document ) => Array.from( el.querySelectorAll( sel ) );

	const esc = ( s ) =>
		String( s === null || s === undefined ? '' : s ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ] ) );

	const plural = ( n, one, many ) => n + ' ' + ( 1 === n ? one : many );

	const debounce = ( fn, ms ) => {
		let t;
		return ( ...a ) => {
			clearTimeout( t );
			t = setTimeout( () => fn( ...a ), ms );
		};
	};

	async function api( action, data = {} ) {
		const fd = new FormData();
		fd.append( 'action', 'acfsi_lt_' + action );
		fd.append( 'nonce', C.nonce );
		Object.keys( data ).forEach( ( k ) => {
			const v = data[ k ];
			fd.append( k, v !== null && 'object' === typeof v ? JSON.stringify( v ) : v === undefined ? '' : String( v ) );
		} );
		let res;
		try {
			res = await fetch( C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' } );
		} catch ( e ) {
			throw { message: 'Network error — check your connection and try again.' };
		}
		let json;
		try {
			json = await res.json();
		} catch ( e ) {
			throw { message: 'Unexpected server response (HTTP ' + res.status + '). Check the PHP error log.' };
		}
		if ( ! json || ! json.success ) {
			throw ( json && json.data ) || { message: 'Request failed.' };
		}
		return json.data;
	}

	function msgHtml( type, title, items ) {
		const list = items && items.length ? '<ul>' + items.map( ( i ) => '<li>' + esc( i ) + '</li>' ).join( '' ) + '</ul>' : '';
		return '<div class="acfsi-msg acfsi-msg-' + type + '" role="' + ( 'error' === type ? 'alert' : 'status' ) + '"><p>' + esc( title ) + '</p>' + list + '</div>';
	}

	function showMsg( box, type, title, items ) {
		if ( box ) {
			box.innerHTML = msgHtml( type, title, items );
		}
	}

	function busy( btn, on ) {
		if ( ! btn ) {
			return;
		}
		if ( on ) {
			btn.dataset.label = btn.innerHTML;
			btn.disabled = true;
			btn.innerHTML = '<span class="acfsi-spin" aria-hidden="true"></span>' + btn.textContent.replace( /[→←]/g, '' ).trim() + '…';
		} else {
			btn.disabled = false;
			if ( btn.dataset.label ) {
				btn.innerHTML = btn.dataset.label;
			}
		}
	}

	const pill = ( text, cls ) => '<span class="acfsi-pill acfsi-pill-' + esc( cls || 'muted' ) + '">' + esc( text ) + '</span>';

	function progress( bar, done, total ) {
		if ( ! bar ) {
			return;
		}
		bar.hidden = false;
		const pct = total ? Math.min( 100, Math.round( ( done / total ) * 100 ) ) : 100;
		$( 'span', bar ).style.width = pct + '%';
	}

	/** Escaped text with every occurrence of needle wrapped in <mark>. */
	function marked( text, needle, matchCase ) {
		text = String( text );
		if ( ! needle ) {
			return esc( text );
		}
		const hay = matchCase ? text : text.toLowerCase();
		const n = matchCase ? needle : needle.toLowerCase();
		let out = '';
		let i = 0;
		let j;
		while ( -1 !== ( j = hay.indexOf( n, i ) ) ) {
			out += esc( text.slice( i, j ) ) + '<mark>' + esc( text.slice( j, j + needle.length ) ) + '</mark>';
			i = j + needle.length;
		}
		return out + esc( text.slice( i ) );
	}

	/* ------------------------------------------------------------------
	 * Layout list (radio for usage, checkboxes for replace)
	 * ---------------------------------------------------------------- */

	function layoutList( app, mode, preselect ) {
		const ul = $( '[data-layout-list]', app );
		const search = $( '[data-layout-search]', app );
		let layouts = [];

		const render = () => {
			if ( ! layouts.length ) {
				ul.innerHTML = '<li class="acfsi-muted" style="padding:10px 12px">No Flexible Content layouts found.</li>';
				return;
			}
			const type = 'single' === mode ? 'radio' : 'checkbox';
			ul.innerHTML = layouts
				.map(
					( l ) =>
						'<li data-text="' + esc( ( l.label + ' ' + l.name + ' ' + l.fc_label + ' ' + l.group ).toLowerCase() ) + '"><label>' +
						'<input type="' + type + '" name="acfsi-layout" value="' + esc( l.id ) + '"' + ( preselect === l.id ? ' checked' : '' ) + '>' +
						'<span><strong>' + esc( l.label ) + '</strong> <code class="acfsi-code-inline">' + esc( l.name ) + '</code>' +
						'<span class="acfsi-note">' + esc( l.fc_label ) + ( l.group ? ' · ' + esc( l.group ) : '' ) + '</span></span></label></li>'
				)
				.join( '' );
		};

		const filter = () => {
			const q = search.value.trim().toLowerCase();
			$$( 'li[data-text]', ul ).forEach( ( li ) => {
				li.hidden = q && ! li.dataset.text.includes( q );
			} );
		};
		search.addEventListener( 'input', debounce( filter, 120 ) );

		const ready = api( 'layouts' )
			.then( ( d ) => {
				layouts = ( d.layouts || [] ).map( ( l ) => Object.assign( {}, l, { label: l.label || l.name || '(unnamed layout)' } ) );
				render();
				ul.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} )
			.catch( ( e ) => {
				ul.innerHTML = '<li class="acfsi-msg acfsi-msg-error" style="margin:8px">' + esc( e.message ) + '</li>';
			} );

		return {
			ready,
			ul,
			selected: () => $$( 'input:checked', ul ).map( ( i ) => i.value ),
			byId: ( id ) => layouts.find( ( l ) => l.id === id ),
			all: () => layouts,
		};
	}

	/* ------------------------------------------------------------------
	 * Layout Usage
	 * ---------------------------------------------------------------- */

	function pageUsage( app ) {
		const params = new URLSearchParams( window.location.search );
		const list = layoutList( app, 'single', params.get( 'layout' ) || '' );
		const btn = $( '[data-find-usage]', app );
		const msgs = $( '[data-messages]', app );
		const card = $( '[data-results-card]', app );
		const out = $( '[data-results]', app );
		const title = $( '[data-results-title]', app );
		const bar = $( '[data-progress]', app );
		const toReplace = $( '[data-to-replace]', app );
		const selLabel = $( '[data-selected-label]', app );

		const describe = ( id ) => {
			const l = list.byId( id );
			return l ? l.label + ' (' + l.name + ') — ' + l.fc_label : '';
		};
		list.ul.addEventListener( 'change', () => {
			const id = list.selected()[ 0 ];
			selLabel.textContent = id ? 'Selected: ' + describe( id ) : '';
		} );

		btn.addEventListener( 'click', async () => {
			const id = list.selected()[ 0 ];
			msgs.innerHTML = '';
			if ( ! id ) {
				showMsg( msgs, 'error', 'Choose a layout first.' );
				return;
			}
			busy( btn, true );
			card.hidden = false;
			out.innerHTML = '';
			title.textContent = 'Scanning…';
			toReplace.hidden = true;
			let after = 0;
			let total = 0;
			let scanned = 0;
			let denied = 0;
			const items = [];
			try {
				for ( ;; ) {
					const d = await api( 'usage', { all: '0', layouts: [ id ], after } );
					if ( null !== d.total && undefined !== d.total ) {
						total = d.total;
					}
					scanned += d.scanned;
					denied += d.denied;
					items.push( ...d.items );
					progress( bar, scanned, total );
					if ( d.done ) {
						break;
					}
					after = d.next;
				}
				const postsCount = new Set( items.map( ( i ) => i.id ) ).size;
				const l = list.byId( id );
				title.textContent = l.label + ' (' + l.name + ') is used ' + plural( items.length, 'time', 'times' ) + ' on ' + plural( postsCount, 'item', 'items' ) + '.';
				toReplace.hidden = ! items.length;
				toReplace.href = window.location.pathname + '?page=acfsi-replace&layout=' + encodeURIComponent( id );
				out.innerHTML =
					( denied ? '<div style="padding:12px 16px">' + msgHtml( 'info', plural( denied, 'more use is', 'more uses are' ) + ' on posts you are not allowed to edit, so they are not listed.' ) + '</div>' : '' ) +
					( items.length
						? '<div class="acfsi-table-wrap"><table class="acfsi-table"><thead><tr><th>Title</th><th>Post type</th><th>ID</th><th>Status</th><th>Flexible Content field</th><th>Position</th></tr></thead><tbody>' +
						  items
								.map(
									( i ) =>
										'<tr><td data-label="Title">' + ( i.edit ? '<a href="' + esc( i.edit ) + '" target="_blank" rel="noopener">' + esc( i.title ) + '</a>' : esc( i.title ) ) + '</td>' +
										'<td data-label="Post type">' + esc( i.type ) + '</td><td data-label="ID">' + i.id + '</td>' +
										'<td data-label="Status">' + pill( i.status, 'publish' === i.status ? 'ok' : 'muted' ) + '</td>' +
										'<td data-label="Field">' + esc( i.fc_label ) + '</td>' +
										'<td data-label="Position"><strong>Position ' + i.position + '</strong></td></tr>'
								)
								.join( '' ) +
						  '</tbody></table></div>'
						: '<div class="acfsi-empty"><span class="dashicons dashicons-search" aria-hidden="true"></span><p>This layout is not used on any page, post or custom post type.</p></div>' );
			} catch ( e ) {
				title.textContent = '';
				showMsg( msgs, 'error', e.message || 'Something went wrong.', e.errors || [] );
			} finally {
				bar.hidden = true;
				busy( btn, false );
			}
		} );
	}

	/* ------------------------------------------------------------------
	 * Find & Replace
	 * ---------------------------------------------------------------- */

	function pageReplace( app ) {
		const params = new URLSearchParams( window.location.search );
		const list = layoutList( app, 'multi', params.get( 'layout' ) || '' );
		const find = $( '[data-find]', app );
		const repl = $( '[data-replace]', app );
		const matchCase = $( '[data-match-case]', app );
		const allBox = $( '[data-all-layouts]', app );
		const help = $( '[data-layout-help]', app );
		const urlsWrap = $( '[data-urls-wrap]', app );
		const urls = $( '[data-urls]', app );
		const dryBtn = $( '[data-dry-run]', app );
		const msgs = $( '[data-messages]', app );
		const card = $( '[data-results-card]', app );
		const out = $( '[data-results]', app );
		const outMsgs = $( '[data-results-messages]', app );
		const bar = $( '[data-progress]', app );

		let run = null; // Last dry run: { sig, input, posts, skipped }.

		const scope = () => ( $( 'input[name="acfsi-scope"]:checked', app ) || {} ).value || 'site';

		const input = () => ( {
			find: find.value,
			replace: repl.value,
			match_case: matchCase.checked ? '1' : '0',
			all: allBox.checked ? '1' : '0',
			layouts: list.selected(),
			scope: scope(),
			urls: urls.value,
		} );
		const sig = () => JSON.stringify( input() );

		const layoutSummary = ( inp ) => {
			const names = inp.layouts.map( ( id ) => {
				const l = list.byId( id );
				return l ? l.label + ' (' + l.name + ') — ' + l.fc_label : id;
			} );
			if ( '1' === inp.all ) {
				return [ 'All layouts' + ( names.length ? ', except: ' + names.join( '; ' ) : '' ) ];
			}
			return names;
		};

		const markStale = () => {
			if ( run && run.sig !== sig() ) {
				$$( '[data-update]', out ).forEach( ( b ) => ( b.disabled = true ) );
				showMsg( outMsgs, 'info', 'The inputs changed after the dry run. Run the dry run again before updating.' );
			}
		};

		allBox.addEventListener( 'change', () => {
			list.ul.classList.toggle( 'is-exclude', allBox.checked );
			help.textContent = allBox.checked ? 'All layouts are searched. Tick layouts to exclude them.' : 'Tick the layouts to search in.';
			markStale();
		} );
		$$( 'input[name="acfsi-scope"]', app ).forEach( ( r ) =>
			r.addEventListener( 'change', () => {
				urlsWrap.hidden = 'urls' !== scope();
				markStale();
			} )
		);
		[ find, repl, urls ].forEach( ( el ) => el.addEventListener( 'input', debounce( markStale, 200 ) ) );
		matchCase.addEventListener( 'change', markStale );
		list.ul.addEventListener( 'change', markStale );

		/* ---------- Dry run ---------- */

		dryBtn.addEventListener( 'click', async () => {
			const inp = input();
			msgs.innerHTML = '';
			if ( '' === inp.find ) {
				showMsg( msgs, 'error', 'Enter the old value to search for.' );
				return;
			}
			if ( '1' !== inp.all && ! inp.layouts.length ) {
				showMsg( msgs, 'error', 'Tick at least one layout, or choose All layouts.' );
				return;
			}
			if ( 'urls' === inp.scope && ! inp.urls.trim() ) {
				showMsg( msgs, 'error', 'Paste at least one URL, or choose Whole site.' );
				return;
			}
			busy( dryBtn, true );
			card.hidden = false;
			out.innerHTML = '';
			outMsgs.innerHTML = msgHtml( 'info', 'Dry run in progress — nothing is saved.' );
			const posts = [];
			const skipped = [];
			const base = { find: inp.find, replace: inp.replace, match_case: inp.match_case, all: inp.all, layouts: inp.layouts };
			try {
				if ( 'urls' === inp.scope ) {
					const r = await api( 'resolve_urls', { urls: inp.urls } );
					r.skipped.forEach( ( s ) => skipped.push( s.url + ' — ' + s.reason ) );
					const ids = r.posts.map( ( p ) => p.id );
					for ( let i = 0; i < ids.length; i += BATCH ) {
						const d = await api( 'scan', Object.assign( {}, base, { by_ids: '1', ids: ids.slice( i, i + BATCH ) } ) );
						posts.push( ...d.posts );
						d.skipped.forEach( ( s ) => skipped.push( s.post + ' — ' + s.reason ) );
						progress( bar, i + BATCH, ids.length );
					}
					r.posts.forEach( ( p ) => {
						if ( ! posts.find( ( x ) => x.id === p.id ) ) {
							skipped.push( p.url + ' — no match in the selected layouts' );
						}
					} );
				} else {
					let after = 0;
					let total = 0;
					let scanned = 0;
					for ( ;; ) {
						const d = await api( 'scan', Object.assign( {}, base, { after } ) );
						if ( null !== d.total && undefined !== d.total ) {
							total = d.total;
						}
						scanned += d.scanned;
						posts.push( ...d.posts );
						d.skipped.forEach( ( s ) => skipped.push( s.post + ' — ' + s.reason ) );
						progress( bar, scanned, total );
						if ( d.done ) {
							break;
						}
						after = d.next;
					}
				}
				run = { sig: sig(), input: inp, posts, skipped };
				renderRun();
			} catch ( e ) {
				outMsgs.innerHTML = '';
				showMsg( msgs, 'error', e.message || 'Something went wrong.', e.errors || [] );
				card.hidden = true;
			} finally {
				bar.hidden = true;
				busy( dryBtn, false );
			}
		} );

		const updatable = () => run.posts.filter( ( p ) => p.changes.length && ! p.result );

		function renderRun() {
			const inp = run.input;
			const fields = run.posts.reduce( ( n, p ) => n + p.changes.length, 0 );
			const hits = run.posts.reduce( ( n, p ) => n + p.changes.reduce( ( m, c ) => m + c.count, 0 ), 0 );
			const fieldSkips = run.posts.reduce( ( n, p ) => n + p.skipped.length, 0 );
			const todo = updatable().length;
			const emptyNew = '' === inp.replace;

			outMsgs.innerHTML =
				( run.skipped.length ? msgHtml( 'warning', plural( run.skipped.length, 'item skipped', 'items skipped' ), run.skipped ) : '' ) +
				( emptyNew && fields ? msgHtml( 'warning', 'The new value is empty: updating will delete the matched text.' ) : '' );

			out.innerHTML =
				( run.posts.some( ( p ) => p.result )
					? '<div class="acfsi-hero-result"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><div><h2>Update finished</h2><p>' + ( todo ? plural( todo, 'post is', 'posts are' ) + ' still waiting for an update.' : 'Every matched post was processed.' ) + '</p></div></div>'
					: '<div class="acfsi-hero-result is-dry"><span class="dashicons dashicons-visibility" aria-hidden="true"></span><div><h2>Dry run finished</h2><p>Nothing was saved. Review the changes, then update.</p></div></div>' ) +
				'<div class="acfsi-stats">' +
				'<div class="acfsi-stat"><b>' + run.posts.filter( ( p ) => p.changes.length ).length + '</b><span>posts to update</span></div>' +
				'<div class="acfsi-stat is-ok"><b>' + fields + '</b><span>fields to change</span></div>' +
				'<div class="acfsi-stat"><b>' + hits + '</b><span>replacements</span></div>' +
				'<div class="acfsi-stat ' + ( fieldSkips ? 'is-warn' : '' ) + '"><b>' + fieldSkips + '</b><span>fields skipped</span></div>' +
				'</div>' +
				( run.posts.length
					? '<div class="acfsi-card-foot" style="margin:0 0 16px;border:0;padding:0"><span class="acfsi-muted">Each updated post gets a backup in Import History and can be reverted.</span>' +
					  ( todo ? '<button type="button" class="button button-primary" data-update="all">' : '<button type="button" class="button button-primary" data-update="all" disabled hidden>' ) + '' + ( emptyNew ? 'Delete text in ' : 'Update all ' ) + plural( todo, 'post', 'posts' ) + '</button></div>' +
					  '<div data-confirm></div>' +
					  run.posts.map( postHtml ).join( '' )
					: '<div class="acfsi-empty"><span class="dashicons dashicons-search" aria-hidden="true"></span><p>No matches for this text in the selected layouts.</p></div>' );
		}

		function postHtml( p ) {
			const inp = run.input;
			const mc = '1' === inp.match_case;
			const rows = p.changes
				.map(
					( c ) =>
						'<tr><td data-label="Layout"><strong>' + esc( c.label ) + '</strong> <span class="acfsi-note">' + esc( c.layout ) + ' · Position ' + c.position + '</span></td>' +
						'<td data-label="Field">' + esc( c.field_label ) + '<span class="acfsi-note">' + esc( c.field_name ) + ' · ' + esc( c.type ) + '</span></td>' +
						'<td data-label="Current" class="acfsi-val"><div class="acfsi-val-scroll">' + marked( c.before, inp.find, mc ) + '</div></td>' +
						'<td data-label="Result" class="acfsi-val acfsi-val-new"><div class="acfsi-val-scroll">' + ( '' === c.after ? '<em class="acfsi-muted">(empty)</em>' : marked( c.after, inp.replace, true ) ) + '</div></td>' +
						'<td data-label="Matches">×' + c.count + '</td></tr>'
				)
				.concat(
					p.skipped.map(
						( c ) =>
							'<tr class="is-excluded"><td data-label="Layout"><strong>' + esc( c.label ) + '</strong> <span class="acfsi-note">Position ' + c.position + '</span></td>' +
							'<td data-label="Field">' + esc( c.field_label ) + '</td><td colspan="3">' + pill( 'Skipped', 'warn' ) + ' ' + esc( c.reason ) + '</td></tr>'
					)
				)
				.join( '' );
			const state = p.result
				? 'updated' === p.result.status
					? pill( 'Updated · ' + p.result.message, 'ok' )
					: pill( 'Skipped', 'warn' ) + ' <span class="acfsi-muted">' + esc( p.result.message ) + '</span>'
				: p.changes.length
				? '<button type="button" class="button button-small" data-update="' + p.id + '">' + ( '' === inp.replace ? 'Delete text in this post' : 'Update this post' ) + '</button>'
				: '';
			return (
				'<details class="acfsi-section" open data-post="' + p.id + '"><summary><span class="acfsi-section-title">' + esc( p.title ) + '</span>' +
				'<span class="acfsi-muted">' + esc( p.type ) + ' #' + p.id + '</span>' +
				( p.edit ? '<a href="' + esc( p.edit ) + '" target="_blank" rel="noopener">Edit ↗</a>' : '' ) +
				'<span class="acfsi-section-meta">' + pill( plural( p.changes.length, 'field', 'fields' ), 'update' ) + ' <span data-state>' + state + '</span></span></summary>' +
				'<div class="acfsi-table-wrap"><table class="acfsi-table"><thead><tr><th>Layout</th><th>Field</th><th>Current text</th><th>Result</th><th></th></tr></thead><tbody>' + rows + '</tbody></table></div></details>'
			);
		}

		/* ---------- Update (after confirmation) ---------- */

		out.addEventListener( 'click', ( e ) => {
			const b = e.target.closest( '[data-update]' );
			if ( ! b || b.disabled || ! run ) {
				return;
			}
			if ( run.sig !== sig() ) {
				markStale();
				return;
			}
			const targets = 'all' === b.dataset.update ? updatable() : run.posts.filter( ( p ) => String( p.id ) === b.dataset.update && ! p.result );
			if ( targets.length ) {
				askConfirm( targets );
			}
		} );

		function askConfirm( targets ) {
			const box = $( '[data-confirm]', out );
			const inp = run.input;
			const emptyNew = '' === inp.replace;
			const names = targets.map( ( p ) => p.title + ' (' + p.type + ' #' + p.id + ')' );
			box.innerHTML =
				'<div class="acfsi-confirm' + ( emptyNew ? ' acfsi-confirm-danger' : '' ) + '" role="alertdialog" aria-label="Confirm update">' +
				( emptyNew
					? '<p><strong>The new value is empty.</strong> The text “' + esc( inp.find ) + '” will be <strong>deleted</strong> from the fields below.</p>'
					: '<p><strong>Replace “' + esc( inp.find ) + '” with “' + esc( inp.replace ) + '” in ' + plural( targets.length, 'post', 'posts' ) + '?</strong> Each post gets a backup in Import History.</p>' ) +
				'<p class="acfsi-muted">Layouts:</p><ul>' + layoutSummary( inp ).map( ( n ) => '<li>' + esc( n ) + '</li>' ).join( '' ) + '</ul>' +
				'<p class="acfsi-muted">' + ( 'urls' === inp.scope ? 'URLs / posts' : 'Posts' ) + ' that will change:</p><ul>' + names.map( ( n ) => '<li>' + esc( n ) + '</li>' ).join( '' ) + '</ul>' +
				( emptyNew ? '<label class="acfsi-check" style="margin:6px 0 10px"><input type="checkbox" data-ack> <span>I understand this deletes the matched text.</span></label>' : '' ) +
				'<p style="display:flex;gap:8px;margin:0"><button type="button" class="button button-primary" data-go' + ( emptyNew ? ' disabled' : '' ) + '>' + ( emptyNew ? 'Delete text in ' : 'Update ' ) + plural( targets.length, 'post', 'posts' ) + '</button>' +
				'<button type="button" class="button" data-cancel>Cancel</button></p></div>';
			box.scrollIntoView( { behavior: 'smooth', block: 'center' } );
			const go = $( '[data-go]', box );
			const ack = $( '[data-ack]', box );
			if ( ack ) {
				ack.addEventListener( 'change', () => ( go.disabled = ! ack.checked ) );
			}
			$( '[data-cancel]', box ).addEventListener( 'click', () => ( box.innerHTML = '' ) );
			go.addEventListener( 'click', () => doUpdate( targets, go ) );
		}

		async function doUpdate( targets, go ) {
			const inp = run.input;
			busy( go, true );
			$$( '[data-update]', out ).forEach( ( b ) => ( b.disabled = true ) );
			bar.hidden = false;
			const base = {
				find: inp.find,
				replace: inp.replace,
				match_case: inp.match_case,
				all: inp.all,
				layouts: inp.layouts,
				confirm_empty: '' === inp.replace ? '1' : '0',
				run_total: targets.length,
			};
			let error = null;
			try {
				for ( let i = 0; i < targets.length; i += BATCH ) {
					const chunk = targets.slice( i, i + BATCH );
					const prints = {};
					chunk.forEach( ( p ) => ( prints[ p.id ] = p.fingerprint ) );
					const d = await api( 'apply', Object.assign( {}, base, { ids: chunk.map( ( p ) => p.id ), fingerprints: prints } ) );
					d.results.forEach( ( r ) => {
						const p = run.posts.find( ( x ) => x.id === r.post_id );
						if ( p ) {
							p.result = r;
						}
					} );
					progress( bar, i + chunk.length, targets.length );
				}
			} catch ( e ) {
				error = e;
			}
			bar.hidden = true;
			renderRun();
			const done = targets.filter( ( p ) => p.result && 'updated' === p.result.status );
			const skipped = targets.filter( ( p ) => p.result && 'updated' !== p.result.status );
			const fieldsDone = done.reduce( ( n, p ) => n + p.result.fields, 0 );
			let html = '';
			if ( done.length ) {
				html += msgHtml( 'success', 'Updated ' + plural( done.length, 'post', 'posts' ) + ' (' + plural( fieldsDone, 'field', 'fields' ) + '). Each one can be reverted from Import History.' );
			}
			if ( skipped.length ) {
				html += msgHtml( 'warning', plural( skipped.length, 'post skipped', 'posts skipped' ), skipped.map( ( p ) => p.title + ' (#' + p.id + ') — ' + p.result.message ) );
			}
			if ( error ) {
				html += msgHtml( 'error', error.message || 'Something went wrong.', error.errors || [] );
			}
			if ( done.length && C.historyUrl ) {
				html += '<p><a class="button" href="' + esc( C.historyUrl + '&type=replace' ) + '">View replacements in History</a></p>';
			}
			outMsgs.innerHTML = html;
			outMsgs.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		}
	}

	/* ------------------------------------------------------------------
	 * Boot
	 * ---------------------------------------------------------------- */

	const pages = { usage: pageUsage, replace: pageReplace };
	document.addEventListener( 'DOMContentLoaded', () => {
		$$( '[data-acfsi-page]' ).forEach( ( app ) => {
			const fn = pages[ app.dataset.acfsiPage ];
			fn && fn( app );
		} );
	} );
} )();
