/**
 * /gift/ form: show the date and recipient-email fields only for the
 * delivery choices that need them, and count message characters.
 * Without JS every field shows and the server validates.
 */
( function () {
	const form = document.querySelector( '.tclas-gift-form' );
	if ( ! form ) {
		return;
	}

	const radios = form.querySelectorAll( 'input[name="delivery"]' );
	const blocks = form.querySelectorAll( '[data-tclas-gift-show]' );

	function sync() {
		const checked = form.querySelector( 'input[name="delivery"]:checked' );
		const value = checked ? checked.value : 'now';
		blocks.forEach( ( el ) => {
			const show = el.dataset.tclasGiftShow.split( ' ' ).includes( value );
			el.hidden = ! show;
			el.querySelectorAll( 'input' ).forEach( ( input ) => {
				input.required = show;
			} );
		} );
	}
	radios.forEach( ( r ) => r.addEventListener( 'change', sync ) );
	sync();

	const message = form.querySelector( '[data-tclas-count]' );
	if ( message ) {
		const out = document.getElementById( message.dataset.tclasCount );
		const max = parseInt( message.getAttribute( 'maxlength' ), 10 );
		const update = () => {
			const left = max - message.value.length;
			out.textContent = left + ( left === 1 ? ' character left' : ' characters left' );
		};
		message.addEventListener( 'input', update );
		update();
	}
}() );
