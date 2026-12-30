/* محرّك المشهد الحي: نقاط هادئة ومنحنيات ضوء على لوحة رسم. زينة فقط، والصفحات تعمل بلا هذا الملف. أماكنه وإعداداته في scene.js. */
(function () {
    'use strict';

    var TAU = Math.PI * 2;
    var STEPS = 80;
    var TAIL = 22;
    var LILAC = '183,156,240';
    var PURPLE = '129,79,195';
    var SKY = '82,189,249';
    var WHITE = '255,255,255';
    var calm = window.matchMedia('(prefers-reduced-motion: reduce)');
    var glows = {};

    function clamp(value) { return Math.max(0, Math.min(1, value)); }

    /* تحوّل موضعًا في الصورة إلى موضعه على الشاشة مهما قُصّت الصورة. */
    function mapPhoto(photo, width, height) {
        var scale = Math.max(width / photo.naturalWidth, height / photo.naturalHeight);
        var place = getComputedStyle(photo).objectPosition.split(' ').map(parseFloat);
        var wide = photo.naturalWidth * scale;
        var tall = photo.naturalHeight * scale;

        return function (u, v) {
            return { x: (width - wide) * place[0] / 100 + u * wide, y: (height - tall) * place[1] / 100 + v * tall };
        };
    }

    /* توزيع منتظم بلا تكتل، وثابت لا يتغير مع كل فتح. */
    function scatter(area, count, blocked) {
        var list = [];
        for (var i = 1; list.length < count && i < 400; i += 1) {
            var x = area.left + (i * 0.7548776662) % 1 * (area.right - area.left);
            var y = area.top + (i * 0.569840291) % 1 * (area.bottom - area.top);
            if (!blocked(x, y)) { list.push({ x: x, y: y }); }
        }

        return list;
    }

    function bezier(a, b, c, d) {
        var points = [];
        for (var i = 0; i <= STEPS; i += 1) {
            var t = i / STEPS;
            var s = 1 - t;
            points.push({
                x: s * s * s * a.x + 3 * s * s * t * b.x + 3 * s * t * t * c.x + t * t * t * d.x,
                y: s * s * s * a.y + 3 * s * s * t * b.y + 3 * s * t * t * c.y + t * t * t * d.y
            });
        }

        return points;
    }

    function soft(tint) {
        if (glows[tint]) { return glows[tint]; }
        var image = glows[tint] = document.createElement('canvas');
        image.width = image.height = 64;
        var brush = image.getContext('2d');
        var fade = brush.createRadialGradient(32, 32, 0, 32, 32, 32);
        fade.addColorStop(0, 'rgba(' + tint + ',1)');
        fade.addColorStop(0.25, 'rgba(' + tint + ',.45)');
        fade.addColorStop(1, 'rgba(' + tint + ',0)');
        brush.fillStyle = fade;
        brush.fillRect(0, 0, 64, 64);

        return image;
    }

    /* place: العنصر واللوحة والصورة، ودالة plan التي ترسم خريطة المكان، وإعدادات الهدوء في look. */
    function Scene(place) {
        this.place = place;
        this.look = place.look;
        this.ink = place.canvas.getContext('2d');
        this.pointer = { x: 0, y: 0, power: 0, wanted: 0, hold: 0 };
        this.dots = [];
        this.curves = [];
        this.pulses = [];
        this.halo = null;
        this.clock = this.intro = this.boost = this.turn = this.last = this.frame = 0;
        this.seen = true;
        this.empty = this.stale = false;
        this.tick = this.tick.bind(this);
        this.sync = this.sync.bind(this);
        this.layout = this.layout.bind(this);
        this.shift = this.shift.bind(this);
        this.settle = this.settle.bind(this);
    }

    /* القياس كله بإحداثيات الصورة قبل عكسها، فالشخص يمينًا دائمًا. */
    Scene.prototype.flip = function (x) {
        var box = this.place.host.getBoundingClientRect();

        return document.documentElement.dir === 'rtl' ? box.right - x : x - box.left;
    };

    Scene.prototype.measure = function () {
        var photo = this.place.photo;
        var box = this.place.host.getBoundingClientRect();
        var bare = !photo.naturalWidth || getComputedStyle(photo).display === 'none';

        return {
            width: box.width, height: box.height, bare: bare, photo: photo,
            ink: this.ink, at: bare ? null : mapPhoto(photo, box.width, box.height), box: this.box.bind(this)
        };
    };

    /* حدود عنصر أو نص بإحداثيات المشهد. */
    Scene.prototype.box = function (part) {
        var rect = part.getBoundingClientRect();
        var top = this.place.host.getBoundingClientRect().top;
        var sides = [this.flip(rect.left), this.flip(rect.right)];

        return {
            left: Math.min(sides[0], sides[1]), right: Math.max(sides[0], sides[1]), top: rect.top - top, bottom: rect.bottom - top,
            round: part.nodeType ? parseFloat(window.getComputedStyle(part).borderTopLeftRadius) || 0 : 0
        };
    };

    Scene.prototype.fit = function () {
        var canvas = this.place.canvas;
        var ratio = Math.min(2, window.devicePixelRatio || 1);
        var wide = Math.round(this.stage.width * ratio);
        var tall = Math.round(this.stage.height * ratio);
        if (canvas.width !== wide || canvas.height !== tall) {
            canvas.width = wide;
            canvas.height = tall;
        }
        this.ink.setTransform(ratio, 0, 0, ratio, 0, 0);
    };

    Scene.prototype.layout = function () {
        this.stage = this.measure();
        this.fit();
        var plan = this.place.plan(this.stage);
        var old = this.dots;
        this.link = plan.link;
        this.clear = plan.clear;
        if (plan.halo && this.halo) { plan.halo.resume(this.halo); }
        this.halo = plan.halo || null;
        this.free = plan.free || null;
        this.moved = plan.moved || null;
        this.dots = plan.homes.map(function (home, i) {
            var from = old[i] || home;

            return {
                home: home, x: from.x, y: from.y, near: 0, size: 1.1 + (i * 0.618) % 1 * 1.3,
                phase: i * 2.4, speed: 0.16 + (i * 0.37) % 1 * 0.18, tint: [LILAC, WHITE, SKY][i % 3]
            };
        });
        this.wire(plan.curves);
        this.paint();
        // الجوال يكفيه نصف اللقطات فلا تُستهلك بطاريته، والشاشة السريعة لا تُرسم فيها كل لقطة.
        this.gap = this.look.gap || (this.stage.width <= 820 ? 28 : 12);
        // شاشة ضيقة بلا مكان للمشهد: لا حركة.
        var empty = !plan.homes.length && !plan.curves.length && !plan.halo;
        if (empty !== this.empty) { this.empty = empty; this.sync(); }
    };

    /* المنحنيات الجديدة ترث ضوء السابقة وانتظارها ما دام عددها واحدًا. */
    Scene.prototype.wire = function (curves) {
        var old = curves.length === this.curves.length ? this.curves : [];
        if (!old.length) { this.pulses = []; }
        this.curves = curves.map(function (one, i) {
            // المنحنيات الفردية ثم الزوجية، فتخرج من الحاسب موجة ضوء كل نصف مدة.
            var wait = this.look.first + i % 2 * this.look.every / 2 + i * 0.1;

            return Object.assign({ flash: old[i] ? old[i].flash : 0, wait: old[i] ? old[i].wait : wait }, one);
        }, this);
    };

    /* التمرير يحرك البطاقة وحدها، فيُسجَّل هنا ويُعالَج مرة واحدة في اللقطة التالية. */
    Scene.prototype.shift = function () {
        if (this.stale) { return; }
        this.stale = true;
        if (!this.frame) { requestAnimationFrame(this.settle); }
    };

    Scene.prototype.settle = function () {
        if (!this.stale) { return; }
        this.stale = false;
        if (!this.moved) { return; }
        var now = this.moved();
        this.free = now.free;
        this.wire(now.curves);
        if (!this.frame) { this.paint(); }
    };

    Scene.prototype.glow = function (point, size, tint, alpha) {
        this.ink.globalAlpha = clamp(alpha) * this.intro;
        this.ink.drawImage(soft(tint), point.x - size, point.y - size, size * 2, size * 2);
    };

    Scene.prototype.line = function (a, b, alpha) {
        if (alpha < 0.01) { return; }
        this.ink.globalAlpha = clamp(alpha) * this.intro;
        this.ink.beginPath();
        this.ink.moveTo(a.x, a.y);
        this.ink.lineTo(b.x, b.y);
        this.ink.stroke();
    };

    Scene.prototype.paintLinks = function () {
        var dots = this.dots;
        this.ink.lineWidth = 1;
        this.ink.strokeStyle = 'rgb(' + LILAC + ')';
        dots.forEach(function (one, i) {
            for (var j = i + 1; j < dots.length; j += 1) {
                var two = dots[j];
                var close = 1 - Math.hypot(one.x - two.x, one.y - two.y) / this.link;
                if (close > 0) { this.line(one, two, close * (0.3 + 0.4 * Math.max(one.near, two.near)) * Math.min(one.shown, two.shown)); }
            }
        }, this);
        this.ink.strokeStyle = 'rgb(' + SKY + ')';
        dots.forEach(function (dot) {
            this.line(dot, this.pointer, dot.near * 0.7 * Math.min(dot.shown, this.clear(this.pointer.x)));
        }, this);
    };

    Scene.prototype.paintDots = function () {
        this.dots.forEach(function (dot) { dot.shown = this.clear(dot.x); }, this);
        this.paintLinks();
        this.dots.forEach(function (dot) {
            var alpha = (0.5 + 0.5 * Math.max(dot.near, this.boost * 0.7)) * dot.shown;
            this.glow(dot, dot.size * (4 + 5 * dot.near), dot.tint, alpha * 0.45);
            this.ink.globalAlpha = alpha * this.intro;
            this.ink.fillStyle = 'rgb(' + dot.tint + ')';
            this.ink.beginPath();
            this.ink.arc(dot.x, dot.y, dot.size * (1 + 0.35 * dot.near), 0, TAU);
            this.ink.fill();
        }, this);
    };

    Scene.prototype.paintCurves = function () {
        var ink = this.ink;
        var lift = Math.max(this.boost, this.pointer.power * this.look.lift);
        this.curves.forEach(function (one) {
            ink.strokeStyle = one.stroke;
            ink.beginPath();
            one.points.forEach(function (point) { ink.lineTo(point.x, point.y); });
            // هالة عريضة خافتة تحت الخط الرفيع.
            ink.globalAlpha = (0.05 + 0.12 * lift) * this.intro;
            ink.lineWidth = 6;
            ink.stroke();
            ink.globalAlpha = (this.look.line + 0.5 * lift) * this.intro;
            ink.lineWidth = 1.1;
            ink.stroke();
            if (one.end && one.flash > 0.02) { this.glow(one.end, 26, LILAC, one.flash * 0.6); }
        }, this);
    };

    /* ضوء يجري وخلفه ذيل يخفت. points من رأسه إلى آخر ذيله، وضربتان فقط مهما طال. */
    Scene.prototype.comet = function (points, width, power) {
        var ink = this.ink;
        var head = points[0];
        if (power < 0.01) { return; }
        var far = points.reduce(function (most, point) { return Math.max(most, Math.hypot(point.x - head.x, point.y - head.y)); }, 1);
        ink.beginPath();
        points.forEach(function (point) { ink.lineTo(point.x, point.y); });
        ink.lineCap = 'round';
        [[SKY, width * 4.5, 0.34], [WHITE, width, 1]].forEach(function (one) {
            var fade = ink.createRadialGradient(head.x, head.y, 0, head.x, head.y, far);
            fade.addColorStop(0, 'rgba(' + one[0] + ',1)');
            fade.addColorStop(0.45, 'rgba(' + one[0] + ',.5)');
            fade.addColorStop(1, 'rgba(' + one[0] + ',0)');
            ink.strokeStyle = fade;
            ink.lineWidth = one[1];
            ink.globalAlpha = clamp(power) * one[2] * this.intro;
            ink.stroke();
        }, this);
        this.glow(head, width * 8, SKY, power * 0.8);
        this.glow(head, width * 2.6, WHITE, power);
    };

    Scene.prototype.paintPulse = function (pulse) {
        var curve = this.curves[pulse.curve];
        // تبدأ ببطء وتصل ببطء.
        var at = Math.min(STEPS, Math.floor(pulse.at * pulse.at * (3 - 2 * pulse.at) * STEPS));
        var strength = Math.min(1, pulse.at * 6) * pulse.power * (curve.shown ? curve.shown(curve.points[at]) : 1);
        this.comet(curve.points.slice(Math.max(0, at - TAIL), at + 1).reverse(), 2, strength);
    };

    /* البطاقة زجاجية، فلا يُرسم شيء خلفها حتى لا يظهر الضوء تحت النص. والمساحة بمقاسها تمامًا، فتبدو الخطوط مارة من ورائها. */
    Scene.prototype.clean = function (box) {
        var ink = this.ink;
        ink.globalCompositeOperation = 'destination-out';
        ink.globalAlpha = 1;
        ink.fillStyle = 'rgb(0,0,0)';
        ink.beginPath();
        // المتصفحات القديمة لا تعرف المستطيل المستدير.
        ink[ink.roundRect ? 'roundRect' : 'rect'](box.left, box.top, box.right - box.left, box.bottom - box.top, box.round);
        ink.fill();
        ink.globalCompositeOperation = 'source-over';
    };

    Scene.prototype.paint = function () {
        // من طلب تقليل الحركة يرى الصورة كاملة من أولها، ولغيره تظهر بالتدريج.
        if (calm.matches) { this.intro = 1; }
        this.ink.clearRect(0, 0, this.stage.width, this.stage.height);
        this.ink.lineCap = 'round';
        if (this.halo) { this.halo.paint(this); }
        this.paintDots();
        this.paintCurves();
        this.pulses.forEach(this.paintPulse, this);
        if (this.halo) { this.halo.erase(this.ink); }
        if (this.free) { this.clean(this.free); }
        this.ink.globalAlpha = 1;
    };

    Scene.prototype.moveDot = function (dot, step) {
        var pointer = this.pointer;
        var x = dot.home.x + Math.cos(this.clock * dot.speed + dot.phase) * this.look.drift;
        var y = dot.home.y + Math.sin(this.clock * dot.speed * 0.8 + dot.phase * 1.7) * this.look.drift * 0.8;
        var near = pointer.power * clamp(1 - Math.hypot(x - pointer.x, y - pointer.y) / this.look.reach);
        dot.near += (near - dot.near) * Math.min(1, step * 6);
        dot.x += (x + (pointer.x - x) * near * 0.3 - dot.x) * Math.min(1, step * 3);
        dot.y += (y + (pointer.y - y) * near * 0.3 - dot.y) * Math.min(1, step * 3);
    };

    Scene.prototype.send = function (index, power) {
        if (this.pulses.length < this.look.most) { this.pulses.push({ curve: index, at: 0, power: power }); }
    };

    Scene.prototype.advance = function (step) {
        var pointer = this.pointer;
        this.clock += step;
        this.intro = Math.min(1, this.intro + step / 1.4);
        this.boost = Math.max(0, this.boost - step / 1.8);
        if (pointer.hold > 0) {
            pointer.hold -= step;
            if (pointer.hold <= 0) { pointer.wanted = 0; }
        }
        pointer.power += (pointer.wanted - pointer.power) * Math.min(1, step * 5);
        this.dots.forEach(function (dot) { this.moveDot(dot, step); }, this);
        if (this.halo) { this.halo.move(step, pointer); }
        this.curves.forEach(function (one, i) {
            one.flash = Math.max(0, one.flash - step * 1.6);
            one.wait -= step;
            if (one.wait > 0) { return; }
            one.wait = this.look.every;
            this.send(i, this.look.power);
        }, this);
        this.pulses = this.pulses.filter(function (pulse) {
            pulse.at += step * (pulse.power > 0.8 ? 0.62 : this.look.pace);
            if (pulse.at >= 1) { this.curves[pulse.curve].flash = pulse.power; }

            return pulse.at < 1;
        }, this);
    };

    Scene.prototype.tick = function (now) {
        this.frame = requestAnimationFrame(this.tick);
        if (now - this.last < this.gap) { return; }
        this.settle();
        this.advance(Math.min(0.05, Math.max(0, now - this.last) / 1000));
        this.last = now;
        this.paint();
    };

    /* الحركة تعمل والمشهد ظاهر وحده، ولا تعمل لمن طلب تقليلها. */
    Scene.prototype.sync = function () {
        cancelAnimationFrame(this.frame);
        this.frame = 0;
        if (calm.matches) {
            this.pulses = [];
            this.boost = this.pointer.power = 0;
            this.dots.forEach(function (dot) { dot.near = 0; });
            if (this.halo) { this.halo.move(0, this.pointer); }
            this.paint();
        } else if (!document.hidden && this.seen && !this.empty) {
            this.last = performance.now();
            this.frame = requestAnimationFrame(this.tick);
        }
    };

    Scene.prototype.brighten = function () {
        if (!this.frame) { return; }
        this.boost = 1;
        this.curves.forEach(function (one, i) { this.send(i, 1); }, this);
    };

    /* نبضة واحدة على المنحنى التالي. وبلا منحنيات تسطع النقاط قليلًا. */
    Scene.prototype.nudge = function () {
        if (!this.frame) { return; }
        if (!this.curves.length) { this.boost = Math.max(this.boost, 0.5); return; }
        this.turn = (this.turn + 3) % this.curves.length;
        this.send(this.turn, 1);
    };

    Scene.prototype.follow = function (event) {
        // قد يرسل المتصفح حركة من الزاوية قبل أن يتحرك المؤشر فعلًا.
        if (!event.clientX && !event.clientY) { return; }
        this.pointer.x = this.flip(event.clientX);
        this.pointer.y = event.clientY - this.place.host.getBoundingClientRect().top;
        this.pointer.wanted = 1;
        this.pointer.hold = 0;
    };

    /* اللمسة قصيرة، فيبقى أثرها لحظة بعد رفع الإصبع. */
    Scene.prototype.listen = function () {
        var scene = this;
        var area = this.place.area;
        ['pointermove', 'pointerdown'].forEach(function (name) { area.addEventListener(name, scene.follow.bind(scene), { passive: true }); });
        ['pointerup', 'pointercancel'].forEach(function (name) {
            area.addEventListener(name, function (event) { if (event.pointerType !== 'mouse') { scene.pointer.hold = 0.9; } });
        });
        area.addEventListener('pointerleave', function (event) { if (event.pointerType === 'mouse') { scene.pointer.wanted = 0; } });
        document.addEventListener('visibilitychange', this.sync);
        calm.addEventListener('change', this.sync);
    };

    Scene.prototype.start = function () {
        var scene = this;
        var sizes = new ResizeObserver(this.layout);
        this.layout();
        this.listen();
        this.place.sizes.forEach(function (element) { sizes.observe(element); });
        this.place.photo.addEventListener('load', this.layout);
        new IntersectionObserver(function (entries) {
            var seen = entries[entries.length - 1].isIntersecting;
            if (seen !== scene.seen) { scene.seen = seen; scene.sync(); }
        }).observe(this.place.host);
        this.sync();

        return this;
    };

    /* لون المنحنى يتغير على طوله: كل محطة موضعها ولونها وشفافيتها. */
    function ribbon(ink, start, end, stops) {
        var fade = ink.createLinearGradient(start.x, start.y, end.x, end.y);
        stops.forEach(function (stop) { fade.addColorStop(stop[0], 'rgba(' + stop[1] + ',' + stop[2] + ')'); });

        return fade;
    }

    window.Scene = {
        create: function (place) { return new Scene(place).start(); },
        clamp: clamp, scatter: scatter, bezier: bezier, ribbon: ribbon,
        tint: { lilac: LILAC, purple: PURPLE, sky: SKY, white: WHITE }
    };
})();
