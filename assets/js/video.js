(function () {
    document.querySelectorAll('[data-ys-video]').forEach(function (player) {
        var video = player.querySelector('video');
        var button = player.querySelector('[data-ys-play]');

        if (!video || !button) {
            return;
        }

        video.controls = false;
        button.hidden = false;

        button.addEventListener('click', function () {
            video.tabIndex = -1;
            video.controls = true;
            video.focus();
            button.hidden = true;
            Promise.resolve(video.play()).catch(function () {});
        });

        video.addEventListener('play', function () {
            button.hidden = true;
            video.controls = true;
        });
    });
})();
