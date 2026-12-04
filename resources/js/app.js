import Alpine from 'alpinejs';

window.Alpine = Alpine;
Alpine.start();

/*
 * Realtime (Laravel Echo + Reverb) is OFF for the admin panel for now.
 * When you build the chat screen: set the VITE_REVERB_* values in .env,
 * then enable the next line. Without those values Echo throws an error
 * and stops every script on the page (including Alpine).
 */
// import './echo';
