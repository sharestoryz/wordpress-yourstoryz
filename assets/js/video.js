(function () {
    document.querySelectorAll('[data-ys-video]').forEach(function (player) {
        var video = player.querySelector('video');
        var button = player.querySelector('[data-ys-play]');

        if (!video || !button) {
            return;
        }

        // The native controls stay in the markup for visitors without JavaScript.
        video.controls = false;
        button.hidden = false;

        button.addEventListener('click', function () {
            // Focus moves to the video before the button disappears, so it never falls back to the body. The video
            // is made focusable here because it is not before its controls are laid out. The native controls stay on,
            // so a rejected play() (autoplay policy, broken source, network) leaves a usable video.
            video.tabIndex = -1;
            video.controls = true;
            video.focus();
            button.hidden = true;
            video.play();
        });

        video.addEventListener('play', function () {
            button.hidden = true;
            video.controls = true;
        });
    });
})();
