/* Social Studio front-end. Plain JS + Tabulator; talks to SocialStudioController (JSON). */
(function () {
    'use strict';

    const S = window.SS;
    const $ = (sel, root) => (root || document).querySelector(sel);
    const $$ = (sel, root) => Array.from((root || document).querySelectorAll(sel));
    const EMOJIS = ['🔥', '✨', '💜', '🙌', '🛍️', '🎉', '📣', '🚀', '😍', '👀', '💯', '🎁'];
    const QUICK_REPLIES = ['Thank you! 💜', 'Love this 🙌', 'DM us your order number 📩', 'More coming soon 🚀'];
    const FALLBACK_PLAT = { label: 'Network', icon: 'fa-solid fa-share-nodes', color: '#7c4dff', caps: {} };
    const ENV_HELP = {
        meta: ['SOCIAL_META_APP_ID', 'SOCIAL_META_APP_SECRET'],
        linkedin: ['SOCIAL_LINKEDIN_CLIENT_ID', 'SOCIAL_LINKEDIN_CLIENT_SECRET'],
        google: ['SOCIAL_GOOGLE_CLIENT_ID', 'SOCIAL_GOOGLE_CLIENT_SECRET'],
        x: ['SOCIAL_X_CLIENT_ID', 'SOCIAL_X_CLIENT_SECRET'],
        tiktok: ['SOCIAL_TIKTOK_CLIENT_KEY', 'SOCIAL_TIKTOK_CLIENT_SECRET'],
        pinterest: ['SOCIAL_PINTEREST_APP_ID', 'SOCIAL_PINTEREST_APP_SECRET'],
        threads: ['SOCIAL_THREADS_APP_ID', 'SOCIAL_THREADS_APP_SECRET'],
        reddit: ['SOCIAL_REDDIT_CLIENT_ID', 'SOCIAL_REDDIT_CLIENT_SECRET'],
        gbp: ['SOCIAL_GOOGLE_CLIENT_ID', 'SOCIAL_GOOGLE_CLIENT_SECRET'],
        tumblr: ['SOCIAL_TUMBLR_CLIENT_ID', 'SOCIAL_TUMBLR_CLIENT_SECRET'],
    };

    const state = {
        accounts: S.accounts || [],
        catalog: S.catalog || {},
        stats: S.stats || {},
        posts: [],
        postsLoaded: false,
        comments: [],
        counts: { open: 0, replied: 0, resolved: 0 },
        inbox: { status: 'open', platform: '', account: '', q: '' },
        inboxLoaded: false,
        postFilter: '',
        postSearch: '',
        month: startOfMonth(new Date()),
        tab: 'create',
        pvPlatform: null,
        selectedComment: null,
        composer: newComposer(),
        tables: {},
    };

    // ---------------------------------------------------------------- utils
    function newComposer() {
        return { id: null, selected: new Set(), caption: '', link: '', media: [], mode: 'now', when: '', custom: false, overrides: {} };
    }
    function startOfMonth(d) { return new Date(d.getFullYear(), d.getMonth(), 1); }
    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }
    function plat(p) { return state.catalog[p] || Object.assign({}, FALLBACK_PLAT, { label: p }); }
    function len(text) { return Array.from(text || '').length; }
    function pad(n) { return String(n).padStart(2, '0'); }
    function toLocalInput(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); }
    function dayKey(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function fmtWhen(iso) {
        if (!iso) return '—';
        return new Date(iso).toLocaleString(undefined, { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
    }
    function ago(iso) {
        if (!iso) return '';
        const s = Math.max(1, Math.round((Date.now() - new Date(iso).getTime()) / 1000));
        if (s < 3600) return Math.max(1, Math.round(s / 60)) + 'm ago';
        if (s < 86400) return Math.round(s / 3600) + 'h ago';
        if (s < 86400 * 14) return Math.round(s / 86400) + 'd ago';
        return new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
    }

    // Tabulator 6 only accepts calls after tableBuilt, so data goes in at construction and later updates wait for the flag.
    function mkTable(key, el, opts, data) {
        const t = new Tabulator(el, Object.assign({}, opts, { data: data }));
        t.__built = false;
        t.on('tableBuilt', () => { t.__built = true; });
        state.tables[key] = t;
        return t;
    }
    function setTable(key, data, after) {
        const t = state.tables[key];
        if (!t) return;
        const run = () => { const p = t.replaceData(data); if (after) Promise.resolve(p).then(after); };
        if (t.__built) run(); else t.on('tableBuilt', run);
    }
    async function api(method, url, body, isForm) {
        const opts = { method, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': S.csrf, 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' };
        if (body !== undefined) {
            if (isForm) { opts.body = body; } else { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
        }
        const res = await fetch(url, opts);
        let json = null;
        try { json = await res.json(); } catch (e) { /* non-json */ }
        if (!res.ok || (json && json.ok === false)) {
            let msg = (json && json.message) || '';
            if (json && json.errors) msg = Object.values(json.errors)[0][0];
            if (!msg) msg = res.status === 403 ? 'You do not have permission for that.' : res.status === 419 ? 'Session expired — refresh the page.' : 'Request failed (' + res.status + ').';
            const err = new Error(msg);
            err.status = res.status;
            throw err;
        }
        return json || {};
    }

    function toast(msg, type) {
        const el = document.createElement('div');
        el.className = 'ss-toast' + (type === 'ok' ? ' is-ok' : type === 'err' ? ' is-err' : '');
        el.textContent = msg;
        $('#ssToasts').appendChild(el);
        setTimeout(() => el.remove(), type === 'err' ? 7000 : 3800);
    }

    function openModal(html) {
        $('#ssModalBody').innerHTML = html;
        $('#ssModal').classList.add('is-open');
    }
    function closeModal() { $('#ssModal').classList.remove('is-open'); }
    $('#ssModal').addEventListener('mousedown', (e) => { if (e.target.id === 'ssModal') closeModal(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeModal(); });

    function bubble(p, cls, extra) {
        const m = plat(p);
        return '<span class="ss-bubble ' + (cls || '') + ' ' + (extra || '') + '" style="--c:' + esc(m.color) + '" title="' + esc(m.label) + '"><i class="' + esc(m.icon) + '"></i></span>';
    }
    function statusChip(st) {
        const label = { draft: 'Draft', scheduled: 'Scheduled', publishing: 'Publishing', published: 'Live', partial: 'Partly live', failed: 'Failed', open: 'Needs reply', replied: 'Replied', resolved: 'Done' }[st] || st;
        return '<span class="ss-st ss-st--' + esc(st) + '">' + esc(label) + '</span>';
    }
    function accountById(id) { return state.accounts.find((a) => a.id === Number(id)); }
    function publishable(a) { return a && a.caps && a.caps.publish; }

    // ---------------------------------------------------------------- hero stats & tabs
    function renderStats() {
        const s = state.stats;
        const items = [
            ['Accounts', s.accounts || 0, ''], ['Scheduled', s.scheduled || 0, ''], ['Live · 30d', s.published_30d || 0, ''],
            ['Needs attention', s.failed || 0, (s.failed || 0) > 0 ? 'is-alert' : ''], ['Open comments', s.open_comments || 0, ''],
        ];
        $('#ssStats').innerHTML = items.map((i) => '<div class="ss-stat ' + i[2] + '"><b>' + i[1] + '</b><span>' + i[0] + '</span></div>').join('');
        const dot = $('#ssInboxDot');
        dot.hidden = !(s.open_comments > 0);
        dot.textContent = s.open_comments > 99 ? '99+' : s.open_comments;
    }

    function setTab(name, silent) {
        state.tab = name;
        $$('.ss-tab[data-tab]').forEach((t) => t.classList.toggle('is-active', t.dataset.tab === name));
        $$('.ss-panel').forEach((p) => p.classList.toggle('is-active', p.dataset.panel === name));
        if (!silent) {
            const url = new URL(location.href);
            url.searchParams.set('tab', name);
            history.replaceState(null, '', url);
        }
        if (name === 'calendar' || name === 'posts') loadPosts().then(() => { if (name === 'calendar') renderCalendar(); else renderPosts(); });
        if (name === 'inbox') loadInbox();
        if (name === 'connect') renderConnect();
        setTimeout(() => Object.values(state.tables).forEach((t) => t && t.__built && t.redraw(true)), 60);
    }
    $('#ssTabs').addEventListener('click', (e) => {
        const b = e.target.closest('button[data-tab]');
        if (b) setTab(b.dataset.tab);
    });

    // ---------------------------------------------------------------- composer: accounts
    function renderAccounts() {
        const box = $('#ssAccts');
        if (!state.accounts.length) {
            box.innerHTML = '<div class="ss-empty" style="width:100%"><i class="fa-solid fa-plug-circle-xmark"></i>No accounts yet.<br><button class="ss-btn ss-btn--primary" style="margin-top:12px" data-goto="connect">Connect your first network</button></div>';
            return;
        }
        box.innerHTML = state.accounts.map((a) => {
            const can = publishable(a);
            const on = state.composer.selected.has(a.id);
            const tip = can ? a.name : (a.caps && a.caps.note) || 'Posting is not available for this network.';
            return '<button type="button" class="ss-acct ' + (on ? 'is-on' : '') + (can ? '' : ' is-off') + '" data-id="' + a.id + '" title="' + esc(tip) + '">' +
                bubble(a.platform, '', '') + '<span class="ss-nm">' + esc(a.name) + '</span></button>';
        }).join('');
        $('#ssSelCount').textContent = state.composer.selected.size ? state.composer.selected.size + ' selected' : 'pick one or more';
    }
    $('#ssAccts').addEventListener('click', (e) => {
        const goto = e.target.closest('[data-goto]');
        if (goto) return setTab(goto.dataset.goto);
        const b = e.target.closest('.ss-acct');
        if (!b) return;
        const a = accountById(b.dataset.id);
        if (!publishable(a)) { toast((a.caps && a.caps.note) || 'Posting is not available for this network.', 'err'); return; }
        const sel = state.composer.selected;
        if (sel.has(a.id)) sel.delete(a.id); else sel.add(a.id);
        renderAccounts();
        refreshComposer(true);
    });

    // ---------------------------------------------------------------- composer: text, limits, overrides, preview
    function selectedAccounts() { return Array.from(state.composer.selected).map(accountById).filter(Boolean); }
    function textFor(a) {
        const c = state.composer;
        return c.custom && c.overrides[a.id] != null && c.overrides[a.id] !== '' ? c.overrides[a.id] : c.caption;
    }

    function renderLimits() {
        const c = state.composer;
        const seen = new Set();
        const chips = [];
        selectedAccounts().forEach((a) => {
            const max = (a.caps && a.caps.max_chars) || 0;
            const n = len(textFor(a) + (c.link ? '\n' + c.link : ''));
            const key = a.platform + '|' + (c.custom ? a.id : '');
            if (seen.has(key)) return;
            seen.add(key);
            const over = max && n > max;
            const warn = max && !over && n > max * 0.9;
            chips.push('<span class="ss-limit ' + (over ? 'is-over' : warn ? 'is-warn' : '') + '">' + bubble(a.platform, 'ss-bubble--sm') + n + (max ? ' / ' + max : '') + '</span>');
            if (a.platform === 'instagram' && !c.media.length) chips.push('<span class="ss-limit is-over"><i class="fa-brands fa-instagram"></i> needs a photo or video</span>');
        });
        if (!chips.length) chips.push('<span class="ss-limit">' + len(c.caption) + ' characters</span>');
        $('#ssLimits').innerHTML = chips.join('');
    }

    function renderOverrides() {
        const c = state.composer;
        const box = $('#ssOverrides');
        if (!c.custom) { box.innerHTML = ''; return; }
        const accts = selectedAccounts();
        if (!accts.length) { box.innerHTML = '<div class="ss-note is-info">Pick accounts first, then tweak the text for each one.</div>'; return; }
        box.innerHTML = accts.map((a) =>
            '<div class="ss-override"><div class="ss-row" style="margin-bottom:8px">' + bubble(a.platform, 'ss-bubble--sm') + '<b style="font-size:13px">' + esc(a.name) + '</b></div>' +
            '<textarea class="ss-textarea" data-ov="' + a.id + '" placeholder="Leave empty to use the main text">' + esc(c.overrides[a.id] || '') + '</textarea></div>'
        ).join('');
    }

    function renderPreview() {
        const c = state.composer;
        const accts = selectedAccounts();
        const plats = Array.from(new Set(accts.map((a) => a.platform)));
        if (!plats.length) {
            $('#ssPvTabs').innerHTML = '';
            $('#ssPv').innerHTML = '<div class="ss-empty"><i class="fa-regular fa-eye"></i>Pick an account to see how it will look.</div>';
            $('#ssPvNote').innerHTML = '';
            return;
        }
        if (!plats.includes(state.pvPlatform)) state.pvPlatform = plats[0];
        $('#ssPvTabs').innerHTML = plats.map((p) => '<button type="button" class="ss-pv-tab ' + (p === state.pvPlatform ? 'is-on' : '') + '" data-p="' + p + '"><i class="' + esc(plat(p).icon) + '"></i> ' + esc(plat(p).label) + '</button>').join('');
        const a = accts.find((x) => x.platform === state.pvPlatform);
        const text = textFor(a);
        const n = Math.min(c.media.length, 4);
        const media = c.media.slice(0, 4).map((m) => m.type === 'video' ? '<video src="' + esc(m.url) + '" muted></video>' : '<img src="' + esc(m.url) + '" alt="">').join('');
        $('#ssPv').innerHTML =
            '<div class="ss-pv"><div class="ss-pv-head">' + bubble(a.platform, 'ss-bubble--lg') + '<div><b>' + esc(a.name) + '</b><small>Just now · ' + esc(plat(a.platform).label) + '</small></div></div>' +
            '<div class="ss-pv-body ' + (text ? '' : 'is-empty') + '">' + (text ? esc(text) : 'Your text shows up here…') + '</div>' +
            (c.link ? '<div class="ss-pv-link"><i class="fa-solid fa-link"></i> ' + esc(c.link) + '</div>' : '') +
            (n ? '<div class="ss-pv-media n' + n + '">' + media + '</div>' : '') +
            '<div class="ss-pv-foot"><span><i class="fa-regular fa-heart"></i> Like</span><span><i class="fa-regular fa-comment"></i> Comment</span><span><i class="fa-solid fa-share"></i> Share</span></div></div>';
        const notes = [];
        const caps = a.caps || {};
        if (caps.note) notes.push('<div class="ss-note is-info">' + esc(caps.note) + '</div>');
        $('#ssPvNote').innerHTML = notes.join('');
    }
    $('#ssPvTabs').addEventListener('click', (e) => {
        const b = e.target.closest('.ss-pv-tab');
        if (b) { state.pvPlatform = b.dataset.p; renderPreview(); }
    });

    function refreshComposer(rebuildOverrides) {
        renderLimits();
        renderPreview();
        if (rebuildOverrides) renderOverrides();
        renderSubmit();
    }

    $('#ssEmojis').innerHTML = EMOJIS.map((e) => '<button type="button" class="ss-emoji" data-e="' + e + '">' + e + '</button>').join('');
    $('#ssEmojis').addEventListener('click', (e) => {
        const b = e.target.closest('.ss-emoji');
        if (!b) return;
        const ta = $('#ssCaption');
        const pos = ta.selectionStart == null ? ta.value.length : ta.selectionStart;
        ta.value = ta.value.slice(0, pos) + b.dataset.e + ta.value.slice(ta.selectionEnd == null ? pos : ta.selectionEnd);
        ta.focus();
        ta.selectionStart = ta.selectionEnd = pos + b.dataset.e.length;
        state.composer.caption = ta.value;
        refreshComposer(false);
    });
    $('#ssCaption').addEventListener('input', (e) => { state.composer.caption = e.target.value; refreshComposer(false); });
    $('#ssLink').addEventListener('input', (e) => { state.composer.link = e.target.value.trim(); refreshComposer(false); });
    $('#ssCustom').addEventListener('change', (e) => { state.composer.custom = e.target.checked; refreshComposer(true); });
    $('#ssOverrides').addEventListener('input', (e) => {
        const t = e.target.closest('[data-ov]');
        if (!t) return;
        state.composer.overrides[t.dataset.ov] = t.value;
        refreshComposer(false);
    });

    // ---------------------------------------------------------------- composer: media
    function renderMedia() {
        $('#ssMedia').innerHTML = state.composer.media.map((m, i) =>
            '<div class="ss-thumb ' + (m.loading ? 'is-loading' : '') + '">' +
            (m.loading ? '' : (m.type === 'video' ? '<video src="' + esc(m.url) + '" muted></video>' : '<img src="' + esc(m.url) + '" alt="">')) +
            (m.type === 'video' && !m.loading ? '<span class="ss-badge"><i class="fa-solid fa-play"></i> video</span>' : '') +
            (m.loading ? '' : '<button type="button" data-rm="' + i + '" title="Remove"><i class="fa-solid fa-xmark"></i></button>') + '</div>'
        ).join('');
    }
    async function uploadFiles(files) {
        for (const file of Array.from(files)) {
            if (state.composer.media.length >= 10) { toast('Max 10 files per post.', 'err'); break; }
            const holder = { loading: true, type: /^video/.test(file.type) ? 'video' : 'image', url: '' };
            state.composer.media.push(holder);
            renderMedia();
            try {
                const fd = new FormData();
                fd.append('file', file);
                const res = await api('POST', S.urls.upload, fd, true);
                Object.assign(holder, { loading: false, url: res.url, type: res.type, name: res.name });
            } catch (err) {
                state.composer.media = state.composer.media.filter((m) => m !== holder);
                toast(file.name + ': ' + err.message, 'err');
            }
            renderMedia();
            refreshComposer(false);
        }
    }
    $('#ssDrop').addEventListener('click', () => $('#ssFile').click());
    $('#ssFile').addEventListener('change', (e) => { uploadFiles(e.target.files); e.target.value = ''; });
    ['dragenter', 'dragover'].forEach((ev) => $('#ssDrop').addEventListener(ev, (e) => { e.preventDefault(); $('#ssDrop').classList.add('is-over'); }));
    ['dragleave', 'drop'].forEach((ev) => $('#ssDrop').addEventListener(ev, (e) => { e.preventDefault(); $('#ssDrop').classList.remove('is-over'); }));
    $('#ssDrop').addEventListener('drop', (e) => uploadFiles(e.dataTransfer.files));
    $('#ssMedia').addEventListener('click', (e) => {
        const b = e.target.closest('[data-rm]');
        if (!b) return;
        state.composer.media.splice(Number(b.dataset.rm), 1);
        renderMedia();
        refreshComposer(false);
    });

    // ---------------------------------------------------------------- composer: schedule + submit
    const tzName = (Intl.DateTimeFormat().resolvedOptions() || {}).timeZone || '';
    $('#ssWhenTz').textContent = tzName ? 'your time (' + tzName + ')' : '';
    function quickTimes() {
        const now = new Date();
        const at = (addDays, h, m) => { const d = new Date(now); d.setDate(d.getDate() + addDays); d.setHours(h, m || 0, 0, 0); return d; };
        const inHour = new Date(now.getTime() + 3600 * 1000);
        const nextMon = at(((8 - now.getDay()) % 7) || 7, 10);
        return [['In 1 hour', inHour], ['Today 6 PM', at(0, 18)], ['Tomorrow 9 AM', at(1, 9)], ['Tomorrow 6 PM', at(1, 18)], ['Next Monday 10 AM', nextMon]]
            .filter((q) => q[1].getTime() > now.getTime());
    }
    function renderQuick() {
        $('#ssQuick').innerHTML = quickTimes().map((q, i) => '<button type="button" class="ss-chip" data-q="' + i + '">' + q[0] + '</button>').join('');
    }
    $('#ssQuick').addEventListener('click', (e) => {
        const b = e.target.closest('[data-q]');
        if (!b) return;
        state.composer.when = toLocalInput(quickTimes()[Number(b.dataset.q)][1]);
        $('#ssWhenInput').value = state.composer.when;
    });
    $('#ssWhenInput').addEventListener('input', (e) => { state.composer.when = e.target.value; });
    $('#ssMode').addEventListener('click', (e) => {
        const b = e.target.closest('button[data-mode]');
        if (!b) return;
        setMode(b.dataset.mode);
    });
    function setMode(mode) {
        state.composer.mode = mode;
        $$('#ssMode button').forEach((x) => x.classList.toggle('is-on', x.dataset.mode === mode));
        $('#ssWhen').hidden = mode !== 'schedule';
        if (mode === 'schedule') {
            if (!state.composer.when) {
                const d = new Date(Date.now() + 3600 * 1000);
                d.setMinutes(0, 0, 0);
                state.composer.when = toLocalInput(d);
            }
            $('#ssWhenInput').value = state.composer.when;
            renderQuick();
        }
        renderSubmit();
    }
    function renderSubmit() {
        const c = state.composer;
        const btn = $('#ssSubmit');
        const label = c.mode === 'now' ? 'Post now 🚀' : c.mode === 'schedule' ? 'Schedule it 📅' : 'Save draft 💾';
        btn.innerHTML = (c.id ? 'Update · ' : '') + label;
        btn.disabled = !S.can_publish;
        $('#ssNoRights').hidden = !!S.can_publish;
        $('#ssEditing').textContent = c.id ? 'Editing post #' + c.id : '';
    }

    function composerProblem(mode) {
        const c = state.composer;
        if (mode === 'draft') return '';
        if (!c.selected.size) return 'Pick at least one account.';
        if (!c.caption.trim() && !c.media.length && !c.link) return 'Add some text, a link or media first.';
        if (c.media.some((m) => m.loading)) return 'Hold on — media is still uploading.';
        for (const a of selectedAccounts()) {
            const max = (a.caps && a.caps.max_chars) || 0;
            if (max && len(textFor(a) + (c.link ? '\n' + c.link : '')) > max) return a.name + ' (' + plat(a.platform).label + ') is over its ' + max + ' character limit.';
            if (a.platform === 'instagram' && !c.media.length) return 'Instagram needs a photo or video.';
            for (const m of c.media) if ((a.caps.media || []).indexOf(m.type) < 0) return plat(a.platform).label + ' does not take ' + m.type + ' files.';
        }
        if (mode === 'schedule') {
            if (!c.when) return 'Choose when to post.';
            if (new Date(c.when).getTime() < Date.now() - 60000) return 'That time is in the past.';
        }
        return '';
    }

    async function submitComposer() {
        const c = state.composer;
        const problem = composerProblem(c.mode);
        if (problem) return toast(problem, 'err');
        const btn = $('#ssSubmit');
        btn.disabled = true;
        const original = btn.innerHTML;
        btn.innerHTML = '<span class="ss-spin"></span> ' + (c.mode === 'now' ? 'Posting…' : 'Saving…');
        try {
            const overrides = {};
            if (c.custom) Object.keys(c.overrides).forEach((k) => { if (c.selected.has(Number(k)) && (c.overrides[k] || '').trim()) overrides[k] = c.overrides[k]; });
            const res = await api('POST', S.urls.savePost, {
                id: c.id, caption: c.caption, link: c.link || null,
                media: c.media.filter((m) => !m.loading).map((m) => ({ url: m.url, type: m.type })),
                account_ids: Array.from(c.selected), overrides, mode: c.mode,
                scheduled_at: c.mode === 'schedule' ? new Date(c.when).toISOString() : null,
            });
            upsertPost(res.post);
            state.stats = res.stats || state.stats;
            renderStats();
            const mode = c.mode;
            resetComposer();
            if (mode === 'now') {
                if (res.post.status === 'published') toast('Live on every network 🎉', 'ok'); else showPostResult(res.post);
                setTab('posts');
            } else if (mode === 'schedule') {
                toast('Scheduled for ' + fmtWhen(res.post.scheduled_at) + ' ✅', 'ok');
                state.month = startOfMonth(new Date(res.post.scheduled_at));
                setTab('calendar');
            } else {
                toast('Draft saved 💾', 'ok');
            }
        } catch (err) {
            toast(err.message, 'err');
            btn.innerHTML = original;
            btn.disabled = false;
        }
        renderSubmit();
    }
    $('#ssSubmit').addEventListener('click', submitComposer);
    $('#ssReset').addEventListener('click', resetComposer);

    function resetComposer() {
        state.composer = newComposer();
        $('#ssCaption').value = '';
        $('#ssLink').value = '';
        $('#ssCustom').checked = false;
        renderAccounts();
        renderMedia();
        setMode('now');
        refreshComposer(true);
    }

    function editPost(post, whenOverride) {
        const c = newComposer();
        c.id = post.id;
        c.caption = post.caption || '';
        c.link = post.link || '';
        c.media = (post.media || []).map((m) => ({ url: m.url, type: m.type, loading: false }));
        (post.targets || []).forEach((t) => { if (accountById(t.account_id)) c.selected.add(t.account_id); });
        const ov = post.overrides && !Array.isArray(post.overrides) ? post.overrides : {};
        c.overrides = Object.assign({}, ov);
        c.custom = Object.keys(ov).length > 0;
        c.mode = post.status === 'scheduled' ? 'schedule' : post.status === 'draft' ? 'draft' : 'now';
        if (post.scheduled_at && c.mode === 'schedule') c.when = toLocalInput(new Date(post.scheduled_at));
        if (whenOverride) { c.when = toLocalInput(whenOverride); c.mode = 'schedule'; }
        state.composer = c;
        $('#ssCaption').value = c.caption;
        $('#ssLink').value = c.link;
        $('#ssCustom').checked = c.custom;
        renderAccounts();
        renderMedia();
        setMode(c.mode);
        refreshComposer(true);
        setTab('create');
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    // ---------------------------------------------------------------- posts data
    async function loadPosts(force) {
        if (state.postsLoaded && !force) return;
        try {
            const res = await api('GET', S.urls.posts);
            state.posts = res.posts || [];
            state.postsLoaded = true;
            state.stats = res.stats || state.stats;
            renderStats();
        } catch (err) { toast(err.message, 'err'); }
    }
    function upsertPost(post) {
        const i = state.posts.findIndex((p) => p.id === post.id);
        if (i >= 0) state.posts[i] = post; else state.posts.unshift(post);
    }
    function postWhen(p) { return p.scheduled_at || p.published_at || null; }

    function showPostResult(post) {
        const rows = (post.targets || []).map((t) =>
            '<div class="ss-accrow">' + bubble(t.platform, '', t.status === 'published' ? 'is-ok' : t.status === 'failed' ? 'is-bad' : 'is-wait') +
            '<div style="flex:1"><b>' + esc(t.account_name || plat(t.platform).label) + '</b><small>' + (t.status === 'published' ? 'Live' : t.status === 'failed' ? 'Failed' : 'Waiting') + '</small>' +
            (t.error ? '<ul class="ss-err-list"><li>' + esc(t.error) + '</li></ul>' : '') + '</div>' +
            (t.permalink ? '<a class="ss-btn ss-btn--sm" target="_blank" rel="noopener" href="' + esc(t.permalink) + '">Open</a>' : '') + '</div>'
        ).join('');
        openModal('<h3>' + (post.status === 'published' ? 'All live 🎉' : post.status === 'failed' ? 'Nothing went live 😬' : 'Partly live') + '</h3>' +
            '<p class="ss-muted" style="margin:0 0 10px;font-size:13px">' + esc((post.caption || '').slice(0, 140)) + '</p>' + rows +
            '<div class="ss-row" style="margin-top:18px"><span class="ss-spacer"></span>' +
            (post.status !== 'published' ? '<button class="ss-btn ss-btn--primary" data-modal-retry="' + post.id + '">Retry failed</button>' : '') +
            '<button class="ss-btn" data-modal-close>Close</button></div>');
    }

    // ---------------------------------------------------------------- posts table
    function filteredPosts() {
        const q = state.postSearch.toLowerCase();
        return state.posts.filter((p) => {
            if (state.postFilter === 'failed' && !['failed', 'partial'].includes(p.status)) return false;
            if (state.postFilter && state.postFilter !== 'failed' && p.status !== state.postFilter) return false;
            if (q && !((p.caption || '') + ' ' + (p.created_by || '') + ' ' + (p.targets || []).map((t) => t.account_name).join(' ')).toLowerCase().includes(q)) return false;
            return true;
        });
    }
    function renderPosts() {
        if (!state.tables.posts) {
            mkTable('posts', '#ssPostsTable', {
                layout: 'fitColumns', pagination: true, paginationSize: 12, placeholder: 'No posts here yet — go make something ✨',
                columns: [
                    { title: 'Status', field: 'status', width: 120, formatter: (c) => statusChip(c.getValue()) },
                    { title: 'Post', field: 'caption', minWidth: 260, formatter: (c) => {
                        const p = c.getData();
                        const first = (p.media || [])[0];
                        const th = first ? (first.type === 'video' ? '<div class="ss-ph"><i class="fa-solid fa-film"></i></div>' : '<img src="' + esc(first.url) + '" alt="">') : '<div class="ss-ph"><i class="fa-regular fa-message"></i></div>';
                        return '<div class="ss-cell">' + th + '<div class="ss-cap">' + (esc(p.caption) || '<span class="ss-muted">(no text)</span>') + '</div></div>';
                    } },
                    { title: 'Networks', field: 'targets', width: 170, headerSort: false, formatter: (c) => {
                        const html = (c.getValue() || []).map((t) => {
                            const ring = t.status === 'published' ? 'is-ok' : t.status === 'failed' ? 'is-bad' : 'is-wait';
                            const b = '<span title="' + esc((t.account_name || '') + (t.error ? ' — ' + t.error : '')) + '">' + bubble(t.platform, 'ss-bubble--sm', ring) + '</span>';
                            return t.permalink ? '<a href="' + esc(t.permalink) + '" target="_blank" rel="noopener">' + b + '</a>' : b;
                        }).join('');
                        return '<div class="ss-bubbles">' + (html || '<span class="ss-muted">—</span>') + '</div>';
                    } },
                    { title: 'When', field: 'scheduled_at', width: 170, sorter: (a, b, ra, rb) => new Date(postWhen(ra.getData()) || 0) - new Date(postWhen(rb.getData()) || 0), formatter: (c) => esc(fmtWhen(postWhen(c.getData()))) },
                    { title: 'By', field: 'created_by', width: 110, formatter: (c) => esc(c.getValue() || '—') },
                    { title: '', field: 'id', width: 190, headerSort: false, formatter: (c) => {
                        const p = c.getData();
                        const live = ['published', 'publishing'].includes(p.status);
                        const link = (p.targets || []).find((t) => t.permalink);
                        let h = '<div class="ss-acts">';
                        if (S.can_publish && !live) h += '<button class="ss-btn ss-btn--sm" data-act="edit" data-id="' + p.id + '" title="Edit"><i class="fa-solid fa-pen"></i></button>';
                        if (S.can_publish && !live && (p.targets || []).length) h += '<button class="ss-btn ss-btn--sm ss-btn--lime" data-act="publish" data-id="' + p.id + '" title="Publish now / retry"><i class="fa-solid fa-paper-plane"></i></button>';
                        if (link) h += '<a class="ss-btn ss-btn--sm" target="_blank" rel="noopener" href="' + esc(link.permalink) + '" title="Open live post"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>';
                        h += '<button class="ss-btn ss-btn--sm" data-act="view" data-id="' + p.id + '" title="Details"><i class="fa-regular fa-eye"></i></button>';
                        if (S.can_publish) h += '<button class="ss-btn ss-btn--sm ss-btn--danger" data-act="delete" data-id="' + p.id + '" title="Delete"><i class="fa-regular fa-trash-can"></i></button>';
                        return h + '</div>';
                    } },
                ],
            }, filteredPosts());
            return;
        }
        setTable('posts', filteredPosts());
    }
    $('#ssPostFilters').addEventListener('click', (e) => {
        const b = e.target.closest('.ss-pill');
        if (!b) return;
        state.postFilter = b.dataset.status;
        $$('#ssPostFilters .ss-pill').forEach((x) => x.classList.toggle('is-on', x === b));
        renderPosts();
    });
    let postSearchTimer;
    $('#ssPostSearch').addEventListener('input', (e) => {
        clearTimeout(postSearchTimer);
        postSearchTimer = setTimeout(() => { state.postSearch = e.target.value.trim(); renderPosts(); }, 200);
    });

    async function postAction(act, id) {
        const post = state.posts.find((p) => p.id === Number(id));
        if (!post) return;
        if (act === 'edit') return editPost(post);
        if (act === 'view') return showPostResult(post);
        if (act === 'publish') {
            toast('Publishing…');
            try {
                const res = await api('POST', S.urls.postBase + '/' + id + '/publish');
                upsertPost(res.post);
                state.stats = res.stats || state.stats;
                renderStats(); renderPosts(); renderCalendar();
                if (res.post.status === 'published') toast('Live 🎉', 'ok'); else showPostResult(res.post);
            } catch (err) { toast(err.message, 'err'); }
        }
        if (act === 'delete') {
            openModal('<h3>Delete this post?</h3><p class="ss-muted" style="font-size:13px">It is removed from Social Studio only. Anything already live on a network stays there.</p>' +
                '<div class="ss-row" style="margin-top:16px"><span class="ss-spacer"></span><button class="ss-btn" data-modal-close>Keep</button><button class="ss-btn ss-btn--danger" data-modal-delete="' + id + '">Delete</button></div>');
        }
    }
    $('#ssPostsTable').addEventListener('click', (e) => {
        const b = e.target.closest('[data-act]');
        if (b) postAction(b.dataset.act, b.dataset.id);
    });

    // ---------------------------------------------------------------- calendar
    function renderCalendar() {
        const m = state.month;
        $('#ssCalTitle').textContent = m.toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
        const first = new Date(m.getFullYear(), m.getMonth(), 1);
        const offset = (first.getDay() + 6) % 7; // Monday first
        const start = new Date(m.getFullYear(), m.getMonth(), 1 - offset);
        const byDay = {};
        state.posts.forEach((p) => {
            const w = postWhen(p);
            if (!w) return;
            (byDay[dayKey(new Date(w))] = byDay[dayKey(new Date(w))] || []).push(p);
        });
        const todayKey = dayKey(new Date());
        let html = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((d) => '<div class="ss-cal-dow">' + d + '</div>').join('');
        for (let i = 0; i < 42; i++) {
            const d = new Date(start.getFullYear(), start.getMonth(), start.getDate() + i);
            const key = dayKey(d);
            const list = (byDay[key] || []).sort((a, b) => new Date(postWhen(a)) - new Date(postWhen(b)));
            const chips = list.slice(0, 3).map((p) => {
                const time = new Date(postWhen(p)).toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
                const ico = Array.from(new Set((p.targets || []).map((t) => t.platform))).slice(0, 3).map((x) => '<i class="' + esc(plat(x).icon) + '" style="color:' + esc(plat(x).color) + '"></i>').join(' ');
                return '<div class="ss-cal-chip st-' + p.status + '" draggable="' + (['published', 'partial', 'publishing'].includes(p.status) ? 'false' : 'true') + '" data-post="' + p.id + '"><span>' + esc(time) + ' · ' + esc((p.caption || '(media)').slice(0, 26)) + '</span>' + ico + '</div>';
            }).join('');
            html += '<div class="ss-cal-day ' + (d.getMonth() !== m.getMonth() ? 'is-out ' : '') + (key === todayKey ? 'is-today' : '') + '" data-day="' + key + '">' +
                '<div class="ss-cal-n"><span>' + d.getDate() + '</span></div>' + chips + (list.length > 3 ? '<div class="ss-cal-more">+' + (list.length - 3) + ' more</div>' : '') + '</div>';
        }
        $('#ssCal').innerHTML = html;

        const drafts = state.posts.filter((p) => p.status === 'draft' || (!p.scheduled_at && !p.published_at));
        $('#ssDrafts').innerHTML = drafts.length ? drafts.map((p) =>
            '<div class="ss-draft-item" draggable="true" data-post="' + p.id + '"><i class="fa-solid fa-grip-vertical ss-muted"></i><span style="flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + (esc((p.caption || '').slice(0, 90)) || '(media only)') + '</span>' + statusChip('draft') + '</div>'
        ).join('') : '<div class="ss-empty" style="padding:14px"><i class="fa-regular fa-note-sticky"></i>No drafts. Use “Save draft” in Create.</div>';
    }
    $('#ssCalPrev').addEventListener('click', () => { state.month = new Date(state.month.getFullYear(), state.month.getMonth() - 1, 1); renderCalendar(); });
    $('#ssCalNext').addEventListener('click', () => { state.month = new Date(state.month.getFullYear(), state.month.getMonth() + 1, 1); renderCalendar(); });
    $('#ssCalToday').addEventListener('click', () => { state.month = startOfMonth(new Date()); renderCalendar(); });
    $('#ssCalNew').addEventListener('click', () => { resetComposer(); setTab('create'); });

    function newPostOnDay(key) {
        const [y, m, d] = key.split('-').map(Number);
        const when = new Date(y, m - 1, d, 9, 0, 0);
        if (when.getTime() < Date.now()) { when.setTime(Date.now() + 3600 * 1000); when.setMinutes(0, 0, 0); }
        resetComposer();
        state.composer.when = toLocalInput(when);
        setMode('schedule');
        setTab('create');
    }
    $('#ssCal').addEventListener('click', (e) => {
        const chip = e.target.closest('.ss-cal-chip');
        if (chip) {
            const p = state.posts.find((x) => x.id === Number(chip.dataset.post));
            if (p) {
                if (['published', 'partial', 'publishing', 'failed'].includes(p.status)) showPostResult(p); else editPost(p);
            }
            return;
        }
        const day = e.target.closest('.ss-cal-day');
        if (day && S.can_publish) newPostOnDay(day.dataset.day);
    });
    let dragId = null;
    document.addEventListener('dragstart', (e) => {
        const el = e.target.closest && e.target.closest('[data-post]');
        if (el && (el.classList.contains('ss-cal-chip') || el.classList.contains('ss-draft-item'))) { dragId = Number(el.dataset.post); e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', String(dragId)); } catch (x) { /* ie */ } }
    });
    $('#ssCal').addEventListener('dragover', (e) => {
        const day = e.target.closest('.ss-cal-day');
        if (day && dragId) { e.preventDefault(); $$('.ss-cal-day.is-drop').forEach((x) => x !== day && x.classList.remove('is-drop')); day.classList.add('is-drop'); }
    });
    $('#ssCal').addEventListener('dragleave', (e) => { const day = e.target.closest('.ss-cal-day'); if (day && !day.contains(e.relatedTarget)) day.classList.remove('is-drop'); });
    $('#ssCal').addEventListener('drop', async (e) => {
        const day = e.target.closest('.ss-cal-day');
        if (!day || !dragId) return;
        e.preventDefault();
        day.classList.remove('is-drop');
        const post = state.posts.find((p) => p.id === dragId);
        dragId = null;
        if (!post) return;
        if (!S.can_publish) return toast('You need publisher access to move posts.', 'err');
        const [y, m, d] = day.dataset.day.split('-').map(Number);
        const old = postWhen(post) ? new Date(postWhen(post)) : new Date(2000, 0, 1, 9, 0);
        const target = new Date(y, m - 1, d, old.getHours(), old.getMinutes(), 0);
        try {
            const res = await api('POST', S.urls.postBase + '/' + post.id + '/reschedule', { scheduled_at: target.toISOString() });
            upsertPost(res.post);
            state.stats = res.stats || state.stats;
            renderStats(); renderCalendar();
            toast('Moved to ' + fmtWhen(res.post.scheduled_at), 'ok');
        } catch (err) { toast(err.message, 'err'); }
    });
    document.addEventListener('dragend', () => { dragId = null; $$('.ss-cal-day.is-drop').forEach((x) => x.classList.remove('is-drop')); });

    // ---------------------------------------------------------------- inbox
    function renderInboxFilters() {
        const c = state.counts;
        const defs = [['open', 'Needs reply', c.open], ['replied', 'Replied', c.replied], ['resolved', 'Done', c.resolved], ['hidden', 'Hidden', null], ['all', 'All', null]];
        $('#ssInboxPills').innerHTML = defs.map((d) => '<button class="ss-pill ' + (state.inbox.status === d[0] ? 'is-on' : '') + '" data-status="' + d[0] + '">' + d[1] + (d[2] != null ? ' <b>' + d[2] + '</b>' : '') + '</button>').join('');
        const withComments = Object.keys(state.catalog).filter((k) => state.catalog[k].caps && state.catalog[k].caps.comments);
        const pSel = $('#ssInboxPlatform');
        pSel.innerHTML = '<option value="">All networks</option>' + withComments.map((k) => '<option value="' + k + '">' + esc(plat(k).label) + '</option>').join('');
        pSel.value = state.inbox.platform;
        const aSel = $('#ssInboxAccount');
        aSel.innerHTML = '<option value="">All accounts</option>' + state.accounts.filter((a) => a.caps && a.caps.comments && (!state.inbox.platform || a.platform === state.inbox.platform))
            .map((a) => '<option value="' + a.id + '">' + esc(a.name) + '</option>').join('');
        aSel.value = state.inbox.account;
    }

    async function loadInbox() {
        const q = state.inbox;
        const params = new URLSearchParams({ status: q.status });
        if (q.platform) params.set('platform', q.platform);
        if (q.account) params.set('account_id', q.account);
        if (q.q) params.set('q', q.q);
        try {
            const res = await api('GET', S.urls.inbox + '?' + params.toString());
            state.comments = res.comments || [];
            state.counts = res.counts || state.counts;
            state.inboxLoaded = true;
        } catch (err) { toast(err.message, 'err'); }
        renderInboxFilters();
        renderInboxTable();
        const sel = state.comments.find((c) => c.id === state.selectedComment);
        renderThread(sel || null);
    }

    function renderInboxTable() {
        const reselect = () => {
            if (!state.selectedComment) return;
            const row = state.tables.inbox.getRows().find((r) => r.getData().id === state.selectedComment);
            if (row) row.select();
        };
        if (!state.tables.inbox) {
            const t = mkTable('inbox', '#ssInboxTable', {
                layout: 'fitColumns', pagination: true, paginationSize: 12, selectableRows: 1, height: false,
                placeholder: 'Nothing here. Hit “Refresh from networks” to pull the latest comments 💬',
                columns: [
                    { title: '', field: 'platform', width: 56, headerSort: false, formatter: (c) => bubble(c.getValue(), 'ss-bubble--sm') },
                    { title: 'Comment', field: 'body', minWidth: 240, formatter: (c) => {
                        const d = c.getData();
                        const av = d.author_avatar ? '<img src="' + esc(d.author_avatar) + '" alt="" style="border-radius:50%;width:34px;height:34px">' : '<div class="ss-ph" style="border-radius:50%;width:34px;height:34px"><i class="fa-regular fa-user"></i></div>';
                        return '<div class="ss-cell">' + av + '<div style="min-width:0"><b style="font-size:13px">' + esc(d.author_name) + (d.is_reply ? ' <span class="ss-muted" style="font-weight:600">↳ reply</span>' : '') + '</b><div class="ss-cap">' + esc(d.body) + '</div></div></div>';
                    } },
                    { title: 'On', field: 'post_excerpt', width: 150, formatter: (c) => '<div class="ss-cap ss-muted" style="font-size:12px">' + (esc(c.getValue()) || '—') + '</div>' },
                    { title: 'When', field: 'commented_at', width: 90, formatter: (c) => esc(ago(c.getValue())) },
                    { title: 'Status', field: 'status', width: 120, formatter: (c) => (c.getData().is_hidden ? '<span class="ss-st ss-st--resolved">Hidden</span>' : statusChip(c.getValue())) },
                ],
            }, state.comments);
            t.on('rowClick', (e, row) => {
                const d = row.getData();
                state.selectedComment = d.id;
                renderThread(d);
            });
            t.on('tableBuilt', reselect);
            return;
        }
        setTable('inbox', state.comments, reselect);
    }

    function renderThread(c) {
        const box = $('#ssThread');
        if (!c) {
            box.innerHTML = '<div class="ss-card"><div class="ss-empty"><i class="fa-regular fa-comment-dots"></i>Pick a comment to reply to it.</div></div>';
            return;
        }
        const caps = (state.catalog[c.platform] || {}).caps || {};
        const canAct = S.can_publish;
        const dis = (ok) => (ok && canAct ? '' : ' disabled');
        const av = c.author_avatar ? '<img src="' + esc(c.author_avatar) + '" alt="" style="width:46px;height:46px;border-radius:50%">' : bubble(c.platform, 'ss-bubble--lg');
        box.innerHTML = '<div class="ss-card">' +
            '<div class="ss-row" style="margin-bottom:14px">' + av + '<div><b style="font-size:15px">' + esc(c.author_name) + '</b><div class="ss-muted" style="font-size:12px">' + esc(plat(c.platform).label) + ' · ' + esc(c.account_name || '') + ' · ' + esc(ago(c.commented_at)) + '</div></div><span class="ss-spacer"></span>' + statusChip(c.status) + '</div>' +
            '<div class="ss-bubble-msg">' + esc(c.body) + '</div>' +
            '<div class="ss-ctx"><i class="fa-regular fa-file-lines"></i> ' + (esc(c.post_excerpt) || 'a post') + (c.post_url ? ' · <a target="_blank" rel="noopener" href="' + esc(c.post_url) + '">Open post ↗</a>' : '') + '</div>' +
            (c.reply_text ? '<div class="ss-bubble-msg is-me">' + esc(c.reply_text) + '</div><div class="ss-muted" style="font-size:11px;margin:4px 0 12px 36px">Replied by ' + esc(c.replied_by || '—') + ' · ' + esc(ago(c.replied_at)) + '</div>' : '') +
            (caps.reply ? '<textarea class="ss-textarea" id="ssReplyText" style="min-height:90px" placeholder="Write a reply…"' + dis(true) + '></textarea>' +
                '<div class="ss-quickreplies">' + QUICK_REPLIES.map((q) => '<button type="button" class="ss-chip" data-qr="' + esc(q) + '">' + esc(q) + '</button>').join('') + '</div>' : '<div class="ss-note is-info">Replying isn’t available for ' + esc(plat(c.platform).label) + ' through its API.</div>') +
            '<div class="ss-row" style="margin-top:12px">' +
            (caps.reply ? '<button class="ss-btn ss-btn--primary" data-cact="reply"' + dis(true) + '><i class="fa-solid fa-paper-plane"></i> Send reply</button>' : '') +
            (caps.like ? '<button class="ss-btn" data-cact="like"' + dis(true) + '><i class="fa-regular fa-heart"></i> Like</button>' : '') +
            (caps.hide ? '<button class="ss-btn" data-cact="hide"' + dis(true) + '><i class="fa-regular fa-eye-slash"></i> ' + (c.is_hidden ? 'Unhide' : 'Hide') + '</button>' : '') +
            '<button class="ss-btn" data-cact="resolve"' + dis(true) + '><i class="fa-solid fa-check"></i> ' + (c.status === 'resolved' ? 'Reopen' : 'Mark done') + '</button>' +
            (caps.delete ? '<button class="ss-btn ss-btn--danger" data-cact="delete"' + dis(true) + '><i class="fa-regular fa-trash-can"></i></button>' : '') +
            '</div></div>';
    }
    $('#ssThread').addEventListener('click', async (e) => {
        const qr = e.target.closest('[data-qr]');
        if (qr) { const t = $('#ssReplyText'); if (t) { t.value = (t.value ? t.value + ' ' : '') + qr.dataset.qr; t.focus(); } return; }
        const b = e.target.closest('[data-cact]');
        if (!b) return;
        const id = state.selectedComment;
        const act = b.dataset.cact;
        if (act === 'delete' && !confirm('Delete this comment from the network?')) return;
        b.disabled = true;
        try {
            let res;
            if (act === 'reply') {
                const text = ($('#ssReplyText').value || '').trim();
                if (!text) { b.disabled = false; return toast('Write a reply first.', 'err'); }
                res = await api('POST', S.urls.commentBase + '/' + id + '/reply', { text });
                toast('Reply sent 💬', 'ok');
            } else {
                res = await api('POST', S.urls.commentBase + '/' + id + '/' + act);
                toast(act === 'delete' ? 'Comment deleted' : 'Done ✅', 'ok');
            }
            state.stats = res.stats || state.stats;
            renderStats();
            if (res.deleted) state.selectedComment = null;
            await loadInbox();
        } catch (err) { toast(err.message, 'err'); b.disabled = false; }
    });
    $('#ssInboxPills').addEventListener('click', (e) => {
        const b = e.target.closest('.ss-pill');
        if (!b) return;
        state.inbox.status = b.dataset.status;
        loadInbox();
    });
    $('#ssInboxPlatform').addEventListener('change', (e) => { state.inbox.platform = e.target.value; state.inbox.account = ''; loadInbox(); });
    $('#ssInboxAccount').addEventListener('change', (e) => { state.inbox.account = e.target.value; loadInbox(); });
    let inboxTimer;
    $('#ssInboxSearch').addEventListener('input', (e) => { clearTimeout(inboxTimer); inboxTimer = setTimeout(() => { state.inbox.q = e.target.value.trim(); loadInbox(); }, 300); });
    $('#ssInboxSync').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        if (!S.can_publish) return toast('You need publisher access to refresh.', 'err');
        btn.disabled = true;
        btn.innerHTML = '<span class="ss-spin"></span> Fetching…';
        try {
            const res = await api('POST', S.urls.inboxSync, state.inbox.account ? { account_id: state.inbox.account } : {});
            state.stats = res.stats || state.stats;
            renderStats();
            if (res.errors && res.errors.length) openModal('<h3>Some accounts had trouble</h3><ul class="ss-err-list">' + res.errors.map((x) => '<li>' + esc(x) + '</li>').join('') + '</ul><div class="ss-row" style="margin-top:16px"><span class="ss-spacer"></span><button class="ss-btn" data-modal-close>Close</button></div>');
            else toast('Fetched ' + res.synced + ' comments', 'ok');
            await loadInbox();
        } catch (err) { toast(err.message, 'err'); }
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-rotate"></i> Refresh from networks';
    });

    // ---------------------------------------------------------------- connect
    function renderConnect() {
        const counts = {};
        state.accounts.forEach((a) => { counts[a.platform] = (counts[a.platform] || 0) + 1; });
        const capChip = (on, txt) => '<span class="ss-cap-chip ' + (on ? '' : 'is-off') + '">' + txt + '</span>';
        const cards = Object.keys(state.catalog).map((key) => {
            const m = state.catalog[key];
            const caps = m.caps || {};
            let btn;
            if (m.connect === 'oauth') {
                if (!S.can_manage) btn = '<button class="ss-btn" disabled>Managers only</button>';
                else if (!m.configured) btn = '<button class="ss-btn" data-setup="' + key + '"><i class="fa-solid fa-key"></i> Add app keys</button>';
                else btn = '<a class="ss-btn ss-btn--primary" href="' + esc(S.urls.connectBase + '/' + m.oauth) + '"><i class="fa-solid fa-link"></i> Connect' + (counts[key] ? ' another' : '') + '</a>';
            } else {
                btn = S.can_manage ? '<button class="ss-btn ss-btn--primary" data-manual="' + key + '"><i class="fa-solid fa-plus"></i> Add</button>' : '<button class="ss-btn" disabled>Managers only</button>';
            }
            return '<div class="ss-plat" style="--c:' + esc(m.color) + '">' + bubble(key, 'ss-bubble--lg') +
                '<h4>' + esc(m.label) + (counts[key] ? ' <span class="ss-st ss-st--published" style="font-size:10px">' + counts[key] + ' connected</span>' : '') + '</h4>' +
                '<p>' + esc(caps.note || '') + '</p>' +
                '<div class="ss-caps">' + capChip(caps.publish, 'Post') + capChip((caps.media || []).indexOf('image') >= 0, 'Photos') + capChip((caps.media || []).indexOf('video') >= 0, 'Video') +
                capChip(caps.comments, 'Inbox') + capChip(caps.reply, 'Reply') + capChip(caps.hide, 'Hide') + capChip(caps.delete, 'Delete') + '</div>' + btn + '</div>';
        }).join('');
        let notice = '';
        if (!S.can_manage) {
            const v = S.viewer || {};
            notice = '<div class="ss-note" style="margin-bottom:14px"><b>Connecting needs manager access.</b> You are signed in as <code>' + esc(v.email || '?') + '</code> (org level: <code>' + esc(v.org_level || 'none') + '</code>). ' +
                'Ask an admin to set <code>SOCIAL_MEDIA_MANAGER_EMAILS=' + esc(v.email || 'you@5core.com') + '</code> in <code>.env</code> (or set your org level to Director).</div>';
        } else if (S.has_meta_token) {
            notice = '<div class="ss-note" style="margin-bottom:14px;display:flex;gap:12px;align-items:center;flex-wrap:wrap"><span style="flex:1;min-width:220px"><b>Already have a Meta token in .env</b> (used by Facebook Ads). Pull in every Facebook Page + linked Instagram it can see — no login needed.</span>' +
                '<form method="POST" action="' + esc(S.urls.importMeta) + '" style="margin:0"><input type="hidden" name="_token" value="' + esc(S.csrf) + '"><button class="ss-btn ss-btn--primary" type="submit"><i class="fa-brands fa-facebook"></i> Import my Pages</button></form></div>';
        }
        $('#ssConnectNotice').innerHTML = notice;
        $('#ssPlats').innerHTML = cards +
            '<div class="ss-plat" style="--c:#7c4dff;border-style:dashed"><span class="ss-bubble ss-bubble--lg" style="--c:#b7a6ff"><i class="fa-solid fa-circle-plus"></i></span><h4>More networks</h4><p>Want Snapchat, WhatsApp, Medium…? Each network is a small driver in app/SocialMedia/Studio/Drivers. Tell us which you want next.</p></div>';
        renderAccountList();
    }

    function renderAccountList() {
        $('#ssAccCount').textContent = state.accounts.length + ' connected';
        if (!state.accounts.length) { $('#ssAccounts').innerHTML = '<div class="ss-empty"><i class="fa-solid fa-link-slash"></i>Nothing connected yet.</div>'; return; }
        $('#ssAccounts').innerHTML = state.accounts.map((a) => {
            const ring = a.token === 'valid' ? 'is-ok' : 'is-bad';
            const caps = a.caps || {};
            return '<div class="ss-accrow">' + bubble(a.platform, 'ss-bubble--lg', ring) +
                '<div style="flex:1;min-width:0"><b>' + esc(a.name) + '</b><small>' + esc(plat(a.platform).label) + (a.username ? ' · @' + esc(String(a.username).replace(/^@/, '')) : '') +
                (a.expires_at ? ' · token until ' + esc(new Date(a.expires_at).toLocaleString()) : '') + '</small></div>' +
                '<span class="ss-tok ' + esc(a.token) + '">' + (a.token === 'valid' ? 'Healthy' : a.token === 'expired' ? 'Reconnect needed' : 'No token') + '</span>' +
                (caps.publish ? '<span class="ss-cap-chip">Can post</span>' : '<span class="ss-cap-chip is-off">View only</span>') +
                (a.url ? '<a class="ss-btn ss-btn--sm" target="_blank" rel="noopener" href="' + esc(a.url) + '" title="Open profile"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>' : '') +
                (S.can_manage ? '<button class="ss-btn ss-btn--sm ss-btn--danger" data-remove="' + a.id + '" title="Disconnect"><i class="fa-solid fa-link-slash"></i></button>' : '') + '</div>';
        }).join('');
    }

    $('#ssPlats').addEventListener('click', (e) => {
        const setup = e.target.closest('[data-setup]');
        if (setup) {
            const m = state.catalog[setup.dataset.setup];
            const env = ENV_HELP[m.oauth] || [];
            openModal('<h3>' + esc(m.label) + ' needs its developer keys</h3>' +
                '<p class="ss-muted" style="font-size:13px">Create an app in the ' + esc(m.label) + ' developer portal, then add these to <code>.env</code> and run <code>php artisan config:clear</code>:</p>' +
                '<pre style="background:#f5f2ff;border-radius:14px;padding:12px;font-size:12px">' + env.map((x) => esc(x) + '=').join('\n') + '</pre>' +
                '<p style="font-size:13px;margin:10px 0 4px"><b>Redirect URL to register in the app:</b></p>' +
                '<pre style="background:#f5f2ff;border-radius:14px;padding:12px;font-size:12px;white-space:pre-wrap">' + esc(location.origin + S.urls.connectBase.replace(location.origin, '') + '/' + m.oauth + '/callback') + '</pre>' +
                '<div class="ss-row" style="margin-top:14px"><span class="ss-spacer"></span><button class="ss-btn" data-modal-close>Got it</button></div>');
            return;
        }
        const manual = e.target.closest('[data-manual]');
        if (manual) openManual(manual.dataset.manual);
    });

    function openManual(key) {
        const m = state.catalog[key];
        const fields = (m.fields || []).map((f) =>
            '<div class="ss-field"><label class="ss-label">' + esc(f.label) + (f.required ? ' *' : '') + '</label><input class="ss-input" name="' + esc(f.name) + '" type="' + esc(f.type) + '" placeholder="' + esc(f.placeholder) + '" autocomplete="off"></div>'
        ).join('');
        openModal('<h3>' + bubble(key, 'ss-bubble--sm') + ' Connect ' + esc(m.label) + '</h3><p class="ss-muted" style="font-size:13px;margin:6px 0 0">' + esc((m.caps || {}).note || '') + '</p>' +
            '<form id="ssManualForm" data-platform="' + esc(key) + '">' + fields + '<div class="ss-row" style="margin-top:20px"><span class="ss-spacer"></span><button type="button" class="ss-btn" data-modal-close>Cancel</button><button type="submit" class="ss-btn ss-btn--primary">Verify &amp; connect</button></div></form>');
    }

    async function afterAccountsChange(accounts, stats) {
        state.accounts = accounts || state.accounts;
        state.stats = stats || state.stats;
        Array.from(state.composer.selected).forEach((id) => { if (!accountById(id)) state.composer.selected.delete(id); });
        renderStats(); renderAccounts(); renderConnect(); refreshComposer(true);
    }

    // ---------------------------------------------------------------- global delegated handlers (modal + misc)
    document.addEventListener('submit', async (e) => {
        if (e.target.id !== 'ssManualForm') return;
        e.preventDefault();
        const form = e.target;
        const btn = $('button[type=submit]', form);
        btn.disabled = true;
        btn.innerHTML = '<span class="ss-spin"></span> Checking…';
        const body = { platform: form.dataset.platform };
        $$('input', form).forEach((i) => { body[i.name] = i.value.trim(); });
        try {
            const res = await api('POST', S.urls.manual, body);
            closeModal();
            toast('Connected ' + res.account + ' 🎉', 'ok');
            afterAccountsChange(res.accounts, res.stats);
        } catch (err) {
            toast(err.message, 'err');
            btn.disabled = false;
            btn.textContent = 'Verify & connect';
        }
    });

    document.addEventListener('click', async (e) => {
        if (e.target.closest('[data-modal-close]')) return closeModal();
        const retry = e.target.closest('[data-modal-retry]');
        if (retry) { closeModal(); return postAction('publish', retry.dataset.modalRetry); }
        const del = e.target.closest('[data-modal-delete]');
        if (del) {
            try {
                const res = await api('DELETE', S.urls.postBase + '/' + del.dataset.modalDelete);
                state.posts = state.posts.filter((p) => p.id !== Number(del.dataset.modalDelete));
                state.stats = res.stats || state.stats;
                renderStats(); renderPosts(); renderCalendar();
                closeModal();
                toast('Post deleted', 'ok');
            } catch (err) { toast(err.message, 'err'); }
            return;
        }
        const rm = e.target.closest('[data-remove]');
        if (rm) {
            const a = accountById(rm.dataset.remove);
            openModal('<h3>Disconnect ' + esc(a ? a.name : 'account') + '?</h3><p class="ss-muted" style="font-size:13px">Posting and the inbox stop for this account. Its analytics history in Social Media → Analytics is removed too.</p>' +
                '<div class="ss-row" style="margin-top:16px"><span class="ss-spacer"></span><button class="ss-btn" data-modal-close>Keep</button><button class="ss-btn ss-btn--danger" data-modal-remove="' + rm.dataset.remove + '">Disconnect</button></div>');
            return;
        }
        const rmGo = e.target.closest('[data-modal-remove]');
        if (rmGo) {
            try {
                const res = await api('DELETE', S.urls.accountBase + '/' + rmGo.dataset.modalRemove);
                closeModal();
                toast('Disconnected', 'ok');
                afterAccountsChange(res.accounts, res.stats);
            } catch (err) { toast(err.message, 'err'); }
        }
    });

    // ---------------------------------------------------------------- boot
    renderStats();
    renderAccounts();
    renderMedia();
    setMode('now');
    refreshComposer(true);
    if (S.flash) toast(S.flash.message, S.flash.type === 'ok' ? 'ok' : 'err');
    const initial = new URLSearchParams(location.search).get('tab');
    if (initial && ['create', 'calendar', 'posts', 'inbox', 'connect'].includes(initial)) setTab(initial, true);
})();
