@extends('layouts.vertical', ['title' => 'CC Inbox', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .ccin-wrap { display: flex; gap: 14px; height: calc(100vh - 210px); min-height: 520px; }
        .ccin-list { width: 420px; flex: 0 0 420px; display: flex; flex-direction: column; background: #fff; border: 1px solid #e3e6ea; border-radius: 8px; overflow: hidden; }
        .ccin-chat { flex: 1; display: flex; flex-direction: column; background: #fff; border: 1px solid #e3e6ea; border-radius: 8px; overflow: hidden; min-width: 0; }
        .ccin-toolbar { padding: 10px; border-bottom: 1px solid #e3e6ea; display: flex; gap: 8px; align-items: center; }
        .ccin-items { overflow-y: auto; flex: 1; }
        .ccin-item { padding: 10px 12px; border-bottom: 1px solid #f0f1f3; cursor: pointer; }
        .ccin-item:hover { background: #f6faf9; }
        .ccin-item.active { background: #e8f6f3; border-left: 3px solid #1abc9c; padding-left: 9px; }
        .ccin-item .top { display: flex; justify-content: space-between; gap: 8px; font-size: 12px; color: #6c757d; }
        .ccin-item .who { font-weight: 700; color: #212529; font-size: 14px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ccin-item .sub { font-size: 12px; color: #495057; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ccin-badge { display: inline-block; font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 10px; background: #1abc9c22; color: #148f77; }
        .ccin-wait { font-weight: 700; }
        .ccin-wait.old { color: #dc3545; }
        .ccin-wait.mid { color: #fd7e14; }
        .ccin-head { padding: 12px 16px; border-bottom: 1px solid #e3e6ea; }
        .ccin-head h5 { margin: 0 0 2px; font-size: 16px; }
        .ccin-head .meta { font-size: 12px; color: #6c757d; }
        .ccin-msgs { flex: 1; overflow-y: auto; padding: 16px; background: #f7f8fa; }
        .ccin-msg { max-width: 78%; margin-bottom: 12px; padding: 9px 12px; border-radius: 10px; white-space: pre-wrap; word-break: break-word; font-size: 14px; line-height: 1.45; }
        .ccin-msg.in { background: #fff; border: 1px solid #e3e6ea; margin-right: auto; }
        .ccin-msg.out { background: #d9f3ee; border: 1px solid #b8e6dd; margin-left: auto; }
        .ccin-msg .by { font-size: 11px; color: #6c757d; margin-bottom: 3px; font-weight: 600; }
        .ccin-msg .att { font-size: 12px; margin-top: 6px; color: #0d6efd; }
        .ccin-reply { border-top: 1px solid #e3e6ea; padding: 10px 14px; background: #fff; }
        .ccin-reply textarea { resize: vertical; min-height: 70px; max-height: 220px; }
        .ccin-empty { color: #6c757d; text-align: center; padding: 60px 20px; }
        .ccin-alert { margin: 10px 16px 0; }
        @media (max-width: 992px) {
            .ccin-wrap { flex-direction: column; height: auto; }
            .ccin-list { width: 100%; flex-basis: auto; max-height: 360px; }
            .ccin-chat { min-height: 520px; }
        }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'CC Inbox',
        'sub_title' => 'Customer Care',
    ])

    @if (!$ready)
        <div class="alert alert-warning">The inbox tables are not created yet. Run <code>php artisan migrate</code> on the server.</div>
    @endif

    <div class="ccin-wrap">
        <div class="ccin-list">
            <div class="ccin-toolbar">
                <select id="ccinChannel" class="form-select form-select-sm" style="max-width:190px;">
                    <option value="0">All channels</option>
                    @foreach ($channels as $ch)
                        <option value="{{ $ch['id'] }}" data-open="{{ $ch['open'] }}" @selected($selectedChannelId === $ch['id'])>
                            {{ $ch['name'] }} ({{ $ch['open'] }})
                        </option>
                    @endforeach
                </select>
                <input id="ccinSearch" type="search" class="form-control form-control-sm" placeholder="Search customer, order, item…">
                <button id="ccinRefresh" class="btn btn-sm btn-outline-secondary" title="Re-pull from the marketplace"><i class="fas fa-rotate"></i></button>
            </div>
            <div id="ccinSummary" class="px-3 py-2 small text-muted border-bottom"></div>
            <div id="ccinItems" class="ccin-items"></div>
        </div>

        <div class="ccin-chat">
            <div id="ccinHead" class="ccin-head" style="display:none;">
                <h5 id="ccinWho"></h5>
                <div class="meta" id="ccinMeta"></div>
            </div>
            <div id="ccinAlert" class="ccin-alert" style="display:none;"></div>
            <div id="ccinMsgs" class="ccin-msgs">
                <div class="ccin-empty"><i class="fas fa-inbox fa-2x mb-2 d-block"></i>Select a conversation to read and reply.</div>
            </div>
            <div id="ccinReply" class="ccin-reply" style="display:none;">
                <textarea id="ccinBody" class="form-control" placeholder="Write a reply…"></textarea>
                <div class="d-flex justify-content-between align-items-center mt-2">
                    <small class="text-muted"><span id="ccinCount">0</span> / <span id="ccinMax">2000</span> · plain text only</small>
                    <button id="ccinSend" class="btn btn-primary btn-sm" disabled><i class="fas fa-paper-plane me-1"></i> Send reply</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-after-vite')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const urls = {
                threads: @json(route('customer.care.inbox.threads')),
                showBase: @json(url('/customer-care/inbox/threads')),
                sync: @json(route('customer.care.inbox.sync')),
            };
            const csrf = document.querySelector('meta[name="csrf-token"]').content;

            const $ = id => document.getElementById(id);
            const els = {
                channel: $('ccinChannel'), search: $('ccinSearch'), refresh: $('ccinRefresh'),
                summary: $('ccinSummary'), items: $('ccinItems'), head: $('ccinHead'),
                who: $('ccinWho'), meta: $('ccinMeta'), alert: $('ccinAlert'), msgs: $('ccinMsgs'),
                reply: $('ccinReply'), body: $('ccinBody'), send: $('ccinSend'),
                count: $('ccinCount'), max: $('ccinMax'),
            };

            let threads = [];
            let activeId = null;
            let maxLen = 2000;
            let busy = false;

            function api(url, opts = {}) {
                return fetch(url, Object.assign({
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                }, opts)).then(r => r.json().catch(() => ({})).then(j => { j.__status = r.status; return j; }));
            }

            function el(tag, cls, text) {
                const n = document.createElement(tag);
                if (cls) n.className = cls;
                if (text !== undefined && text !== null) n.textContent = text;
                return n;
            }

            function waitLabel(iso) {
                if (!iso) return { text: '—', cls: '' };
                const mins = Math.max(0, Math.round((Date.now() - Date.parse(iso)) / 60000));
                let text;
                if (mins < 60) text = mins + 'm';
                else if (mins < 60 * 48) text = Math.round(mins / 60) + 'h';
                else text = Math.round(mins / 1440) + 'd';
                return { text, cls: mins > 60 * 24 ? 'old' : (mins > 60 * 4 ? 'mid' : '') };
            }

            function fmt(iso) {
                if (!iso) return '';
                const d = new Date(iso);
                return isNaN(d) ? iso : d.toLocaleString();
            }

            function showAlert(kind, text) {
                if (!text) { els.alert.style.display = 'none'; return; }
                els.alert.className = 'ccin-alert alert alert-' + kind + ' py-2 mb-0';
                els.alert.textContent = text;
                els.alert.style.display = 'block';
            }

            function renderList() {
                els.items.replaceChildren();
                els.summary.textContent = threads.length
                    ? threads.length + ' conversation' + (threads.length === 1 ? '' : 's') + ' waiting for a reply · longest waiting first'
                    : '';
                if (!threads.length) {
                    els.items.appendChild(el('div', 'ccin-empty', 'No conversations are waiting for a reply.'));
                    return;
                }
                threads.forEach(t => {
                    const row = el('div', 'ccin-item' + (t.id === activeId ? ' active' : ''));
                    const w = waitLabel(t.waiting_since);
                    const top = el('div', 'top');
                    const who = el('div', 'who', t.customer || 'Customer');
                    const right = el('span', 'ccin-wait ' + w.cls, w.text);
                    right.title = 'Waiting since ' + fmt(t.waiting_since);
                    top.append(who, right);
                    const line2 = el('div', 'sub');
                    const badge = el('span', 'ccin-badge', t.channel);
                    line2.append(badge, document.createTextNode(' ' + (t.entity_label || t.entity_ref || '')));
                    const line3 = el('div', 'sub', t.preview || t.subject || '');
                    row.append(top, line2, line3);
                    row.addEventListener('click', () => openThread(t.id));
                    els.items.appendChild(row);
                });
            }

            function loadThreads(keepActive) {
                const params = new URLSearchParams();
                if (els.channel.value !== '0') params.set('channel_id', els.channel.value);
                if (els.search.value.trim() !== '') params.set('q', els.search.value.trim());
                return api(urls.threads + '?' + params.toString(), { method: 'GET' }).then(j => {
                    threads = j.threads || [];
                    if (!keepActive || !threads.some(t => t.id === activeId)) {
                        if (!keepActive) closeThread();
                    }
                    renderList();
                });
            }

            function closeThread() {
                activeId = null;
                els.head.style.display = 'none';
                els.reply.style.display = 'none';
                showAlert(null);
                els.msgs.replaceChildren(el('div', 'ccin-empty', 'Select a conversation to read and reply.'));
            }

            function openThread(id) {
                activeId = id;
                renderList();
                showAlert(null);
                els.msgs.replaceChildren(el('div', 'ccin-empty', 'Loading conversation…'));
                els.reply.style.display = 'none';
                api(urls.showBase + '/' + id, { method: 'GET' }).then(j => {
                    if (activeId !== id) return; // user clicked another thread meanwhile
                    const t = j.thread || {};
                    els.head.style.display = 'block';
                    els.who.textContent = t.customer || 'Customer';
                    els.meta.textContent = [t.marketplace, t.entity_label || t.entity_ref, t.subject].filter(Boolean).join(' · ');
                    maxLen = t.max_length || 2000;
                    els.max.textContent = maxLen;
                    els.body.maxLength = maxLen;
                    els.msgs.replaceChildren();
                    if (!j.success) {
                        showAlert('danger', j.message || 'Could not load this conversation from the marketplace.');
                        els.msgs.appendChild(el('div', 'ccin-empty', 'Conversation unavailable.'));
                        return;
                    }
                    (j.messages || []).forEach(m => {
                        const box = el('div', 'ccin-msg ' + (m.direction === 'out' ? 'out' : 'in'));
                        box.appendChild(el('div', 'by', (m.author || '') + (m.at ? ' · ' + fmt(m.at) : '')));
                        box.appendChild(el('div', null, m.body || ''));
                        if (m.attachments && m.attachments.length) {
                            box.appendChild(el('div', 'att', '📎 ' + m.attachments.join(', ') + ' (view in the marketplace)'));
                        }
                        els.msgs.appendChild(box);
                    });
                    if (!els.msgs.children.length) {
                        els.msgs.appendChild(el('div', 'ccin-empty', 'No messages returned.'));
                    }
                    els.msgs.scrollTop = els.msgs.scrollHeight;
                    if (j.warning) showAlert('warning', j.warning);
                    els.body.value = '';
                    updateCount();
                    els.reply.style.display = 'block';
                    els.body.focus();
                }).catch(() => showAlert('danger', 'Network error while loading the conversation.'));
            }

            function updateCount() {
                const n = els.body.value.length;
                els.count.textContent = n;
                els.send.disabled = busy || n === 0 || n > maxLen;
            }

            els.body.addEventListener('input', updateCount);
            els.body.addEventListener('keydown', e => {
                if ((e.ctrlKey || e.metaKey) && e.key === 'Enter' && !els.send.disabled) els.send.click();
            });

            els.send.addEventListener('click', function () {
                const body = els.body.value.trim();
                if (!activeId || !body || busy) return;
                const t = threads.find(x => x.id === activeId);
                if (!confirm('Send this reply to ' + (t ? t.customer : 'the customer') + ' on ' + (t ? t.channel : 'the marketplace') + '?')) return;
                busy = true; updateCount();
                els.send.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Sending…';
                api(urls.showBase + '/' + activeId + '/reply', { method: 'POST', body: JSON.stringify({ body }) })
                    .then(j => {
                        if (!j.success) {
                            showAlert('danger', j.message || (j.errors && j.errors.body && j.errors.body[0]) || 'The marketplace did not accept the reply.');
                            return;
                        }
                        showAlert('success', 'Reply sent.');
                        const sentId = activeId;
                        threads = threads.filter(x => x.id !== sentId);
                        const opt = els.channel.querySelector('option[value="' + (t ? t.channel_id : 0) + '"]');
                        if (opt && typeof j.open === 'number') opt.textContent = opt.textContent.replace(/\(\d+\)$/, '(' + j.open + ')');
                        const sentBox = el('div', 'ccin-msg out');
                        sentBox.appendChild(el('div', 'by', 'You · just now'));
                        sentBox.appendChild(el('div', null, body));
                        els.msgs.appendChild(sentBox);
                        els.msgs.scrollTop = els.msgs.scrollHeight;
                        els.body.value = '';
                        els.reply.style.display = 'none';
                        activeId = null;
                        renderList();
                    })
                    .catch(() => showAlert('danger', 'Network error — the reply may not have been sent. Re-open the conversation to check before retrying.'))
                    .then(() => {
                        busy = false;
                        els.send.innerHTML = '<i class="fas fa-paper-plane me-1"></i> Send reply';
                        updateCount();
                    });
            });

            els.channel.addEventListener('change', () => loadThreads(false));
            let timer = null;
            els.search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => loadThreads(false), 300); });

            els.refresh.addEventListener('click', function () {
                const id = els.channel.value;
                if (id === '0') { showAlert('info', 'Pick a channel first, then refresh it from the marketplace.'); return; }
                els.refresh.disabled = true;
                els.refresh.firstElementChild.classList.add('fa-spin');
                showAlert('info', 'Pulling the latest conversations from the marketplace… (Macy\'s can take about a minute)');
                api(urls.sync, { method: 'POST', body: JSON.stringify({ channel_id: Number(id) }) })
                    .then(j => {
                        const opt = els.channel.querySelector('option[value="' + id + '"]');
                        if (opt && typeof j.open === 'number') opt.textContent = opt.textContent.replace(/\(\d+\)$/, '(' + j.open + ')');
                        return loadThreads(false).then(() => {
                            showAlert(j.success ? 'success' : 'warning', j.success ? 'Refreshed.' : (j.message || 'Refresh failed.'));
                        });
                    })
                    .catch(() => showAlert('danger', 'Network error while refreshing.'))
                    .then(() => { els.refresh.disabled = false; els.refresh.firstElementChild.classList.remove('fa-spin'); });
            });

            loadThreads(false);
        });
    </script>
@endsection
