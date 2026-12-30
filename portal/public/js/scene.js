/* المشهد الحي في شاشة الدخول وفي بطاقة الترحيب: ضوء يخرج من الحاسب في الصورة، ونقاط هادئة في السماء. الرسم والحركة في scene-core.js. */
(function () {
    'use strict';

    var kit = window.Scene;
    if (!kit) { return; }

    /* مواضع كل صورة نسبة إلى عرضها وارتفاعها، والشخص يمينها. تُعدَّل هنا وحدها إن تغيرت الصورة.
       ratio: العرض على الارتفاع، وصورة بنسبة غيرها لا يُرسم عليها شيء حتى تُضبط مواضعها.
       laptop: شاشة الحاسب، ويُختار أول موضع ظاهر. tower: طرفا البرج. face: أول الرأس. sky: أسفل السماء.
       curves وdots: أبعد ما يصل إليه كل منهما في شاشة الدخول الواسعة. top: أعلى البرج، للجوال. */
    var PHOTOS = {
        'login-f': { ratio: 1.5, laptop: [[0.295, 0.76], [0.262, 0.67], [0.322, 0.85], [0.336, 0.875]], tower: [0.42, 0.495], top: 0.26, face: 0.628, curves: 0.41, dots: 0.415, sky: 0.6 },
        'login-m': { ratio: 16 / 9, laptop: [[0.385, 0.74], [0.41, 0.84], [0.424, 0.86]], tower: [0.498, 0.558], top: 0.25, face: 0.67, curves: 0.485, dots: 0.47, sky: 0.58 },
        'welcome-f': { ratio: 2016 / 464, laptop: [[0.748, 0.78], [0.758, 0.87]], tower: [0.286, 0.365], face: 0.867, sky: 0.61 },
        'welcome-m': { ratio: 2016 / 464, laptop: [[0.746, 0.755], [0.757, 0.855]], tower: [0.793, 0.818], face: 0.863, sky: 0.59 }
    };
    /* الصورة الطولية للجوال 896 في 1536: صورة الدخول نفسها بعد تصغيرها ونقلها، بالبكسل. تُعدَّل هنا إن تغير مكانها. */
    var TALL = {
        'login-f': { scale: 0.74, left: -241, top: 0 },
        'login-m': { scale: 0.8125, left: -352, top: 0 }
    };
    var SIGN_IN = { line: 0.46, lift: 0, power: 1, pace: 0.42, first: 0.5, every: 5, most: 12, drift: 24, reach: 230, gap: 0 };
    /* صفحة عمل تُفتح طول اليوم: ضوء بطاقتها أهدأ قليلًا، وثلاثون لقطة في الثانية تكفي. */
    var WELCOME = { line: 0.4, lift: 0.4, power: 0.8, pace: 0.36, first: 0.8, every: 5, most: 8, drift: 14, reach: 150, gap: 28 };
    var HALOS = window.SceneHalo || {};
    /* pace: دورة كاملة للضوء حول الشخص كل ست ثوان. */
    var SIGN_IN_HALO = { line: 0.9, width: 1.3, dot: 2.1, glow: 0.3, power: 1, pace: 0.2, pulses: 3, reach: 0.85 };
    var WELCOME_HALO = { line: 0.8, width: 1, dot: 1.3, glow: 0.32, power: 0.9, pace: 0.2, pulses: 3, reach: 0.95 };
    var clamp = kit.clamp;
    var tint = kit.tint;

    function nothing() {
        return { homes: [], link: 1, curves: [], clear: function () { return 0; } };
    }

    function near(ratio, wanted) { return Math.abs(ratio / wanted - 1) < 0.03; }

    /* المواضع تتبع الملف المعروض فعلًا: الواسع كما هي، والطولي بعد نقلها إلى مكانها فيه. */
    function planFor(stage, name, plan) {
        var spots = PHOTOS[name];
        var tall = TALL[name];
        // بلا صورة ظاهرة يُرسم على التدرج وحده.
        if (stage.bare) { return plan(stage, null); }
        var ratio = stage.photo.naturalWidth / stage.photo.naturalHeight;
        if (near(ratio, spots.ratio)) { return plan(stage, spots, HALOS[name]); }
        if (!tall || !near(ratio, 896 / 1536)) { return nothing(); }

        return plan(Object.assign({}, stage, {
            at: function (u, v) { return stage.at((u * 1536 * tall.scale + tall.left) / 896, (v * 1536 / spots.ratio * tall.scale + tall.top) / 1536); }
        }), spots, HALOS[name]);
    }

    function haloOf(stage, data, look, text) {
        return data && kit.halo ? kit.halo(stage, data, look, text) : null;
    }

    function inside(box, x, y, gap) {
        return x > box.left - gap && x < box.right + gap && y > box.top - gap && y < box.bottom + gap;
    }

    /* شاشة الدخول: منحنى من الحاسب إلى حافة البطاقة، ويخفت قبلها فلا يظهر طرفه. */
    function toCard(stage, from, card, reach) {
        return [0, 1, 2, 3, 4, 5, 6].map(function (i) {
            var k = i / 6;
            var end = { x: card.right + 6, y: card.top + (card.bottom - card.top) * (0.13 + 0.7 * k) };
            var start = { x: from.x + (k - 0.5) * 10, y: from.y + (k - 0.5) * 34 };
            var base = Math.max(card.right, start.x);
            var out = base + (reach - base) * (1.28 - 0.8 * k);

            return {
                points: kit.bezier(start, { x: out, y: start.y - (start.y - end.y) * 0.22 }, { x: out, y: end.y }, end),
                stroke: kit.ribbon(stage.ink, start, end, [[0, tint.sky, 0], [0.18, tint.sky, 1], [0.6, tint.lilac, 1], [0.8, tint.purple, 1], [1, tint.purple, 0]]),
                end: { x: card.right, y: end.y }
            };
        });
    }

    function signInCurves(stage, spots, card) {
        var from = spots.laptop.map(function (spot) { return stage.at(spot[0], spot[1]); })
            .find(function (spot) { return spot.x > 0 && spot.y < stage.height - 24 && !inside(card, spot.x, spot.y, 16); });
        var reach = stage.at(spots.curves, 0).x;

        // لا منحنيات إن غطت البطاقة الحاسب أو ضاق المكان بجانبها.
        return !from || reach - Math.max(card.right, from.x) < 28 ? [] : toCard(stage, from, card, reach);
    }

    /* على الجوال الحاسب خارج الصورة، فالمشهد نقاط قليلة في السماء بجانب الهالة، ولا نقطة على البرج. */
    function phonePlan(stage, spots, card) {
        var left = stage.at(spots.tower[0], spots.top);
        var face = stage.at(spots.face, 0).x;
        var tower = { left: left.x, right: stage.at(spots.tower[1], 0).x, top: left.y, bottom: stage.height };
        var area = { left: 8, right: Math.max(8, face - 12), top: 12, bottom: Math.min(card.top, stage.at(0, spots.sky).y) };
        var room = Math.max(0, area.right - area.left) * Math.max(0, area.bottom - area.top);

        return {
            homes: kit.scatter(area, Math.min(16, Math.round(room / 4500)), function (x, y) { return inside(tower, x, y, 8); }),
            link: 110,
            curves: [],
            clear: function (x) { return clamp((face - x) / 30); }
        };
    }

    function signInPlan(stage, spots, card) {
        var edge = spots ? stage.at(spots.dots, 0).x : stage.width;
        var area = { left: 0, right: Math.min(stage.width, edge), top: 0, bottom: spots ? stage.at(0, spots.sky).y : stage.height };
        var room = area.right * area.bottom - (card.right - card.left) * Math.max(0, Math.min(area.bottom, card.bottom) - card.top);
        var count = spots ? Math.min(45, Math.round(room / 5500)) : 20;

        if (spots && stage.width <= 820) { return phonePlan(stage, spots, card); }

        return {
            homes: kit.scatter(area, count, function (x, y) { return inside(card, x, y, 12); }),
            link: Math.max(90, Math.min(165, Math.sqrt(room / count) * 1.4)),
            curves: spots ? signInCurves(stage, spots, card) : [],
            clear: function (x) { return spots ? clamp((edge - x) / (stage.width * 0.1)) : 1; }
        };
    }

    function signIn(host, card) {
        var canvas = host.querySelector('canvas');
        var scene = kit.create({
            host: host, canvas: canvas, photo: host.querySelector('img'),
            area: document.documentElement, sizes: [host, card], look: SIGN_IN,
            plan: function (stage) {
                var box = stage.box(card);
                var bend = function () { return []; };
                var made = planFor(stage, canvas.dataset.scene, function (view, spots, lines) {
                    if (spots && stage.width > 820) { bend = signInCurves.bind(null, view, spots); }

                    return Object.assign(signInPlan(view, spots, box), { halo: haloOf(view, lines, SIGN_IN_HALO, 0) });
                });

                return Object.assign(made, {
                    free: box,
                    moved: function () { var now = stage.box(card); return { free: now, curves: bend(now) }; }
                });
            }
        });

        // حرف واحد يرسل نبضة واحدة. لا تُقرأ قيمة الحقل.
        document.addEventListener('input', function (event) { if (!/^delete/.test(event.inputType || '')) { scene.nudge(); } });
        document.addEventListener('submit', function (event) { if (!event.defaultPrevented) { scene.brighten(); } });
        // البطاقة تكبر عند ظهورها وتتحرك مع التمرير، والمنحنيات تتبعها.
        card.addEventListener('animationend', function (event) { if (event.target === card) { scene.layout(); } });
        window.addEventListener('scroll', scene.shift, { passive: true });
        if (document.querySelector('.alert-success')) { setTimeout(function () { scene.brighten(); }, 900); }
    }

    /* بطاقة الترحيب: 1 في السماء، وصفر قبل النص وقبل الوجه، وخافت خلف البرج كأن الضوء يمر وراءه. */
    function welcomeVeil(text, face, tower) {
        var soft = Math.min(150, (face - text) * 0.3);

        return function (x) {
            var gap = tower ? Math.max(tower[0] - x, x - tower[1]) : 99;

            return clamp((x - text) / soft) * clamp((face - x) / 36) * (0.14 + 0.86 * clamp((gap + 4) / 18));
        };
    }

    function towardText(stage, from, text, veil) {
        var far = from.x - text;

        return [0, 1, 2, 3, 4].map(function (i) {
            var end = { x: text, y: stage.height * (0.1 + 0.15 * i) };
            var start = { x: from.x + (i - 2) * 3, y: from.y + (i - 2) * 7 };
            var stops = [];
            for (var s = 0; s <= 1.001; s += 0.04) {
                stops.push([Math.min(1, s), s < 0.45 ? tint.sky : tint.lilac, clamp(s * 12) * (1 - 0.35 * s) * veil(start.x - far * s)]);
            }

            return {
                points: kit.bezier(start, { x: from.x - far * 0.3, y: start.y - stage.height * (0.62 - 0.1 * i) }, { x: text + far * 0.42, y: end.y + stage.height * 0.16 }, end),
                stroke: kit.ribbon(stage.ink, { x: start.x, y: 0 }, { x: end.x, y: 0 }, stops),
                shown: function (point) { return veil(point.x); }
            };
        });
    }

    /* على الجوال النص فوق الحاسب، فيخرج الضوء من تحته ثم يصعد قصيرًا بين النص والوجه. */
    function upward(stage, from, text, face) {
        return [0, 1, 2].map(function (i) {
            var end = { x: text + (face - text) * (0.3 + 0.17 * i), y: stage.height * 0.08 };
            var start = { x: from.x + i * 3, y: from.y + 8 + i * 4 };
            var tall = start.y - end.y;
            var turn = Math.max(start.x, text + 16) + i * 7;

            return {
                points: kit.bezier(start, { x: turn, y: start.y - tall * 0.06 }, { x: turn, y: end.y + tall * 0.5 }, end),
                stroke: kit.ribbon(stage.ink, start, end, [[0, tint.sky, 0], [0.12, tint.sky, 1], [0.5, tint.lilac, 0.7], [1, tint.lilac, 0]]),
                shown: function (point) { return clamp((point.y - end.y) / tall * 1.6); }
            };
        });
    }

    function welcomeCurves(stage, spots, text, veil) {
        var face = stage.at(spots.face, 0).x;
        var from = spots.laptop.map(function (spot) { return stage.at(spot[0], spot[1]); })
            .find(function (spot) { return spot.y < stage.height && spot.x < face; });
        if (!from || face - text < 56) { return []; }

        return from.x - text > 170 ? towardText(stage, from, text, veil) : upward(stage, from, text, face);
    }

    function welcomePlan(stage, spots, text) {
        var face = spots ? stage.at(spots.face, 0).x : 0;
        var area = { left: text + 8, right: Math.min(face - 10, stage.width), top: 8, bottom: spots ? Math.min(stage.height, stage.at(0, spots.sky).y) : 0 };
        var room = Math.max(0, area.right - area.left) * Math.max(0, area.bottom - area.top);
        if (!spots || room < 2500) { return nothing(); }
        var tower = spots.tower && spots.tower.map(function (u) { return stage.at(u, 0).x; });
        var veil = welcomeVeil(text, face, tower);
        var count = Math.max(5, Math.min(18, Math.round(room / 4200)));

        return {
            homes: kit.scatter(area, count, function (x) { return tower && x > tower[0] - 6 && x < tower[1] + 6; }),
            link: Math.max(60, Math.min(130, Math.sqrt(room / count) * 1.5)),
            curves: welcomeCurves(stage, spots, text, veil),
            clear: veil
        };
    }

    /* آخر ما تصل إليه الكلمات نفسها، لا مساحة عناصرها. */
    function textEnd(stage, parts) {
        var end = 0;
        parts.forEach(function (part) {
            var words = document.createTreeWalker(part, NodeFilter.SHOW_TEXT);
            while (words.nextNode()) {
                var range = document.createRange();
                range.selectNodeContents(words.currentNode);
                if (words.currentNode.data.trim()) { end = Math.max(end, stage.box(range).right); }
            }
        });

        return end;
    }

    function welcome(host, canvas) {
        var parts = Array.from(host.querySelectorAll('h2, p'));
        var scene = kit.create({
            host: host, canvas: canvas, photo: host.querySelector('img'),
            area: host, sizes: [host], look: WELCOME,
            plan: function (stage) {
                return planFor(stage, canvas.dataset.scene, function (view, spots, lines) {
                    var text = textEnd(stage, parts) + 14;

                    return Object.assign(welcomePlan(view, spots, text), { halo: haloOf(view, lines, WELCOME_HALO, text) });
                });
            }
        });
        // عرض النص يتغير حين يصل خط الهوية.
        document.fonts.ready.then(scene.layout);
    }

    var picture = document.querySelector('.picture');
    var card = document.querySelector('.card');
    var hero = document.querySelector('.hero canvas');
    if (picture && card) { signIn(picture, card); }
    if (hero) { welcome(hero.closest('.hero'), hero); }
})();
