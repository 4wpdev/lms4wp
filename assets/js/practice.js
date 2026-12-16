/**
 * lms4wp/practice: practice checklist. Ticks are kept in localStorage per lesson, nothing is sent.
 * "Ask an AI for a hint": Gemini and Codex links copy the prompt to the clipboard before opening.
 */
( function () {
	function load( key ) {
		try {
			return JSON.parse( window.localStorage.getItem( key ) || '[]' );
		} catch ( e ) {
			return [];
		}
	}

	function save( key, value ) {
		try {
			window.localStorage.setItem( key, JSON.stringify( value ) );
		} catch ( e ) {}
	}

	function setUp( block ) {
		const key = block.dataset.key;
		const boxes = Array.from( block.querySelectorAll( '.lms4wp-practice__list input' ) );
		const progress = block.querySelector( '.lms4wp-practice__progress' );
		const prompt = block.querySelector( '.lms4wp-practice__prompt' );
		const copied = block.querySelector( '.lms4wp-practice__copied' );
		const done = load( key );

		function update() {
			const count = boxes.filter( ( box ) => box.checked ).length;
			progress.textContent = block.dataset.done.replace( '%1$d', count ).replace( '%2$d', boxes.length );
			block.classList.toggle( 'is-complete', count === boxes.length );
		}

		boxes.forEach( ( box ) => {
			box.checked = done.includes( Number( box.dataset.step ) );
			box.closest( 'li' ).classList.toggle( 'is-done', box.checked );
			box.addEventListener( 'change', () => {
				box.closest( 'li' ).classList.toggle( 'is-done', box.checked );
				save(
					key,
					boxes.filter( ( b ) => b.checked ).map( ( b ) => Number( b.dataset.step ) )
				);
				update();
			} );
		} );
		update();

		block.querySelectorAll( '.lms4wp-practice__agent[data-copy]' ).forEach( ( link ) => {
			link.addEventListener( 'click', () => {
				if ( navigator.clipboard ) {
					navigator.clipboard.writeText( prompt.value ).then( () => {
						copied.textContent = block.dataset.copied;
					} );
				} else {
					prompt.select();
				}
			} );
		} );
	}

	function init() {
		document.querySelectorAll( '.lms4wp-practice' ).forEach( setUp );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
