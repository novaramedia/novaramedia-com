/**
 * Headline style logic for the post editor, free of any DOM access.
 *
 * The capitalisation rules themselves live in the shared nm-title-style
 * module, which the style guide site also uses.
 */

import { titleStyle } from 'nm-title-style';

const splitWords = ( title ) => String( title ?? '' ).trim().split( /\s+/ ).filter( Boolean );

/**
 * Compare a headline with house style, ignoring differences in spacing.
 *
 * @param {string} title Headline as typed.
 * @returns {{ status: 'empty'|'ok'|'mismatch', corrected: string, words: Array<{ text: string, changed: boolean }> }}
 */
export const checkTitle = ( title ) => {
  const typed = splitWords( title );
  const corrected = titleStyle( title );
  const words = splitWords( corrected ).map( ( text, index ) => ( {
    text,
    changed: text !== typed[ index ],
  } ) );

  if ( ! words.length ) {
    return { status: 'empty', corrected, words };
  }

  return {
    status: words.some( ( word ) => word.changed ) ? 'mismatch' : 'ok',
    corrected,
    words,
  };
};

/**
 * Formats a headline the first time it is entered, then never again, so an
 * editor's later corrections stand. A post that opens with a title has
 * already had its first entry.
 *
 * @param {string} initialTitle Title when the edit screen loaded.
 */
export const createFirstEntryFormatter = ( initialTitle ) => {
  let pending = ! splitWords( initialTitle ).length;

  return {
    isPending: () => pending,

    /**
     * @param {string} title Headline the editor has just finished entering.
     * @returns {string} The headline to use.
     */
    format: ( title ) => {
      if ( ! pending || ! splitWords( title ).length ) {
        return title;
      }

      pending = false;

      return checkTitle( title ).status === 'mismatch' ? titleStyle( title ) : title;
    },

    // The editor applied house style by hand, which counts as the first entry
    finish: () => {
      pending = false;
    },
  };
};
