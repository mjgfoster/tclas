/**
 * Caption panel for WordPress's full-screen image view (lightbox).
 *
 * Core hides captions in the lightbox. This adds a panel along the bottom
 * that shows the current photo's full caption (or its short gallery
 * caption) and credit, then shrinks and lifts the photo so the caption
 * never covers it. Captions come from #tclas-photo-captions, keyed by
 * attachment ID; the lightbox image carries that ID as "wp-image-{id}".
 *
 * Core sizes the photo with CSS custom properties it sets on the overlay
 * (--wp--lightbox-container-width etc.). To make room, we set scaled
 * copies of those properties on the image containers themselves, which
 * take precedence over the inherited ones.
 *
 * If core's lightbox markup ever changes, this finds nothing and does
 * nothing: the lightbox keeps working, just without captions.
 */
( function () {
	'use strict';

	var source = document.getElementById( 'tclas-photo-captions' );
	if ( ! source ) {
		return;
	}
	var captions;
	try {
		captions = JSON.parse( source.textContent );
	} catch ( e ) {
		return;
	}

	var TOP_GAP = 24; // space above the photo
	var CAPTION_GAP = 12; // space between photo and caption
	var FIT_PROPS = [
		'top',
		'--wp--lightbox-container-width',
		'--wp--lightbox-container-height',
		'--wp--lightbox-image-width',
		'--wp--lightbox-image-height',
		'--wp--lightbox-thumbnail-width',
		'--wp--lightbox-thumbnail-height',
		'--wp--lightbox-scale',
		'--wp--lightbox-initial-top-position',
	];

	function init() {
		var overlay = document.querySelector( '.wp-lightbox-overlay' );
		if ( ! overlay ) {
			return;
		}

		var panel = document.createElement( 'div' );
		panel.className = 'tclas-lightbox-caption';
		panel.setAttribute( 'aria-live', 'polite' );
		panel.hidden = true;
		var text = document.createElement( 'p' );
		text.className = 'tclas-lightbox-caption__text';
		var credit = document.createElement( 'p' );
		credit.className = 'tclas-lightbox-caption__credit';
		panel.appendChild( text );
		panel.appendChild( credit );
		overlay.appendChild( panel );

		var lastSignature = '';

		function currentId() {
			if ( ! overlay.classList.contains( 'active' ) ) {
				return null;
			}
			var imgs = overlay.querySelectorAll( 'img' );
			for ( var i = 0; i < imgs.length; i++ ) {
				var m = /(?:^|\s)wp-image-(\d+)(?:\s|$)/.exec( imgs[ i ].className );
				if ( m ) {
					return m[ 1 ];
				}
			}
			return null;
		}

		function containers() {
			return overlay.querySelectorAll( '.lightbox-image-container' );
		}

		function resetFit() {
			containers().forEach( function ( c ) {
				FIT_PROPS.forEach( function ( p ) {
					c.style.removeProperty( p );
				} );
			} );
		}

		function num( styles, prop ) {
			return parseFloat( styles.getPropertyValue( prop ) ) || 0;
		}

		// Shrink and lift the photo into the space above the caption.
		function fit() {
			resetFit();
			if ( panel.hidden ) {
				return;
			}
			var s = getComputedStyle( overlay );
			var cw = num( s, '--wp--lightbox-container-width' );
			var ch = num( s, '--wp--lightbox-container-height' );
			if ( ! cw || ! ch ) {
				return;
			}
			var vh = window.innerHeight;
			var room = vh - panel.offsetHeight - TOP_GAP - CAPTION_GAP;
			if ( room < 120 ) {
				return; // tiny screen: let the caption overlap instead
			}
			var k = Math.min( 1, room / ch );
			var centerY = TOP_GAP + room / 2;

			containers().forEach( function ( c ) {
				var set = function ( prop, value ) {
					c.style.setProperty( prop, value );
				};
				set( 'top', centerY + 'px' );
				set( '--wp--lightbox-container-width', cw * k + 'px' );
				set( '--wp--lightbox-container-height', ch * k + 'px' );
				set( '--wp--lightbox-image-width', num( s, '--wp--lightbox-image-width' ) * k + 'px' );
				set( '--wp--lightbox-image-height', num( s, '--wp--lightbox-image-height' ) * k + 'px' );
				set( '--wp--lightbox-thumbnail-width', num( s, '--wp--lightbox-thumbnail-width' ) * k + 'px' );
				set( '--wp--lightbox-thumbnail-height', num( s, '--wp--lightbox-thumbnail-height' ) * k + 'px' );
				// Keep the zoom-in animation starting from the gallery thumbnail.
				set( '--wp--lightbox-scale', String( num( s, '--wp--lightbox-scale' ) / k ) );
				set( '--wp--lightbox-initial-top-position', num( s, '--wp--lightbox-initial-top-position' ) + vh / 2 - centerY + 'px' );
			} );
		}

		function update() {
			var id = currentId();
			var signature = [ id, overlay.getAttribute( 'style' ), window.innerWidth, window.innerHeight ].join( '|' );
			if ( signature === lastSignature ) {
				return;
			}
			lastSignature = signature;

			if ( ! id ) {
				// Closing: leave the photo where it is so the zoom-out animation
				// doesn't jump; the next open recomputes everything.
				panel.hidden = true;
				return;
			}

			var entry = id && captions[ id ];
			var body = entry ? ( entry.full || entry.short || '' ) : '';
			var who = entry && entry.credit ? 'Photo: ' + entry.credit : '';
			if ( text.textContent !== body ) {
				text.textContent = body;
			}
			if ( credit.textContent !== who ) {
				credit.textContent = who;
			}
			text.hidden = ! body;
			credit.hidden = ! who;
			panel.hidden = ! ( body || who );
			fit();
		}

		// Core changes the overlay's class (open/close), the image's class and
		// src (next/previous) and the overlay's style (sizes, on open and resize).
		new MutationObserver( update ).observe( overlay, {
			attributes: true,
			subtree: true,
			attributeFilter: [ 'class', 'src', 'style' ],
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
