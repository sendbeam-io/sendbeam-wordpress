/**
 * SendBeam: create an account, or sign in, without leaving wp-admin.
 *
 * Talks to SendBeam directly from this browser (its own sign-up rules and
 * limits apply to this person, not to the site's server), with the sealed
 * session token this site's server opened for it. Everything is drawn with
 * textContent: nothing that comes back from a server is ever parsed as HTML.
 *
 * The pop-up form below stays the fallback: "Use the SendBeam window
 * instead", or automatically when SendBeam says this sign-in needs it.
 */
( function () {
	'use strict';

	var root = document.getElementById( 'sb-native' );
	var popupForm = document.getElementById( 'sb-connect-form' );
	if ( ! root || ! popupForm || ! window.fetch || ! window.URLSearchParams ) {
		return;
	}

	var ajax = root.getAttribute( 'data-ajax' );
	var nonce = root.getAttribute( 'data-nonce' );
	var prefill = {};
	try {
		prefill = JSON.parse( root.getAttribute( 'data-prefill' ) || '{}' ) || {};
	} catch ( e ) {
		prefill = {};
	}

	var INDUSTRIES = [
		[ '', 'Choose one (optional)' ],
		[ 'retail', 'Shop or e-commerce' ],
		[ 'services', 'Professional services' ],
		[ 'agency', 'Agency or freelancer' ],
		[ 'software', 'Software or app' ],
		[ 'media', 'Media, blog or newsletter' ],
		[ 'education', 'Education or training' ],
		[ 'health', 'Health and wellbeing' ],
		[ 'hospitality', 'Food, travel or hospitality' ],
		[ 'property', 'Property' ],
		[ 'nonprofit', 'Charity or non-profit' ],
		[ 'community', 'Club or community' ],
		[ 'other', 'Something else' ],
	];

	/* ── state ─────────────────────────────────────────────────────────── */

	var s = {
		session: '',
		api: '',
		checkUrl: '',
		pass: '',
		signupToken: '',
		setupToken: '',
		passwordRequired: true,
		signinToken: '',
		mfaToken: '',
		email: prefill.email || '',
		workspaces: [],
	};

	/* ── small DOM helpers (text only) ─────────────────────────────────── */

	function el( tag, attrs, kids ) {
		var n = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			if ( 'text' === k ) {
				n.textContent = attrs[ k ];
			} else if ( 'class' === k ) {
				n.className = attrs[ k ];
			} else if ( k.indexOf( 'on' ) === 0 ) {
				n.addEventListener( k.slice( 2 ), attrs[ k ] );
			} else if ( true === attrs[ k ] ) {
				n.setAttribute( k, '' );
			} else if ( false !== attrs[ k ] && null != attrs[ k ] ) {
				n.setAttribute( k, String( attrs[ k ] ) );
			}
		} );
		( kids || [] ).forEach( function ( c ) {
			if ( c ) {
				n.appendChild( 'string' === typeof c ? document.createTextNode( c ) : c );
			}
		} );
		return n;
	}

	var uid = 0;
	function field( label, input, hint ) {
		var id = 'sb-n-' + ++uid;
		input.id = id;
		var kids = [ el( 'label', { for: id, text: label } ), input ];
		if ( hint ) {
			var hid = id + '-h';
			input.setAttribute( 'aria-describedby', hid );
			kids.push( el( 'p', { class: 'sb-n-hint', id: hid, text: hint } ) );
		}
		return el( 'div', { class: 'sb-n-field' }, kids );
	}

	function input( name, type, value, extra ) {
		var a = { name: name, type: type || 'text', class: 'sb-n-input' };
		Object.keys( extra || {} ).forEach( function ( k ) {
			a[ k ] = extra[ k ];
		} );
		var i = el( 'input', a );
		if ( value ) {
			i.value = value;
		}
		return i;
	}

	function button( text, primary, onclick, type ) {
		return el( 'button', { type: type || 'button', class: 'sb-btn ' + ( primary ? 'sb-btn--primary' : 'sb-btn--ghost' ), text: text, onclick: onclick } );
	}

	function linkButton( text, onclick ) {
		return el( 'button', { type: 'button', class: 'sb-n-link', text: text, onclick: onclick } );
	}

	var live = el( 'p', { class: 'sb-n-error', role: 'alert', 'aria-live': 'assertive', hidden: true } );
	function showError( msg ) {
		live.textContent = msg || 'Something went wrong. Try again.';
		live.hidden = false;
	}
	function clearError() {
		live.hidden = true;
		live.textContent = '';
	}

	function busy( form, on ) {
		form.querySelectorAll( 'button, input, select' ).forEach( function ( b ) {
			b.disabled = on;
		} );
		form.classList.toggle( 'is-busy', on );
	}

	/* ── talking to SendBeam (CORS, no cookies) and to this site ───────── */

	function sb( path, body ) {
		body.session_token = s.session;
		return fetch( s.api + '/api/v1/connect/wordpress/' + path, {
			method: 'POST',
			mode: 'cors',
			credentials: 'omit',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( body ),
		} ).then(
			function ( r ) {
				return r.json().then(
					function ( j ) {
						return { status: r.status, data: j || {} };
					},
					function () {
						return { status: r.status, data: {} };
					}
				);
			},
			function () {
				return { status: 0, data: { message: 'SendBeam could not be reached. Check your connection and try again.' } };
			}
		);
	}

	function wp( action, data ) {
		var body = new URLSearchParams();
		body.append( 'action', action );
		body.append( 'nonce', nonce );
		Object.keys( data || {} ).forEach( function ( k ) {
			var v = data[ k ];
			if ( Array.isArray( v ) ) {
				v.forEach( function ( x ) {
					body.append( k + '[]', x );
				} );
			} else {
				body.append( k, v );
			}
		} );
		return fetch( ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then(
			function ( r ) {
				return r.json().catch( function () {
					return { success: false, data: {} };
				} );
			},
			function () {
				return { success: false, data: { message: 'This site could not be reached. Try again.' } };
			}
		);
	}

	function scopes() {
		var out = [];
		popupForm.querySelectorAll( 'input[name="sendbeam_scopes[]"]' ).forEach( function ( c ) {
			if ( c.checked || c.disabled ) {
				out.push( c.value );
			}
		} );
		return out;
	}

	/* ── the bot check: a sendbeam.io frame with Turnstile in it ───────── */

	var frame = null;
	function botCheck() {
		s.pass = '';
		frame = el( 'iframe', {
			class: 'sb-n-check',
			title: 'Security check',
			src: s.checkUrl + '?origin=' + encodeURIComponent( window.location.origin ),
			sandbox: 'allow-scripts allow-same-origin',
			loading: 'eager',
		} );
		return el( 'div', { class: 'sb-n-field' }, [ frame ] );
	}

	window.addEventListener( 'message', function ( e ) {
		if ( ! frame || e.source !== frame.contentWindow || e.origin !== s.api ) {
			return;
		}
		if ( e.data && 'sendbeam-check' === e.data.type && 'string' === typeof e.data.token ) {
			s.pass = e.data.token;
		}
	} );

	/* ── screens ───────────────────────────────────────────────────────── */

	var body = el( 'div', { class: 'sb-n-body' } );

	function screen( title, intro, kids ) {
		clearError();
		body.textContent = '';
		body.appendChild( el( 'h3', { class: 'sb-n-title', text: title, tabindex: '-1' } ) );
		if ( intro ) {
			body.appendChild( el( 'p', { class: 'sb-n-intro', text: intro } ) );
		}
		body.appendChild( live );
		kids.forEach( function ( k ) {
			body.appendChild( k );
		} );
		var first = body.querySelector( 'input:not([type=hidden]):not([disabled])' );
		( first || body.querySelector( '.sb-n-title' ) ).focus();
	}

	function tabs( active ) {
		return el( 'div', { class: 'sb-n-tabs', role: 'tablist' }, [
			el( 'button', { type: 'button', role: 'tab', 'aria-selected': 'signup' === active ? 'true' : 'false', class: 'sb-n-tab', text: 'Create an account', onclick: showSignup } ),
			el( 'button', { type: 'button', role: 'tab', 'aria-selected': 'signin' === active ? 'true' : 'false', class: 'sb-n-tab', text: 'I have an account', onclick: showSignin } ),
		] );
	}

	function form( kids, onsubmit ) {
		var f = el( 'form', { class: 'sb-n-form', novalidate: true }, kids );
		f.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			clearError();
			onsubmit( f );
		} );
		return f;
	}

	function needPass() {
		if ( ! s.pass ) {
			showError( 'Please complete the security check first.' );
			return true;
		}
		return false;
	}

	// 1. Sign up: the email address.
	function showSignup() {
		var email = input( 'email', 'email', s.email, { autocomplete: 'email', required: true } );
		screen( 'Create your SendBeam account', 'Free to start. We will email you a code to confirm your address.', [
			tabs( 'signup' ),
			form(
				[ field( 'Email address', email ), botCheck(), button( 'Continue', true, null, 'submit' ) ],
				function ( f ) {
					if ( needPass() ) {
						return;
					}
					s.email = email.value.trim();
					busy( f, true );
					sb( 'signup', { email: s.email, turnstile: s.pass } ).then( function ( r ) {
						busy( f, false );
						if ( 202 === r.status && r.data.signup_token ) {
							s.signupToken = r.data.signup_token;
							showCode();
							return;
						}
						handle( r, f );
					} );
				}
			),
		] );
	}

	// 2. Sign up: the code.
	function showCode() {
		var code = input( 'code', 'text', '', { inputmode: 'numeric', autocomplete: 'one-time-code', maxlength: '10', required: true } );
		screen( 'Check your email', 'We sent a 6-digit code to ' + s.email + '. It can take a minute to arrive.', [
			form(
				[
					field( 'Code', code ),
					button( 'Confirm', true, null, 'submit' ),
					el( 'p', { class: 'sb-n-row' }, [ linkButton( 'Use a different email address', showSignup ) ] ),
				],
				function ( f ) {
					busy( f, true );
					sb( 'verify', { signup_token: s.signupToken, code: code.value.trim() } ).then( function ( r ) {
						busy( f, false );
						if ( 200 === r.status && r.data.setup_token ) {
							s.setupToken = r.data.setup_token;
							s.passwordRequired = false !== r.data.password_required;
							showDetails();
							return;
						}
						if ( 'signup_expired' === r.data.code ) {
							showSignup();
						}
						handle( r, f );
					} );
				}
			),
		] );
	}

	// 3. Sign up: one page of details, most of it filled in from this site.
	function showDetails() {
		var f = {
			name: input( 'full_name', 'text', prefill.fullName, { autocomplete: 'name', required: true } ),
			password: input( 'password', 'password', '', { autocomplete: 'new-password', minlength: '12', required: true } ),
			business: input( 'workspace', 'text', prefill.business, { autocomplete: 'organization', required: true, maxlength: '80' } ),
			website: input( 'website', 'url', prefill.website, { autocomplete: 'url' } ),
			line1: input( 'line1', 'text', '', { autocomplete: 'address-line1', required: true } ),
			city: input( 'city', 'text', '', { autocomplete: 'address-level2', required: true } ),
			postcode: input( 'postcode', 'text', '', { autocomplete: 'postal-code' } ),
			country: input( 'country', 'text', prefill.country || '', { autocomplete: 'country', required: true } ),
			industry: el( 'select', { name: 'industry', class: 'sb-n-input' } ),
			host: input( 'sending_host', 'text', prefill.host, { autocapitalize: 'off', spellcheck: 'false' } ),
		};
		INDUSTRIES.forEach( function ( o ) {
			f.industry.appendChild( el( 'option', { value: o[ 0 ], text: o[ 1 ] } ) );
		} );
		f.industry.value = prefill.shop ? 'retail' : '';
		var wantsDomain = scopes().indexOf( 'domain' ) !== -1;

		var kids = [
			field( 'Your name', f.name ),
			s.passwordRequired ? field( 'Choose a password', f.password, 'At least 12 characters.' ) : null,
			field( 'Business name', f.business, 'Shown as who your emails are from.' ),
			field( 'Website', f.website ),
			el( 'fieldset', { class: 'sb-n-fieldset' }, [
				el( 'legend', { text: 'Business address' } ),
				el( 'p', { class: 'sb-n-hint', text: 'The law requires marketing email to show a postal address. It goes in your email footer.' } ),
				field( 'Street address', f.line1 ),
				el( 'div', { class: 'sb-n-cols' }, [ field( 'Town or city', f.city ), field( 'Postcode', f.postcode ) ] ),
				field( 'Country', f.country ),
			] ),
			field( 'What kind of business is it?', f.industry ),
			wantsDomain ? field( 'Send email from', f.host, 'The domain your emails come from. We add it to your account and show you the DNS records here.' ) : null,
			button( 'Create account and connect', true, null, 'submit' ),
		];
		screen( 'About your business', 'Almost done. We filled in what we could from this site.', [
			form( kids, function ( fm ) {
				busy( fm, true );
				sb( 'create', {
					setup_token: s.setupToken,
					full_name: f.name.value.trim(),
					password: f.password.value,
					workspace: f.business.value.trim(),
					business_name: f.business.value.trim(),
					website: f.website.value.trim(),
					address: { line1: f.line1.value.trim(), city: f.city.value.trim(), postcode: f.postcode.value.trim(), country: f.country.value.trim() },
					industry: f.industry.value,
					approved: scopes(),
					sending_host: wantsDomain ? f.host.value.trim() : '',
				} ).then( function ( r ) {
					if ( 200 === r.status && r.data.grant ) {
						finish( r.data.grant, fm );
						return;
					}
					busy( fm, false );
					if ( 'setup_expired' === r.data.code ) {
						showSignup();
					}
					handle( r, fm );
				} );
			} ),
		] );
	}

	// Sign in.
	function showSignin() {
		var email = input( 'email', 'email', s.email, { autocomplete: 'email', required: true } );
		var password = input( 'password', 'password', '', { autocomplete: 'current-password', required: true } );
		screen( 'Sign in to SendBeam', 'Connect this site to your existing account.', [
			tabs( 'signin' ),
			form(
				[ field( 'Email address', email ), field( 'Password', password ), botCheck(), button( 'Sign in', true, null, 'submit' ) ],
				function ( f ) {
					if ( needPass() ) {
						return;
					}
					s.email = email.value.trim();
					busy( f, true );
					sb( 'signin', { email: s.email, password: password.value, turnstile: s.pass } ).then( function ( r ) {
						busy( f, false );
						if ( 200 === r.status && r.data.continue_in_browser ) {
							browserNeeded();
							return;
						}
						if ( 200 === r.status && r.data.mfa_required ) {
							s.mfaToken = r.data.mfa_token;
							showMfa();
							return;
						}
						if ( 200 === r.status && r.data.signin_token ) {
							signedIn( r.data );
							return;
						}
						handle( r, f );
					} );
				}
			),
		] );
	}

	function showMfa() {
		var code = input( 'code', 'text', '', { inputmode: 'numeric', autocomplete: 'one-time-code', maxlength: '6', required: true } );
		screen( 'Two-step verification', 'Enter the 6-digit code from your authenticator app.', [
			form( [ field( 'Code', code ), button( 'Confirm', true, null, 'submit' ) ], function ( f ) {
				busy( f, true );
				sb( 'mfa', { mfa_token: s.mfaToken, code: code.value.trim() } ).then( function ( r ) {
					busy( f, false );
					if ( 200 === r.status && r.data.signin_token ) {
						signedIn( r.data );
						return;
					}
					if ( 'mfa_expired' === r.data.code ) {
						showSignin();
					}
					handle( r, f );
				} );
			} ),
		] );
	}

	function signedIn( data ) {
		s.signinToken = data.signin_token;
		s.workspaces = Array.isArray( data.workspaces ) ? data.workspaces : [];
		if ( 1 === s.workspaces.length ) {
			grantFor( s.workspaces[ 0 ].id, null );
			return;
		}
		var pick = el( 'select', { name: 'workspace', class: 'sb-n-input' } );
		s.workspaces.forEach( function ( w ) {
			var o = el( 'option', { value: w.id, text: w.name } );
			if ( w.current ) {
				o.selected = true;
			}
			pick.appendChild( o );
		} );
		screen( 'Choose a workspace', 'Which SendBeam workspace should this site use?', [
			form( [ field( 'Workspace', pick ), button( 'Connect this site', true, null, 'submit' ) ], function ( f ) {
				grantFor( pick.value, f );
			} ),
		] );
	}

	function grantFor( workspaceId, f ) {
		if ( f ) {
			busy( f, true );
		} else {
			working( 'Connecting this site…' );
		}
		sb( 'grant', { signin_token: s.signinToken, workspace_id: workspaceId, approved: scopes() } ).then( function ( r ) {
			if ( 200 === r.status && r.data.grant ) {
				finish( r.data.grant, f );
				return;
			}
			if ( f ) {
				busy( f, false );
			}
			if ( 'signin_expired' === r.data.code ) {
				showSignin();
			}
			handle( r, f );
		} );
	}

	function working( text ) {
		screen( text, '', [ el( 'span', { class: 'spinner is-active sb-n-spinner' } ) ] );
	}

	// The grant goes to this site's server, which swaps it for the key.
	function finish( grant, f ) {
		working( 'Finishing the connection…' );
		wp( 'sendbeam_native_finish', { grant: grant, email: s.email || '' } ).then( function ( r ) {
			if ( r && r.success ) {
				screen( 'Connected', r.data && r.data.workspace ? 'This site is connected to ' + r.data.workspace + '.' : 'This site is connected.', [] );
				window.location.href = ( r.data && r.data.next ) || window.location.href;
				return;
			}
			screen( 'Not connected', '', [ el( 'p', { text: ( r && r.data && r.data.message ) || 'The connection could not be finished.' } ), button( 'Start again', true, start ) ] );
		} );
	}

	function browserNeeded() {
		screen( 'Finish in the SendBeam window', 'Your account signs in with a method that needs SendBeam’s own window (a passkey, single sign-on, or your organisation’s sign-in rules). It opens on top of this page and closes when you are done.', [
			button( 'Open the SendBeam window', true, usePopup ),
		] );
	}

	function handle( r, f ) {
		if ( 'session_expired' === r.data.code || 'native_disabled' === r.data.code ) {
			start();
			return;
		}
		if ( 'bot_check' === r.data.code || 'invalid_credentials' === r.data.code ) {
			// A Turnstile pass is good once: a fresh check for the next try.
			var old = f && f.querySelector( '.sb-n-check' );
			if ( old ) {
				old.parentNode.replaceChild( botCheck().firstChild, old );
			}
		}
		showError( r.data.message );
	}

	/* ── start, and the pop-up as the fallback ─────────────────────────── */

	function usePopup() {
		root.hidden = true;
		popupForm.classList.remove( 'sb-n-hidden' );
		popup = true;
		popupForm.requestSubmit ? popupForm.requestSubmit() : popupForm.submit();
	}

	function start() {
		working( 'Getting ready…' );
		wp( 'sendbeam_native_begin', { scopes: scopes() } ).then( function ( r ) {
			if ( ! r || ! r.success || ! r.data || ! r.data.native ) {
				// SendBeam could not check this site, or the path is off: the pop-up, as before.
				popup = true;
				root.hidden = true;
				popupForm.classList.remove( 'sb-n-hidden' );
				if ( r && r.data && r.data.message ) {
					var note = el( 'p', { class: 'sb-note', text: r.data.message } );
					popupForm.parentNode.insertBefore( note, popupForm );
				}
				return;
			}
			s.session = r.data.session_token;
			s.api = r.data.api.replace( /\/+$/, '' );
			s.checkUrl = r.data.check_url;
			showSignup();
		} );
	}

	root.appendChild( body );
	root.appendChild(
		el( 'p', { class: 'sb-n-foot' }, [
			linkButton( 'Use the SendBeam window instead', usePopup ),
		] )
	);

	/*
	 * Nothing goes to SendBeam until the owner presses Connect: that press
	 * opens the session and draws the screens here. "Use the SendBeam window
	 * instead" lets the same form through to the pop-up, as before.
	 */
	var popup = false;
	// Caught on the way down, before the pop-up's own handler opens its window.
	document.addEventListener(
		'submit',
		function ( e ) {
			if ( popup || e.target !== popupForm ) {
				return;
			}
			e.preventDefault();
			e.stopPropagation();
			popupForm.classList.add( 'sb-n-hidden' );
			root.hidden = false;
			start();
		},
		true
	);
}() );
