/* FPP Central Hub - "Remote Falcon" tab: shows and controls the Remote Falcon plugin that runs on a player */
(function () {
  'use strict';
  const H = window.Hub, B = H.boot, esc = H.esc, icon = H.icon;
  const R = { players: [], sel: '', timer: null, el: null, details: {}, busy: false, mounted: false, loaded: false, err: '' };
  const ro = () => !!B.kiosk; // the kiosk / remote view can look but never change anything
  const $ = (s, el) => (el || R.el).querySelector(s);
  const cap = (s) => (s ? s.charAt(0).toUpperCase() + s.slice(1) : '');
  const agoAt = (now, at) => (at ? H.ago(Date.now() / 1000 - (now - at)) + ' ago' : '');
  const cur = () => R.players.find((p) => p.id === R.sel) || null;

  async function load() {
    if (!R.mounted) return;
    try {
      const r = await H.api('rf_overview');
      R.players = r.players || []; R.err = ''; R.loaded = true;
      const have = R.players.filter((p) => p.installed);
      if (!have.some((p) => p.id === R.sel)) R.sel = (have[0] && have[0].id) || '';
    } catch (e) { R.err = e.message; }
    if (R.mounted) draw();
  }

  async function loadDetails(force) {
    const p = cur(); if (!p) return;
    if (!force && R.details[p.id] && Date.now() - R.details[p.id].t < 60000) return;
    try { const r = await H.api('rf_details', { id: p.id, log: true }); R.details[p.id] = Object.assign({ t: Date.now() }, r); }
    catch (e) { R.details[p.id] = { t: Date.now(), playlists: [], pages: [], checks: [['warn', 'Could not load details: ' + e.message]], log: '' }; }
    if (R.mounted) draw();
  }

  async function change(what, args, okMsg) {
    const p = cur(); if (!p || R.busy) return null;
    R.busy = true;
    try {
      const r = await H.api('rf_change', { id: p.id, what, args: args || {} });
      H.toast(okMsg || r.msg || 'Done', 'ok');
      await Promise.all([load(), what === 'sync' || what === 'page' ? loadDetails(true) : Promise.resolve()]);
      return r;
    } catch (e) { H.toast(e.message, 'err'); return null; } finally { R.busy = false; }
  }

  /* ------------------------------------------------------------ drawing */
  const tile = (label, value, sub, cls) => '<div class="hb-rf-tile ' + (cls || '') + '"><i>' + esc(label) + '</i><b>' + esc(value) + '</b>' + (sub ? '<span>' + esc(sub) + '</span>' : '') + '</div>';
  const sw = (id, label, on, hint) => '<label class="hb-rf-sw" title="' + esc(hint || '') + '"><input type="checkbox" id="' + id + '"' + (on ? ' checked' : '') + (ro() ? ' disabled' : '') + '><span>' + esc(label) + '</span></label>';

  function statusTiles(p) {
    const st = p.status, now = p.now, t = [];
    const running = p.listenerEnabled && st && st.updatedAt && now - st.updatedAt <= 90;
    t.push(tile('Listener', !p.listenerEnabled ? 'Stopped' : running ? 'Running' : st ? 'Not updating' : 'Starting…', st && st.updatedAt ? 'updated ' + agoAt(now, st.updatedAt) : '', !p.listenerEnabled || (st && !running) ? 'bad' : 'ok'));
    t.push(tile('Viewer control mode', st ? cap(st.viewerControlMode || 'jukebox') : '–', st ? (st.modeConfirmed ? 'checked ' + agoAt(now, st.modeCheckedAt) : 'not confirmed yet') : '', st && st.modeConfirmed ? '' : 'warn'));
    const hb = st && st.lastHeartbeat;
    t.push(tile('Connection to Remote Falcon', hb ? (hb.ok ? 'Connected' : 'Failed') : '–', hb ? 'heartbeat ' + agoAt(now, hb.at) : 'no heartbeat yet', hb ? (hb.ok ? 'ok' : 'bad') : ''));
    const lf = st && st.lastFetch;
    t.push(tile(lf && lf.kind === 'vote' ? 'Last vote check' : 'Last request check', lf ? (lf.error ? 'Could not reach RF' : lf.sequence ? '"' + lf.sequence + '"' : 'Nothing waiting') : '–', lf ? agoAt(now, lf.at) : 'none yet', lf && lf.error ? 'warn' : ''));
    const li = st && st.lastInsert;
    t.push(tile('Last song queued in FPP', li ? '"' + li.sequence + '"' : '–', li ? (li.ok ? 'accepted ' : 'REFUSED ') + agoAt(now, li.at) : 'none yet', li && !li.ok ? 'bad' : ''));
    const f = p.fpp;
    t.push(tile('FPP right now', f ? (f.state === 'playing' ? 'Playing' : cap(f.state || 'idle')) : '–', f ? [f.playlist, f.sequence].filter(Boolean).join(' · ') + (f.remaining != null && f.state === 'playing' ? ' · ' + f.remaining + 's left' : '') : '', f && f.state === 'playing' ? 'play' : ''));
    return '<div class="hb-rf-tiles">' + t.join('') + '</div>';
  }

  function findingsHtml(p) {
    const icoOf = { ok: '✓', info: 'ℹ', warn: '!', bad: '✕' };
    return '<ul class="hb-rf-find">' + (p.findings || []).map((f) => '<li class="' + f[0] + '"><b>' + icoOf[f[0]] + '</b><span>' + esc(f[1]) + '</span></li>').join('') + '</ul>';
  }

  function controlsHtml(p) {
    if (ro()) return '<div class="hb-hint">Changing Remote Falcon settings is only available from the full dashboard, not the kiosk / remote view.</div>';
    const s = p.settings, d = R.details[p.id] || { playlists: [], pages: [], checks: [] };
    const opts = (list, selected, ph) => '<option value="">' + esc(ph) + '</option>' + list.map((n) => '<option' + (n === selected ? ' selected' : '') + '>' + esc(n) + '</option>').join('');
    let h = '';
    h += '<div class="hb-rf-grp"><h4>Listener</h4><div class="hb-row">' +
      '<button class="hb-btn ' + (p.listenerEnabled ? '' : 'primary') + '" data-rf="cmd:restart">' + icon('refresh', 15) + '<span>' + (p.listenerEnabled ? 'Restart listener' : 'Start listener') + '</span></button>' +
      '<button class="hb-btn" data-rf="cmd:stop"' + (p.listenerEnabled ? '' : ' disabled') + '>' + icon('stop', 13) + '<span>Stop listener</span></button>' +
      '<button class="hb-btn" data-rf="health">' + icon('pulse', 15) + '<span>Test connection</span></button>' +
      '<button class="hb-btn ghost" data-rf="updates">Check for plugin update</button></div></div>';
    h += '<div class="hb-rf-grp"><h4>Viewers</h4><div class="hb-row">' +
      '<span class="hb-rf-lbl">Viewer control</span><button class="hb-btn ok" data-rf="cmd:viewer_on">Turn on</button><button class="hb-btn" data-rf="cmd:viewer_off">Turn off</button>' +
      '<span class="hb-rf-lbl">Managed PSA</span><button class="hb-btn ok" data-rf="cmd:psa_on">Turn on</button><button class="hb-btn" data-rf="cmd:psa_off">Turn off</button>' +
      '<button class="hb-btn danger" data-rf="purge">Purge queue / reset votes</button></div>' +
      '<div class="hb-hint">The player cannot report whether viewer control or the PSA is currently on - these send the change to Remote Falcon.</div>' +
      '<div class="hb-row"><span class="hb-rf-lbl">Active viewer page</span><select class="hb-sel" id="rf-page">' + opts(d.pages, '', d.pages.length ? 'Choose a page…' : 'Loading…') + '</select><button class="hb-btn" data-rf="page">Make active</button></div></div>';
    h += '<div class="hb-rf-grp"><h4>Remote playlist</h4><div class="hb-row"><select class="hb-sel" id="rf-pl">' + opts(d.playlists, s.remotePlaylist, 'Choose a playlist…') + '</select>' +
      '<button class="hb-btn primary" data-rf="sync">Sync with Remote Falcon</button></div>' +
      '<div class="hb-row">' + sw('rf-meta', 'Sync title / artist / comment too', s.autoSyncMetadata) + sw('rf-auto', 'Automatically sync playlist changes', s.autoSyncPlaylist) + '</div>' +
      '<div class="hb-hint">Current remote playlist: <b>' + esc(s.remotePlaylist || 'none') + '</b>. Syncing uploads the playlist to Remote Falcon and can take a minute for big playlists.</div></div>';
    h += '<div class="hb-rf-grp"><h4>Behaviour</h4><div class="hb-row">' + sw('rf-int', 'Interrupt the schedule when a viewer picks a song', s.interruptSchedule, 'On: requests play right away. Off: they play after the current song.') + sw('rf-verb', 'Verbose logging', s.verboseLogging, 'Only for troubleshooting - the log grows quickly') + '</div>' +
      '<div class="hb-rf-nums">' +
      '<label>Request / vote fetch time (1-5 s)<input type="number" id="rf-fetch" min="1" max="5" step="1" value="' + s.requestFetchTime + '"></label>' +
      '<label>Additional wait time (0-5 s)<input type="number" id="rf-wait" min="0" max="5" step="1" value="' + s.additionalWaitTime + '"></label>' +
      '<label>FPP status check time (0.5-' + s.requestFetchTime + ' s)<input type="number" id="rf-chk" min="0.5" max="5" step="0.1" value="' + s.fppStatusCheckTime + '"></label>' +
      '<button class="hb-btn" data-rf="timing">Save timings</button></div></div>';
    h += '<details class="hb-rf-grp"><summary>Advanced</summary><div class="hb-row"><label class="hb-rf-wide">Remote Falcon API address<input type="text" id="rf-api" value="' + esc(s.pluginsApiPath) + '"></label><button class="hb-btn" data-rf="api">Save address</button></div>' +
      '<div class="hb-row"><label class="hb-rf-wide">Show token ' + (p.tokenSet ? '<em class="ok">(set - hidden)</em>' : '<em class="bad">(not set)</em>') + '<input type="password" id="rf-tok" autocomplete="off" placeholder="Paste a new show token to replace it"></label><button class="hb-btn" data-rf="token">Save token</button></div>' +
      '<div class="hb-hint">The token is sent straight to the player and is never shown or stored by the Hub. Find it in the Remote Falcon control panel under Account.</div></details>';
    return h;
  }

  function logHtml(p) {
    const d = R.details[p.id];
    return '<div class="hb-rf-grp"><h4>Listener log <button class="hb-btn sm" data-rf="log">' + icon('refresh', 12) + ' Refresh</button></h4><pre class="hb-rf-log">' + esc(d && d.log ? d.log : d ? '(empty)' : 'Loading…') + '</pre></div>' +
      (d && d.checks ? '<div class="hb-rf-grp"><h4>Plugin checks</h4>' + '<ul class="hb-rf-find">' + d.checks.map((f) => '<li class="' + f[0] + '"><b>' + ({ ok: '✓', info: 'ℹ', warn: '!', bad: '✕' }[f[0]]) + '</b><span>' + esc(f[1]) + '</span></li>').join('') + '</ul></div>' : '');
  }

  function draw() {
    if (!R.el) return;
    const keep = { y: window.scrollY, active: document.activeElement && document.activeElement.id };
    const have = R.players.filter((p) => p.installed);
    let h = '';
    if (!R.loaded) h = '<div class="hb-empty"><h3>Checking your players…</h3></div>';
    else if (R.err) h = '<div class="hb-empty"><h3>Could not load</h3><p>' + esc(R.err) + '</p></div>';
    else if (!have.length) {
      const reach = R.players.filter((p) => p.reachable).length;
      h = '<div class="hb-empty"><div class="hb-empty-ico">' + icon('zap', 40) + '</div><h3>Remote Falcon plugin not found</h3><p>' + (reach ? 'None of your ' + reach + ' reachable player(s) has the Remote Falcon plugin installed.' : 'No player answered.') + ' Install it on the player that runs your show from <b>FPP → Content Setup → Plugin Manager → Remote Falcon</b>, then come back here.</p></div>';
    } else {
      const p = cur();
      h += '<div class="hb-rf-head"><h2>' + icon('zap', 20) + ' Remote Falcon</h2>' + (have.length > 1 ? '<div class="hb-seg" id="rf-sel">' + have.map((x) => '<button type="button" class="' + (x.id === R.sel ? 'on' : '') + '" data-rfp="' + esc(x.id) + '">' + esc(x.name) + '</button>').join('') + '</div>' : '<span class="hb-count">' + esc(p.name) + '</span>') +
        '<span class="hb-rf-ver">plugin v' + esc(p.version || '?') + '</span><a class="hb-btn sm" href="' + esc('http://' + p.ip + '/plugin.php?plugin=remote-falcon&page=remote_falcon_ui.html') + '" target="_blank" rel="noopener">' + icon('ext', 12) + ' Open plugin page</a></div>';
      h += statusTiles(p) + findingsHtml(p) + '<div class="hb-rf-cols"><div>' + controlsHtml(p) + '</div><div>' + logHtml(p) + '</div></div>';
    }
    // do not wipe a field the person is typing in
    const typing = document.activeElement && R.el.contains(document.activeElement) && /^(INPUT|SELECT)$/.test(document.activeElement.tagName) && document.activeElement.type !== 'checkbox';
    if (typing && R.loaded && !R.err) return;
    R.el.innerHTML = h;
    window.scrollTo(0, keep.y);
  }

  /* ------------------------------------------------------------ actions */
  async function onClick(e) {
    const sel = e.target.closest('[data-rfp]');
    if (sel) { R.sel = sel.dataset.rfp; draw(); loadDetails(); return; }
    const b = e.target.closest('[data-rf]'); if (!b || ro()) return;
    const [a, arg] = b.dataset.rf.split(':');
    const val = (id) => { const x = $('#' + id); return x ? x.value : ''; };
    if (a === 'cmd') {
      const stopping = arg === 'stop';
      if (stopping && !(await H.confirm('Stop the Remote Falcon listener? Viewers will not be able to control the show until it is started again.', 'Stop listener', true))) return;
      return change('cmd', { name: arg }, { restart: 'Listener restarted', stop: 'Listener stopped', viewer_on: 'Viewer control turned on', viewer_off: 'Viewer control turned off', psa_on: 'Managed PSA turned on', psa_off: 'Managed PSA turned off' }[arg]);
    }
    if (a === 'purge') { if (!(await H.confirm('Clear the viewer request queue and reset all votes?', 'Purge', true))) return; return change('cmd', { name: 'purge' }, 'Queue purged and votes reset'); }
    if (a === 'health' || a === 'updates') {
      b.disabled = true;
      try { const r = await H.api('rf_change', { id: cur().id, what: a, args: {} }); H.toast(r.msg, r.ok ? 'ok' : 'err'); } catch (err) { H.toast(err.message, 'err'); } finally { b.disabled = false; }
      return;
    }
    if (a === 'page') { const n = val('rf-page'); if (!n) return H.toast('Choose a viewer page first', 'err'); return change('page', { name: n }, 'Viewer page "' + n + '" is now active'); }
    if (a === 'sync') {
      const n = val('rf-pl'); if (!n) return H.toast('Choose a playlist first', 'err');
      if (!(await H.confirm('Upload "' + n + '" to Remote Falcon and use it as the remote playlist? This replaces the song list your viewers see.', 'Sync'))) return;
      b.disabled = true; H.toast('Syncing… this can take a minute', 'info');
      try { return await change('sync', { playlist: n, metadata: !!$('#rf-meta').checked }); } finally { b.disabled = false; }
    }
    if (a === 'timing') {
      const fetch = await change('set', { key: 'requestFetchTime', value: val('rf-fetch'), restart: false }, 'Fetch time saved'); if (!fetch) return;
      const wait = await change('set', { key: 'additionalWaitTime', value: val('rf-wait'), restart: false }, 'Wait time saved'); if (!wait) return;
      return change('set', { key: 'fppStatusCheckTime', value: val('rf-chk'), restart: true }, 'Timings saved - listener restarted');
    }
    if (a === 'api') return change('set', { key: 'pluginsApiPath', value: val('rf-api') }, 'API address saved - listener restarted');
    if (a === 'token') { const t = val('rf-tok'); if (!t) return H.toast('Paste the token first', 'err'); const r = await change('set', { key: 'remoteToken', value: t }, 'Show token saved - listener restarted'); const x = $('#rf-tok'); if (x) x.value = ''; return r; }
    if (a === 'log') { await loadDetails(true); return; }
  }

  function onChange(e) {
    if (ro()) return;
    const m = { 'rf-int': 'interruptSchedule', 'rf-verb': 'verboseLogging', 'rf-meta': 'autoSyncMetadata', 'rf-auto': 'autoSyncPlaylist' }[e.target.id];
    if (!m) return;
    change('set', { key: m, value: e.target.checked, restart: m !== 'autoSyncMetadata' }, (e.target.checked ? 'Turned on: ' : 'Turned off: ') + e.target.parentElement.textContent.trim());
  }

  H.rf = {
    mount(el) {
      R.el = el; R.mounted = true; R.loaded = false; R.err = '';
      el.addEventListener('click', onClick); el.addEventListener('change', onChange);
      draw(); load().then(loadDetails);
      clearInterval(R.timer); R.timer = setInterval(() => { if (!document.hidden) load(); }, 10000);
    },
    unmount() { R.mounted = false; clearInterval(R.timer); R.timer = null; R.el = null; },
  };
})();
