import test from 'node:test';
import assert from 'node:assert/strict';
import { checkTitle, createFirstEntryFormatter } from './core.js';

test( 'checkTitle passes a headline in house style', () => {
  assert.equal( checkTitle( 'The Art of Writing Well' ).status, 'ok' );
} );

test( 'checkTitle marks only the words that differ', () => {
  const result = checkTitle( 'Labour Smashed As Voters leave' );

  assert.equal( result.status, 'mismatch' );
  assert.equal( result.corrected, 'Labour Smashed as Voters Leave' );
  assert.deepEqual(
    result.words.filter( ( word ) => word.changed ).map( ( word ) => word.text ),
    [ 'as', 'Leave' ]
  );
} );

test( 'checkTitle ignores spacing', () => {
  assert.equal( checkTitle( ' The Art  of Writing ' ).status, 'ok' );
} );

test( 'checkTitle treats whitespace as empty', () => {
  assert.equal( checkTitle( '' ).status, 'empty' );
  assert.equal( checkTitle( '   ' ).status, 'empty' );
} );

test( 'first entry is formatted, later edits are not', () => {
  const formatter = createFirstEntryFormatter( '' );

  assert.equal( formatter.format( 'why banks blow up' ), 'Why Banks Blow Up' );
  assert.equal( formatter.isPending(), false );
  assert.equal( formatter.format( 'Why Banks Blow Up in may' ), 'Why Banks Blow Up in may' );
} );

test( 'leaving the field empty does not use up the first entry', () => {
  const formatter = createFirstEntryFormatter( '' );

  assert.equal( formatter.format( '  ' ), '  ' );
  assert.equal( formatter.isPending(), true );
  assert.equal( formatter.format( 'a new dawn' ), 'A New Dawn' );
} );

test( 'a post that opens with a title is never formatted', () => {
  const formatter = createFirstEntryFormatter( 'Banks Blow Up Again' );

  assert.equal( formatter.isPending(), false );
  assert.equal( formatter.format( 'banks blow up again' ), 'banks blow up again' );
} );

test( 'clearing the title does not bring back formatting', () => {
  const formatter = createFirstEntryFormatter( '' );

  formatter.format( 'first headline' );
  formatter.format( '' );
  assert.equal( formatter.format( 'second headline' ), 'second headline' );
} );
