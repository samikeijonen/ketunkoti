/**
 * Debounce helper shared by the calculator blocks.
 */

/**
 * Returns a function that runs `callback` once the calls have paused.
 *
 * Each call restarts the wait, and the callback gets the last call's
 * arguments.
 *
 * @param {(...args: unknown[]) => void} callback Function to run.
 * @param {number}                       wait     Pause in milliseconds.
 * @return {(...args: unknown[]) => void} The debounced function.
 */
export const debounce = ( callback, wait ) => {
	let timer;

	return ( ...args ) => {
		clearTimeout( timer );
		timer = setTimeout( () => callback( ...args ), wait );
	};
};
