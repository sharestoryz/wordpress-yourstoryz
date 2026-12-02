(function () {
    'use strict';

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const hoverPointer = window.matchMedia('(hover: hover) and (pointer: fine)');
    const VISIBLE_RATIO = 0.6;
    const SWIPE_DISTANCE = 50;
    const TAP_DISTANCE = 10;

    function setDisabled(button, other, disabled) {
        if (disabled && document.activeElement === button && other && !other.disabled) {
            other.focus();
        }

        button.disabled = disabled;
    }

    function createRow(root) {
        const track = root.querySelector('[data-ys-reels-track]');
        const nav = root.querySelector('[data-ys-reels-nav]');
        const prev = root.querySelector('[data-ys-reels-prev]');
        const next = root.querySelector('[data-ys-reels-next]');
        let frame = 0;

        function step() {
            const card = track.querySelector('[data-ys-reel]:not([hidden])');
            const gap = parseFloat(window.getComputedStyle(track).columnGap) || 0;

            return card ? card.offsetWidth + gap : track.clientWidth;
        }

        function update() {
            const atStart = track.scrollLeft <= 1;
            const atEnd = track.scrollLeft >= track.scrollWidth - track.clientWidth - 1;

            setDisabled(prev, next, atStart);
            setDisabled(next, prev, atEnd);
        }

        function scrollBy(direction) {
            track.scrollBy({ left: direction * step(), behavior: reducedMotion.matches ? 'auto' : 'smooth' });
        }

        function reset() {
            track.scrollLeft = 0;
            update();
        }

        if (nav && prev && next) {
            nav.hidden = false;
            prev.addEventListener('click', () => scrollBy(-1));
            next.addEventListener('click', () => scrollBy(1));
            track.addEventListener('scroll', () => {
                cancelAnimationFrame(frame);
                frame = requestAnimationFrame(update);
            }, { passive: true });
            window.addEventListener('resize', update);
            update();
        }

        return { reset: reset, update: update };
    }

    function createFilter(root, onChange) {
        const group = root.querySelector('[data-ys-reels-filter]');
        const cards = Array.prototype.slice.call(root.querySelectorAll('[data-ys-reel]')).map((element) => {
            let tags = [];

            try {
                tags = JSON.parse(element.getAttribute('data-ys-tags') || '[]');
            } catch (error) {
                tags = [];
            }

            return { element: element, index: Number(element.getAttribute('data-index')), tags: tags.map((tag) => String(tag).toLowerCase()) };
        });
        let active = '';

        function matches(card) {
            return active === '' || card.tags.indexOf(active) !== -1;
        }

        function select(tag) {
            active = tag.toLowerCase();

            group.querySelectorAll('[data-tag]').forEach((chip) => {
                chip.setAttribute('aria-pressed', String(chip.getAttribute('data-tag').toLowerCase() === active));
            });
            cards.forEach((card) => {
                card.element.hidden = !matches(card);
            });
            onChange();
        }

        if (group) {
            group.hidden = false;
            group.addEventListener('click', (event) => {
                const chip = event.target.closest('[data-tag]');

                if (chip) {
                    select(chip.getAttribute('data-tag'));
                }
            });
        }

        return {
            visible: () => cards.filter(matches).map((card) => card.index),
        };
    }

    function createPreview(root, isBlocked) {
        const enabled = root.getAttribute('data-ys-preview') === '1';
        const cards = Array.prototype.slice.call(root.querySelectorAll('[data-ys-reel]'));
        const ratios = new Map();
        let current = null;

        function video(card) {
            return card.querySelector('video[data-src]');
        }

        function stop() {
            if (!current) {
                return;
            }

            video(current).pause();
            current.classList.remove('is-previewing', 'is-playing');
            current = null;
        }

        function play(card) {
            const element = video(card);

            if (!enabled || !element || current === card || reducedMotion.matches || isBlocked()) {
                return;
            }

            stop();

            if (!element.getAttribute('src')) {
                element.src = element.getAttribute('data-src');
            }

            current = card;
            card.classList.add('is-previewing');
            element.muted = true;

            const started = element.play();

            if (started && started.catch) {
                started.catch(() => {
                    if (current === card) {
                        stop();
                    }
                });
            }
        }

        function playMostVisible() {
            let best = null;
            let bestRatio = VISIBLE_RATIO;

            ratios.forEach((ratio, card) => {
                if (ratio >= bestRatio) {
                    best = card;
                    bestRatio = ratio;
                }
            });

            if (best) {
                play(best);
            } else {
                stop();
            }
        }

        if (!enabled) {
            return { stop: stop };
        }

        cards.forEach((card) => {
            const element = video(card);
            const fill = card.querySelector('.ys-reel__progress-fill');

            if (!element) {
                return;
            }

            element.addEventListener('playing', () => card.classList.add('is-playing'));
            element.addEventListener('timeupdate', () => {
                if (fill && element.duration) {
                    fill.style.transform = 'scaleX(' + element.currentTime / element.duration + ')';
                }
            });

            if (hoverPointer.matches) {
                card.addEventListener('pointerenter', () => play(card));
                card.addEventListener('pointerleave', stop);
                card.addEventListener('focusin', () => play(card));
                card.addEventListener('focusout', stop);
            }
        });

        if (!hoverPointer.matches && 'IntersectionObserver' in window) {
            const observer = new IntersectionObserver((entries) => {
                entries.forEach((entry) => ratios.set(entry.target, entry.intersectionRatio));
                playMostVisible();
            }, { root: root.querySelector('[data-ys-reels-track]'), threshold: [0, VISIBLE_RATIO, 1] });

            cards.forEach((card) => {
                if (video(card)) {
                    observer.observe(card);
                }
            });
        }

        return { stop: stop };
    }

    function createPlayer(root, reels, filter, preview) {
        const dialog = root.querySelector('[data-ys-reels-dialog]');

        if (!dialog || typeof dialog.showModal !== 'function') {
            return null;
        }

        const part = (name) => dialog.querySelector('[data-ys-reels-' + name + ']');
        const video = part('video');
        const stage = part('stage');
        const backdrop = part('backdrop');
        const segments = part('segments');
        const sound = part('sound');
        const previous = dialog.querySelector('[data-ys-reels-step="-1"]');
        const following = dialog.querySelector('[data-ys-reels-step="1"]');
        const state = { list: [], position: 0, muted: true };
        let gesture = null;

        function current() {
            return state.list[state.position];
        }

        function cssUrl(url) {
            return 'url("' + url.replace(/["\\()\s]/g, (character) => '%' + character.charCodeAt(0).toString(16)) + '")';
        }

        function renderSegments() {
            segments.textContent = '';

            state.list.forEach(() => {
                const segment = document.createElement('span');

                segment.appendChild(document.createElement('i'));
                segments.appendChild(segment);
            });
        }

        function renderProgress() {
            const bars = segments.children;

            for (let index = 0; index < bars.length; index++) {
                bars[index].classList.toggle('is-done', index < state.position);
                bars[index].firstChild.style.transform = '';
            }
        }

        function renderInfo(reel) {
            const tags = part('tags');
            const date = part('date');

            part('count').textContent = (state.position + 1) + ' / ' + state.list.length;
            part('title').textContent = reel.title;
            part('excerpt').textContent = reel.excerpt;
            part('read').href = reel.url;
            date.textContent = reel.date + (reel.lang ? ' · ' + reel.lang : '');
            date.setAttribute('datetime', reel.date_iso);
            tags.textContent = '';

            reel.tags.forEach((tag) => {
                const item = document.createElement('li');
                const link = document.createElement('a');

                link.href = tag.url;
                link.textContent = '#' + tag.name;
                item.appendChild(link);
                tags.appendChild(item);
            });

            setDisabled(previous, following, state.position === 0);
            setDisabled(following, previous, state.position === state.list.length - 1);
        }

        function playVideo() {
            const started = video.play();

            if (started && started.catch) {
                started.catch(() => {
                    video.muted = true;
                    state.muted = true;
                    renderSound();
                    video.play().catch(() => {});
                });
            }
        }

        function renderSound() {
            sound.setAttribute('data-muted', String(state.muted));
            sound.setAttribute('aria-label', sound.getAttribute(state.muted ? 'data-label-on' : 'data-label-off'));
        }

        function show() {
            const reel = reels[current()];

            if (reel.thumbnail_url) {
                video.poster = reel.thumbnail_url;
                backdrop.style.backgroundImage = cssUrl(reel.thumbnail_url);
            } else {
                video.removeAttribute('poster');
                backdrop.style.backgroundImage = '';
            }

            video.src = reel.video_url;
            video.muted = state.muted;
            renderInfo(reel);
            renderProgress();
            renderSound();
            playVideo();
        }

        function go(delta) {
            const target = state.position + delta;

            if (target < 0 || target >= state.list.length) {
                return;
            }

            state.position = target;
            show();
        }

        function togglePlayback() {
            if (video.paused) {
                playVideo();
            } else {
                video.pause();
            }
        }

        function open(index) {
            state.list = filter.visible().filter((candidate) => reels[candidate] && reels[candidate].video_url);
            state.position = Math.max(0, state.list.indexOf(index));
            preview.stop();
            renderSegments();
            document.documentElement.classList.add('ys-reels-open');
            dialog.showModal();
            show();
        }

        function focusCard() {
            const link = root.querySelector('[data-ys-reel][data-index="' + current() + '"] [data-ys-reel-link]');

            if (link) {
                link.focus();
            }
        }

        function endGesture(event) {
            if (!gesture) {
                return;
            }

            const dx = event.clientX - gesture.x;
            const dy = event.clientY - gesture.y;
            const pointerType = gesture.type;

            gesture = null;

            if (Math.abs(dy) >= SWIPE_DISTANCE && Math.abs(dy) > Math.abs(dx)) {
                go(dy < 0 ? 1 : -1);
            } else if (Math.abs(dx) < TAP_DISTANCE && Math.abs(dy) < TAP_DISTANCE) {
                const bounds = stage.getBoundingClientRect();
                const side = (event.clientX - bounds.left) / bounds.width;

                if (pointerType !== 'mouse' && side < 0.3) {
                    go(-1);
                } else if (pointerType !== 'mouse' && side > 0.7) {
                    go(1);
                } else {
                    togglePlayback();
                }
            }
        }

        stage.addEventListener('pointerdown', (event) => {
            gesture = { x: event.clientX, y: event.clientY, type: event.pointerType };
        });
        stage.addEventListener('pointerup', endGesture);
        stage.addEventListener('pointercancel', () => {
            gesture = null;
        });

        video.addEventListener('timeupdate', () => {
            const segment = segments.children[state.position];

            if (segment && video.duration) {
                segment.firstChild.style.transform = 'scaleX(' + video.currentTime / video.duration + ')';
            }
        });
        video.addEventListener('ended', () => go(1));

        sound.addEventListener('click', () => {
            state.muted = !state.muted;
            video.muted = state.muted;
            renderSound();
        });
        dialog.querySelectorAll('[data-ys-reels-step]').forEach((button) => {
            button.addEventListener('click', () => go(Number(button.getAttribute('data-ys-reels-step'))));
        });
        part('close').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog || event.target === backdrop || event.target.classList.contains('ys-reels__lightbox')) {
                dialog.close();
            }
        });
        dialog.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowRight') {
                go(1);
            } else if (event.key === 'ArrowLeft') {
                go(-1);
            }
        });
        dialog.addEventListener('close', () => {
            video.pause();
            video.removeAttribute('src');
            video.removeAttribute('poster');
            video.load();
            document.documentElement.classList.remove('ys-reels-open');
            focusCard();
        });

        return { open: open, isOpen: () => dialog.open };
    }

    function readReels(root) {
        const script = root.querySelector('[data-ys-reels-data]');

        try {
            return script ? JSON.parse(script.textContent) : [];
        } catch (error) {
            return [];
        }
    }

    function init(root) {
        const track = root.querySelector('[data-ys-reels-track]');
        const reels = readReels(root);
        let player = null;
        const row = createRow(root);
        const preview = createPreview(root, () => player !== null && player.isOpen());
        const filter = createFilter(root, () => {
            preview.stop();
            row.reset();
        });

        if (root.getAttribute('data-ys-player') === '1' && reels.length) {
            player = createPlayer(root, reels, filter, preview);
        }

        track.addEventListener('click', (event) => {
            const link = event.target.closest('[data-ys-reel-link]');

            if (!player || !link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }

            const index = Number(link.closest('[data-ys-reel]').getAttribute('data-index'));

            if (reels[index] && reels[index].video_url) {
                event.preventDefault();
                player.open(index);
            }
        });
    }

    function start() {
        document.querySelectorAll('[data-ys-reels]').forEach(init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
