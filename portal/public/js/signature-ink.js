/*
 * تجهيز صورة التوقيع داخل المتصفح: يُفصل الحبر عن الورقة مهما اختلفت إضاءتها، وتُحذف النقاط
 * المتناثرة، ثم تُقص الصورة على حدود التوقيع. الناتج PNG بخلفية شفافة وحبر بلون واحد.
 */
(function () {
    'use strict';

    const WORK_SIDE = 1400;
    const OUT_WIDTH = 800;
    const OUT_HEIGHT = 320;
    const BLOCK = 32;
    /* نسبة الدكنة عن الورقة التي يبدأ عندها الحبر، والتي يكتمل عندها. */
    const FAINT = 0.16;
    const SOLID = 0.4;
    /* أصغر مجموعة بكسلات تُعد من التوقيع. */
    const MIN_SPOT = 24;
    /* ما يلامس الحافة وهو أصغر من هذه النسبة ليس من التوقيع. */
    const EDGE_SHARE = 0.2;
    const MIN_SIDE = 40;
    const SHARE = [0.002, 0.6];
    const PEN = [26, 58, 191];
    /* حبر أفتح من هذا لا يُقرأ على الورق، فيُستبدل بلون القلم. */
    const LIGHT = 150;

    function canvasOf(width, height) {
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(width));
        canvas.height = Math.max(1, Math.round(height));

        return canvas;
    }

    async function load(file) {
        const picture = await createImageBitmap(file);
        const scale = Math.min(1, WORK_SIDE / Math.max(picture.width, picture.height));
        const canvas = canvasOf(picture.width * scale, picture.height * scale);
        const context = canvas.getContext('2d', { willReadFrequently: true });
        context.imageSmoothingQuality = 'high';
        context.drawImage(picture, 0, 0, canvas.width, canvas.height);

        return context.getImageData(0, 0, canvas.width, canvas.height);
    }

    /* أدكن قنوات البكسل: الحبر الأزرق والأحمر داكنان فيها كالأسود. */
    function darkest(pixels) {
        const level = new Uint8Array(pixels.length / 4);
        for (let i = 0; i < level.length; i++) { level[i] = Math.min(pixels[i * 4], pixels[i * 4 + 1], pixels[i * 4 + 2]); }

        return level;
    }

    /* إضاءة الورقة في مربع من الصورة: مستوى يعلوه عُشر بكسلاته، فلا يؤثر فيه الحبر. */
    function brightness(level, width, height, left, top) {
        const seen = new Uint32Array(256);
        let count = 0;
        for (let y = top; y < Math.min(top + BLOCK, height); y++) {
            for (let x = left; x < Math.min(left + BLOCK, width); x++) { seen[level[y * width + x]]++; count++; }
        }
        let value = 255;
        for (let above = seen[255]; above < count * 0.1 && value > 0; above += seen[value]) { value--; }

        return value;
    }

    /* إضاءة الورقة عند كل بكسل، متدرجة بين مراكز المربعات. */
    function paper(level, width, height) {
        const columns = Math.ceil(width / BLOCK);
        const rows = Math.ceil(height / BLOCK);
        const blocks = new Float32Array(columns * rows);
        for (let i = 0; i < blocks.length; i++) { blocks[i] = brightness(level, width, height, i % columns * BLOCK, Math.floor(i / columns) * BLOCK); }
        const spot = function (value, last) { return Math.min(Math.max(value / BLOCK - 0.5, 0), last); };

        return function (x, y) {
            const [h, v] = [spot(x, columns - 1), spot(y, rows - 1)];
            const [left, top] = [Math.floor(h), Math.floor(v)];
            const [right, bottom] = [Math.min(left + 1, columns - 1), Math.min(top + 1, rows - 1)];
            const row = function (at) { return blocks[at * columns + left] * (1 - h + left) + blocks[at * columns + right] * (h - left); };

            return row(top) * (1 - v + top) + row(bottom) * (v - top);
        };
    }

    function isCutOut(pixels) {
        let clear = 0;
        for (let i = 3; i < pixels.length; i += 4) { if (pixels[i] < 200) { clear++; } }

        return clear > pixels.length / 4 * 0.05;
    }

    /* كثافة الحبر في كل بكسل من 0 إلى 255. الصورة الشفافة أصلًا تُؤخذ شفافيتها كما هي. */
    function density(image) {
        const { data, width, height } = image;
        const ink = new Uint8ClampedArray(width * height);
        if (isCutOut(data)) {
            for (let i = 0; i < ink.length; i++) { ink[i] = data[i * 4 + 3]; }

            return ink;
        }
        const level = darkest(data);
        const light = paper(level, width, height);
        for (let i = 0; i < ink.length; i++) {
            const around = light(i % width, Math.floor(i / width));
            ink[i] = around < 1 ? 0 : ((around - level[i]) / around - FAINT) / (SOLID - FAINT) * 255;
        }

        return ink;
    }

    /* البقعة المتصلة التي تبدأ من هذا البكسل: عدد بكسلاتها الواضحة، وهل تلامس حافة الصورة. */
    function trace(ink, width, start, seen, spot) {
        let [size, solid, edge] = [1, 0, false];
        spot[0] = start;
        seen[start] = 1;
        for (let next = 0; next < size; next++) {
            const at = spot[next];
            const x = at % width;
            if (ink[at] > 127) { solid++; }
            edge = edge || x === 0 || x === width - 1 || at < width || at >= ink.length - width;
            [x > 0 ? at - 1 : -1, x < width - 1 ? at + 1 : -1, at - width, at + width].forEach(function (near) {
                if (near >= 0 && near < ink.length && ink[near] && !seen[near]) { seen[near] = 1; spot[size++] = near; }
            });
        }

        return { size: size, solid: solid, edge: edge };
    }

    /* يحذف كل بقعة أصغر من نقطة في التوقيع، وما يلامس حافة الصورة من ظل الورقة أو طرفها. */
    function clean(ink, width) {
        const seen = new Uint8Array(ink.length);
        const spot = new Uint32Array(ink.length);
        const atEdge = [];
        let total = 0;
        for (let start = 0; start < ink.length; start++) {
            if (seen[start] || !ink[start]) { continue; }
            const found = trace(ink, width, start, seen, spot);
            if (found.solid < MIN_SPOT) { spot.subarray(0, found.size).forEach(function (at) { ink[at] = 0; }); continue; }
            total += found.solid;
            if (found.edge) { atEdge.push({ solid: found.solid, pixels: spot.slice(0, found.size) }); }
        }
        // التوقيع المقصوص على حدوده يلامس الحافة أيضًا، وهو أكبر ما في الصورة.
        atEdge.forEach(function (item) { if (item.solid < total * EDGE_SHARE) { item.pixels.forEach(function (at) { ink[at] = 0; }); } });
    }

    /* حدود الحبر وعدد بكسلاته. */
    function bounds(ink, width) {
        const box = { left: width, top: Infinity, right: -1, bottom: -1, count: 0 };
        ink.forEach(function (value, i) {
            if (value < 128) { return; }
            const [x, y] = [i % width, Math.floor(i / width)];
            box.left = Math.min(box.left, x);
            box.right = Math.max(box.right, x);
            box.top = Math.min(box.top, y);
            box.bottom = Math.max(box.bottom, y);
            box.count++;
        });

        return box;
    }

    /* متوسط لون الحبر، أو لون القلم إن كان أفتح من أن يُقرأ. */
    function colour(image, ink) {
        const sum = [0, 0, 0];
        let count = 0;
        ink.forEach(function (value, i) {
            if (value < 230) { return; }
            for (let c = 0; c < 3; c++) { sum[c] += image.data[i * 4 + c]; }
            count++;
        });
        const mean = sum.map(function (total) { return Math.round(total / Math.max(count, 1)); });

        return count && mean[0] * 0.3 + mean[1] * 0.59 + mean[2] * 0.11 < LIGHT ? mean : PEN;
    }

    function cropped(image, ink, box) {
        const whole = canvasOf(image.width, image.height);
        const paint = colour(image, ink);
        const layer = new ImageData(image.width, image.height);
        ink.forEach(function (value, i) { layer.data.set([paint[0], paint[1], paint[2], value], i * 4); });
        whole.getContext('2d').putImageData(layer, 0, 0);

        const margin = 6;
        const [width, height] = [box.right - box.left + 1 + margin * 2, box.bottom - box.top + 1 + margin * 2];
        const scale = Math.min(1, OUT_WIDTH / width, OUT_HEIGHT / height);
        const out = canvasOf(width * scale, height * scale);
        const context = out.getContext('2d');
        context.imageSmoothingQuality = 'high';
        context.drawImage(whole, box.left - margin, box.top - margin, width, height, 0, 0, out.width, out.height);

        return out;
    }

    /* لوحة رسم فيها التوقيع وحده، أو null إن لم يتميز عن خلفيته. */
    window.Contract.inkOf = async function (file) {
        const image = await load(file);
        const ink = density(image);
        clean(ink, image.width);
        const box = bounds(ink, image.width);
        const [width, height] = [box.right - box.left + 1, box.bottom - box.top + 1];
        const share = box.count / (width * height);

        return box.count === 0 || width < MIN_SIDE || height < MIN_SIDE / 4 || share < SHARE[0] || share > SHARE[1] ? null : cropped(image, ink, box);
    };
})();
