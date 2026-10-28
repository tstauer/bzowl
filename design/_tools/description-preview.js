// The description preview on a team's Edit page. In the app a Stimulus
// controller asks the server after a pause in typing, so the preview is the
// code that saves the text. The preview is hidden in the HTML: without
// JavaScript there is none, and Save shows the text on the team page. The
// reference has no server, so here the script only shows it.
(function () {
    document.querySelectorAll('.preview[hidden]').forEach(function (preview) {
        preview.hidden = false;
    });
})();
