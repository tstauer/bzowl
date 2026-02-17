import {Controller} from '@hotwired/stimulus';
import Cookies from 'js-cookie';

/*
* The following line makes this controller "lazy": it won't be downloaded until needed
* See https://symfony.com/bundles/StimulusBundle/current/index.html#lazy-stimulus-controllers
*/

/* stimulusFetch: 'lazy' */
/**
 * @property {HTMLElement} element
 */
export default class extends Controller {
    switch(event) {
        const theme = event.target.value;

        // update the UI
        document.documentElement.setAttribute('data-theme', theme);

        // save the theme in a cookie
        Cookies.set('theme', theme, {
            expires: 365,
            path: '/',
            // BZBB redirects after a successful login.
            // Using "strict" as the value would mean the cookie would be missing on the redirect.
            sameSite: 'Lax'
        });
    }
}
