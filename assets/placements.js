/**
 * Forms inside posts: add, remove and reorder rules, and show the fields each
 * choice needs. The order is the rule (the higher one wins a tie), so the
 * numbers are kept true after every change.
 */
( function () {
	var host = document.getElementById( 'sb-placements' );
	var tpl = document.getElementById( 'sb-placement-template' );
	var add = document.getElementById( 'sb-add-placement' );
	if ( ! host || ! tpl ) {
		return;
	}
	var next = host.querySelectorAll( '.sb-placement' ).length + 1000;

	function sync( rule ) {
		var scope = rule.querySelector( '.sb-scope' );
		var where = rule.querySelector( '.sb-place-where' );
		var cats = rule.querySelector( '.sb-when-cats' );
		var after = rule.querySelector( '.sb-when-after' );
		if ( scope && cats ) {
			cats.hidden = scope.value !== 'cats';
		}
		if ( where && after ) {
			after.hidden = where.value !== 'after';
		}
	}
	function renumber() {
		host.querySelectorAll( '.sb-placement .sb-card__head h3' ).forEach( function ( h, n ) {
			h.textContent = h.textContent.replace( /\d+$/, String( n + 1 ) );
		} );
	}

	host.querySelectorAll( '.sb-placement' ).forEach( sync );
	host.addEventListener( 'change', function ( e ) {
		var rule = e.target.closest( '.sb-placement' );
		if ( rule ) {
			sync( rule );
		}
	} );
	host.addEventListener( 'click', function ( e ) {
		var rule = e.target.closest( '.sb-placement' );
		if ( ! rule ) {
			return;
		}
		if ( e.target.closest( '.sb-remove' ) ) {
			rule.remove();
			renumber();
			return;
		}
		var move = e.target.closest( '.sb-move' );
		if ( move ) {
			if ( 'up' === move.getAttribute( 'data-dir' ) && rule.previousElementSibling ) {
				host.insertBefore( rule, rule.previousElementSibling );
			} else if ( 'down' === move.getAttribute( 'data-dir' ) && rule.nextElementSibling ) {
				host.insertBefore( rule.nextElementSibling, rule );
			}
			renumber();
			move.focus();
		}
	} );
	if ( add ) {
		add.addEventListener( 'click', function () {
			// A fresh index, never one a removed row used: two rows sharing one
			// would be saved as a single rule.
			var i = next++;
			var box = document.createElement( 'div' );
			box.innerHTML = tpl.innerHTML.split( '__i__' ).join( String( i ) ).split( '__n__' ).join( '0' );
			var rule = box.firstElementChild;
			host.appendChild( rule );
			sync( rule );
			renumber();
			var first = rule.querySelector( 'select, input' );
			if ( first ) {
				first.focus();
			}
		} );
	}
}() );
