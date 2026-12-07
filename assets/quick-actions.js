/**
 * Quick actions: one step at a time, and follow-up questions only under the
 * answer that needs them. Without this script every step shows at once and
 * the form still works: the server asks only what applies either way.
 */
( function () {
	// Busy buttons: Set it up and Send a test message can take a few seconds.
	document.querySelectorAll( '.sb-qa form' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function () {
			var button = form.querySelector( 'button[data-busy]' );
			if ( button ) {
				window.setTimeout( function () {
					button.disabled = true;
					button.textContent = button.getAttribute( 'data-busy' );
				}, 0 );
			}
		} );
	} );

	var form = document.querySelector( '.sb-qa__form' );
	if ( ! form ) {
		return;
	}
	var steps = Array.prototype.slice.call( form.querySelectorAll( '.sb-qa__step' ) );
	var rail = document.querySelectorAll( '.sb-qa__rail [data-rail]' );
	var back = form.querySelector( '.sb-qa__back' );
	var next = form.querySelector( '.sb-qa__next' );
	var hub = back ? back.getAttribute( 'href' ) : '';
	var current = Math.min( Math.max( parseInt( form.getAttribute( 'data-start' ), 10 ) || 1, 1 ), steps.length );

	function valueOf( name ) {
		var checked = form.querySelector( '[name="qa[' + name + ']"]:checked' );
		if ( checked ) {
			return checked.value;
		}
		var select = form.querySelector( 'select[name="qa[' + name + ']"]' );
		return select ? select.value : null;
	}

	// Parents come before their follow-ups in the page, so one pass in order
	// settles every chain.
	function update() {
		form.querySelectorAll( '.sb-qa__field[data-when]' ).forEach( function ( field ) {
			var parent = form.querySelector( '.sb-qa__field[data-field="' + field.getAttribute( 'data-when' ) + '"]' );
			var values = field.getAttribute( 'data-when-values' ).split( '|' );
			field.hidden = ! parent || parent.hidden || values.indexOf( valueOf( field.getAttribute( 'data-when' ) ) ) === -1;
		} );
	}

	function show( n, focus ) {
		current = n;
		steps.forEach( function ( step, i ) {
			step.hidden = i !== n - 1;
		} );
		rail.forEach( function ( item ) {
			var at = parseInt( item.getAttribute( 'data-rail' ), 10 );
			item.classList.toggle( 'is-past', at < n );
			item.classList.toggle( 'is-now', at === n );
			if ( at === n ) {
				item.setAttribute( 'aria-current', 'step' );
			} else {
				item.removeAttribute( 'aria-current' );
			}
		} );
		if ( focus ) {
			var legend = steps[ n - 1 ].querySelector( '.sb-qa__step-label' );
			legend.setAttribute( 'tabindex', '-1' );
			legend.focus();
		}
	}

	// What stops Continue: an empty answer that is needed, or a warning that
	// this step cannot go on from. The server checks the same again.
	function problem( step ) {
		var bad = null;
		step.querySelectorAll( '.sb-qa__field' ).forEach( function ( field ) {
			if ( bad || field.hidden || field.closest( '[hidden]' ) ) {
				return;
			}
			var block = field.querySelector( '.sb-qa__warn--block' );
			if ( block ) {
				bad = block;
				return;
			}
			var text = field.querySelector( 'input[data-required]' );
			if ( text && '' === text.value.trim() ) {
				bad = text;
			}
			if ( field.hasAttribute( 'data-required' ) && ! field.querySelector( 'input:checked' ) ) {
				bad = field.querySelector( 'input' ) || field;
			}
		} );
		return bad;
	}

	function flag( el ) {
		var field = el.closest( '.sb-qa__field' );
		if ( field && ! field.querySelector( '.sb-qa__error' ) && ! el.classList.contains( 'sb-qa__warn--block' ) ) {
			var msg = document.createElement( 'p' );
			msg.className = 'sb-qa__error';
			msg.id = 'sb-qa-err-' + field.getAttribute( 'data-field' );
			msg.textContent = form.getAttribute( 'data-needed' );
			field.appendChild( msg );
			field.classList.add( 'has-error' );
			if ( 'INPUT' === el.tagName ) {
				el.setAttribute( 'aria-invalid', 'true' );
				el.setAttribute( 'aria-describedby', msg.id );
			}
		}
		if ( ! el.hasAttribute( 'tabindex' ) && 'INPUT' !== el.tagName ) {
			el.setAttribute( 'tabindex', '-1' );
		}
		el.focus();
	}

	function forward() {
		var step = steps[ current - 1 ];
		var bad = problem( step );
		if ( bad ) {
			flag( bad );
			return;
		}
		var jump = step.querySelector( 'input[data-jump]:checked' );
		if ( jump || current === steps.length ) {
			form.requestSubmit ? form.requestSubmit() : form.submit();
			return;
		}
		show( current + 1, true );
	}

	form.classList.add( 'is-stepped' );
	update();
	show( current, false );

	form.addEventListener( 'change', function ( event ) {
		update();
		var field = event.target.closest( '.sb-qa__field' );
		if ( field && field.classList.contains( 'has-error' ) ) {
			field.classList.remove( 'has-error' );
			var msg = field.querySelector( '.sb-qa__error' );
			if ( msg ) {
				msg.remove();
			}
			event.target.removeAttribute( 'aria-invalid' );
		}
	} );
	form.addEventListener( 'input', function ( event ) {
		if ( 'text' === event.target.type || 'email' === event.target.type ) {
			var field = event.target.closest( '.sb-qa__field' );
			if ( field && field.classList.contains( 'has-error' ) && '' !== event.target.value.trim() ) {
				field.classList.remove( 'has-error' );
				var msg = field.querySelector( '.sb-qa__error' );
				if ( msg ) {
					msg.remove();
				}
				event.target.removeAttribute( 'aria-invalid' );
			}
		}
	} );
	next.addEventListener( 'click', function ( event ) {
		event.preventDefault();
		forward();
	} );
	// Enter in a text box means Continue, not "send every step now".
	form.addEventListener( 'keydown', function ( event ) {
		if ( 'Enter' === event.key && 'INPUT' === event.target.tagName && ( 'text' === event.target.type || 'email' === event.target.type ) ) {
			event.preventDefault();
			forward();
		}
	} );
	back.addEventListener( 'click', function ( event ) {
		if ( current > 1 ) {
			event.preventDefault();
			show( current - 1, true );
		} else if ( hub ) {
			back.setAttribute( 'href', hub );
		}
	} );
} )();
