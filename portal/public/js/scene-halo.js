/* الهالة الرقمية خلف الشخص: خطوط تتبع حدوده، ونبضات بطيئة عليها، وتوهج خلف الرأس. الخطوط من scene-halo-data.js. */
(function () {
    'use strict';

    var kit = window.Scene;
    if (!kit) { return; }

    var TAU = Math.PI * 2;
    var TAIL = 0.18;
    var EDGE = 24;
    var tint = kit.tint;
    var clamp = kit.clamp;
    var LINES = [[tint.white, 0.62], [tint.sky, 0.52], [tint.lilac, 0.4], [tint.lilac, 0.24]];
    // خط كل نقطة ومكانها عليه، من أول ما يظهر من الخط إلى آخره.
    var NODES = [[0, 0.44], [1, 0.62], [1, 0.3], [2, 0.5], [2, 0.76], [3, 0.38]];

    function points(stage, flat) {
        var list = [];
        for (var i = 0; i < flat.length; i += 2) { list.push(stage.at(flat[i], flat[i + 1])); }

        return list;
    }

    /* الاتجاه إلى الخارج عند كل نقطة. الخط يمر من أمام الشخص إلى خلفه، فالخارج عن يسار سيره. */
    function outward(list) {
        return list.map(function (point, i) {
            var a = list[Math.max(0, i - 2)];
            var b = list[Math.min(list.length - 1, i + 2)];
            var length = Math.hypot(b.x - a.x, b.y - a.y) || 1;

            return { x: point.x, y: point.y, nx: (b.y - a.y) / length, ny: (a.x - b.x) / length, now: { x: point.x, y: point.y } };
        });
    }

    function trace(ink, list) {
        ink.beginPath();
        ink.moveTo(list[0].now.x, list[0].now.y);
        for (var i = 1; i < list.length - 1; i += 1) {
            var here = list[i].now;
            var next = list[i + 1].now;
            ink.quadraticCurveTo(here.x, here.y, (here.x + next.x) / 2, (here.y + next.y) / 2);
        }
    }

    /* خط رفيع، وتحته ظل ضوئي عريض خافت. */
    function stroke(ink, width, alpha) {
        ink.globalAlpha = alpha * 0.17;
        ink.lineWidth = width * 5;
        ink.stroke();
        ink.globalAlpha = alpha;
        ink.lineWidth = width;
        ink.stroke();
    }

    function shape(list) {
        var path = new Path2D();
        list.forEach(function (point) { path.lineTo(point.x, point.y); });
        path.closePath();

        return path;
    }

    /* text: آخر النص في بطاقة الترحيب، ولا تصله الهالة. */
    /* التوهج خلف الرأس يُرسم مرة واحدة، ويخفت بالتدريج قبل حدود الجسم فلا تظهر له حافة. */
    function aura(halo) {
        var image = document.createElement('canvas');
        var ink = image.getContext('2d');
        var sharp = Math.min(2, window.devicePixelRatio || 1);
        var head = halo.head;
        var left = 1;
        image.width = image.height = Math.ceil(halo.reach * 2 * sharp);
        ink.setTransform(sharp, 0, 0, sharp, (halo.reach - head.x) * sharp, (halo.reach - head.y) * sharp);
        var fade = ink.createRadialGradient(head.x, head.y, 0, head.x, head.y, halo.reach);
        [[0, 1], [0.25, 0.45], [1, 0]].forEach(function (stop) { fade.addColorStop(stop[0], 'rgba(' + tint.sky + ',' + stop[1] + ')'); });
        ink.fillStyle = fade;
        ink.fillRect(head.x - halo.reach, head.y - halo.reach, halo.reach * 2, halo.reach * 2);
        ink.globalCompositeOperation = 'destination-out';
        ink.lineJoin = 'round';
        for (var i = EDGE; i > 0; i -= 1) {
            var at = (i - 0.5) / EDGE;
            var keep = at * at * (3 - 2 * at);
            ink.globalAlpha = 1 - keep / left;
            ink.lineWidth = Math.max(12, halo.size * 0.16) * 2 * i / EDGE;
            ink.stroke(halo.body);
            left = keep;
        }
        ink.globalAlpha = 1;
        ink.fill(halo.body);

        return image;
    }

    function Halo(stage, data, look, text) {
        this.look = look;
        this.text = text;
        this.tall = stage.height;
        this.size = stage.at(0, data.head[2]).y - stage.at(0, 0).y;
        this.head = stage.at(data.head[0], data.head[1]);
        this.low = this.head.y + this.size * 1.35;
        this.body = shape(points(stage, data.body));
        this.reach = this.size * 1.15;
        this.aura = aura(this);
        this.lines = data.lines.map(function (line) { return outward(points(stage, line)); });
        this.spans = this.lines.map(this.span, this);
        this.pointer = { x: this.head.x, y: this.head.y, power: 0 };
        this.pulses = [0, 1, 2].slice(0, look.pulses).map(function (i) { return { line: i, at: 0.24 + i * (1 + TAIL) / look.pulses }; });
        this.clock = 0;
        this.bend();
    }

    /* إعادة القياس لا تعيد الحركة من أولها. */
    Halo.prototype.resume = function (old) {
        this.clock = old.clock;
        this.pulses = old.pulses;
        this.pointer = old.pointer;
        this.bend();
    };

    /* 1 حول الرأس والكتفين، ويقل حتى الصفر عند الذراعين. */
    Halo.prototype.fade = function (y) {
        return clamp((this.low - y) / (this.size * 1.15));
    };

    /* أول ما يظهر من الخط وآخره، فلا تضيع نبضة في جزء مخفي. */
    Halo.prototype.span = function (line) {
        var shown = line.map(function (point, i) { return this.fade(point.y) > 0.08 && point.y > -this.size * 0.3 ? i : -1; }, this).filter(function (i) { return i >= 0; });

        return shown.length ? [shown[0], shown[shown.length - 1]] : [0, line.length - 1];
    };

    /* نقطة على الخط المنحني نفسه الذي ترسمه trace، فلا يخرج الضوء عنه. */
    Halo.prototype.spot = function (line, at) {
        var list = this.lines[line];
        var span = this.spans[line];
        var place = span[0] + clamp(at) * (span[1] - span[0]);
        var middle = Math.max(1, Math.min(list.length - 2, Math.round(place)));
        var part = clamp(place - middle + 0.5);
        var before = (1 - part) * (1 - part) / 2;
        var after = part * part / 2;
        var three = [list[middle - 1].now, list[middle].now, list[middle + 1].now];

        return {
            x: three[0].x * before + three[1].x * (1 - before - after) + three[2].x * after,
            y: three[0].y * before + three[1].y * (1 - before - after) + three[2].y * after
        };
    };

    /* تتنفس الخطوط ببطء، وتنتفخ قليلًا قرب المؤشر. والحركة إلى الخارج وحده. */
    Halo.prototype.bend = function () {
        var pointer = this.pointer;
        var reach = this.size * this.look.reach;
        this.lines.forEach(function (line, i) {
            var breath = (0.5 + 0.5 * Math.sin(this.clock * 1.15 - i * 0.7)) * this.size * 0.026 * (1 + i * 0.5);
            line.forEach(function (point) {
                var near = clamp(1 - Math.hypot(point.x - pointer.x, point.y - pointer.y) / reach);
                var push = breath + pointer.power * near * near * (3 - 2 * near) * this.size * (0.06 + 0.032 * i);
                point.now.x = point.x + point.nx * push;
                point.now.y = point.y + point.ny * push;
            }, this);
        }, this);
    };

    Halo.prototype.move = function (step, wanted) {
        // المؤشر الجديد يبدأ من مكانه، ثم تتبعه الهالة بنعومة.
        var ease = this.pointer.power < 0.02 ? 1 : Math.min(1, step * 5);
        this.clock += step;
        this.pointer.x += (wanted.x - this.pointer.x) * ease;
        this.pointer.y += (wanted.y - this.pointer.y) * ease;
        this.pointer.power = wanted.power;
        this.pulses.forEach(function (pulse) {
            pulse.at = (pulse.at + step * this.look.pace) % (1 + TAIL);
        }, this);
        this.bend();
    };

    Halo.prototype.paint = function (scene) {
        var ink = scene.ink;
        var power = this.pointer.power;
        ink.globalAlpha = clamp(this.look.glow * (0.8 + 0.3 * Math.sin(this.clock * 1.15)) + 0.12 * power) * scene.intro;
        ink.drawImage(this.aura, this.head.x - this.reach, this.head.y - this.reach, this.reach * 2, this.reach * 2);
        this.lines.forEach(function (line, i) {
            var fall = ink.createLinearGradient(0, this.head.y - this.size * 0.4, 0, this.low);
            [[0, 1], [0.35, 0.85], [0.65, 0.4], [1, 0]].forEach(function (stop) { fall.addColorStop(stop[0], 'rgba(' + LINES[i][0] + ',' + stop[1] + ')'); });
            trace(ink, line);
            ink.strokeStyle = fall;
            stroke(ink, this.look.width, LINES[i][1] * this.look.line * (0.85 + 0.15 * Math.sin(this.clock * 1.15 - i * 0.7)) * scene.intro);
        }, this);
        if (power > 0.02) { this.paintNear(ink); }
        this.paintNodes(scene);
        this.pulses.forEach(function (pulse) { this.paintPulse(scene, pulse); }, this);
        if (this.text) { this.spare(ink, this.text); }
        ink.lineCap = 'round';
    };

    /* الجزء القريب من المؤشر وحده يسطع. */
    Halo.prototype.paintNear = function (ink) {
        var pointer = this.pointer;
        var light = ink.createRadialGradient(pointer.x, pointer.y, 0, pointer.x, pointer.y, this.size * this.look.reach);
        [[0, 1], [0.5, 0.5], [1, 0]].forEach(function (stop) { light.addColorStop(stop[0], 'rgba(' + tint.sky + ',' + stop[1] + ')'); });
        this.lines.forEach(function (line, i) {
            trace(ink, line);
            ink.strokeStyle = light;
            stroke(ink, this.look.width * 1.7, pointer.power * (1 - i * 0.12) * (0.3 + 0.7 * this.fade(pointer.y)));
        }, this);
    };

    /* تميل النقطة نحو المؤشر القريب. */
    Halo.prototype.lean = function (point) {
        var pointer = this.pointer;
        var near = pointer.power * clamp(1 - Math.hypot(point.x - pointer.x, point.y - pointer.y) / (this.size * this.look.reach));

        return { x: point.x + (pointer.x - point.x) * near * 0.35, y: point.y + (pointer.y - point.y) * near * 0.35 };
    };

    /* نقاط على الخطوط ترتبط بأقرب نقاط السماء. */
    Halo.prototype.paintNodes = function (scene) {
        var ink = scene.ink;
        ink.lineWidth = 1;
        ink.fillStyle = 'rgb(' + tint.white + ')';
        ink.strokeStyle = 'rgb(' + tint.lilac + ')';
        NODES.forEach(function (node, i) {
            var here = this.lean(this.spot(node[0], node[1] + Math.sin(this.clock * 0.3 + i * 2) * 0.04));
            var shown = this.fade(here.y);
            scene.dots.forEach(function (dot) {
                var close = 1 - Math.hypot(dot.x - here.x, dot.y - here.y) / (scene.link * 1.2);
                if (close > 0) { scene.line(here, dot, close * 0.4 * Math.min(shown, scene.clear(dot.x))); }
            });
            scene.glow(here, this.look.dot * 4.5, tint.sky, shown * 0.5);
            ink.globalAlpha = 0.9 * shown * scene.intro;
            ink.beginPath();
            ink.arc(here.x, here.y, this.look.dot, 0, TAU);
            ink.fill();
        }, this);
    };

    /* يدور الضوء من أمام الشخص إلى خلفه، ويخفت حيث تخفت الخطوط. */
    Halo.prototype.paintPulse = function (scene, pulse) {
        var points = [];
        for (var i = 0; i <= 30; i += 1) { points.push(this.spot(pulse.line, pulse.at - TAIL * i / 30)); }
        var ends = clamp(pulse.at * 9) * clamp((1 + TAIL - pulse.at) / TAIL);
        scene.comet(points, this.look.width * 1.7, clamp(this.fade(points[0].y) * 1.6) * this.look.power * ends);
    };

    /* يُمحى ما فوق النص بتدرج ناعم، فلا يتغير تباينه. */
    Halo.prototype.spare = function (ink, text) {
        var soft = ink.createLinearGradient(text, 0, text + this.size * 0.3, 0);
        soft.addColorStop(0, 'rgba(0,0,0,1)');
        soft.addColorStop(1, 'rgba(0,0,0,0)');
        ink.globalCompositeOperation = 'destination-out';
        ink.globalAlpha = 1;
        ink.fillStyle = soft;
        ink.fillRect(0, 0, text + this.size * 0.3, this.tall);
        ink.globalCompositeOperation = 'source-over';
    };

    /* يُمحى ما على جسم الشخص، فيبقى الضوء كله خلفه. */
    Halo.prototype.erase = function (ink) {
        ink.globalCompositeOperation = 'destination-out';
        ink.globalAlpha = 1;
        ink.fillStyle = 'rgb(0,0,0)';
        ink.fill(this.body);
        ink.globalCompositeOperation = 'source-over';
    };

    kit.halo = function (stage, data, look, text) { return new Halo(stage, data, look, text); };
})();
