/**
 * Block editor adapter. Gutenberg saves via REST — there is no cancellable
 * form submit — so gating uses the supported wp.data mechanism: while
 * required metabox fields are invalid AND the post is (or is becoming)
 * published, saving is locked and an error notice lists the failures.
 *
 * Drafts save and preview freely: the lock only engages when the edited
 * status is publish-type (publish/future/private/pending) or the publish
 * sidebar is open. "Switch to draft" changes the edited status, so it unlocks
 * and the save proceeds.
 *
 * The lock only disables the editor's save buttons; savePost() itself does
 * not consult it. With the "Enable pre-publish checks" preference off, the
 * first Publish click sets the status and calls savePost() in one tick, from
 * a button that was still enabled. The editor.preSavePost filter below is
 * what stops that save: it rejects any publish-type save while fields are
 * invalid, whatever triggered it.
 */

import { select, dispatch, subscribe } from '@wordpress/data';
import { addFilter } from '@wordpress/hooks';
// Registers the core/editor store and declares the wp-editor script
// dependency, so WordPress loads wp-editor (and registers core/editor)
// before this bundle runs. Without it the init() store guard can bail
// permanently on a load-order miss, silently disabling validation.
import '@wordpress/editor';
// Registers the core/notices store and its wp-notices script dependency;
// dispatch( 'core/notices' ) below only works reliably once this has run.
import '@wordpress/notices';
import { validateField } from './core.js';
import {
  scanFields,
  readField,
  readSiblingTexts,
  siblingIds,
  syncTinyMce,
  getLabel,
  addFailureHighlight,
  removeFailureHighlight,
} from './dom.js';

const LOCK_ID = 'nm-meta-validation';
const NOTICE_ID = 'nm-meta-validation';
// Statuses that engage the gate. Includes 'pending' so block-editor "Submit
// for Review" is validated, matching the classic adapter (#568), where the
// Submit-for-Review button submits through the same validated path.
const GATED_STATUSES = [ 'publish', 'future', 'private', 'pending' ];

const getCategoryMap = () =>
  ( window.nmMetaValidation && window.nmMetaValidation.categoryMap ) || {};

const debounce = ( fn, ms ) => {
  let timer;

  return () => {
    clearTimeout( timer );
    timer = setTimeout( fn, ms );
  };
};

const gatherEditorState = () => {
  const editor = select( 'core/editor' );

  return {
    savedStatus: editor.getCurrentPostAttribute( 'status' ),
    editedStatus: editor.getEditedPostAttribute( 'status' ),
    sidebarOpen: editor.isPublishSidebarOpened(),
    categories: ( editor.getEditedPostAttribute( 'categories' ) || [] ).map( Number ),
  };
};

// Gate on where the post is *heading* (editedStatus), not where it was last
// saved: reverting a published post to draft sets editedStatus 'draft' and
// must unlock so the save proceeds. An unedited published post still gates —
// editedStatus falls back to the saved 'publish' status when nothing changed.
const gateActive = ( state ) =>
  GATED_STATUSES.includes( state.editedStatus ) || state.sidebarOpen;

// Every failing field with its reasons, for the current categories.
const findFailures = ( state ) => {
  syncTinyMce();

  return scanFields()
    .map( ( el ) => {
      const field = readField( el );
      const result = validateField(
        field,
        state.categories,
        getCategoryMap(),
        readSiblingTexts( field.rules.requiredWith )
      );

      return { field, result };
    } );
};

const failureMessages = ( checked ) =>
  checked.flatMap( ( { field, result } ) =>
    result.failures.map( ( reason ) => `${ getLabel( field.row ) }: ${ reason }` )
  );

const failureSummary = ( messages ) =>
  `Required post information is missing — ${ messages.join( '; ' ) }`;

const revalidate = () => {
  const state = gatherEditorState();
  const active = gateActive( state );
  const checked = findFailures( state );

  checked.forEach( ( { field, result } ) => {
    if ( result.valid || ! active ) {
      removeFailureHighlight( field.row );
    } else {
      addFailureHighlight( field.row );
    }
  } );

  const messages = active ? failureMessages( checked ) : [];

  if ( messages.length ) {
    dispatch( 'core/editor' ).lockPostSaving( LOCK_ID );
    dispatch( 'core/notices' ).createErrorNotice( failureSummary( messages ), {
      id: NOTICE_ID,
      isDismissible: false,
    } );
  } else {
    dispatch( 'core/editor' ).unlockPostSaving( LOCK_ID );
    dispatch( 'core/notices' ).removeNotice( NOTICE_ID );
  }
};

/**
 * Reject a publish-type save while required fields are invalid. Throwing
 * from editor.preSavePost aborts the save and the editor shows the message
 * in its own save-failure notice.
 *
 * A first publish that is rejected has its status edit undone, so the post
 * stays a draft that can still be saved as one, the same as when the
 * pre-publish panel blocks it. Undoing the edit deactivates the gate and
 * clears the highlights, so the failing rows are highlighted again here.
 */
const rejectInvalidSave = ( edits, options ) => {
  if ( options && ( options.isAutosave || options.isPreview ) ) {
    return edits;
  }

  const state = gatherEditorState();

  if ( ! GATED_STATUSES.includes( state.editedStatus ) ) {
    return edits;
  }

  const failing = findFailures( state ).filter( ( { result } ) => ! result.valid );

  if ( ! failing.length ) {
    return edits;
  }

  if ( ! GATED_STATUSES.includes( state.savedStatus ) ) {
    dispatch( 'core/editor' ).editPost( { status: state.savedStatus } );
    failing.forEach( ( { field } ) => addFailureHighlight( field.row ) );
  }

  throw new Error( failureSummary( failureMessages( failing ) ) );
};

const debouncedRevalidate = debounce( revalidate, 200 );

const init = () => {
  // Defence in depth: bail on block-editor screens without the post editor
  // store (the PHP side already restricts enqueueing to post screens).
  if ( ! select( 'core/editor' ) ) {
    return;
  }

  addFilter( 'editor.preSavePost', 'nm/meta-validation', rejectInvalidSave );

  // Store churn is constant; only revalidate when the inputs the gate and
  // rules depend on actually change.
  let lastKey = '';

  subscribe( () => {
    const state = gatherEditorState();
    const key = JSON.stringify( [
      state.savedStatus,
      state.editedStatus,
      state.sidebarOpen,
      state.categories,
    ] );

    if ( key !== lastKey ) {
      lastKey = key;

      // Revalidate synchronously on gate-input changes. "Switch to draft"
      // dispatches editPost({status}) then savePost() in one tick, and
      // @wordpress/data notifies this subscriber synchronously between the
      // two, so the unlock lands before that save. The subscriber only fires
      // when gate inputs change (not per keystroke), so the synchronous cost
      // is negligible.
      revalidate();
    }
  } );

  // Live re-validation while typing in metabox fields, or in a field that a
  // required-with rule depends on (e.g. episode number for season). Capture
  // phase so events inside the metabox area are seen regardless of jQuery
  // handlers.
  document.addEventListener(
    'input',
    ( event ) => {
      const target = event.target;

      if ( ! target || ! target.matches ) {
        return;
      }

      if (
        target.matches( '[data-validation], textarea.nm-validation-required' ) ||
        ( target.id && siblingIds().includes( target.id ) )
      ) {
        debouncedRevalidate();
      }
    },
    true
  );

  // TinyMCE (Visual mode) edits never fire DOM input events on the
  // textarea; bind editor events as editors register. If tinyMCE isn't
  // present yet, the subscribe path still covers the publish flow.
  if ( window.tinyMCE && typeof window.tinyMCE.on === 'function' ) {
    // Editors initialised before this script ran never fire AddEditor.
    ( window.tinyMCE.editors || [] ).forEach( ( editor ) => {
      editor.on( 'input change', debouncedRevalidate );
    } );

    window.tinyMCE.on( 'AddEditor', ( { editor } ) => {
      editor.on( 'input change', debouncedRevalidate );
    } );
  }

  // subscribe() only fires on future store changes — run one initial pass
  // so an already-published post that loads with an empty required field
  // locks immediately. Gutenberg mounts metaboxes after DOMContentLoaded,
  // so run again on window load once the metabox area is in the DOM.
  debouncedRevalidate();
  window.addEventListener( 'load', debouncedRevalidate );
};

if ( document.readyState === 'loading' ) {
  document.addEventListener( 'DOMContentLoaded', init );
} else {
  init();
}
