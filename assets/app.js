// First: it must listen before Turbo starts the first loads.
import './lazy_parts.js';
import './stimulus_bootstrap.js';
import './player_change.js';
import './page_title.js';
import './picker.js';
import './submitting.js';
/*
 * Welcome to your app's main JavaScript file!
 *
 * This file will be included onto the page via the importmap() Twig function,
 * which should already be in your base.html.twig.
 */
import './styles/app.scss';

console.log('This log comes from assets/app.js - welcome to AssetMapper! 🎉');
