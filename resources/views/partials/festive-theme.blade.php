{{--
    Festive theme chosen by an admin (Theme page). Included by partials/theme-init,
    so it reaches every admin and tablet page. Writes nothing for Professional.
    Only decorates: the tablet header band (bunting, snow, fireworks...), the
    greeting, the admin nav accent and greeting strip, and a confetti burst when
    someone is recognised or signs in. Action button colours and the Emergency
    Roll Call header never change. Moving effects can be switched off on the
    Theme page, and never run for people whose device asks for reduced motion.
--}}
@php
    $festive = \App\Support\FestiveTheme::current();
    $celebration = $festive['celebration'] ?? null;
    $fx = $celebration && \App\Support\FestiveTheme::effectsEnabled()
        ? ['layers' => $celebration['layers'], 'confetti' => $celebration['confetti']]
        : null;
@endphp
@if ($festive['isFestive'])
<script>document.documentElement.setAttribute('data-festive', @json($festive['key']));</script>
<style>
    :root {
        --festive-hero: {!! $festive['hero'] !!};
        --festive-pattern: {!! $festive['patternUrl'] ?? 'none' !!};
        --festive-bunting: {!! $festive['buntingUrl'] ?? 'none' !!};
        --festive-flag: {!! $festive['flagUrl'] ?? 'none' !!};
        --festive-accent: {{ $festive['accent'][0] }};
        --festive-soft: {{ $festive['soft'][0] }};
    }

    [data-theme="dark"] {
        --festive-accent: {{ $festive['accent'][1] }};
        --festive-soft: {{ $festive['soft'][1] }};
    }

    /* Tablet header band. Not the emergency page: it stays red for safety. */
    /* Layers: bunting, pattern tile, then the band (for Custom with a photo: a dark wash, then the photo). */
    [data-festive] .k-hero:not(.is-emergency) {
        position: relative;
        overflow: hidden;
        padding-top: 44px;
        background-image: var(--festive-bunting), var(--festive-pattern), var(--festive-hero);
        background-size: 120px 34px, 120px 120px, cover, cover;
        background-repeat: repeat-x, repeat, no-repeat, no-repeat;
        background-position: 0 0, 0 0, center, center;
    }

    /* Header content stays above the moving decorations. */
    [data-festive] .k-hero:not(.is-emergency) > :not(.festive-fx),
    [data-festive] .gf-festive-banner > :not(.festive-fx) {
        position: relative;
        z-index: 1;
    }

    [data-festive] .k-hero.is-welcome:not(.is-emergency) h1 {
        text-shadow: 0 0 28px rgba(255, 255, 255, .28);
    }

    /* Greeting on the tablet welcome screen: bigger, with a moving shine. */
    [data-festive] .k-chip.k-festive {
        padding: 9px 20px;
        background: linear-gradient(110deg, rgba(255, 255, 255, .14) 35%, rgba(255, 255, 255, .42) 50%, rgba(255, 255, 255, .14) 65%);
        background-size: 260% 100%;
        border-color: rgba(255, 255, 255, .38);
        box-shadow: 0 0 26px rgba(255, 255, 255, .16);
        color: #ffffff;
        font-size: 17px;
        margin-right: 8px;
        animation: fx-shimmer 4s linear infinite;
    }

    [data-festive] .k-chip.k-festive > span {
        display: inline-block;
        font-size: 20px;
        animation: fx-wiggle 2.4s ease-in-out infinite;
    }

    /* ---------- Flag on a pole on the tablet welcome screen (e.g. Fiji Day) ---------- */
    /* 42 strips of 4px make a 168 x 84 flag. The pole end stays still; strips
       further out move more, each a moment after the one before, so it ripples. */

    .k-hero-body {
        position: relative;
    }

    .festive-flag {
        position: absolute;
        top: -14px;
        right: 8px;
        width: 176px;
        height: 170px;
        pointer-events: none;
    }

    /* Pole */
    .festive-flag::before {
        content: "";
        position: absolute;
        left: 0;
        top: 4px;
        bottom: 0;
        width: 5px;
        border-radius: 3px;
        background: linear-gradient(90deg, #94a3b8, #f8fafc 45%, #cbd5e1);
        box-shadow: 0 2px 6px rgba(0, 0, 0, .35);
    }

    /* Gold ball on top */
    .festive-flag::after {
        content: "";
        position: absolute;
        left: -3px;
        top: -5px;
        width: 11px;
        height: 11px;
        border-radius: 50%;
        background: radial-gradient(circle at 35% 35%, #fff7d6, #f2c94c 45%, #a16207);
    }

    .festive-flag-cloth {
        position: absolute;
        left: 5px;
        top: 8px;
        display: flex;
        width: 168px;
        height: 84px;
        filter: drop-shadow(0 4px 8px rgba(0, 0, 0, .3));
    }

    .festive-flag-cloth span {
        flex: 0 0 4px;
        height: 100%;
        background-image: var(--festive-flag);
        background-size: 168px 84px;
        background-position: calc(var(--i) * -4px) 0;
    }

    .festive-flag.is-waving .festive-flag-cloth span {
        --amp: calc(var(--i) * .15px);
        animation: fx-flag-wave 1.8s ease-in-out calc(var(--i) * -.045s) infinite;
    }

    @keyframes fx-flag-wave {
        0%, 100% { transform: translateY(calc(var(--amp) * -1)); filter: brightness(1.06); }
        50%      { transform: translateY(var(--amp)); filter: brightness(.9); }
    }

    /* Narrow screens: the greeting needs the width. */
    @media (max-width: 960px) {
        .festive-flag {
            transform: scale(.72);
            transform-origin: top right;
            right: 0;
        }
    }

    @media (max-width: 760px) {
        .festive-flag {
            display: none;
        }
    }

    /* Admin pages */
    [data-festive] .gf-nav {
        box-shadow: inset 0 3px 0 var(--festive-accent), var(--gf-shadow);
    }

    [data-festive] .gf-nav-link.active {
        background: var(--festive-soft);
        color: var(--festive-accent);
    }

    [data-festive] .gf-festive-banner {
        position: relative;
        overflow: hidden;
        display: flex;
        align-items: center;
        gap: 10px;
        margin: -10px 0 24px;
        padding: 10px 16px;
        border-radius: 12px;
        background-image: var(--festive-pattern), var(--festive-hero);
        background-size: 120px 120px, cover, cover;
        background-repeat: repeat, no-repeat, no-repeat;
        background-position: 0 0, center, center;
        color: #ffffff;
        font-size: 14px;
        font-weight: 600;
    }

    [data-festive] .gf-festive-banner > span[aria-hidden] {
        display: inline-block;
        animation: fx-wiggle 2.4s ease-in-out infinite;
    }

    [data-festive] .gf-festive-banner a {
        margin-left: auto;
        color: #ffffff;
        font-size: 13px;
        opacity: .85;
    }

    [data-festive] .gf-festive-banner a:hover {
        opacity: 1;
    }

    /* ---------- Moving decorations (built by the script below) ---------- */

    .festive-fx {
        position: absolute;
        inset: 0;
        z-index: 0;
        overflow: hidden;
        pointer-events: none;
    }

    .festive-fx .fx {
        position: absolute;
        left: var(--x);
        line-height: 1;
        color: var(--c);
        font-size: var(--s);
        will-change: transform, opacity;
        user-select: none;
    }

    /* Snow, petals, eggs, confetti pieces */
    .festive-fx .fx-fall {
        top: -32px;
        animation: fx-fall var(--d) linear var(--delay) infinite;
    }

    .festive-fx .fx-piece {
        width: var(--s);
        height: calc(var(--s) * .5);
        border-radius: 1px;
        background: var(--c);
    }

    /* Pictures with no emoji (e.g. tagimoucia, frangipani) */
    .festive-fx .fx-img {
        width: var(--s);
        height: var(--s);
        background: var(--img) center / contain no-repeat;
        filter: drop-shadow(0 2px 3px rgba(0, 0, 0, .25));
    }

    /* Glowing sparks floating up */
    .festive-fx .fx-rise {
        top: auto;
        bottom: -12px;
        width: var(--s);
        height: var(--s);
        border-radius: 50%;
        background: var(--c);
        box-shadow: 0 0 calc(var(--s) * 2) var(--c);
        animation: fx-rise var(--d) ease-in var(--delay) infinite;
    }

    /* Stars that sparkle in place */
    .festive-fx .fx-twinkle {
        top: var(--y);
        text-shadow: 0 0 10px var(--c);
        animation: fx-twinkle var(--d) ease-in-out var(--delay) infinite;
    }

    /* Fireworks: a ring of sparks flying out from one point */
    .festive-fx .fx-burst {
        top: var(--y);
        width: 0;
        height: 0;
    }

    .festive-fx .fx-spark {
        position: absolute;
        left: 0;
        top: 0;
        width: 5px;
        height: 5px;
        margin: -2.5px 0 0 -2.5px;
        border-radius: 50%;
        background: var(--c);
        box-shadow: 0 0 8px var(--c), 0 0 2px #ffffff;
        opacity: 0;
        animation: fx-spark var(--d) cubic-bezier(.15, .7, .3, 1) var(--delay) infinite;
    }

    @keyframes fx-fall {
        0%   { transform: translate3d(0, 0, 0) rotate(0deg); }
        25%  { transform: translate3d(var(--sway), calc(var(--fx-h) * .25), 0) rotate(calc(var(--r) * .25)); }
        50%  { transform: translate3d(calc(var(--sway) * -1), calc(var(--fx-h) * .5), 0) rotate(calc(var(--r) * .5)); }
        75%  { transform: translate3d(var(--sway), calc(var(--fx-h) * .75), 0) rotate(calc(var(--r) * .75)); }
        100% { transform: translate3d(0, calc(var(--fx-h) + 48px), 0) rotate(var(--r)); }
    }

    @keyframes fx-rise {
        0%   { transform: translate3d(0, 0, 0); opacity: 0; }
        15%  { opacity: 1; }
        50%  { transform: translate3d(var(--sway), calc(var(--fx-h) * -.5), 0); }
        85%  { opacity: .9; }
        100% { transform: translate3d(calc(var(--sway) * -1), calc(var(--fx-h) * -1 - 20px), 0); opacity: 0; }
    }

    @keyframes fx-twinkle {
        0%, 100% { transform: scale(.55) rotate(0deg); opacity: .15; }
        50%      { transform: scale(1.15) rotate(20deg); opacity: 1; }
    }

    @keyframes fx-spark {
        0%   { transform: rotate(var(--a)) translateX(0) scale(1.2); opacity: 0; }
        4%   { opacity: 1; }
        55%  { opacity: 1; }
        80%  { transform: rotate(var(--a)) translateX(var(--r)) scale(.5); opacity: 0; }
        100% { transform: rotate(var(--a)) translateX(var(--r)) scale(.5); opacity: 0; }
    }

    @keyframes fx-shimmer {
        from { background-position: 100% 0; }
        to   { background-position: -160% 0; }
    }

    @keyframes fx-wiggle {
        0%, 100% { transform: rotate(0deg) scale(1); }
        20%      { transform: rotate(-12deg) scale(1.12); }
        40%      { transform: rotate(10deg) scale(1.12); }
        60%      { transform: rotate(0deg) scale(1); }
    }

    /* ---------- Confetti burst (window.gfCelebrate) ---------- */

    .fx-confetti {
        position: fixed;
        inset: 0;
        z-index: 10000;
        overflow: hidden;
        pointer-events: none;
    }

    .fx-confetti span {
        position: absolute;
        left: 50%;
        top: 55%;
        width: var(--s);
        height: calc(var(--s) * .55);
        background: var(--c);
        border-radius: 2px;
        animation: fx-confetti var(--d) linear var(--delay) both;
    }

    .fx-confetti span:nth-child(3n) {
        height: var(--s);
        border-radius: 50%;
    }

    @keyframes fx-confetti {
        0%   { transform: translate3d(0, 0, 0) rotate(0deg); opacity: 1; animation-timing-function: cubic-bezier(.15, .75, .35, 1); }
        35%  { transform: translate3d(var(--dx), var(--dy), 0) rotate(calc(var(--r) * .4)); opacity: 1; animation-timing-function: cubic-bezier(.5, 0, .9, .55); }
        100% { transform: translate3d(calc(var(--dx) * 1.3), 75vh, 0) rotate(var(--r)); opacity: .85; }
    }

    @media (prefers-reduced-motion: reduce) {
        .festive-fx,
        .fx-confetti {
            display: none;
        }

        [data-festive] .k-chip.k-festive,
        [data-festive] .k-chip.k-festive > span,
        [data-festive] .gf-festive-banner > span[aria-hidden],
        .festive-flag.is-waving .festive-flag-cloth span {
            animation: none;
        }
    }
</style>
@if ($fx)
<script>
    (function () {
        var fx = @json($fx);
        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        function rand(min, max) { return min + Math.random() * (max - min); }
        function pick(list) { return list[Math.floor(Math.random() * list.length)]; }

        function make(className, vars, text) {
            var node = document.createElement('span');
            node.className = className;
            for (var key in vars) node.style.setProperty('--' + key, vars[key]);
            if (text) node.textContent = text;
            return node;
        }

        function burst(layer, vars) {
            var node = make('fx fx-burst', { x: rand(12, 88) + '%', y: rand(18, 62) + '%' });
            var sparks = 16;
            for (var i = 0; i < sparks; i++) {
                node.appendChild(make('fx-spark', {
                    a: (i * 360 / sparks) + 'deg', r: vars.s, c: i % 4 === 0 ? '#ffffff' : vars.c, d: vars.d, delay: vars.delay
                }));
            }
            // Each time it bursts again, move it and change its colour.
            node.firstChild.addEventListener('animationiteration', function () {
                node.style.setProperty('--x', rand(12, 88) + '%');
                node.style.setProperty('--y', rand(18, 62) + '%');
                var colour = pick(vars.colours);
                for (var j = 0; j < node.children.length; j++) {
                    if (j % 4) node.children[j].style.setProperty('--c', colour);
                }
            });
            layer.appendChild(node);
        }

        // Fill a header band (or the admin greeting strip) with moving decorations.
        function decorate(host, scale) {
            var layer = document.createElement('div');
            layer.className = 'festive-fx';
            layer.setAttribute('aria-hidden', 'true');
            host.insertBefore(layer, host.firstChild);

            function measure() { layer.style.setProperty('--fx-h', host.offsetHeight + 'px'); }
            measure();
            window.addEventListener('resize', measure);

            fx.layers.forEach(function (group) {
                if (group.motion === 'fireworks' && scale < .5) return; // too small a space

                var count = Math.max(1, Math.round(group.count * scale));

                for (var i = 0; i < count; i++) {
                    var duration = rand(group.speed[0], group.speed[1]);
                    var size = rand(group.size[0], group.size[1]);
                    var glyph = group.glyphs.length ? pick(group.glyphs) : '';
                    var image = group.images && group.images.length ? pick(group.images) : '';
                    var vars = {
                        x: rand(0, 100) + '%',
                        s: size + 'px',
                        c: pick(group.colors),
                        d: duration + 's',
                        // Negative delay: already mid-way when the page opens, not all at the top.
                        delay: (group.motion === 'fireworks' ? -(i * duration / count) : -rand(0, duration)) + 's'
                    };

                    if (group.motion === 'fall') {
                        vars.sway = rand(-34, 34) + 'px';
                        vars.r = (glyph || image ? rand(-90, 90) : rand(-540, 540)) + 'deg';
                        if (image) {
                            vars.img = 'url("' + image + '")';
                            layer.appendChild(make('fx fx-fall fx-img', vars));
                        } else {
                            layer.appendChild(make('fx fx-fall' + (glyph ? '' : ' fx-piece'), vars, glyph));
                        }
                    } else if (group.motion === 'rise') {
                        vars.sway = rand(-28, 28) + 'px';
                        layer.appendChild(make('fx fx-rise', vars));
                    } else if (group.motion === 'twinkle') {
                        vars.y = rand(6, 94) + '%';
                        layer.appendChild(make('fx fx-twinkle', vars, glyph));
                    } else if (group.motion === 'fireworks') {
                        vars.s = (size * Math.min(1, scale + .2)) + 'px';
                        vars.colours = group.colors;
                        burst(layer, vars);
                    }
                }
            });
        }

        // Confetti burst over the whole screen: someone recognised, signed in, theme saved.
        window.gfCelebrate = function () {
            if (reduce || !document.body) return;

            var layer = document.createElement('div');
            layer.className = 'fx-confetti';
            layer.setAttribute('aria-hidden', 'true');

            for (var i = 0; i < 120; i++) {
                layer.appendChild(make('', {
                    c: pick(fx.confetti),
                    s: rand(7, 13) + 'px',
                    dx: rand(-48, 48) + 'vw',
                    dy: rand(-58, -18) + 'vh',
                    r: rand(-900, 900) + 'deg',
                    d: rand(2.6, 4) + 's',
                    delay: rand(0, .2) + 's'
                }));
            }

            document.body.appendChild(layer);
            setTimeout(function () { layer.remove(); }, 4600);
        };

        document.addEventListener('DOMContentLoaded', function () {
            if (reduce) return;

            var hero = document.querySelector('.k-hero:not(.is-emergency)');
            if (hero) decorate(hero, hero.classList.contains('is-welcome') ? 1 : .55);

            var banner = document.querySelector('.gf-festive-banner');
            if (banner) decorate(banner, .3);

            // Pages mark a success message worth celebrating with data-celebrate.
            if (document.querySelector('[data-celebrate]')) setTimeout(window.gfCelebrate, 250);
        });
    })();
</script>
@endif
@endif
