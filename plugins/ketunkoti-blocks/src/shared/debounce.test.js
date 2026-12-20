/**
 * Tests for the shared debounce helper.
 *
 * The loan calculator's sliders fire an input event per step; the address bar
 * must be written once the reader pauses, not on every step (Safari throws
 * after 100 history.replaceState() calls in 30 seconds).
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';

import { debounce } from './debounce';

describe( 'debounce', () => {
	beforeEach( () => {
		vi.useFakeTimers();
	} );

	afterEach( () => {
		vi.useRealTimers();
	} );

	test( 'calls once with the last arguments after the pause', () => {
		const spy = vi.fn();
		const debounced = debounce( spy, 250 );

		for ( let step = 0; step < 200; step++ ) {
			debounced( step );
		}

		expect( spy ).not.toHaveBeenCalled();
		vi.advanceTimersByTime( 250 );
		expect( spy ).toHaveBeenCalledTimes( 1 );
		expect( spy ).toHaveBeenCalledWith( 199 );
	} );

	test( 'waits again after each call', () => {
		const spy = vi.fn();
		const debounced = debounce( spy, 250 );

		debounced( 'a' );
		vi.advanceTimersByTime( 200 );
		debounced( 'b' );
		vi.advanceTimersByTime( 200 );
		expect( spy ).not.toHaveBeenCalled();
		vi.advanceTimersByTime( 50 );
		expect( spy ).toHaveBeenCalledWith( 'b' );
	} );
} );
