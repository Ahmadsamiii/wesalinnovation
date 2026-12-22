/* وصال: رفع الملفات بالسحب والإفلات والنقر مع التحقق من النوع والحجم والعدد. */
(function () {
  'use strict';
  var WF = window.WF, $ = WF.$, esc = WF.esc;
  var MAX_BYTES = 5 * 1024 * 1024, EXTS = ['pdf', 'doc', 'docx', 'png', 'jpg', 'jpeg', 'webp'];

  /* id: بادئة العناصر (#id-drop و#id-in و#id-list و#id-e و#id-txt). o.max عدد الملفات، وعند 1 يستبدل الجديدُ القديم */
  function mount(id, o) {
    var zone = $('#' + id + '-drop'), input = $('#' + id + '-in'), list = $('#' + id + '-list'), err = $('#' + id + '-e'), txt = $('#' + id + '-txt'), btn = $('#' + id + '-btn');
    var files = [], single = o.max === 1;

    function render() {
      list.innerHTML = files.map(function (f, i) {
        return '<li>' + WF.icon('file') + '<span class="wf-fn">' + esc(f.name) + '</span><span class="wf-fs">' + esc(WF.fmtSize(f.size)) +
          '</span><button type="button" class="wf-x" data-i="' + i + '" aria-label="' + esc(WF.t('fRemove', { n: f.name })) + '">' + WF.icon('x') + '</button></li>';
      }).join('');
      var full = !single && files.length >= o.max;
      input.disabled = full; zone.classList.toggle('full', full); zone.setAttribute('aria-disabled', full ? 'true' : 'false'); if (btn) btn.hidden = full;
      txt.textContent = full ? WF.t('filesFull', { n: files.length }) : single ? (files.length ? WF.t('replaceOne') : WF.t('dropOne')) : (files.length ? WF.t('moreFiles', { n: files.length }) : WF.t('dropMany'));
      if (o.onChange) o.onChange(files.slice());
    }
    function show(msgs) {
      var u = msgs.filter(function (m, i) { return msgs.indexOf(m) === i; });
      err.textContent = u.join(' ');
      input.setAttribute('aria-invalid', u.length ? 'true' : 'false');
    }
    function add(listLike) {
      var msgs = [], added = [];
      Array.prototype.slice.call(listLike || []).forEach(function (f) {
        var ext = (f.name.split('.').pop() || '').toLowerCase();
        if (EXTS.indexOf(ext) < 0) msgs.push(WF.t('fType'));
        else if (f.size > MAX_BYTES) msgs.push(WF.t('fBig'));
        else if (f.size === 0) msgs.push(WF.t('fEmpty'));
        else if (single) { files = [f]; added = [f]; }
        else if (files.length >= o.max) msgs.push(WF.t('fMax'));
        else { files.push(f); added.push(f); }
      });
      show(msgs); render();
      if (added.length) WF.announce(WF.t('fAdded', { n: added.map(function (f) { return f.name; }).join(', ') }));
    }
    input.addEventListener('change', function () { add(input.files); try { input.value = ''; } catch (e) { /* قديم */ } });
    ['dragenter', 'dragover'].forEach(function (n) { zone.addEventListener(n, function (e) { e.preventDefault(); zone.classList.add('over'); }); });
    ['dragleave', 'dragend'].forEach(function (n) { zone.addEventListener(n, function () { zone.classList.remove('over'); }); });
    zone.addEventListener('drop', function (e) { e.preventDefault(); zone.classList.remove('over'); add(e.dataTransfer && e.dataTransfer.files); });
    list.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('.wf-x') : null;
      if (!b) return;
      var i = +b.getAttribute('data-i'), f = files[i];
      files.splice(i, 1); show([]); render();
      WF.announce(WF.t('fRemoved', { n: f.name }));
      input.focus();
    });
    render();
    return { files: function () { return files.slice(); }, clear: function () { files = []; show([]); render(); }, el: input, btn: btn };
  }
  WF.upload = { mount: mount };
})();
