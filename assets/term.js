/* NN1337 BBS web terminal: a small ANSI/VT100 subset on an 80-column grid with scrollback.
   Protocol: POST api.php {input} -> {out, prompt:{mode,max}, download, bye}.  See api.php. */
(function () {
  'use strict';
  var COLS = 80, ROWS = 25, MAXLINES = 400;
  var screen = document.getElementById('screen'), kbd = document.getElementById('kbd');
  var statusEl = document.getElementById('status'), upbox = document.getElementById('upbox'), fileEl = document.getElementById('file');

  // ---- grid: lines[] of {ch:[], at:[], el, dirty}; attribute = fg | bg << 4 (ANSI colour numbers)
  var lines = [], cy = 0, cx = 0, fg = 7, bg = 0, bold = false, saved = [0, 0], dirty = false, showCursor = false;
  function newLine() {
    var el = document.createElement('div');
    screen.appendChild(el);
    var l = { ch: [], at: [], el: el, dirty: true };
    lines.push(l);
    if (lines.length > MAXLINES) { screen.removeChild(lines.shift().el); cy--; }
    return l;
  }
  function top() { return Math.max(0, lines.length - ROWS); }
  function line(y) { while (lines.length <= y) newLine(); return lines[y]; }
  function clearAll() { lines = []; screen.textContent = ''; cy = 0; cx = 0; newLine(); }
  function put(c) {
    if (cx >= COLS) { cx = 0; cy++; }
    var l = line(cy);
    while (l.ch.length < cx) { l.ch.push(' '); l.at.push(7); }
    l.ch[cx] = c; l.at[cx] = (bold && fg < 8 ? fg + 8 : fg) | (bg << 4); l.dirty = true; cx++;
  }
  function render() {
    dirty = false;
    for (var y = 0; y < lines.length; y++) {
      var l = lines[y], cur = showCursor && y === cy;
      if (!l.dirty && !cur && !l.hadCur) continue;
      l.dirty = false; l.hadCur = cur;
      var frag = document.createDocumentFragment(), n = Math.max(l.ch.length, cur ? cx + 1 : 0), run = '', ra = -1;
      for (var x = 0; x <= n; x++) {
        var a = x < n ? (x < l.ch.length ? l.at[x] : 7) | (cur && x === cx ? 256 : 0) : -2;
        if (a !== ra) {
          if (run !== '') { var s = document.createElement('span'); s.className = 'f' + (ra & 15) + ' b' + ((ra >> 4) & 7) + (ra & 256 ? ' cur' : ''); s.textContent = run; frag.appendChild(s); }
          run = ''; ra = a;
        }
        if (x < n) run += x < l.ch.length ? l.ch[x] : ' ';
      }
      l.el.textContent = ''; l.el.appendChild(frag);
    }
    screen.scrollTop = screen.scrollHeight;
  }
  function touch() { if (!dirty) { dirty = true; requestAnimationFrame(render); } }

  function sgr(ps) {
    if (!ps.length) ps = [0];
    for (var i = 0; i < ps.length; i++) {
      var p = ps[i];
      if (p === 0) { fg = 7; bg = 0; bold = false; }
      else if (p === 1) bold = true;
      else if (p === 22) bold = false;
      else if (p >= 30 && p <= 37) fg = p - 30;
      else if (p >= 40 && p <= 47) bg = p - 40;
      else if (p >= 90 && p <= 97) { fg = p - 90; bold = true; }
      else if (p === 39) fg = 7; else if (p === 49) bg = 0;
    }
  }
  function csi(params, fin) {
    var ps = params === '' ? [] : params.split(';').map(function (v) { return parseInt(v, 10) || 0; });
    var n = Math.min(ps[0] || 1, ROWS * 4), l;   // a cursor move never needs more than a few screens
    switch (fin) {
      case 'm': sgr(ps); break;
      case 'H': case 'f': cy = top() + Math.min(ROWS, Math.max(1, ps[0] || 1)) - 1; cx = Math.min(COLS, Math.max(1, ps[1] || 1)) - 1; line(cy); break;
      case 'J': if ((ps[0] || 0) === 2) clearAll(); break;
      case 'K': l = line(cy); l.ch.length = Math.min(l.ch.length, cx); l.at.length = l.ch.length; l.dirty = true; break;
      case 'A': cy = Math.max(top(), cy - n); break;
      case 'B': cy += n; line(cy); break;
      case 'C': cx = Math.min(COLS - 1, cx + n); break;
      case 'D': cx = Math.max(0, cx - n); break;
      case 's': saved = [cy, cx]; break;
      case 'u': cy = saved[0]; cx = saved[1]; line(cy); break;
    }
  }
  function fx(name) {
    var cls = name === 'shake' ? 'shake' : 'fl' + name.split(':')[1];
    document.body.classList.remove(cls); void document.body.offsetWidth; document.body.classList.add(cls);
    setTimeout(function () { document.body.classList.remove(cls); }, name === 'shake' ? 320 : 90);
  }

  // ---- output player: writes text, honouring ESC _ D<ms> ESC \ delays, then calls done()
  function play(text, done) {
    var i = 0, n = text.length;
    (function step() {
      while (i < n) {
        var c = text[i];
        if (c === '\x1b') {
          var m = /^\x1b\[([0-9;]*)([A-Za-z])/.exec(text.substr(i, 24));
          if (m) { csi(m[1], m[2]); i += m[0].length; continue; }
          if (text[i + 1] === '_') {
            var e = text.indexOf('\x1b\\', i), body = e < 0 ? '' : text.substring(i + 2, e);
            i = e < 0 ? n : e + 2;
            if (body[0] === 'F') fx(body.substr(1));
            if (body[0] === 'D') { touch(); setTimeout(step, Math.min(5000, parseInt(body.substr(1), 10) || 0)); return; }
            continue;
          }
          i++; continue;
        }
        if (c === '\r') cx = 0;
        else if (c === '\n') { cy++; line(cy); }
        else if (c === '\b') cx = Math.max(0, cx - 1);
        else if (c >= ' ') put(c);
        i++;
      }
      touch(); done();
    })();
  }

  // ---- conversation
  var prompt = null, buf = '', busy = true, closed = false;
  function setStatus(s) { statusEl.textContent = s; }
  function send(payload, isForm) {
    busy = true; showCursor = false; upbox.hidden = true; setStatus('SENDING');
    var opt = { method: 'POST', credentials: 'same-origin', headers: { 'X-NN-Client': 'web' } };
    if (isForm) opt.body = payload; else { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(payload); }
    fetch('api.php', opt).then(function (r) { return r.json(); }).then(function (res) {
      setStatus('ONLINE');
      play(res.out || '', function () {
        if (res.download) { var a = document.createElement('a'); a.href = res.download.url; a.download = res.download.name; document.body.appendChild(a); a.click(); a.remove(); }
        closed = !!res.bye; prompt = res.prompt || { mode: 'pause' }; buf = ''; busy = false;
        if (closed) { setStatus('NO CARRIER'); play('\r\n\x1b[0;1;30m [ Disconnected - press any key to redial ]\x1b[0m', function () {}); }
        else if (prompt.mode === 'upload') { upbox.hidden = false; fileEl.value = ''; fileEl.accept = prompt.accept || ''; }
        showCursor = !closed; line(cy).dirty = true; touch();
      });
    }).catch(function () {
      setStatus('LINE NOISE'); busy = false; closed = true;
      play('\r\n\x1b[0;1;31m [ Connection problem - press any key to redial ]\x1b[0m', function () {});
    });
  }
  function echo(s) { play(s, function () {}); }
  function key(k) {                       // k: a printable character, 'Enter' or 'Backspace'
    if (busy) return;
    if (closed) { closed = false; clearAll(); send({ hello: true }); return; }
    var mode = prompt.mode;
    if (mode === 'pause') { send({ input: '' }); return; }
    if (mode === 'key') { if (k === 'Backspace') return; send({ input: k === 'Enter' ? '' : k }); return; }
    if (mode === 'upload') { if (k === 'Enter') { echo('\r\n'); send({ input: '' }); } return; }
    if (k === 'Enter') { echo('\r\n'); send({ input: buf }); return; }
    if (k === 'Backspace') { if (buf.length) { buf = buf.slice(0, -1); echo('\b \b'); } return; }
    if (buf.length >= (prompt.max || 70)) return;
    buf += k; echo(mode === 'pass' ? '*' : k);
  }
  fileEl.addEventListener('change', function () {
    if (busy || !prompt || prompt.mode !== 'upload' || !fileEl.files.length) return;
    var f = fileEl.files[0];
    if (f.size > (prompt.max_kb || 2048) * 1024) { echo('\r\n\x1b[1;31m File is too large.\x1b[0m\r\n'); return; }
    var fd = new FormData(); fd.append('file', f, f.name);
    echo(f.name + '\r\n'); send(fd, true);
  });

  // A hidden text input keeps focus so phones show a keyboard; desktop keys arrive the same way.
  kbd.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' || e.key === 'Backspace') { e.preventDefault(); key(e.key); }
    else if (e.key === 'Escape') { e.preventDefault(); }
  });
  kbd.addEventListener('input', function () {
    var v = kbd.value; kbd.value = '';
    for (var i = 0; i < v.length; i++) if (v[i] >= ' ') key(v[i]);
  });
  // Paste. The keyboard input is off-screen, so a phone's long-press menu has nothing to offer Paste on:
  // the [PASTE] button reads the clipboard instead, and falls back to a native box that can be pasted into.
  function typeText(s) {
    for (var i = 0; i < s.length; i++) if (s[i] >= ' ' && s[i] !== '\x7f') key(s[i]);   // never a newline: the caller presses Enter
  }
  document.getElementById('paste').addEventListener('click', function () {
    if (busy || closed || !prompt || (prompt.mode !== 'line' && prompt.mode !== 'pass')) { focus(); return; }
    var ask = function () { var v = window.prompt('Paste here, then tap OK'); if (v) typeText(v); focus(); };
    if (navigator.clipboard && navigator.clipboard.readText) navigator.clipboard.readText().then(function (v) { if (v) typeText(v); else ask(); focus(); }, ask);
    else ask();
  });
  function focus() { if (document.activeElement !== fileEl) kbd.focus({ preventScroll: true }); }
  document.addEventListener('click', function (e) { if (e.target.tagName !== 'A' && e.target.tagName !== 'BUTTON' && e.target !== fileEl && !window.getSelection().toString()) focus(); });
  document.addEventListener('keydown', function (e) { if (document.activeElement !== kbd && document.activeElement !== fileEl && !e.ctrlKey && !e.metaKey) focus(); });

  // Scale the 80x25 grid to the viewport in whole steps (the font is a pixel font). Sizes below 16px are even,
  // because glyphs are half the font size wide and a half pixel gets rounded. The result is measured rather
  // than trusted: on a phone an overflowing page widens the layout viewport, so innerWidth alone overstates it.
  var wrap = document.getElementById('wrap'), bar = document.getElementById('bar');
  function fit() {
    var w = Math.min(window.innerWidth, document.documentElement.clientWidth || 1e9, (window.screen && window.screen.width) || 1e9);
    var want = Math.floor(Math.min((w - 24) / (COLS * 0.5), (window.innerHeight - 60) / ROWS)), sizes = [32, 24, 16, 14, 12, 10, 8, 6];
    for (var i = 0; i < sizes.length; i++) {
      var size = sizes[i];
      if (size > want && i < sizes.length - 1) continue;
      screen.style.fontSize = size + 'px';
      bar.style.fontSize = Math.min(16, Math.max(9, size)) + 'px';
      if (wrap.offsetWidth <= w) break;
    }
  }
  window.addEventListener('resize', fit); fit();

  clearAll(); focus();
  (document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve()).then(function () { send({ hello: true }); });
})();
