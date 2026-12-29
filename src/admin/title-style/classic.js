/**
 * Classic editor adapter for headline style.
 *
 * Formats the title once, when it is first entered, then only reports on it:
 * the Headline style meta box shows the house style version of a headline
 * that differs, with a button to apply it. It never blocks saving.
 */

import { checkTitle, createFirstEntryFormatter } from './core.js';

const RENDER_DELAY = 300;

const init = () => {
  const input = document.getElementById( 'title' );
  const box = document.getElementById( 'nm-title-style' );

  if ( ! input || ! box ) {
    return;
  }

  const message = box.querySelector( '.nm-title-style__message' );
  const suggestion = box.querySelector( '.nm-title-style__suggestion' );
  const button = box.querySelector( '.nm-title-style__apply' );
  const formatter = createFirstEntryFormatter( input.value );

  let renderTimer = null;

  const render = () => {
    clearTimeout( renderTimer );

    const { status, words } = checkTitle( input.value );
    const isMismatch = status === 'mismatch' && ! formatter.isPending();

    if ( formatter.isPending() ) {
      message.textContent = 'The headline will be put into house style once, when you leave the title field.';
    } else if ( status === 'empty' ) {
      message.textContent = 'No headline yet.';
    } else if ( isMismatch ) {
      message.textContent = 'Doesn’t match house style. Suggested:';
    } else {
      message.textContent = 'Matches house style.';
    }

    suggestion.replaceChildren();

    if ( isMismatch ) {
      words.forEach( ( { text, changed }, index ) => {
        const word = document.createElement( changed ? 'mark' : 'span' );

        word.textContent = text;
        suggestion.append( index ? ' ' : '', word );
      } );
    }

    suggestion.hidden = ! isMismatch;
    button.hidden = ! isMismatch;
  };

  input.addEventListener( 'input', () => {
    clearTimeout( renderTimer );
    renderTimer = setTimeout( render, RENDER_DELAY );
  } );

  // change fires before blur, so the autosave WordPress runs on blur (which
  // also sets a new post's slug) already sees the formatted headline.
  input.addEventListener( 'change', () => {
    const formatted = formatter.format( input.value );

    if ( formatted !== input.value ) {
      input.value = formatted;
    }

    render();
  } );

  button.addEventListener( 'click', () => {
    formatter.finish();
    input.value = checkTitle( input.value ).corrected;
    input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
    render();
    // The button is now hidden, so give keyboard focus somewhere to go
    input.focus();
  } );

  render();
};

if ( document.readyState === 'loading' ) {
  document.addEventListener( 'DOMContentLoaded', init );
} else {
  init();
}
