/**
 * Flexible Content Layout Importer for ACF — admin UI (vanilla JS, no dependencies).
 *
 * Screens are selected by [data-acfsi-page]. The server re-validates everything;
 * this file only drives the UI.
 */
( function () {
	'use strict';

	const C = window.ACFSI || {};

	/* ------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------- */

	const $ = ( sel, el = document ) => el.querySelector( sel );
	const $$ = ( sel, el = document ) => Array.from( el.querySelectorAll( sel ) );

	const esc = ( s ) =>
		String( s === null || s === undefined ? '' : s ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ] ) );

	const debounce = ( fn, ms ) => {
		let t;
		return ( ...a ) => {
			clearTimeout( t );
			t = setTimeout( () => fn( ...a ), ms );
		};
	};

	const plural = ( n, one, many ) => n + ' ' + ( 1 === n ? one : many );

	/**
	 * POST to admin-ajax. Objects are sent as JSON strings.
	 */
	async function api( action, data = {} ) {
		const fd = new FormData();
		fd.append( 'action', 'acfsi_' + action );
		fd.append( 'nonce', C.nonce );
		Object.keys( data ).forEach( ( k ) => {
			const v = data[ k ];
			fd.append( k, v !== null && 'object' === typeof v ? JSON.stringify( v ) : v === undefined ? '' : v );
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

	/** Message box HTML. */
	function msgHtml( type, title, items ) {
		const list = items && items.length ? '<ul>' + items.map( ( i ) => '<li>' + esc( i ) + '</li>' ).join( '' ) + '</ul>' : '';
		return '<div class="acfsi-msg acfsi-msg-' + type + '" role="' + ( 'error' === type ? 'alert' : 'status' ) + '"><p>' + esc( title ) + '</p>' + list + '</div>';
	}

	function showMsg( panel, type, title, items ) {
		const box = $( '[data-messages]', panel );
		if ( box ) {
			box.innerHTML = msgHtml( type, title, items );
		}
	}

	function clearMsg( panel ) {
		const box = $( '[data-messages]', panel );
		if ( box ) {
			box.innerHTML = '';
		}
	}

	function showError( panel, err ) {
		showMsg( panel, 'error', ( err && err.message ) || 'Something went wrong.', ( err && err.errors ) || [] );
	}

	/** Button busy state. */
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

	function pill( text, cls ) {
		return '<span class="acfsi-pill acfsi-pill-' + esc( cls || 'muted' ) + '">' + esc( text ) + '</span>';
	}

	/* ------------------------------------------------------------------
	 * Components
	 * ---------------------------------------------------------------- */

	/** JSON input: file upload, drag & drop, paste, format, live syntax check. */
	function jsonInput( root ) {
		const ta = $( '[data-textarea]', root );
		const file = $( '[data-file]', root );
		const drop = $( '.acfsi-drop', root );
		const status = $( '[data-status]', root );
		const fileName = $( '[data-file-name]', root );

		const check = () => {
			const v = ta.value.trim();
			status.className = 'acfsi-json-status';
			if ( ! v ) {
				status.textContent = '';
				return;
			}
			try {
				JSON.parse( v );
				status.textContent = '✓ Valid JSON syntax';
				status.classList.add( 'is-ok' );
			} catch ( e ) {
				status.textContent = '✕ ' + e.message;
				status.classList.add( 'is-err' );
			}
		};

		const readFile = ( f ) => {
			if ( ! f ) {
				return;
			}
			if ( f.size > 5 * 1024 * 1024 ) {
				status.textContent = '✕ File is larger than 5 MB.';
				status.className = 'acfsi-json-status is-err';
				return;
			}
			const r = new FileReader();
			r.onload = () => {
				ta.value = String( r.result || '' );
				fileName.textContent = '📄 ' + f.name;
				check();
			};
			r.readAsText( f );
		};

		file.addEventListener( 'change', () => readFile( file.files[ 0 ] ) );
		[ 'dragenter', 'dragover' ].forEach( ( ev ) =>
			drop.addEventListener( ev, ( e ) => {
				e.preventDefault();
				drop.classList.add( 'is-over' );
			} )
		);
		[ 'dragleave', 'drop' ].forEach( ( ev ) => drop.addEventListener( ev, () => drop.classList.remove( 'is-over' ) ) );
		drop.addEventListener( 'drop', ( e ) => {
			e.preventDefault();
			readFile( e.dataTransfer.files[ 0 ] );
		} );
		ta.addEventListener( 'input', debounce( check, 300 ) );

		const fmt = $( '[data-format]', root );
		fmt &&
			fmt.addEventListener( 'click', () => {
				try {
					ta.value = JSON.stringify( JSON.parse( ta.value ), null, 2 );
					check();
				} catch ( e ) {
					check();
				}
			} );
		const ex = $( '[data-example]', root );
		ex &&
			ex.addEventListener( 'click', () => {
				ta.value = ex.dataset.example;
				fileName.textContent = '';
				check();
			} );
		$( '[data-clear]', root ).addEventListener( 'click', () => {
			ta.value = '';
			file.value = '';
			fileName.textContent = '';
			check();
			ta.focus();
		} );

		return {
			get: () => ta.value,
			focus: () => ta.focus(),
		};
	}

	/** Searchable post picker (single or multiple). */
	function postPicker( root, onChange ) {
		const multiple = '1' === root.dataset.multiple;
		const selected = new Map();
		const types = ( C.postTypes || [] ).map( ( t ) => '<option value="' + esc( t.name ) + '">' + esc( t.label ) + '</option>' ).join( '' );

		root.innerHTML =
			'<div class="acfsi-picker-bar">' +
			'<label class="screen-reader-text" for="acfsi-pt-' + ( multiple ? 'm' : 's' ) + '">Post type</label>' +
			'<select id="acfsi-pt-' + ( multiple ? 'm' : 's' ) + '" data-pt><option value="">All post types</option>' + types + '</select>' +
			'<div class="acfsi-picker-search"><span class="dashicons dashicons-search" aria-hidden="true"></span>' +
			'<input type="search" placeholder="Search by title or enter an ID…" aria-label="Search posts" data-q autocomplete="off"></div>' +
			'</div>' +
			'<div class="acfsi-results" role="listbox" aria-label="Search results" data-results><div class="acfsi-results-empty">Loading…</div></div>' +
			'<div data-chosen></div>';

		const pt = $( '[data-pt]', root );
		const q = $( '[data-q]', root );
		const results = $( '[data-results]', root );
		const chosen = $( '[data-chosen]', root );
		let last = [];
		let seq = 0;

		const statusPill = ( s ) => pill( s, 'publish' === s ? 'ok' : 'muted' );

		const renderResults = () => {
			if ( ! last.length ) {
				results.innerHTML = '<div class="acfsi-results-empty">No matching posts found.</div>';
				return;
			}
			results.innerHTML = last
				.map(
					( p ) =>
						'<button type="button" role="option" class="acfsi-result' + ( selected.has( p.id ) ? ' is-selected' : '' ) + '" aria-selected="' + ( selected.has( p.id ) ? 'true' : 'false' ) + '" data-id="' + p.id + '">' +
						'<span class="acfsi-result-title">' + esc( p.title ) + '</span>' +
						'<span class="acfsi-muted">#' + p.id + '</span>' + pill( p.typeLabel, 'data' ) + statusPill( p.status ) +
						'</button>'
				)
				.join( '' );
		};

		const renderChosen = () => {
			const items = Array.from( selected.values() );
			if ( ! items.length ) {
				chosen.innerHTML = '';
			} else if ( multiple ) {
				chosen.innerHTML =
					'<p class="acfsi-muted" style="margin:12px 0 0">' + plural( items.length, 'post selected', 'posts selected' ) + '</p><div class="acfsi-chosen">' +
					items.map( ( p ) => '<span class="acfsi-chip">' + esc( p.title ) + ' <span class="acfsi-muted">#' + p.id + '</span><button type="button" aria-label="Remove ' + esc( p.title ) + '" data-remove="' + p.id + '">×</button></span>' ).join( '' ) +
					'</div>';
			} else {
				const p = items[ 0 ];
				chosen.innerHTML =
					'<div class="acfsi-selected-card"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><div><strong>' + esc( p.title ) + '</strong><div class="acfsi-muted">ID ' + p.id + ' · ' + esc( p.typeLabel ) + ' · ' + esc( p.status ) + '</div></div>' +
					( p.edit ? '<a class="button button-small" style="margin-left:auto" target="_blank" rel="noopener" href="' + esc( p.edit ) + '">Open editor ↗</a>' : '' ) +
					'</div>';
			}
			renderResults();
			onChange && onChange( items );
		};

		const search = async () => {
			const my = ++seq;
			results.innerHTML = '<div class="acfsi-results-empty">Searching…</div>';
			try {
				const data = await api( 'search_posts', { q: q.value.trim(), post_type: pt.value } );
				if ( my !== seq ) {
					return;
				}
				last = data.items;
				renderResults();
			} catch ( e ) {
				results.innerHTML = '<div class="acfsi-results-empty">' + esc( e.message ) + '</div>';
			}
		};

		results.addEventListener( 'click', ( e ) => {
			const b = e.target.closest( '[data-id]' );
			if ( ! b ) {
				return;
			}
			const p = last.find( ( x ) => String( x.id ) === b.dataset.id );
			if ( multiple ) {
				selected.has( p.id ) ? selected.delete( p.id ) : selected.set( p.id, p );
			} else {
				selected.clear();
				selected.set( p.id, p );
			}
			renderChosen();
		} );
		chosen.addEventListener( 'click', ( e ) => {
			const b = e.target.closest( '[data-remove]' );
			if ( b ) {
				selected.delete( Number( b.dataset.remove ) );
				renderChosen();
			}
		} );
		q.addEventListener( 'input', debounce( search, 250 ) );
		pt.addEventListener( 'change', search );
		search();

		return { selected: () => Array.from( selected.values() ) };
	}

	/** Step navigation. */
	function wizard( app ) {
		const go = ( n ) => {
			$$( '[data-step-panel]', app ).forEach( ( p ) => {
				const on = Number( p.dataset.stepPanel ) === n;
				p.hidden = ! on;
				p.classList.toggle( 'is-active', on );
			} );
			$$( '[data-stepper] li', app ).forEach( ( li ) => {
				const s = Number( li.dataset.step );
				li.classList.toggle( 'is-active', s === n );
				li.classList.toggle( 'is-done', s < n );
			} );
			const top = app.getBoundingClientRect().top + window.scrollY - 60;
			if ( window.scrollY > top ) {
				window.scrollTo( { top, behavior: 'smooth' } );
			}
		};
		return { go, panel: ( n ) => $( '[data-step-panel="' + n + '"]', app ) };
	}

	/** Load all Flexible Content fields once. */
	let fcCache = null;
	const loadFc = async () => {
		if ( ! fcCache ) {
			fcCache = ( await api( 'fc_fields' ) ).fields;
		}
		return fcCache;
	};

	/* ------------------------------------------------------------------
	 * Shared renderers (data import preview / report)
	 * ---------------------------------------------------------------- */

	const STATUS_LABEL = {
		update: 'Will update',
		same: 'Unchanged',
		'skip-filled': 'Kept (has value)',
		unknown: 'Unknown field',
		invalid: 'Invalid value',
	};
	const ACTION_LABEL = { update: 'Update row', add: 'Add new row', excluded: 'Excluded', error: 'Error' };

	function renderSections( report, applied ) {
		return report.sections
			.map( ( s ) => {
				if ( 'excluded' === s.action ) {
					return '<div class="acfsi-section"><div class="acfsi-section-head"><span class="acfsi-section-title">Section ' + ( s.index + 1 ) + ' · ' + esc( s.label ) + '</span>' + pill( 'Excluded', 'excluded' ) + '</div></div>';
				}
				const rows = s.fields
					.map( ( f ) => {
						let st = STATUS_LABEL[ f.status ] || f.status;
						if ( applied && 'update' === f.status ) {
							st = 'Updated';
						}
						return (
							'<tr><td><strong>' + esc( f.name ) + '</strong>' + ( f.type ? '<span class="acfsi-note">' + esc( f.label ) + ' · ' + esc( f.type ) + '</span>' : '' ) + '</td>' +
							'<td class="acfsi-val">' + esc( f.current || '—' ) + '</td>' +
							'<td class="acfsi-val acfsi-val-new">' + esc( f.new ) + ( f.note ? '<span class="acfsi-note">' + esc( f.note ) + '</span>' : '' ) + '</td>' +
							'<td>' + pill( st, f.status ) + '</td></tr>'
						);
					} )
					.join( '' );
				const warn = s.warnings.length ? msgHtml( 'warning', plural( s.warnings.length, 'warning', 'warnings' ), s.warnings ) : '';
				return (
					'<details class="acfsi-section" open><summary>' +
					'<span class="acfsi-section-title">Section ' + ( s.index + 1 ) + ' · ' + esc( s.label ) + '</span> <code class="acfsi-code-inline">' + esc( s.layout ) + '</code>' +
					'<span class="acfsi-section-meta">' + pill( ACTION_LABEL[ s.action ] || s.action, 'error' === s.action ? 'err' : s.action ) + ( s.target ? pill( s.target, 'muted' ) : '' ) +
					pill( s.updated.length + ' updated', 'ok' ) + ( s.skipped.length ? pill( s.skipped.length + ' skipped', 'warn' ) : '' ) + '</span></summary>' +
					'<div style="padding:12px 14px">' +
					( rows ? '<div class="acfsi-table-wrap"><table class="acfsi-table"><thead><tr><th>Field</th><th>Current value</th><th>New value</th><th>Status</th></tr></thead><tbody>' + rows + '</tbody></table></div>' : '<p class="acfsi-muted">No fields.</p>' ) +
					warn + '</div></details>'
				);
			} )
			.join( '' );
	}

	function renderOrder( order ) {
		if ( ! order || ! order.length ) {
			return '';
		}
		return (
			'<p class="acfsi-rows-title">Resulting row order</p><ol class="acfsi-order">' +
			order.map( ( o ) => '<li class="is-' + o.state + '">#' + o.position + ' ' + esc( o.label ) + ( 'unchanged' !== o.state ? ' · ' + o.state : '' ) + '</li>' ).join( '' ) +
			'</ol>'
		);
	}

	function renderStats( c, extra ) {
		const warnings = extra.warnings || 0;
		return (
			'<div class="acfsi-stats">' +
			'<div class="acfsi-stat"><b>' + c.rows + '</b><span>rows affected</span></div>' +
			'<div class="acfsi-stat is-ok"><b>' + c.updated + '</b><span>fields ' + ( extra.applied ? 'updated' : 'to update' ) + '</span></div>' +
			'<div class="acfsi-stat is-warn"><b>' + c.skipped + '</b><span>fields skipped</span></div>' +
			'<div class="acfsi-stat ' + ( warnings ? 'is-warn' : '' ) + '"><b>' + warnings + '</b><span>warnings</span></div>' +
			'</div>'
		);
	}

	const countWarnings = ( r ) => r.sections.reduce( ( n, s ) => n + s.warnings.length, 0 );

	/* ------------------------------------------------------------------
	 * Page: Import Data wizard
	 * ---------------------------------------------------------------- */

	function pageImport( app ) {
		const w = wizard( app );
		const json = jsonInput( $( '[data-json-input]', app ) );
		const state = { sections: [], post: null, fields: [], fallback: false, fcKey: '', mapping: [] };

		const modeDefault = $( '[data-mode][value="' + ( C.defaultMode || 'overwrite' ) + '"]', app );
		if ( modeDefault ) {
			modeDefault.checked = true;
		}

		postPicker( $( '[data-post-picker]', app ), ( items ) => {
			state.post = items[ 0 ] || null;
		} );

		// Step 1 → 2.
		$( '[data-next="1"]', app ).addEventListener( 'click', async ( e ) => {
			const panel = w.panel( 1 );
			clearMsg( panel );
			busy( e.currentTarget, true );
			try {
				const res = await api( 'parse_data', { json: json.get() } );
				if ( ! res.ok ) {
					showMsg( panel, 'error', 'Please fix the JSON before continuing.', res.errors );
					return;
				}
				state.sections = res.sections;
				w.go( 2 );
				showMsg(
					w.panel( 2 ),
					'success',
					'JSON is valid — ' + plural( res.sections.length, 'section', 'sections' ) + ' found.',
					res.sections.map( ( s, i ) => 'Section ' + ( i + 1 ) + ': ' + s.layout + ' (' + plural( s.fields.length, 'field', 'fields' ) + ')' )
				);
				if ( res.warnings && res.warnings.length ) {
					const box = $( '[data-messages]', w.panel( 2 ) );
					if ( box ) {
						box.insertAdjacentHTML( 'beforeend', msgHtml( 'warning', plural( res.warnings.length, 'warning', 'warnings' ), res.warnings ) );
					}
				}
			} catch ( err ) {
				showError( panel, err );
			} finally {
				busy( e.currentTarget, false );
			}
		} );

		// Step 2 → 3.
		$( '[data-next="2"]', app ).addEventListener( 'click', async ( e ) => {
			const panel = w.panel( 2 );
			if ( ! state.post ) {
				showMsg( panel, 'error', 'Select a page or post first.' );
				return;
			}
			busy( e.currentTarget, true );
			try {
				const res = await api( 'post_fields', { post_id: state.post.id } );
				state.fields = res.fields;
				state.fallback = res.fallback;
				if ( ! state.fields.length ) {
					showMsg( panel, 'error', 'No Flexible Content fields exist on this site.' );
					return;
				}
				if ( ! state.fields.find( ( f ) => f.key === state.fcKey ) ) {
					state.fcKey = pickBestField();
					state.mapping = autoMap();
				}
				renderStep3();
				w.go( 3 );
			} catch ( err ) {
				showError( panel, err );
			} finally {
				busy( e.currentTarget, false );
			}
		} );

		// Field with the most layouts used by the JSON.
		const pickBestField = () => {
			let best = state.fields[ 0 ].key;
			let score = -1;
			state.fields.forEach( ( f ) => {
				const names = f.layouts.map( ( l ) => l.name );
				const s = state.sections.filter( ( sec ) => names.includes( sec.layout ) ).length;
				if ( s > score ) {
					score = s;
					best = f.key;
				}
			} );
			return best;
		};

		const field = () => state.fields.find( ( f ) => f.key === state.fcKey );

		const autoMap = () => {
			const rows = field().rows;
			const used = new Set();
			return state.sections.map( ( s ) => {
				const r = rows.find( ( row ) => row.layout === s.layout && ! used.has( row.index ) );
				if ( r ) {
					used.add( r.index );
				}
				return { include: true, action: r ? 'update' : 'add', row: r ? r.index : -1, after: 'end' };
			} );
		};

		const renderStep3 = () => {
			const box = $( '[data-step3]', app );
			const f = field();
			const layoutNames = f.layouts.map( ( l ) => l.name );
			const fieldSelect =
				state.fields.length > 1
					? '<label class="acfsi-field acfsi-field-narrow"><span>Flexible Content field</span><select data-fc>' +
					  state.fields.map( ( x ) => '<option value="' + esc( x.key ) + '"' + ( x.key === f.key ? ' selected' : '' ) + '>' + esc( x.label ) + ' (' + esc( x.name ) + ')' + ( x.group_title ? ' — ' + esc( x.group_title ) : '' ) + '</option>' ).join( '' ) +
					  '</select></label>'
					: '<p><strong>Field:</strong> ' + esc( f.label ) + ' <code class="acfsi-code-inline">' + esc( f.name ) + '</code>' + ( f.group_title ? ' <span class="acfsi-muted">— ' + esc( f.group_title ) + '</span>' : '' ) + '</p>';

			const fallback = state.fallback ? msgHtml( 'warning', 'No Flexible Content field is assigned to this post by location rules — showing all fields on the site. Make sure the field group is meant for this post.' ) : '';

			const rowsHtml = f.rows.length
				? f.rows.map( ( r ) => '<li data-row="' + r.index + '"><span class="acfsi-pos">' + r.position + '</span><span><strong>' + esc( r.label ) + '</strong><br><code class="acfsi-muted">' + esc( r.layout ) + '</code></span></li>' ).join( '' )
				: '<li class="acfsi-muted">This post has no rows yet — all sections will be added as new rows.</li>';

			const rowOpt = ( r, sel, disabled ) => '<option value="' + r.index + '"' + ( sel ? ' selected' : '' ) + ( disabled ? ' disabled' : '' ) + '>#' + r.position + ' — ' + esc( r.label ) + ' (' + esc( r.layout ) + ')' + ( disabled ? ' · different layout' : '' ) + '</option>';

			const items = state.sections
				.map( ( s, i ) => {
					const m = state.mapping[ i ];
					const known = layoutNames.includes( s.layout );
					const same = f.rows.filter( ( r ) => r.layout === s.layout );
					const label = ( f.layouts.find( ( l ) => l.name === s.layout ) || {} ).label || s.layout;
					if ( ! known ) {
						m.include = false;
					}
					const updateSel = '<select data-row-select aria-label="Row to update">' + f.rows.map( ( r ) => rowOpt( r, r.index === m.row, r.layout !== s.layout ) ).join( '' ) + '</select>';
					const afterSel =
						'<select data-after aria-label="Position of new row"><option value="end"' + ( 'end' === m.after ? ' selected' : '' ) + '>At the end</option><option value="start"' + ( 'start' === m.after ? ' selected' : '' ) + '>At the beginning</option>' +
						f.rows.map( ( r ) => '<option value="' + r.index + '"' + ( String( m.after ) === String( r.index ) ? ' selected' : '' ) + '>After #' + r.position + ' — ' + esc( r.label ) + '</option>' ).join( '' ) +
						'</select>';
					return (
						'<div class="acfsi-map-item' + ( m.include ? '' : ' is-off' ) + '" data-i="' + i + '">' +
						'<input type="checkbox" data-include ' + ( m.include ? 'checked' : '' ) + ( known ? '' : ' disabled' ) + ' aria-label="Include section ' + ( i + 1 ) + '">' +
						'<div class="acfsi-map-head"><strong>Section ' + ( i + 1 ) + ' · ' + esc( label ) + '</strong> <code class="acfsi-code-inline">' + esc( s.layout ) + '</code> <span class="acfsi-muted">' + plural( s.fields.length, 'field', 'fields' ) + '</span>' +
						( known ? '' : pill( 'Layout not in this field', 'err' ) ) + '</div>' +
						'<div class="acfsi-map-controls">' +
						'<span class="acfsi-radio-group" role="radiogroup" aria-label="Action">' +
						'<label><input type="radio" name="acfsi-act-' + i + '" value="update" data-action ' + ( 'update' === m.action ? 'checked' : '' ) + ( same.length ? '' : ' disabled' ) + '> Update existing row</label>' +
						'<label><input type="radio" name="acfsi-act-' + i + '" value="add" data-action ' + ( 'add' === m.action ? 'checked' : '' ) + '> Add as new row</label>' +
						'</span>' +
						( 'update' === m.action ? updateSel : afterSel ) +
						'</div></div>'
					);
				} )
				.join( '' );

			box.innerHTML =
				fieldSelect + fallback +
				'<div class="acfsi-two-col">' +
				'<div><p class="acfsi-rows-title">Existing rows on “' + esc( state.post.title ) + '”</p><ul class="acfsi-rows">' + rowsHtml + '</ul></div>' +
				'<div><p class="acfsi-rows-title">JSON sections → rows</p><div class="acfsi-map">' + items + '</div></div>' +
				'</div>';
			highlightTargets();
		};

		const highlightTargets = () => {
			$$( '.acfsi-rows li[data-row]', app ).forEach( ( li ) => li.classList.toggle( 'is-target', state.mapping.some( ( m ) => m.include && 'update' === m.action && String( m.row ) === li.dataset.row ) ) );
		};

		// Step 3 interactions (delegated).
		app.addEventListener( 'change', ( e ) => {
			const t = e.target;
			if ( t.matches( '[data-fc]' ) ) {
				state.fcKey = t.value;
				state.mapping = autoMap();
				renderStep3();
				return;
			}
			const item = t.closest( '.acfsi-map-item' );
			if ( ! item ) {
				return;
			}
			const m = state.mapping[ Number( item.dataset.i ) ];
			if ( t.matches( '[data-include]' ) ) {
				m.include = t.checked;
			} else if ( t.matches( '[data-action]' ) ) {
				m.action = t.value;
				if ( 'update' === m.action && m.row < 0 ) {
					const s = state.sections[ Number( item.dataset.i ) ];
					const r = field().rows.find( ( row ) => row.layout === s.layout );
					m.row = r ? r.index : -1;
				}
			} else if ( t.matches( '[data-row-select]' ) ) {
				m.row = Number( t.value );
			} else if ( t.matches( '[data-after]' ) ) {
				m.after = 'end' === t.value || 'start' === t.value ? t.value : Number( t.value );
			}
			renderStep3();
		} );

		// Step 3 → 4.
		$( '[data-next="3"]', app ).addEventListener( 'click', () => {
			const panel = w.panel( 3 );
			clearMsg( panel );
			const inc = state.mapping.filter( ( m ) => m.include );
			if ( ! inc.length ) {
				showMsg( panel, 'error', 'Select at least one section to import.' );
				return;
			}
			const seen = {};
			const dups = [];
			state.mapping.forEach( ( m, i ) => {
				if ( m.include && 'update' === m.action ) {
					if ( seen[ m.row ] !== undefined ) {
						dups.push( 'Sections ' + ( seen[ m.row ] + 1 ) + ' and ' + ( i + 1 ) + ' both update row #' + ( m.row + 1 ) + '.' );
					}
					seen[ m.row ] = i;
				}
			} );
			if ( dups.length ) {
				showMsg( panel, 'error', 'Each row can only be updated by one section.', dups );
				return;
			}
			w.go( 4 );
			preview();
		} );

		const payload = () => ( {
			json: json.get(),
			post_id: state.post.id,
			fc_key: state.fcKey,
			mapping: state.mapping,
			mode: ( $( '[data-mode]:checked', app ) || {} ).value || 'overwrite',
		} );

		const preview = async () => {
			const panel = w.panel( 4 );
			const box = $( '[data-preview]', app );
			clearMsg( panel );
			box.innerHTML = '<p class="acfsi-muted"><span class="spinner is-active" style="float:none;margin:0 6px 0 0"></span>Building preview…</p>';
			try {
				const r = await api( 'preview', payload() );
				box.innerHTML = renderStats( r.counts, { warnings: countWarnings( r ) } ) + renderOrder( r.order ) + renderSections( r, false );
				if ( r.errors.length ) {
					showMsg( panel, 'error', 'Fix these problems before applying:', r.errors );
				}
				$( '[data-apply]', app ).disabled = !! r.errors.length || ! r.counts.rows;
			} catch ( err ) {
				box.innerHTML = '';
				showError( panel, err );
			}
		};

		$$( '[data-mode]', app ).forEach( ( r ) => r.addEventListener( 'change', preview ) );
		$( '[data-dry-run]', app ).addEventListener( 'change', ( e ) => {
			$( '[data-apply]', app ).textContent = e.target.checked ? 'Run dry run' : 'Apply import';
		} );

		// Apply.
		$( '[data-apply]', app ).addEventListener( 'click', async ( e ) => {
			const dry = $( '[data-dry-run]', app ).checked;
			// eslint-disable-next-line no-alert
			if ( ! dry && ! window.confirm( 'Apply the import to “' + state.post.title + '”? A backup is saved and you can revert from History.' ) ) {
				return;
			}
			const panel = w.panel( 4 );
			busy( e.currentTarget, true );
			try {
				const r = await api( 'apply', Object.assign( payload(), { dry_run: dry ? '1' : '0' } ) );
				if ( r.errors.length ) {
					showMsg( panel, 'error', 'The import was not applied:', r.errors );
					return;
				}
				renderReport( r );
				w.go( 5 );
			} catch ( err ) {
				showError( panel, err );
			} finally {
				busy( e.currentTarget, false );
			}
		} );

		const renderReport = ( r ) => {
			const head = r.applied
				? '<div class="acfsi-hero-result"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><div><h2>Import complete</h2><p>' + esc( r.post ) + ' · ' + esc( r.field ) + ' · history #' + r.history + ( r.media.length ? ' · ' + plural( r.media.length, 'image downloaded', 'images downloaded' ) : '' ) + '</p></div></div>'
				: '<div class="acfsi-hero-result is-dry"><span class="dashicons dashicons-visibility" aria-hidden="true"></span><div><h2>Dry run report</h2><p>Nothing was saved. Uncheck “Dry run” and apply to write these changes.</p></div></div>';
			$( '[data-report]', app ).innerHTML = head + renderStats( r.counts, { warnings: countWarnings( r ), applied: r.applied } ) + renderOrder( r.order ) + renderSections( r, r.applied );
		};

		$( '[data-restart]', app ).addEventListener( 'click', () => window.location.reload() );
		$$( '[data-back]', app ).forEach( ( b ) => b.addEventListener( 'click', () => w.go( Number( b.dataset.back ) - 1 ) ) );
	}

	/* ------------------------------------------------------------------
	 * Page: Import Layout
	 * ---------------------------------------------------------------- */

	function pageLayout( app ) {
		const w = wizard( app );
		const json = jsonInput( $( '[data-json-input]', app ) );
		const state = { layouts: [], fcKey: '', decisions: {}, plan: null, confirmed: false };

		$( '[data-next="1"]', app ).addEventListener( 'click', async ( e ) => {
			const panel = w.panel( 1 );
			clearMsg( panel );
			busy( e.currentTarget, true );
			try {
				const res = await api( 'layout_parse', { json: json.get() } );
				if ( ! res.ok ) {
					showMsg( panel, 'error', 'Please fix the layout JSON before continuing.', res.errors );
					return;
				}
				state.layouts = res.layouts;
				state.decisions = {};
				await renderFields();
				w.go( 2 );
				const notes = res.layouts.map( ( l ) => l.label + ' (' + l.name + ') — ' + plural( l.fields, 'field', 'fields' ) );
				showMsg( w.panel( 2 ), 'success', 'Layout JSON is valid — ' + plural( res.layouts.length, 'layout', 'layouts' ) + ' found.', notes.concat( res.warnings ) );
			} catch ( err ) {
				showError( panel, err );
			} finally {
				busy( e.currentTarget, false );
			}
		} );

		const renderFields = async () => {
			const fields = await loadFc();
			const box = $( '[data-fc-list]', app );
			if ( ! fields.length ) {
				box.innerHTML = msgHtml( 'warning', 'No Flexible Content fields found. Create one in ACF → Field Groups first.' );
				return;
			}
			const incoming = state.layouts.map( ( l ) => l.name );
			box.innerHTML =
				'<div class="acfsi-decision-options" role="radiogroup" aria-label="Flexible Content field">' +
				fields
					.map( ( f ) => {
						const dup = f.layouts.filter( ( l ) => incoming.includes( l.name ) ).length;
						return (
							'<label><input type="radio" name="acfsi-fc" value="' + esc( f.key ) + '"' + ( f.key === state.fcKey ? ' checked' : '' ) + ( f.editable ? '' : ' disabled' ) + '>' +
							'<span><strong>' + esc( f.label ) + '</strong> <code class="acfsi-muted">' + esc( f.name ) + '</code>' +
							'<small>' + esc( f.group_title ) + ' · ' + plural( f.layouts.length, 'layout', 'layouts' ) + '</small>' +
							( dup ? '<small>' + pill( plural( dup, 'name already exists', 'names already exist' ), 'warn' ) + '</small>' : '' ) +
							( f.editable ? '' : '<small>' + pill( 'Registered in code / local JSON — sync first', 'err' ) + '</small>' ) +
							'</span></label>'
						);
					} )
					.join( '' ) +
				'</div>';
		};

		app.addEventListener( 'change', ( e ) => {
			if ( e.target.name === 'acfsi-fc' ) {
				state.fcKey = e.target.value;
				state.decisions = {};
			}
		} );

		$( '[data-next="2"]', app ).addEventListener( 'click', async ( e ) => {
			const panel = w.panel( 2 );
			if ( ! state.fcKey ) {
				showMsg( panel, 'error', 'Select a Flexible Content field.' );
				return;
			}
			busy( e.currentTarget, true );
			const ok = await plan( panel );
			busy( e.currentTarget, false );
			if ( ok ) {
				w.go( 3 );
			}
		} );

		const plan = async ( errorPanel ) => {
			try {
				state.plan = await api( 'layout_plan', { json: json.get(), fc_key: state.fcKey, decisions: state.decisions } );
				state.confirmed = false;
				renderPlan();
				return true;
			} catch ( err ) {
				showError( errorPanel || w.panel( 3 ), err );
				return false;
			}
		};
		const replan = debounce( () => plan(), 350 );

		const OP_LABEL = { create: 'Add', update: 'Change', keep: 'Keep', same: 'No change' };

		const renderPlan = () => {
			const p = state.plan;
			const panel = w.panel( 3 );
			clearMsg( panel );
			let needsConfirm = false;
			let work = 0;

			const cards = p.layouts
				.map( ( l ) => {
					const d = state.decisions[ l.name ] || {};
					if ( 'skip' !== l.action ) {
						work += l.counts.create + l.counts.update + ( 'add' === l.action || 'rename' === l.action ? 1 : 0 );
					}
					if ( 'merge' === l.action && ( l.counts.update || l.warnings.length ) ) {
						needsConfirm = true;
					}
					if ( l.warnings.length && 'skip' !== l.action ) {
						needsConfirm = true;
					}

					const decision = l.exists
						? '<div class="acfsi-layout-decision">' +
						  '<div><strong>⚠ A layout named “' + esc( l.name ) + '” already exists</strong> <span class="acfsi-muted">(label: ' + esc( l.existing_label ) + ')</span>. What do you want to do?</div>' +
						  '<div class="acfsi-decision-options">' +
						  opt( l, 'merge', 'Update the existing layout', 'Add new fields and change settings of matching fields. Existing fields not in the JSON are kept.' ) +
						  opt( l, 'rename', 'Add as a new layout (copy)', 'Keep the existing layout untouched and add this one under a new name.' ) +
						  opt( l, 'skip', 'Skip this layout', 'Do not import it.' ) +
						  '</div>' +
						  ( 'rename' === l.action
								? '<div class="acfsi-rename"><label class="acfsi-field"><span>New layout name</span><input type="text" data-new-name="' + esc( l.name ) + '" value="' + esc( d.new_name || l.final_name ) + '"></label>' +
								  '<label class="acfsi-field"><span>New label</span><input type="text" data-new-label="' + esc( l.name ) + '" value="' + esc( d.new_label || l.final_label ) + '"></label></div>'
								: '' ) +
						  '</div>'
						: '<div class="acfsi-layout-decision" style="background:#fff"><div class="acfsi-decision-options">' +
						  opt( l, 'add', 'Add this layout', 'Create the layout with all its fields.' ) +
						  opt( l, 'skip', 'Skip this layout', 'Do not import it.' ) +
						  '</div></div>';

					const items = 'skip' === l.action
						? '<p class="acfsi-muted" style="padding:0 14px">Skipped — nothing will change.</p>'
						: l.items.length
						? '<div class="acfsi-table-wrap"><table class="acfsi-table"><thead><tr><th>Field</th><th>Change</th><th>Key</th><th>Details</th></tr></thead><tbody>' +
						  l.items
								.map(
									( it ) =>
										'<tr><td><strong>' + esc( it.path ) + '</strong><span class="acfsi-note">' + esc( it.type ) + '</span></td>' +
										'<td>' + pill( OP_LABEL[ it.op ] || it.op, it.op ) + '</td>' +
										'<td><code class="acfsi-code-inline">' + esc( it.key ) + '</code></td>' +
										'<td>' + it.details.map( ( x ) => '<div>' + esc( x ) + '</div>' ).join( '' ) + it.warnings.map( ( x ) => '<div style="color:#996800">⚠ ' + esc( x ) + '</div>' ).join( '' ) + '</td></tr>'
								)
								.join( '' ) +
						  '</tbody></table></div>'
						: '<p class="acfsi-muted" style="padding:0 14px">No fields.</p>';

					const badges =
						( l.exists ? pill( 'Already exists', 'warn' ) : pill( 'New layout', 'ok' ) ) +
						( 'skip' !== l.action ? pill( l.counts.create + ' to add', 'create' ) + pill( l.counts.update + ' to change', 'update' ) + ( l.counts.keep ? pill( l.counts.keep + ' kept', 'keep' ) : '' ) + ( l.counts.rekey ? pill( l.counts.rekey + ' keys renamed', 'warn' ) : '' ) : '' );

					return (
						'<div class="acfsi-layout-card' + ( l.exists ? ' is-conflict' : '' ) + '">' +
						'<div class="acfsi-layout-top"><strong>' + esc( l.label ) + '</strong> <code class="acfsi-code-inline">' + esc( l.name ) + '</code>' +
						( 'rename' === l.action ? ' → <code class="acfsi-code-inline">' + esc( l.final_name ) + '</code>' : '' ) +
						'<span class="acfsi-section-meta">' + badges + '</span></div>' +
						decision +
						'<div style="padding:12px 0">' + items + '</div>' +
						'</div>'
					);
				} )
				.join( '' );

			const confirm = needsConfirm
				? '<label class="acfsi-check acfsi-confirm"><input type="checkbox" data-confirm' + ( state.confirmed ? ' checked' : '' ) + '> <span><strong>I reviewed the changes above</strong> — existing layouts will be modified.</span></label>'
				: '';

			$( '[data-plan]', app ).innerHTML = ( p.editable ? '' : msgHtml( 'error', 'This field is not stored in the database and cannot be edited here.' ) ) + cards + confirm;
			if ( p.errors.length ) {
				showMsg( panel, 'error', 'Resolve these before continuing:', p.errors );
			}
			state.needsConfirm = needsConfirm;
			state.work = work;
			updateApply();
		};

		const opt = ( l, value, title, help ) =>
			'<label><input type="radio" name="acfsi-dec-' + esc( l.name ) + '" value="' + value + '" data-decision="' + esc( l.name ) + '"' + ( l.action === value ? ' checked' : '' ) + '><span><strong>' + esc( title ) + '</strong><small>' + esc( help ) + '</small></span></label>';

		const updateApply = () => {
			const p = state.plan;
			$( '[data-apply]', app ).disabled = ! p || ! p.ok || ! p.editable || ! state.work || ( state.needsConfirm && ! state.confirmed );
		};

		app.addEventListener( 'change', ( e ) => {
			const t = e.target;
			if ( t.matches( '[data-decision]' ) ) {
				state.decisions[ t.dataset.decision ] = Object.assign( {}, state.decisions[ t.dataset.decision ], { action: t.value } );
				plan();
			} else if ( t.matches( '[data-confirm]' ) ) {
				state.confirmed = t.checked;
				updateApply();
			}
		} );
		app.addEventListener( 'input', ( e ) => {
			const t = e.target;
			if ( t.matches( '[data-new-name]' ) || t.matches( '[data-new-label]' ) ) {
				const name = t.dataset.newName || t.dataset.newLabel;
				const d = ( state.decisions[ name ] = Object.assign( { action: 'rename' }, state.decisions[ name ] ) );
				if ( t.matches( '[data-new-name]' ) ) {
					d.new_name = t.value.replace( /[^A-Za-z0-9_\-]/g, '' );
				} else {
					d.new_label = t.value;
				}
				replan();
			}
		} );

		$( '[data-apply]', app ).addEventListener( 'click', async ( e ) => {
			const panel = w.panel( 3 );
			busy( e.currentTarget, true );
			try {
				const r = await api( 'layout_apply', { json: json.get(), fc_key: state.fcKey, decisions: state.decisions } );
				fcCache = null;
				const done = r.layouts
					.map( ( l ) => {
						const what = { add: 'Added', rename: 'Added as copy', merge: 'Updated', skip: 'Skipped' }[ l.action ] || l.action;
						return (
							'<details class="acfsi-section"' + ( 'skip' === l.action ? '' : ' open' ) + '><summary><span class="acfsi-section-title">' + esc( l.label || l.name ) + '</span> <code class="acfsi-code-inline">' + esc( l.name ) + '</code>' +
							'<span class="acfsi-section-meta">' + pill( what, 'skip' === l.action ? 'muted' : 'ok' ) + ( 'skip' !== l.action ? pill( l.counts.create + ' added', 'create' ) + pill( l.counts.update + ' changed', 'update' ) : '' ) + '</span></summary>' +
							( l.items && l.items.length
								? '<div style="padding:12px 14px"><ul style="margin:0">' + l.items.filter( ( i ) => 'keep' !== i.op && 'same' !== i.op ).map( ( i ) => '<li>' + pill( OP_LABEL[ i.op ], i.op ) + ' <strong>' + esc( i.path ) + '</strong> — ' + esc( i.details.join( '; ' ) ) + '</li>' ).join( '' ) + '</ul>' +
								  ( l.warnings.length ? msgHtml( 'warning', 'Warnings', l.warnings ) : '' ) + '</div>'
								: '' ) +
							'</details>'
						);
					} )
					.join( '' );
				$( '[data-report]', app ).innerHTML =
					'<div class="acfsi-hero-result"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><div><h2>Layouts saved to “' + esc( r.field ) + '”</h2><p>Backup saved as history #' + r.history + ' — you can revert it from <a href="' + esc( C.historyUrl ) + '">Import History</a>.</p></div></div>' + done;
				w.go( 4 );
			} catch ( err ) {
				showError( panel, err );
			} finally {
				busy( e.currentTarget, false );
				updateApply();
			}
		} );

		$( '[data-restart]', app ).addEventListener( 'click', () => window.location.reload() );
		$$( '[data-back]', app ).forEach( ( b ) => b.addEventListener( 'click', () => w.go( Number( b.dataset.back ) - 1 ) ) );
	}

	/* ------------------------------------------------------------------
	 * Page: Bulk Apply
	 * ---------------------------------------------------------------- */

	function pageBulk( app ) {
		const json = jsonInput( $( '[data-json-input]', app ) );
		const picker = postPicker( $( '[data-post-picker]', app ) );
		const runBtn = $( '[data-run]', app );
		const dryBox = $( '[data-dry-run]', app );
		$( '[data-bulk-mode]', app ).value = C.defaultMode || 'overwrite';

		loadFc()
			.then( ( fields ) => {
				const names = {};
				fields.forEach( ( f ) => ( names[ f.name ] = names[ f.name ] || f.label ) );
				$( '[data-fc-name]', app ).insertAdjacentHTML( 'beforeend', Object.keys( names ).map( ( n ) => '<option value="' + esc( n ) + '">' + esc( names[ n ] ) + ' (' + esc( n ) + ')</option>' ).join( '' ) );
			} )
			.catch( () => {} );

		const label = () => ( runBtn.textContent = dryBox.checked ? 'Run dry run' : 'Run bulk import' );
		dryBox.addEventListener( 'change', label );
		label();

		const run = async () => {
			const card = runBtn.closest( '.acfsi-card' );
			clearMsg( card );
			const posts = picker.selected();
			if ( ! posts.length ) {
				showMsg( card, 'error', 'Select at least one page or post.' );
				return;
			}
			// eslint-disable-next-line no-alert
			if ( ! dryBox.checked && ! window.confirm( 'Import into ' + plural( posts.length, 'post', 'posts' ) + '? Each post gets its own backup in History.' ) ) {
				return;
			}
			busy( runBtn, true );
			try {
				const res = await api( 'bulk', {
					json: json.get(),
					post_ids: posts.map( ( p ) => p.id ),
					fc_name: $( '[data-fc-name]', app ).value,
					strategy: $( '[data-strategy]', app ).value,
					mode: $( '[data-bulk-mode]', app ).value,
					dry_run: dryBox.checked ? '1' : '0',
				} );
				renderResults( res.results, dryBox.checked );
				if ( res.warnings && res.warnings.length ) {
					showMsg( card, 'warning', plural( res.warnings.length, 'warning', 'warnings' ), res.warnings );
				}
			} catch ( err ) {
				showError( card, err );
			} finally {
				busy( runBtn, false );
				label();
			}
		};
		runBtn.addEventListener( 'click', run );

		const renderResults = ( results, dry ) => {
			const card = $( '[data-results-card]', app );
			card.hidden = false;
			const okCount = results.filter( ( r ) => ! r.errors.length ).length;
			const rows = results
				.map( ( r ) => {
					const err = r.errors.length;
					const warnings = err ? 0 : countWarnings( r );
					return (
						'<tr><td><strong>' + esc( r.post ) + '</strong></td>' +
						'<td>' + ( err ? pill( 'Failed', 'err' ) : r.applied ? pill( 'Imported', 'ok' ) : pill( 'Dry run OK', 'update' ) ) + '</td>' +
						'<td>' + ( err ? '—' : r.counts.rows ) + '</td><td>' + ( err ? '—' : r.counts.updated ) + '</td><td>' + ( err ? '—' : r.counts.skipped ) + '</td>' +
						'<td>' + ( err ? esc( r.errors.join( ' ' ) ) : warnings ? '<details><summary>' + plural( warnings, 'warning', 'warnings' ) + '</summary><ul>' + r.sections.flatMap( ( s ) => s.warnings ).map( ( x ) => '<li>' + esc( x ) + '</li>' ).join( '' ) + '</ul></details>' : '—' ) + '</td></tr>'
					);
				} )
				.join( '' );
			$( '[data-results]', app ).innerHTML =
				'<div class="acfsi-hero-result' + ( dry ? ' is-dry' : '' ) + '"><span class="dashicons dashicons-' + ( dry ? 'visibility' : 'yes-alt' ) + '" aria-hidden="true"></span><div><h2>' + ( dry ? 'Dry run finished' : 'Bulk import finished' ) + '</h2><p>' + okCount + ' of ' + results.length + ' posts OK.' + ( dry ? ' Nothing was saved.' : '' ) + '</p></div>' +
				( dry && okCount ? '<button type="button" class="button button-primary" style="margin-left:auto" data-real>Looks good — import for real</button>' : '' ) + '</div>' +
				'<div class="acfsi-table-wrap"><table class="acfsi-table"><thead><tr><th>Post</th><th>Status</th><th>Rows</th><th>Fields updated</th><th>Skipped</th><th>Warnings / errors</th></tr></thead><tbody>' + rows + '</tbody></table></div>';
			const real = $( '[data-real]', app );
			real &&
				real.addEventListener( 'click', () => {
					dryBox.checked = false;
					label();
					run();
				} );
			card.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		};
	}

	/* ------------------------------------------------------------------
	 * Page: Tools
	 * ---------------------------------------------------------------- */

	function pageTools( app ) {
		const jsonRoot = $( '[data-json-input]', app );
		const json = jsonRoot ? jsonInput( jsonRoot ) : null;

		loadFc()
			.then( ( fields ) => {
				const opts = fields.map( ( f ) => '<option value="' + esc( f.key ) + '">' + esc( f.label ) + ' (' + esc( f.name ) + ') — ' + esc( f.group_title ) + '</option>' ).join( '' );
				$$( '[data-fc-select]', app ).forEach( ( sel ) => {
					sel.innerHTML = opts || '<option value="">No Flexible Content fields</option>';
					const target = $( '[data-layout-select="' + sel.dataset.fcSelect + '"]', app );
					const fill = () => {
						if ( ! target ) {
							return;
						}
						const f = fields.find( ( x ) => x.key === sel.value );
						const all = target.hasAttribute( 'data-no-all' ) ? '' : '<option value="">All layouts</option>';
						target.innerHTML = all + ( f ? f.layouts.map( ( l ) => '<option value="' + esc( l.name ) + '">' + esc( l.label ) + ' (' + esc( l.name ) + ')</option>' ).join( '' ) : '' );
					};
					sel.addEventListener( 'change', fill );
					fill();
				} );
			} )
			.catch( ( e ) => showError( app, e ) );

		$$( '[data-download]', app ).forEach( ( btn ) =>
			btn.addEventListener( 'click', () => {
				const kind = btn.dataset.download;
				const fc = $( '[data-fc-select="' + kind + '"]', app ).value;
				const layout = $( '[data-layout-select="' + kind + '"]', app ).value;
				if ( ! fc || ( 'export' === kind && ! layout ) ) {
					return;
				}
				const url = new URL( C.adminPost, window.location.href );
				url.searchParams.set( 'action', 'sample' === kind ? 'acfsi_sample' : 'acfsi_export_layout' );
				url.searchParams.set( '_wpnonce', C.dlNonce );
				url.searchParams.set( 'fc_key', fc );
				url.searchParams.set( 'layout', layout );
				window.location.href = url.toString();
			} )
		);

		const vBtn = $( '[data-validate]', app );
		vBtn &&
			vBtn.addEventListener( 'click', async () => {
				const card = vBtn.closest( '.acfsi-card' );
				const out = $( '[data-validate-results]', app );
				clearMsg( card );
				out.innerHTML = '';
				busy( vBtn, true );
				try {
					const res = await api( 'validate', { json: json.get(), fc_key: $( '[data-fc-select="validate"]', app ).value } );
					const allOk = res.results.every( ( r ) => r.ok );
					out.innerHTML =
						( res.warnings && res.warnings.length ? msgHtml( 'warning', plural( res.warnings.length, 'warning', 'warnings' ), res.warnings ) : '' ) +
						( allOk ? msgHtml( 'success', 'Every section matches its layout exactly.' ) : '' ) +
						'<div class="acfsi-table-wrap" style="margin-top:14px"><table class="acfsi-table"><thead><tr><th>Section</th><th>Layout</th><th>Result</th><th>Missing in JSON</th><th>Extra in JSON (will be skipped)</th></tr></thead><tbody>' +
						res.results
							.map(
								( r ) =>
									'<tr><td>' + r.section + '</td><td><code class="acfsi-code-inline">' + esc( r.layout ) + '</code></td>' +
									'<td>' + ( ! r.exists ? pill( 'Layout not found', 'err' ) : r.ok ? pill( 'OK', 'ok' ) : pill( r.matched + ' matched', 'warn' ) ) + '</td>' +
									'<td>' + ( r.missing.length ? r.missing.map( ( x ) => '<div>' + esc( x ) + '</div>' ).join( '' ) : '—' ) + '</td>' +
									'<td>' + ( r.extra.length ? r.extra.map( ( x ) => '<div>' + esc( x ) + '</div>' ).join( '' ) : '—' ) + '</td></tr>'
							)
							.join( '' ) +
						'</tbody></table></div>';
				} catch ( err ) {
					showError( card, err );
				} finally {
					busy( vBtn, false );
				}
			} );
	}

	/* ------------------------------------------------------------------
	 * Page: History
	 * ---------------------------------------------------------------- */

	function pageHistory( app ) {
		app.addEventListener( 'click', async ( e ) => {
			const btn = e.target.closest( '[data-revert]' );
			if ( ! btn ) {
				return;
			}
			const id = btn.dataset.revert;
			// eslint-disable-next-line no-alert
			if ( ! window.confirm( 'Revert import #' + id + '? The field is restored to its state before this import.' ) ) {
				return;
			}
			busy( btn, true );
			const doRevert = async ( force ) => {
				try {
					const r = await api( 'revert', { id, force: force ? '1' : '0' } );
					btn.closest( 'tr' ).querySelector( 'td:nth-child(6)' ).innerHTML = pill( 'Reverted', 'muted' );
					btn.remove();
					app.insertAdjacentHTML( 'afterbegin', msgHtml( 'success', r.message ) );
				} catch ( err ) {
					// eslint-disable-next-line no-alert
					if ( 'acfsi_changed' === err.code && ! force && window.confirm( err.message ) ) {
						return doRevert( true );
					}
					busy( btn, false );
					if ( 'acfsi_changed' !== err.code ) {
						app.insertAdjacentHTML( 'afterbegin', msgHtml( 'error', err.message || 'Revert failed.' ) );
					}
				}
			};
			doRevert( false );
		} );
	}

	/* ------------------------------------------------------------------
	 * Boot
	 * ---------------------------------------------------------------- */

	const pages = { import: pageImport, layout: pageLayout, bulk: pageBulk, tools: pageTools, history: pageHistory };
	document.addEventListener( 'DOMContentLoaded', () => {
		$$( '[data-acfsi-page]' ).forEach( ( app ) => {
			const fn = pages[ app.dataset.acfsiPage ];
			fn && fn( app );
		} );
	} );
} )();
