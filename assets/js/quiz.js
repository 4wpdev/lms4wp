/**
 * lms4wp/quiz: check the answers in the browser. Nothing is sent or stored.
 * Without JS the block stays readable: questions, options and a "Show answers" disclosure.
 */
( function () {
	function setUp( quiz ) {
		const form = quiz.querySelector( 'form' );
		const score = quiz.querySelector( '.lms4wp-quiz__score' );
		const check = quiz.querySelector( '.lms4wp-quiz__check' );
		const reset = quiz.querySelector( '.lms4wp-quiz__reset' );
		const items = Array.from( quiz.querySelectorAll( '.lms4wp-quiz__item' ) );

		quiz.classList.add( 'is-ready' );
		form.querySelectorAll( 'input' ).forEach( ( input ) => {
			input.disabled = false;
		} );

		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();

			const open = items.filter( ( item ) => ! item.querySelector( 'input:checked' ) );
			items.forEach( ( item ) => item.classList.toggle( 'is-missed', open.includes( item ) ) );
			if ( open.length ) {
				score.textContent = quiz.dataset.missed;
				open[ 0 ].querySelector( 'input' ).focus();
				return;
			}

			let right = 0;
			items.forEach( ( item ) => {
				const options = Array.from( item.querySelectorAll( '.lms4wp-quiz__option' ) );
				const passed = options.every(
					( option ) => option.querySelector( 'input' ).checked === ( option.dataset.right === '1' )
				);
				right += passed ? 1 : 0;
				item.classList.add( passed ? 'is-right' : 'is-wrong' );
				options.forEach( ( option ) => {
					const input = option.querySelector( 'input' );
					input.disabled = true;
					option.classList.toggle( 'is-right', option.dataset.right === '1' );
					option.classList.toggle( 'is-wrong', input.checked && option.dataset.right !== '1' );
				} );
			} );

			quiz.classList.add( 'is-checked' );
			score.textContent = quiz.dataset.score.replace( '%1$d', right ).replace( '%2$d', items.length );
			check.hidden = true;
			reset.hidden = false;
		} );

		reset.addEventListener( 'click', () => {
			form.reset();
			quiz.classList.remove( 'is-checked' );
			items.forEach( ( item ) => item.classList.remove( 'is-right', 'is-wrong', 'is-missed' ) );
			form.querySelectorAll( '.lms4wp-quiz__option' ).forEach( ( option ) => {
				option.classList.remove( 'is-right', 'is-wrong' );
				option.querySelector( 'input' ).disabled = false;
			} );
			score.textContent = '';
			check.hidden = false;
			reset.hidden = true;
			items[ 0 ].querySelector( 'input' ).focus();
		} );
	}

	function init() {
		document.querySelectorAll( '.lms4wp-quiz' ).forEach( setUp );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
