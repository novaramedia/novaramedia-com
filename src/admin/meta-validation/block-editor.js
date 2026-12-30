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
const VALIDATED_SELECTOR = '[data-validation], textarea.nm-validation-required';

const getCategoryMap = () =>
  ( window.nmMetaValidation && window.nmMetaValidation.categoryMap ) || {};

const debounce = ( fn, ms ) => {
  let timer;

  return () => {
    clearTimeout( timer );
    timer = setTimeout( fn, ms );
  };
};

// The post this screen was opened for. core/editor can swap to another
// entity in place (a synced pattern or template via "Edit original"); the
// metabox fields belong to this post only, so the gate stands down while
// anything else is being edited. Captured from the first entity the store
// holds, which is always the post itself.
let ownPostId = null;

// True after a first publish was rejected, until the fields are valid or a
// draft save goes through. Keeps the failing rows highlighted while the
// gate itself is inactive (the post is still a draft).
let rejectedPublish = false;

// Last lock/notice state dispatched, so repeat revalidations with the same
// outcome do not re-create the notice (each creation is re-announced to
// assistive tech).
let shownSummary = null;

const gatherEditorState = () => {
  const editor = select( 'core/editor' );
  const postId = editor.getCurrentPostId();

  if ( ownPostId === null && postId ) {
    ownPostId = postId;
  }

  return {
    isOwnPost: ownPostId !== null && postId === ownPostId,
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

// Lock with a notice listing the failures, or unlock when summary is null.
const showFailures = ( summary ) => {
  if ( summary === shownSummary ) {
    return;
  }

  shownSummary = summary;

  if ( summary ) {
    dispatch( 'core/editor' ).lockPostSaving( LOCK_ID );
    dispatch( 'core/notices' ).createErrorNotice( summary, {
      id: NOTICE_ID,
      isDismissible: false,
    } );
  } else {
    dispatch( 'core/editor' ).unlockPostSaving( LOCK_ID );
    dispatch( 'core/notices' ).removeNotice( NOTICE_ID );
  }
};

const revalidate = () => {
  const state = gatherEditorState();

  if ( ! state.isOwnPost ) {
    showFailures( null );

    return;
  }

  const active = gateActive( state );
  const checked = findFailures( state );

  if ( checked.every( ( { result } ) => result.valid ) ) {
    rejectedPublish = false;
  }

  checked.forEach( ( { field, result } ) => {
    if ( ! result.valid && ( active || rejectedPublish ) ) {
      addFailureHighlight( field.row );
    } else {
      removeFailureHighlight( field.row );
    }
  } );

  const messages = active ? failureMessages( checked ) : [];

  showFailures( messages.length ? failureSummary( messages ) : null );
};

const debouncedRevalidate = debounce( revalidate, 200 );

/**
 * Reject a publish-type save while required fields are invalid. Throwing
 * from editor.preSavePost aborts the save and the editor shows the message
 * in its own save-failure notice.
 *
 * A first publish that is rejected has its status edit undone, so the post
 * stays a draft that can still be saved as one, the same as when the
 * pre-publish panel blocks it. Undoing the edit deactivates the gate, so
 * rejectedPublish keeps the failing rows highlighted until they are fixed
 * or the post is saved as a draft. The revert stays off the undo stack, as
 * the publish button's own status edit does.
 */
const rejectInvalidSave = ( edits, options ) => {
  if ( options && ( options.isAutosave || options.isPreview ) ) {
    return edits;
  }

  const state = gatherEditorState();

  if ( ! state.isOwnPost ) {
    return edits;
  }

  if ( ! GATED_STATUSES.includes( state.editedStatus ) ) {
    // A plain draft save: drop highlights left by a rejected publish.
    if ( rejectedPublish ) {
      rejectedPublish = false;
      debouncedRevalidate();
    }

    return edits;
  }

  const failing = findFailures( state ).filter( ( { result } ) => ! result.valid );

  if ( ! failing.length ) {
    return edits;
  }

  if ( ! GATED_STATUSES.includes( state.savedStatus ) ) {
    rejectedPublish = true;
    dispatch( 'core/editor' ).editPost( { status: state.savedStatus }, { undoIgnore: true } );
    failing.forEach( ( { field } ) => addFailureHighlight( field.row ) );
  }

  throw new Error( failureSummary( failureMessages( failing ) ) );
};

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
      state.isOwnPost,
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
  // handlers. Typing in post content also lands here, so anything outside a
  // CMB2 metabox is dismissed before any field scan.
  document.addEventListener(
    'input',
    ( event ) => {
      const target = event.target;

      if ( ! target || ! target.closest || ! target.closest( '.cmb2-wrap' ) ) {
        return;
      }

      if (
        target.matches( VALIDATED_SELECTOR ) ||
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
    // Only editors backing a validated field; Classic blocks and other
    // metabox editors have nothing to revalidate.
    const bind = ( editor ) => {
      const textarea = editor.getElement && editor.getElement();

      if ( textarea && textarea.matches && textarea.matches( VALIDATED_SELECTOR ) ) {
        editor.on( 'input change', debouncedRevalidate );
      }
    };

    // Editors initialised before this script ran never fire AddEditor.
    ( window.tinyMCE.editors || [] ).forEach( bind );

    window.tinyMCE.on( 'AddEditor', ( { editor } ) => bind( editor ) );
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
