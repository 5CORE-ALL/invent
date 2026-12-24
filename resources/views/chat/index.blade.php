@extends('layouts.vertical', ['title' => '5Core Chat', 'sidenav' => 'full', 'skipHighcharts' => true, 'hideInventSidebar' => true])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <style>
        .content-page .content { padding-bottom: 0; }
        .content-page .content .container-fluid { padding-left: 0; padding-right: 0; padding-bottom: 0; }
        .page-title-box { display: none; }
        .slack {
            display: flex;
            height: calc(100vh - 78px);
            min-height: 320px;
            background: #1a1d21;
            overflow: hidden;
        }
        /* The chat fills the window and only the message list scrolls: no second page scrollbar,
           and the composer can never fall below the fold on a short window. */
        @media (min-width: 993px) {
            html, body.invent-chat-page { overflow: hidden; }
        }
        .slack-main { min-height: 0; }
        .slack-feed { min-height: 0; overscroll-behavior: contain; overflow-anchor: none; }
        .slack-nav__scroll, .slack-thread__feed { overscroll-behavior: contain; }
        .slack-nav {
            width: 260px;
            flex-shrink: 0;
            background: #e6dcf7;
            color: #4a3068;
            display: flex;
            flex-direction: column;
        }
        .slack-nav { position: relative; }
        .slack-nav__ws { display: flex; align-items: center; gap: 10px; }
        .slack-nav__ws-title { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .slack-iconbtn {
            border: 0; background: transparent; color: inherit; width: 34px; height: 34px;
            display: inline-flex; align-items: center; justify-content: center;
            border-radius: 6px; padding: 0; flex-shrink: 0; cursor: pointer;
        }
        .slack-iconbtn:hover { background: rgba(91,43,140,.12); }
        .slack-menu-backdrop { position: absolute; inset: 0; background: rgba(0,0,0,.45); z-index: 40; }
        .slack-menu {
            position: absolute; top: 0; left: 0; bottom: 0; width: min(280px, 85%);
            background: #f1eafb; color: #3b2457; z-index: 41;
            display: flex; flex-direction: column; box-shadow: 4px 0 18px rgba(80,40,130,.25);
        }
        .slack-menu[hidden], .slack-menu-backdrop[hidden] { display: none; }
        .slack-menu__head {
            display: flex; align-items: center; justify-content: space-between;
            padding: 14px 16px 12px; font-weight: 800; font-size: 17px; color: #3b2457;
            border-bottom: 1px solid rgba(91,43,140,.15);
        }
        .slack-menu__body { flex: 1; overflow: auto; padding: 8px 0 16px; }
        .slack-menu__sec {
            padding: 12px 16px 4px; font-size: 11px; font-weight: 800;
            letter-spacing: .05em; text-transform: uppercase; color: #7a62a0;
        }
        .slack-menu__body a {
            display: block; padding: 8px 16px; color: #3b2457; text-decoration: none; font-size: 14px;
        }
        .slack-menu__body a:hover { background: rgba(91,43,140,.12); color: #3b2457; }
        .slack-nav__ws {
            padding: 14px 16px 12px;
            border-bottom: 1px solid rgba(91,43,140,.15);
            font-weight: 800;
            color: #3b2457;
            font-size: 17px;
        }
        .slack-nav__search {
            margin: 10px 12px 0;
        }
        .slack-nav__search input {
            width: 100%;
            border: 0;
            border-radius: 6px;
            background: rgba(255,255,255,.75);
            color: #3b2457;
            padding: 7px 10px;
            font-size: 13px;
        }
        .slack-nav__search input::placeholder { color: #8f7bb0; }
        .slack-nav__scroll { flex: 1; overflow: auto; padding: 10px 0 16px; }
        .slack-sec {
            padding: 12px 16px 4px;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .05em;
            text-transform: uppercase;
            color: #7a62a0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .slack-sec button {
            border: 0;
            background: transparent;
            color: #4a3068;
            font-size: 16px;
            line-height: 1;
            padding: 0;
        }
        .slack-sec .slack-archived-btn {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: .04em;
            text-transform: uppercase;
            line-height: 1.2;
        }
        .slack-sec .slack-archived-btn.is-on { color: #3b2457; }
        .slack-item.is-archived { opacity: .8; }
        .slack-archived-empty { padding: 2px 16px 8px; color: #7a62a0; font-size: 12px; }
        .slack-item {
            display: flex;
            align-items: center;
            gap: 8px;
            width: 100%;
            border: 0;
            background: transparent;
            color: #4a3068;
            text-align: left;
            padding: 5px 16px;
            font-size: 14px;
        }
        .slack-item:hover { background: rgba(91,43,140,.12); color: #3b2457; }
        .slack-item.is-active { background: #7e57c2; color: #fff; }
        .slack-item.is-unread { font-weight: 800; color: #2a1647; }
        .slack-item.is-pinned .slack-item__name,
        .slack-item.is-pinned .slack-item__hash,
        .slack-item.is-pinned .slack-pin-mark { color: #ff1744; font-weight: 800; }
        .slack-item.is-pinned.is-active .slack-item__name,
        .slack-item.is-pinned.is-active .slack-item__hash,
        .slack-item.is-pinned.is-active .slack-pin-mark { color: #ff8a80; }
        .slack-pin-mark { font-size: 14px; line-height: 1; flex-shrink: 0; }
        .slack-item__pin {
            border: 0; background: transparent; color: #7a62a0; padding: 0 2px; font-size: 14px; line-height: 1;
            opacity: 0; flex-shrink: 0;
        }
        .slack-item:hover .slack-item__pin,
        .slack-item.is-pinned .slack-item__pin { opacity: 1; color: #ff1744; }
        .slack-item__edit {
            border: 0; background: transparent; color: #7a62a0; padding: 0 2px; font-size: 14px; line-height: 1;
            opacity: 0; flex-shrink: 0; cursor: pointer;
        }
        .slack-item:hover .slack-item__edit { opacity: 1; }
        .slack-item__edit:hover { color: #5b2b8c; }
        .slack-item__hash { width: 14px; opacity: .7; }
        .slack-item img { width: 20px; height: 20px; border-radius: 4px; object-fit: cover; background: #fff; }
        .slack-item img.slack-bot-logo { border-radius: 50%; }
        .slack-dot {
            width: 8px; height: 8px; border-radius: 50%;
            background: #2bac76; box-shadow: 0 0 0 2px rgba(43,172,118,.2);
            flex-shrink: 0;
        }
        .slack-dot.is-off { background: #e01e5a; box-shadow: 0 0 0 2px rgba(224,30,90,.2); border: 0; }
        .slack-dot.is-away { background: #ecb22e; box-shadow: 0 0 0 2px rgba(236,178,46,.2); }
        .slack-dot.is-dnd { background: #e01e5a; box-shadow: none; }
        .slack-dot.is-msg-read { background: #ecb22e; box-shadow: 0 0 0 2px rgba(236,178,46,.28); }
        .slack-dot.is-msg-unread { background: #e01e5a; box-shadow: 0 0 0 2px rgba(224,30,90,.25); }
        .slack-item__name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .slack-item__badge {
            min-width: 18px; height: 18px; padding: 0 5px; border-radius: 999px;
            background: #cd2553; color: #fff; font-size: 10px; font-weight: 800; line-height: 18px; text-align: center;
        }
        .slack-main { flex: 1; min-width: 0; display: flex; flex-direction: column; background: #fff; }
        .slack-head {
            padding: 10px 18px;
            border-bottom: 1px solid #e8e8e8;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .slack-head__name { margin: 0; font-size: 16px; font-weight: 800; color: #1d1c1d; display: flex; align-items: center; gap: 8px; }
        .slack-presence-dot {
            width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0;
            background: #2bac76; box-shadow: 0 0 0 2px rgba(43,172,118,.18);
        }
        .slack-presence-dot.is-off { background: #e01e5a; box-shadow: 0 0 0 2px rgba(224,30,90,.16); }
        .slack-presence-dot.is-away { background: #ecb22e; box-shadow: 0 0 0 2px rgba(236,178,46,.18); }
        .slack-presence-dot.is-dnd { background: #e01e5a; box-shadow: none; }
        .slack-presence-dot.is-hidden { display: none; }
        .slack-head__sub { margin: 2px 0 0; font-size: 12px; color: #616061; }
        .slack-feed { flex: 1; overflow: auto; padding: 12px 0 8px; }
        .slack-empty { color: #616061; text-align: center; margin-top: 18vh; }
        .slack-day {
            display: flex; align-items: center; gap: 12px;
            margin: 16px 20px 8px; color: #1d1c1d; font-size: 12px; font-weight: 800;
        }
        .slack-day::before, .slack-day::after { content: ''; flex: 1; height: 1px; background: #e8e8e8; }
        .slack-new {
            display: flex; align-items: center; gap: 10px;
            margin: 10px 20px; color: #e01e5a; font-size: 12px; font-weight: 800;
        }
        .slack-new::before, .slack-new::after { content: ''; flex: 1; height: 1px; background: #e01e5a; }
        .slack-msg { display: flex; gap: 10px; padding: 6px 20px; position: relative; }
        .slack-msg:hover { background: #f8f8f8; }
        .slack-msg__avatar { width: 36px; height: 36px; border-radius: 6px; object-fit: cover; background: #3f0e40; color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 12px; flex-shrink: 0; }
        img.slack-msg__avatar.is-bot-logo { background: #fff; border-radius: 50%; }
        .slack-msg__meta { font-size: 12px; color: #616061; }
        .slack-msg__meta strong { color: #1d1c1d; font-size: 14px; margin-right: 6px; }
        .slack-msg__body { color: #1d1c1d; font-size: 15px; line-height: 1.45; word-break: break-word; }
        .invent-chat-mention { color: #1264a3; background: #e8f5fa; border-radius: 4px; padding: 0 3px; font-weight: 700; }
        .slack-fwd {
            border-left: 3px solid #e01e5a;
            margin: 6px 0;
            padding: 4px 0 4px 10px;
            color: #616061;
            font-size: 13px;
        }
        .slack-fwd strong { color: #1d1c1d; }
        /* WhatsApp-style quoted reply inside a message */
        .slack-quote {
            display: block; cursor: pointer; margin: 4px 0 6px; padding: 5px 10px;
            background: #f0f2f5; border-left: 4px solid #007a5a; border-radius: 6px;
            max-width: 460px; overflow: hidden;
        }
        .slack-quote:hover { background: #e6eaee; }
        .slack-quote strong { display: block; font-size: 12px; color: #007a5a; }
        .slack-quote span {
            display: block; font-size: 13px; color: #54656f;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .slack-quote.is-deleted span { font-style: italic; }
        .slack-msg.is-flash { animation: slackFlash 1.8s ease-out; }
        @keyframes slackFlash { 0%, 35% { background: #fff3b0; } 100% { background: transparent; } }
        /* Reply bar above the composer */
        .slack-replybar {
            display: flex; align-items: stretch; gap: 8px; background: #f0f2f5;
            border-radius: 8px; padding: 6px 8px; margin-bottom: 6px;
        }
        .slack-replybar__q {
            flex: 1; min-width: 0; border-left: 4px solid #007a5a; padding-left: 10px; cursor: pointer;
        }
        .slack-replybar__q strong { display: block; font-size: 12px; color: #007a5a; }
        .slack-replybar__q span {
            display: block; font-size: 13px; color: #54656f;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .slack-replybar button {
            border: 0; background: transparent; font-size: 18px; line-height: 1; color: #54656f; padding: 0 6px;
        }
        .slack-replybar button:hover { color: #d32f2f; }
        /* Right-click / long-press menu */
        .slack-ctx {
            display: none; position: fixed; z-index: 3000; min-width: 190px; padding: 6px 0;
            background: #fff; border: 1px solid #ddd; border-radius: 8px; box-shadow: 0 8px 24px rgba(0, 0, 0, .18);
        }
        .slack-ctx.is-on { display: block; }
        .slack-ctx button {
            display: block; width: 100%; text-align: left; border: 0; background: transparent;
            padding: 7px 16px; font-size: 14px; color: #1d1c1d;
        }
        .slack-ctx button:hover { background: #f0f2f5; }
        .slack-ctx button.is-primary { font-weight: 700; }
        .slack-ctx button.is-danger { color: #b91c1c; }
        .slack-ctx hr { margin: 4px 0; border-color: #eee; }
        .slack-msg__file { margin-top: 8px; }
        .slack-msg__file img { max-width: 320px; max-height: 240px; border-radius: 8px; }
        .slack-msg__seen { font-size: 11px; color: #616061; margin-top: 3px; }
        .slack-msg__seen.is-seen { color: #007a5a; font-weight: 700; }
        .slack-msg__act {
            display: flex; position: static; align-self: flex-start; flex-shrink: 0; margin-left: auto;
            background: #fff; border: 1px solid #ddd; border-radius: 6px; overflow: hidden;
        }
        .slack-msg__act button {
            border: 0; background: #fff; padding: 4px 7px; font-size: 16px; line-height: 1; font-weight: 700; color: #1d1c1d;
        }
        .slack-msg__act button:hover { background: #f0f0f3; }
        .slack-msg__act button.is-danger-act { color: #dc2626; }
        .slack-msg__act button.is-danger-act:hover { background: #fee2e2; }
        .slack-msg__act button.is-ack-delete {
            color: #dc2626;
            font-size: 16px;
            line-height: 1;
            padding: 4px 7px;
        }
        .slack-msg__act button.is-ack-delete:hover { background: #fee2e2; color: #b91c1c; }
        .slack-msg__act button.is-recycle {
            color: #b45309;
            font-size: 16px;
            line-height: 1;
            padding: 4px 7px;
        }
        .slack-msg__act button.is-recycle:hover { background: #fef3c7; color: #92400e; }
        .slack-recycle-row {
            display: flex; flex-direction: column; gap: 4px;
            padding: 10px 0; border-bottom: 1px solid #eee;
        }
        .slack-recycle-row__meta { font-size: 12px; color: #616061; }
        .slack-recycle-row__meta strong { color: #1d1c1d; font-size: 14px; }
        .slack-recycle-row__body { color: #1d1c1d; font-size: 14px; line-height: 1.4; word-break: break-word; }
        .slack-recycle-row button {
            align-self: flex-start; border: 0; background: #fef3c7; color: #92400e;
            border-radius: 6px; padding: 4px 10px; font-size: 12px; font-weight: 700;
        }
        #slackAckDeleteModal .modal-dialog { max-width: 380px; }
        #slackAckDeleteModal .modal-content { border: none; border-radius: 16px; overflow: hidden; }
        #slackAckDeleteModal .modal-header {
            background: #2563eb; color: #fff; border: 0; justify-content: center; position: relative;
        }
        #slackAckDeleteModal .modal-title { font-weight: 800; width: 100%; text-align: center; }
        #slackAckDeleteModal .modal-header .btn-close { position: absolute; right: 0.85rem; filter: invert(1); }
        #slackAckDeleteModal .modal-body { text-align: center; padding: 1.6rem 1.4rem 1.5rem; }
        #slackAckDeleteModal .ack-delete-msg { font-size: 1.15rem; font-weight: 800; color: #1d1c1d; margin: 0 0 1.1rem; }
        #slackAckDeleteTrash {
            width: 56px; height: 56px; border: 0; border-radius: 50%;
            background: #fee2e2; color: #b91c1c; font-size: 1.4rem; line-height: 1;
        }
        #slackAckDeleteTrash:hover { background: #fecaca; color: #991b1b; }
        .slack-tip {
            position: fixed; z-index: 3000; pointer-events: none; display: none; max-width: min(90vw, 640px);
            background: #1d1c1d; color: #fff; font-size: 24px; line-height: 1.3; font-weight: 500;
            padding: 6px 14px; border-radius: 8px; box-shadow: 0 4px 14px rgba(0, 0, 0, .3);
        }
        .slack-tip.is-on { display: block; }
        .slack-composer { padding: 0 16px 16px; }
        .slack-composer__box {
            border: 1px solid #c9c9c9;
            border-radius: 8px;
            padding: 8px 10px 6px;
        }
        .slack-composer textarea {
            width: 100%; border: 0; resize: none; min-height: 44px; max-height: 140px; outline: none; font-size: 15px;
        }
        .slack-composer__preview {
            display: flex; align-items: flex-start; gap: 8px; margin-bottom: 8px;
        }
        .slack-composer__preview[hidden] { display: none; }
        .slack-composer__preview img {
            max-width: 180px; max-height: 120px; border-radius: 6px; border: 1px solid #ddd; object-fit: contain; background: #f8f8f8;
        }
        .slack-composer__preview button {
            border: 0; background: transparent; color: #616061; font-size: 12px; font-weight: 700; padding: 0;
        }
        .slack-composer__row { display: flex; align-items: center; justify-content: space-between; }
        .slack-composer__left { display: flex; align-items: center; flex-wrap: wrap; gap: 4px 8px; min-width: 0; }
        .slack-composer__left label { margin: 0; display: flex; align-items: center; gap: 4px; }
        .slack-quick { display: flex; align-items: center; flex-wrap: wrap; gap: 2px; padding-left: 8px; border-left: 1px solid #e0e0e0; }
        .slack-quick__btn {
            width: 28px; height: 28px; border: 0; border-radius: 6px; background: transparent; color: #616061;
            display: inline-flex; align-items: center; justify-content: center; font-size: 17px; line-height: 1; padding: 0; cursor: pointer;
        }
        .slack-quick__btn:hover { background: #f0f0f3; color: #007a5a; }
        .slack-send {
            border: 0; border-radius: 6px; background: #007a5a; color: #fff; font-weight: 700; padding: 5px 12px;
        }
        .slack-send:disabled { background: #d0d0d0; }
        .slack-msg.is-pending { opacity: 0.65; }
        .slack-pick {
            display: none; position: absolute; left: 12px; right: 12px; top: 86px; z-index: 6;
            background: #fff; color: #1d1c1d; border-radius: 8px; max-height: 260px; overflow: auto;
            box-shadow: 0 12px 30px rgba(0,0,0,.25);
        }
        .slack-pick.is-open { display: block; }
        .slack-pick button {
            display: flex; width: 100%; border: 0; background: #fff; text-align: left; padding: 8px 10px; gap: 8px; align-items: center;
        }
        .slack-pick button:hover { background: #f8f8f8; }
        .slack-pick img { width: 22px; height: 22px; border-radius: 4px; }
        .slack-status { font-size: 11px; padding: 4px 16px 8px; color: #7a62a0; }
        .slack-status.is-off { color: #d32f2f; }
        .slack-status.is-wait { color: #b7791f; }
        .slack-head__tools { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }
        .slack-head__tools button, .slack-head__tools select {
            border: 1px solid #ddd; background: #fff; border-radius: 6px; font-size: 12px; padding: 3px 8px;
        }
        .slack-head__tools button, .slack-head__tools .btn {
            min-width: 32px; height: 30px; display: inline-flex; align-items: center; justify-content: center; gap: 3px;
            font-size: 16px; line-height: 1; padding: 0 7px; color: #1d1c1d;
        }
        .slack-head__tools button:hover, .slack-head__tools .btn:hover { background: #f0f0f3; }
        .slack-head__tools .slack-tool-count { font-size: 11px; font-weight: 700; }
        .slack-head__tools select { width: 52px; height: 30px; padding: 0 4px; overflow: hidden; text-overflow: clip; }
        .slack-head__tools .is-danger { color: #e01e5a; border-color: #f3c6d0; }
        .slack-head__tools .is-success { color: #1a7f37; border-color: #b7e1c1; background: #f1fbf4; }
        .slack-head__tools .is-success span { font-size: 12px; font-weight: 700; }
        .slack-head__tools .is-success:hover { background: #dff5e5; }
        .slack-head__tools .is-success:disabled { opacity: .6; cursor: wait; }
        .slack-head__tools .slack-task-closed { font-size: 12px; font-weight: 700; color: #1a7f37; padding: 0 6px; }
        .slack-head__tools .is-pinned { color: #d32f2f; border-color: #ef9a9a; font-weight: 800; }
        .slack-people-search { margin-bottom: 12px; }
        .slack-people-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 12px 16px;
            max-height: min(62vh, 520px);
            overflow: auto;
            padding-right: 4px;
        }
        .slack-people-col {
            min-width: 0;
            background: #f8f8f8;
            border: 1px solid #ececec;
            border-radius: 10px;
            padding: 10px 10px 8px;
        }
        .slack-people-col h6 {
            margin: 0 0 8px;
            font-size: 12px;
            font-weight: 800;
            color: #3f0e40;
            letter-spacing: .02em;
            text-transform: uppercase;
        }
        .slack-people-col label {
            display: flex;
            align-items: flex-start;
            gap: 6px;
            font-size: 13px;
            color: #1d1c1d;
            margin: 0 0 6px;
            cursor: pointer;
        }
        .slack-people-col label.is-in { color: #616061; }
        .slack-people-col label.is-hidden { display: none; }
        .slack-people-col input { margin-top: 2px; flex-shrink: 0; }
        .slack-people-empty { color: #616061; text-align: center; padding: 24px 8px; }
        .slack-msg.is-system { justify-content: center; padding: 8px 20px; }
        .slack-msg.is-system:hover { background: transparent; }
        .slack-sys {
            display: inline-block;
            max-width: 92%;
            background: #e7f8f2;
            color: #1f6b4a;
            border-radius: 8px;
            padding: 6px 12px;
            font-size: 13px;
            font-weight: 600;
            text-align: center;
            line-height: 1.4;
        }
        .slack-pinbar {
            display: none; padding: 8px 18px; border-bottom: 1px solid #8e0000;
            background: #d32f2f; color: #fff; font-size: 13px; font-weight: 700;
        }
        .slack-pinbar.is-on { display: block; }
        .slack-pinbar strong { color: #fff; margin-right: 6px; }
        .slack-pinbar button {
            border: 0; background: transparent; color: #fff; font-weight: 700;
            text-decoration: underline; padding: 0;
        }
        .slack-reply { display: none; font-size: 12px; color: #616061; padding: 0 4px 6px; }
        .slack-reply.is-on { display: block; }
        .slack-typing { min-height: 18px; font-size: 12px; color: #616061; padding: 0 20px 4px; }
        .slack-msg__act { flex-wrap: wrap; max-width: 340px; }
        .slack-msg.is-failed { opacity: 1; background: #fff5f5; }
        .slack-thread {
            display: none; width: 340px; border-left: 1px solid #e8e8e8; background: #fff;
            flex-direction: column;
        }
        .slack-thread.is-open { display: flex; }
        .slack-thread__h { padding: 12px 14px; border-bottom: 1px solid #e8e8e8; font-weight: 800; }
        .slack-thread__feed { flex: 1; overflow: auto; }
        .slack-mention-pick {
            display: none; position: absolute; left: 16px; right: 16px; bottom: 110px; z-index: 8;
            background: #fff; border: 1px solid #ddd; border-radius: 8px; max-height: 180px; overflow: auto;
        }
        .slack-mention-pick.is-open { display: block; }
        .slack-mention-pick button { display: block; width: 100%; border: 0; background: #fff; text-align: left; padding: 6px 10px; }
        .slack-mention-pick button:hover { background: #f8f8f8; }
        .slack-back { display: none; border: 0; background: transparent; font-weight: 800; margin-right: 8px; }
        .slack-arch-badge {
            display: flex; align-items: center; gap: 6px; margin: 8px 12px 0; padding: 6px 10px;
            border-radius: 999px; background: #fef3c7; color: #92400e; font-size: 12px; font-weight: 800;
            text-decoration: none; border: 1px solid #fde68a; width: fit-content;
        }
        .slack-arch-badge:hover { background: #fde68a; color: #78350f; }
        .slack-arch-badge__count {
            min-width: 18px; height: 18px; padding: 0 5px; border-radius: 999px; background: #b45309; color: #fff;
            font-size: 10px; line-height: 18px; text-align: center;
        }
        .slack-arch-row { display: flex; align-items: center; gap: 10px; width: 100%; border: 0; background: transparent; text-align: left; padding: 8px 4px; border-bottom: 1px solid #eee; }
        .slack-arch-row:hover { background: #f8f6fc; }
        .slack-arch-row img { width: 28px; height: 28px; border-radius: 6px; object-fit: cover; }
        .slack-arch-row__type { margin-left: auto; font-size: 11px; color: #7a62a0; text-transform: uppercase; font-weight: 700; }
        .slack-sec__yellow {
            display: inline-flex; align-items: center; gap: 4px; margin-left: 6px; padding: 1px 7px 1px 5px;
            border-radius: 999px; background: #fef3c7; color: #92400e; font-size: 10px; font-weight: 800;
            letter-spacing: 0; text-transform: none; vertical-align: middle;
        }
        .slack-sec__yellow[hidden] { display: none; }
        .slack-sec__yellow::before { content: ''; width: 7px; height: 7px; border-radius: 50%; background: #ecb22e; }
        .slack-install { display: none; margin: 8px 12px; width: calc(100% - 24px); border: 0; border-radius: 6px; background: #1164a3; color: #fff; font-weight: 700; padding: 8px; }
        .slack-install.is-on { display: block; }
        .slack-progress { display: none; height: 3px; background: #e8e8e8; margin: 0 16px 8px; }
        .slack-progress.is-on { display: block; }
        .slack-progress span { display: block; height: 100%; width: 0; background: #007a5a; }
        body.invent-chat-page .page-title-box,
        body.invent-chat-page .footer { display: none !important; }
        body.invent-chat-page .leftside-menu,
        body.invent-chat-page .button-toggle-menu,
        body.invent-chat-page .mobile-header,
        body.invent-chat-page .mobile-bottom-nav,
        body.invent-chat-page #mobile-sidebar-overlay { display: none !important; }
        body.invent-chat-page .content-page,
        body.invent-chat-page .navbar-custom {
            margin-left: 0 !important;
            left: 0 !important;
            width: 100% !important;
        }
        @media (max-width: 992px) {
            body.invent-chat-page .navbar-custom,
            body.invent-chat-page .leftside-menu,
            body.invent-chat-page .mobile-header { display: none !important; }
            body.invent-chat-page .content-page { margin-left: 0 !important; padding-top: 0 !important; }
            .slack {
                height: 100dvh;
                min-height: 100dvh;
                position: relative;
            }
            .slack-nav, .slack-main, .slack-thread {
                position: absolute; inset: 0; width: 100%; height: 100%;
            }
            .slack-main, .slack-thread { display: none; }
            .slack.is-room .slack-nav { display: none; }
            .slack.is-room .slack-main { display: flex; }
            .slack.is-thread .slack-main { display: none; }
            .slack.is-thread .slack-thread { display: flex; width: 100%; border-left: 0; }
            .slack-back { display: inline-block; }
            .slack-head { padding: 10px 12px; padding-top: calc(10px + env(safe-area-inset-top)); }
            .slack-head__tools { justify-content: flex-end; }
            .slack-head__tools button, .slack-head__tools select { font-size: 16px; padding: 6px 8px; min-height: 36px; }
            .slack-composer { padding: 0 10px calc(12px + env(safe-area-inset-bottom)); }
            .slack-composer textarea { font-size: 16px; min-height: 48px; }
            .slack-msg { padding: 8px 12px; }
            .slack-msg__file img { max-width: 100%; height: auto; }
            .slack-msg__act {
                display: flex; position: static; margin-top: 8px; max-width: none; flex-wrap: wrap;
            }
            .slack-send { min-width: 72px; min-height: 40px; }
        }
        @media (display-mode: standalone) {
            body.invent-chat-page .navbar-custom,
            body.invent-chat-page .leftside-menu,
            body.invent-chat-page .mobile-header { display: none !important; }
            body.invent-chat-page .content-page { margin-left: 0 !important; padding-top: 0 !important; }
            .slack { height: 100dvh; min-height: 100dvh; }
        }
    </style>
@endsection

@section('content')
    <div class="slack" id="slackApp">
        <aside class="slack-nav">
            <div class="slack-nav__ws">
                <button type="button" class="slack-iconbtn" id="slackMenuBtn" aria-label="Open menu" aria-haspopup="true" aria-expanded="false" title="Menu">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <span class="slack-nav__ws-title">5Core Chat</span>
                <button type="button" class="slack-iconbtn" id="slackCloseBtn" aria-label="Close chat" title="Close chat">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            <div class="slack-menu-backdrop" id="slackMenuBackdrop" hidden></div>
            <nav class="slack-menu" id="slackMenu" aria-label="Other pages" hidden>
                <div class="slack-menu__head">
                    <span>Menu</span>
                    <button type="button" class="slack-iconbtn" id="slackMenuClose" aria-label="Close menu">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </div>
                <div class="slack-menu__body">
                    <a href="{{ url('/') }}">Home</a>
                    <div class="slack-menu__sec">Tasks</div>
                    <a href="{{ url('tasks') }}">Tasks Manager</a>
                    <a href="{{ route('tasks.automated') }}">Tasks Automated</a>
                    @if (\App\Support\TaskSummaryAccess::allows())
                    <a href="{{ route('tasks.summary') }}">Tasks Summary</a>
                    @endif
                    <a href="{{ route('dar.index') }}">Tasks DAR</a>
                    <a href="{{ route('daily-closeout.index') }}">Daily Closeout</a>
                    <a href="{{ route('incentives.index') }}">Incentives</a>
                    <a href="{{ route('announcements.index') }}">Announcement</a>
                    <a href="{{ route('feedback.index') }}">Feedback</a>
                    <div class="slack-menu__sec">Workspace</div>
                    <a href="{{ route('drive.index') }}">5Core Drive</a>
                    @can('social_media.view')
                        <a href="{{ route('social-media.dashboard') }}">Social Media</a>
                    @endcan
                    <a href="{{ route('all.marketplace.master') }}">Marketplace Dashboard</a>
                    <a href="{{ route('order.fulfillment') }}">Order Fulfillment</a>
                    <a href="{{ route('listing.manager') }}">Listing Manager</a>
                </div>
            </nav>
            <button type="button" class="slack-install" id="slackInstallBtn">Install 5Core Chat</button>
            <a href="{{ route('chat.index', ['archived' => 1]) }}" target="_blank" rel="noopener" class="slack-arch-badge" id="slackArchBadge" title="Open archived chats in a new tab">
                <i class="ri-archive-line" aria-hidden="true"></i> Archived Chat
                <span class="slack-arch-badge__count" id="slackArchCount">0</span>
            </a>
            <div class="slack-status" id="slackConn">Connected</div>
            <div class="slack-nav__search">
                <input type="search" id="slackSearch" placeholder="Find people or start a DM" autocomplete="off">
                <div class="slack-pick" id="slackPeopleList"></div>
            </div>
            <div class="slack-nav__scroll">
                <div class="slack-sec"><span>5 Core Bot <span class="slack-sec__yellow" data-yellow="bot" hidden></span></span></div>
                <div id="slackBotList"></div>
                <div class="slack-sec">
                    <span>Channels <span class="slack-sec__yellow" data-yellow="channel" hidden></span></span>
                    @if ($canManageChannels)
                        <button type="button" id="slackNewChannelBtn" title="New channel">+</button>
                    @endif
                </div>
                <div id="slackChannelList"></div>
                <div class="slack-sec">
                    <span>Groups <span class="slack-sec__yellow" data-yellow="group" hidden></span></span>
                    <button type="button" id="slackNewGroupBtn" title="New group">+</button>
                </div>
                <div id="slackGroupList"></div>
                <div class="slack-sec" id="slackTaskSec">
                    <span>Task chats <span class="slack-sec__yellow" data-yellow="task" hidden></span></span>
                    <a href="{{ url('/tasks') }}" title="Open Tasks to start a task chat" style="color:inherit;text-decoration:none;font-size:15px;line-height:1;">+</a>
                </div>
                <div id="slackTaskList"></div>
                <div class="slack-sec">
                    <span>Direct messages <span class="slack-sec__yellow" data-yellow="dm" hidden></span></span>
                    <button type="button" id="slackNewDmBtn" title="New message">+</button>
                </div>
                <div id="slackDmList"></div>
                <div class="slack-sec">
                    <button type="button" id="slackArchivedBtn" class="slack-archived-btn">Show archived</button>
                </div>
                <div id="slackArchivedList" hidden></div>
                <div class="slack-sec">
                    <button type="button" id="slackMarkAllBtn" style="font-size:12px;padding:8px 16px;">Mark all as read</button>
                </div>
            </div>
        </aside>
        <section class="slack-main">
            <div class="slack-head">
                <div class="d-flex align-items-start">
                    <button type="button" class="slack-back" id="slackBackBtn" aria-label="Back">‹</button>
                    <div>
                    <h2 class="slack-head__name">
                        <span class="slack-presence-dot is-hidden" id="slackRoomDot" title=""></span>
                        <span id="slackRoomName">5Core Chat</span>
                    </h2>
                    <p class="slack-head__sub" id="slackRoomSub">Pick a channel or teammate</p>
                    </div>
                </div>
                <div class="slack-head__tools">
                    <button type="button" id="slackCloseTaskBtn" class="is-success" title="Chat completed? Mark the task Done" aria-label="Close task" hidden><i class="ri-checkbox-circle-line"></i><span>Close task</span></button>
                    <button type="button" id="slackPinRoomBtn" title="Pin" aria-label="Pin" hidden><i class="ri-pushpin-line"></i></button>
                    <button type="button" id="slackSearchOpen" title="Search" aria-label="Search"><i class="ri-search-line"></i></button>
                    <button type="button" id="slackMarkReadBtn" title="Mark as read" aria-label="Mark as read"><i class="ri-check-double-line"></i></button>
                    <select id="slackStatusSel" title="Presence status" aria-label="Presence status">
                        <option value="active">🟢 Active</option>
                        <option value="away">🟡 Away</option>
                        <option value="dnd">🔴 Do not disturb</option>
                    </select>
                    <button type="button" id="slackPrefsBtn" title="Notification settings" aria-label="Notification settings"><i class="ri-notification-3-line"></i></button>
                    <button type="button" id="slackMembersBtn" title="People" aria-label="People" hidden><i class="ri-group-line"></i></button>
                    <button type="button" id="slackEditRoomBtn" title="Edit" aria-label="Edit" hidden><i class="ri-edit-line"></i></button>
                    <button type="button" id="slackDeleteRoomBtn" class="is-danger" title="Delete" aria-label="Delete" hidden><i class="ri-delete-bin-line"></i></button>
                    @if ($canManageChannels)
                        <a href="{{ route('chat.health') }}" class="btn btn-sm btn-light" title="Health" aria-label="Health"><i class="ri-heart-pulse-line"></i></a>
                    @endif
                </div>
            </div>
            <div class="slack-pinbar" id="slackPins"></div>
            <div class="slack-feed" id="slackFeed">
                <div class="slack-empty">Select a conversation to start messaging.</div>
            </div>
            <div class="slack-typing" id="slackTyping"></div>
            <div class="slack-progress" id="slackProgress"><span></span></div>
            <form class="slack-composer" id="slackComposer" hidden>
                <div class="slack-reply" id="slackReplyBar"></div>
                <div class="slack-mention-pick" id="slackMentionPick"></div>
                <div class="slack-composer__box">
                    <div class="slack-composer__preview" id="slackPastePreview" hidden></div>
                    <textarea id="slackBody" rows="2" placeholder="Message"></textarea>
                    <div class="slack-composer__row">
                        <div class="slack-composer__left">
                        <label>
                            <input type="file" id="slackFile" hidden accept="image/*,.jpg,.jpeg,.png,.gif,.webp,.pdf,.txt,.csv,.xlsx,.xls,.doc,.docx,.zip">
                            <input type="file" id="slackCamera" hidden accept="image/*" capture="environment">
                            <button type="button" class="btn btn-sm btn-light" id="slackAttachBtn">Attach</button>
                            <button type="button" class="btn btn-sm btn-light" id="slackCameraBtn">Camera</button>
                            <span id="slackFileName" class="text-muted small ms-1"></span>
                        </label>
                        <div class="slack-quick" id="slackQuickReplies" role="group" aria-label="Common replies">
                            @foreach ([
                                ['icon' => 'ri-thumb-up-line', 'title' => 'Okay / Noted', 'text' => 'Okay, noted.'],
                                ['icon' => 'ri-check-double-line', 'title' => 'Done', 'text' => 'Done. This has been completed.'],
                                ['icon' => 'ri-loader-4-line', 'title' => 'Working on it', 'text' => 'Working on it. I will update you shortly.'],
                                ['icon' => 'ri-eye-line', 'title' => 'Checking now', 'text' => 'Checking this now and will get back to you.'],
                                ['icon' => 'ri-question-line', 'title' => 'Need more details', 'text' => 'Could you please share more details on this?'],
                                ['icon' => 'ri-calendar-check-line', 'title' => 'Will complete by EOD', 'text' => 'I will complete this by end of day today.'],
                                ['icon' => 'ri-attachment-2', 'title' => 'Check attachment', 'text' => 'Please check the attached file.'],
                                ['icon' => 'ri-error-warning-line', 'title' => 'Blocked / need input', 'text' => 'I am blocked on this. Need your input or approval to proceed.'],
                                ['icon' => 'ri-heart-line', 'title' => 'Thank you', 'text' => 'Thank you!'],
                            ] as $qr)
                                <button type="button" class="slack-quick__btn" data-reply="{{ $qr['text'] }}" title="{{ $qr['title'] }}" aria-label="{{ $qr['title'] }}"><i class="{{ $qr['icon'] }}"></i></button>
                            @endforeach
                        </div>
                        </div>
                        <button type="submit" class="slack-send">Send</button>
                    </div>
                </div>
            </form>
        </section>
        <aside class="slack-thread" id="slackThread">
            <div class="slack-thread__h">Thread <button type="button" class="btn btn-sm btn-light float-end" id="slackThreadClose">Close</button></div>
            <div class="slack-thread__feed" id="slackThreadFeed"></div>
        </aside>
    </div>

    <div class="modal fade" id="slackGroupModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <form class="modal-content" id="slackGroupForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="slackPeopleTitle">New group</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="slackPeopleMode" value="create">
                    <div id="slackPeopleNameWrap">
                        <label class="form-label">Group name</label>
                        <input class="form-control mb-3" name="name" id="slackPeopleName" maxlength="80" placeholder="Ops huddle">
                    </div>
                    <label class="form-label" for="slackPeopleSearch">Search people</label>
                    <input class="form-control slack-people-search" type="search" id="slackPeopleSearch" placeholder="Name, email, or department" autocomplete="off">
                    <div class="slack-people-grid" id="slackPeopleGrid"></div>
                </div>
                <div class="modal-footer">
                    <span class="me-auto small text-muted" id="slackPeopleCount"></span>
                    <button type="submit" class="btn btn-success" id="slackPeopleSubmit">Create</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="slackMembersModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="slackMembersTitle">Group members</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <button type="button" class="btn btn-success w-100 mb-2" id="slackMembersAddBtn" hidden>+ Add people</button>
                    <input class="form-control mb-2" type="search" id="slackMembersSearch" placeholder="Search members" autocomplete="off">
                    <div id="slackMembersList"></div>
                    <div class="small text-danger mt-2" id="slackMembersErr" hidden></div>
                </div>
                <div class="modal-footer">
                    <span class="me-auto small text-muted" id="slackMembersCount"></span>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    @if ($canManageChannels)
        <div class="modal fade" id="slackChannelModal" tabindex="-1">
            <div class="modal-dialog">
                <form class="modal-content" id="slackChannelForm">
                    <div class="modal-header">
                        <h5 class="modal-title">Create a channel</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <label class="form-label">Name</label>
                        <input class="form-control mb-2" name="name" required maxlength="80" placeholder="listings">
                        <label class="form-label">Topic</label>
                        <input class="form-control mb-2" name="topic" maxlength="255">
                        <select class="form-select" name="type">
                            <option value="public">Public</option>
                            <option value="private">Private</option>
                        </select>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-success">Create</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="modal fade" id="slackAckDeleteModal" tabindex="-1" aria-labelledby="slackAckDeleteTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="slackAckDeleteTitle">Acknowledge & Delete</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="slackAckDeleteMessageId">
                    <p class="ack-delete-msg">I understand</p>
                    <div class="d-flex justify-content-center align-items-center gap-3">
                        <button type="button" id="slackAckDeleteTrash" title="Hide this message for you only">
                            <i class="ri-delete-bin-line" aria-hidden="true"></i>
                        </button>
                        <button type="button" id="slackAckRecycle" title="Archived messages" aria-label="Archived messages" style="width:56px;height:56px;border:0;border-radius:50%;background:#fef3c7;color:#b45309;font-size:1.4rem;line-height:1;">
                            <i class="ri-recycle-line" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="slackEditChannelModal" tabindex="-1" aria-labelledby="slackEditChannelTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" id="slackEditChannelForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="slackEditChannelTitle">Edit chat</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="slackEditChannelId">
                    <label class="form-label" for="slackEditChannelName">Name</label>
                    <input type="text" class="form-control mb-3" id="slackEditChannelName" name="name" maxlength="80" required>
                    <label class="form-label" for="slackEditChannelTopic">Topic</label>
                    <input type="text" class="form-control" id="slackEditChannelTopic" name="topic" maxlength="255">
                    <div class="text-danger small mt-2" id="slackEditChannelErr" hidden></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="slackArchChatsModal" tabindex="-1" aria-labelledby="slackArchChatsTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="slackArchChatsTitle">Archived Chats</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="slackArchChatsList">
                    <div class="text-muted">Loading…</div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="slackRecycleModal" tabindex="-1" aria-labelledby="slackRecycleTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="slackRecycleTitle">Archived messages</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="slackRecycleList">
                    <div class="text-muted">No archived messages</div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="slackForwardModal" tabindex="-1">
        <div class="modal-dialog">
            <form class="modal-content" id="slackForwardForm">
                <div class="modal-header">
                    <h5 class="modal-title">Forward message</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="slackForwardMessageId">
                    <label class="form-label">Send to</label>
                    <select class="form-select" id="slackForwardTarget" required></select>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-success">Forward</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="slackSearchModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <form class="modal-content" id="slackSearchForm">
                <div class="modal-header">
                    <h5 class="modal-title">Search chat</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input class="form-control mb-2" name="q" placeholder="Messages, people, files">
                    <div class="row g-2 mb-2">
                        <div class="col-md-3">
                            <select class="form-select" name="room_type">
                                <option value="">All rooms</option>
                                <option value="dm">DMs</option>
                                <option value="group">Groups</option>
                                <option value="public">Channels</option>
                                <option value="private">Private channels</option>
                            </select>
                        </div>
                        <div class="col-md-3"><select class="form-select" name="user_id" id="slackSearchUser"><option value="">Any person</option></select></div>
                        <div class="col-md-3"><input type="date" class="form-control" name="from"></div>
                        <div class="col-md-3"><input type="date" class="form-control" name="to"></div>
                    </div>
                    <label class="me-3"><input type="checkbox" name="has_attachment" value="1"> Has attachment</label>
                    <label><input type="checkbox" name="has_mention" value="1"> Has mention</label>
                    <div id="slackSearchResults" class="mt-3"></div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-success">Search</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="slackTaskModal" tabindex="-1">
        <div class="modal-dialog">
            <form class="modal-content" id="slackTaskForm">
                <div class="modal-header">
                    <h5 class="modal-title">Create task from message</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="slackTaskMessageId">
                    <p class="small text-muted" id="slackTaskPreview"></p>
                    <label class="form-label">Assign to</label>
                    <select class="form-select mb-2" id="slackTaskAssignee"></select>
                    <label class="form-label">Due date</label>
                    <input type="date" class="form-control" id="slackTaskDue">
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-success">Create task</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="slackPrefsModal" tabindex="-1">
        <div class="modal-dialog">
            <form class="modal-content" id="slackPrefsForm">
                <div class="modal-header">
                    <h5 class="modal-title">Notification preferences</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="slackNotifyMode">Notify me about</label>
                    <select class="form-select" id="slackNotifyMode">
                        <option value="all">All messages</option>
                        <option value="mentions">Mentions and threads</option>
                        <option value="dms">Direct messages only</option>
                        <option value="none">None</option>
                    </select>
                    <label class="form-label mt-3" for="slackNotifyTone">Notification tone</label>
                    <div class="d-flex gap-2">
                        <select class="form-select" id="slackNotifyTone">
                            <option value="default">Default</option>
                            <option value="soft">Soft</option>
                            <option value="bright">Bright</option>
                            <option value="knock">Knock</option>
                            <option value="off">Off</option>
                        </select>
                        <button type="button" class="btn btn-light" id="slackTonePreview">Preview</button>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-success">Save</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@section('script')
<script>
(function () {
    document.body.classList.add('invent-chat-page');
    const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const meId = {{ (int) $meId }};
    const canAnnounce = {{ !empty($canAnnounce) ? 'true' : 'false' }};
    const startChannel = Number(new URLSearchParams(location.search).get('channel') || 0);
    const startMessage = Number(new URLSearchParams(location.search).get('message') || 0);
    const openArchivedModal = new URLSearchParams(location.search).get('archived') === '1';
    const OUTBOX_KEY = 'invent_chat_outbox';
    const DRAFT_KEY = 'invent_chat_draft_';
    const tabBus = ('BroadcastChannel' in window) ? new BroadcastChannel('invent-chat') : null;
    function isMobileChat() {
        return window.matchMedia('(max-width: 992px)').matches || window.matchMedia('(display-mode: standalone)').matches;
    }
    function broadcastChat(payload) {
        if (tabBus) tabBus.postMessage(payload);
    }
    const lists = {
        bot: document.getElementById('slackBotList'),
        channel: document.getElementById('slackChannelList'),
        group: document.getElementById('slackGroupList'),
        task: document.getElementById('slackTaskList'),
        dm: document.getElementById('slackDmList'),
    };
    const feed = document.getElementById('slackFeed');
    const composer = document.getElementById('slackComposer');
    const bodyEl = document.getElementById('slackBody');
    const fileEl = document.getElementById('slackFile');
    const fileNameEl = document.getElementById('slackFileName');
    const searchEl = document.getElementById('slackSearch');
    const peopleList = document.getElementById('slackPeopleList');
    let channels = [];
    let archivedChannels = [];
    let showArchived = false;
    let directory = [];
    let activeId = 0;
    let lastId = 0;
    let firstUnreadId = 0;
    let initialLoad = true;
    let knownInbox = {};
    let sending = false;
    let syncAbort = null;
    let tickN = 0;
    let replyTo = null;
    let connState = 'online';
    let oldestId = 0;
    let loadingOlder = false;
    let noMoreOlder = false;
    let feedPinned = true; // true while the reader is at (or has just been put at) the bottom of the list
    const pendingFiles = {};

    // Size the chat to exactly the space left under the page header, so the message list always
    // ends inside the window (the composer stays visible) whatever the header height or zoom is.
    function fitSlackHeight() {
        const app = document.getElementById('slackApp');
        if (!app) return;
        if (isMobileChat()) { app.style.height = ''; return; }
        const top = app.getBoundingClientRect().top + window.scrollY;
        const h = Math.max(320, Math.floor(window.innerHeight - top));
        app.style.height = h + 'px';
    }
    window.addEventListener('resize', fitSlackHeight);
    window.addEventListener('orientationchange', fitSlackHeight);
    window.addEventListener('load', function () { fitSlackHeight(); setTimeout(fitSlackHeight, 400); });
    fitSlackHeight();

    function pinFeedToBottom() {
        feed.scrollTop = feed.scrollHeight;
        feedPinned = true;
    }
    const meName = @json($meName);
    const meAvatar = @json(optional(auth()->user())->avatar ? \App\Support\ChatWorkspace::avatarUrl(auth()->user()) : asset('images/users/avatar-2.jpg'));

    const statusSel = document.getElementById('slackStatusSel');
    if (statusSel) statusSel.value = @json($presenceStatus ?? 'active');
    const notifyModeEl = document.getElementById('slackNotifyMode');
    if (notifyModeEl) notifyModeEl.value = @json($notifyMode ?? 'all');
    const notifyToneEl = document.getElementById('slackNotifyTone');
    if (notifyToneEl) notifyToneEl.value = @json($notifyTone ?? 'default');

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function clientId() {
        return 'c' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
    }

    function setConn(state, label) {
        connState = state;
        const el = document.getElementById('slackConn');
        if (!el) return;
        el.textContent = label || (state === 'online' ? 'Connected' : (state === 'wait' ? 'Reconnecting...' : 'Offline'));
        el.className = 'slack-status' + (state === 'online' ? '' : (state === 'wait' ? ' is-wait' : ' is-off'));
    }

    function readOutbox() {
        try { return JSON.parse(localStorage.getItem(OUTBOX_KEY) || '[]'); } catch (e) { return []; }
    }
    function writeOutbox(rows) {
        localStorage.setItem(OUTBOX_KEY, JSON.stringify(rows.slice(-40)));
    }

    function currentTone() {
        const sel = document.getElementById('slackNotifyTone');
        return (sel && sel.value) || 'default';
    }

    function playTone(name) {
        const tone = name || currentTone();
        if (tone === 'off') return;
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const now = ctx.currentTime;
            const beep = function (freq, start, dur, type, vol) {
                const o = ctx.createOscillator();
                const g = ctx.createGain();
                o.type = type || 'sine';
                o.frequency.setValueAtTime(freq, now + start);
                g.gain.setValueAtTime(0.0001, now + start);
                g.gain.exponentialRampToValueAtTime(vol || 0.07, now + start + 0.015);
                g.gain.exponentialRampToValueAtTime(0.0001, now + start + dur);
                o.connect(g);
                g.connect(ctx.destination);
                o.start(now + start);
                o.stop(now + start + dur + 0.02);
            };
            if (tone === 'soft') {
                beep(660, 0, 0.28, 'sine', 0.035);
            } else if (tone === 'bright') {
                beep(1200, 0, 0.08, 'triangle', 0.055);
                beep(1600, 0.09, 0.1, 'triangle', 0.045);
            } else if (tone === 'knock') {
                beep(520, 0, 0.07, 'square', 0.03);
                beep(520, 0.12, 0.07, 'square', 0.03);
            } else {
                beep(880, 0, 0.12, 'sine', 0.07);
                beep(1175, 0.07, 0.16, 'sine', 0.055);
            }
        } catch (e) {}
    }

    async function api(url, opts) {
        const extra = opts || {};
        const headers = Object.assign({
            'X-CSRF-TOKEN': csrf,
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }, extra.headers || {});
        const res = await fetch(url, Object.assign({}, extra, { headers: headers }));
        if (!res.ok) {
            let msg = 'Request failed';
            try { const j = await res.json(); msg = j.message || msg; } catch (e) {}
            throw new Error(msg);
        }
        return res.json();
    }

    // Task chats are named "#123 Title". Hide the id in the list; hover shows the full task title.
    function chatLabel(ch) {
        if (ch && ch.type === 'task') return String(ch.name || '').replace(/^#\d+\s*/, '') || String(ch.name || '');
        return (ch && ch.name) || '';
    }
    function chatHoverTitle(ch) {
        if (ch && ch.type === 'task') return ch.topic || chatLabel(ch);
        return '';
    }

    function bucket(ch) {
        if (ch.type === 'bot') return 'bot';
        if (ch.type === 'dm') return 'dm';
        if (ch.type === 'group') return 'group';
        if (ch.type === 'task') return 'task';
        return 'channel';
    }

    function isClosedTaskChat(ch) {
        if (!ch || ch.type !== 'task') return false;
        const status = String(ch.task_status || '');
        return status === 'Done' || status === 'Archived';
    }

    function renderNav() {
        Object.keys(lists).forEach(function (k) { lists[k].innerHTML = ''; });
        const sectionOrder = { bot: 0, channel: 1, group: 2, task: 3, dm: 4 };
        const ordered = channels.slice().sort(function (a, b) {
            const section = (sectionOrder[bucket(a)] || 9) - (sectionOrder[bucket(b)] || 9);
            if (section !== 0) return section;
            if (!!a.pinned !== !!b.pinned) return a.pinned ? -1 : 1;
            return 0;
        });
        ordered.forEach(function (ch) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'slack-item' + (ch.id === activeId ? ' is-active' : '') + (ch.unread > 0 ? ' is-unread' : '') + (ch.pinned ? ' is-pinned' : '');
            const prefix = (ch.type === 'public' || ch.type === 'private') ? '<span class="slack-item__hash">#</span>' : '';
            const avatar = ch.avatar
                ? '<img class="' + ((ch.type === 'bot' || ch.type === 'public' || ch.type === 'private') ? 'slack-bot-logo' : '') + '" src="' + esc(ch.avatar) + '" alt="">'
                : (ch.type === 'bot' ? '<i class="ri-robot-2-line"></i>' : (ch.type === 'group' ? '<i class="ri-group-line"></i>' : (ch.type === 'task' ? '<i class="ri-task-line"></i>' : '')));
            const dot = dmMessageDot(ch);
            const badge = ch.unread > 0 ? '<span class="slack-item__badge">' + ch.unread + '</span>' : '';
            const pinMark = ch.pinned ? '<i class="ri-pushpin-fill slack-pin-mark" title="Pinned"></i>' : '';
            const editIcon = ch.can_edit ? '<span class="slack-item__edit" title="Edit"><i class="ri-edit-line"></i></span>' : '';
            const hoverTitle = chatHoverTitle(ch);
            if (hoverTitle) btn.title = hoverTitle;
            btn.innerHTML = avatar + prefix + dot + pinMark + '<span class="slack-item__name">' + esc(chatLabel(ch)) + '</span>' + badge + editIcon +
                '<span class="slack-item__pin" title="' + (ch.pinned ? 'Remove pin' : 'Pin') + '"><i class="ri-pushpin-' + (ch.pinned ? 'fill' : 'line') + '"></i></span>';
            btn.addEventListener('click', function (e) {
                if (e.target.closest('.slack-item__pin')) return;
                if (e.target.closest('.slack-item__edit')) {
                    e.preventDefault();
                    e.stopPropagation();
                    openEditChannel(ch.id);
                    return;
                }
                openChannel(ch.id);
            });
            const pinBtn = btn.querySelector('.slack-item__pin');
            if (pinBtn) pinBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                toggleRoomPin(ch.id);
            });
            lists[bucket(ch)].appendChild(btn);
        });
        paintYellowCounts();
        updateTopbar();
        fillForwardTargets();
        renderArchived();
    }

    // Yellow dot = chat has messages and nothing unread. Count per sidebar section.
    function paintYellowCounts() {
        const counts = { bot: 0, channel: 0, group: 0, task: 0, dm: 0 };
        channels.forEach(function (ch) {
            if (!ch.has_messages || (ch.unread || 0) > 0 || isClosedTaskChat(ch)) return;
            const key = bucket(ch);
            // 5 Core Bot: count the pending (still visible) messages, not just the one chat.
            counts[key] += key === 'bot' ? Math.max(1, ch.visible_count || 0) : 1;
        });
        document.querySelectorAll('.slack-sec__yellow').forEach(function (el) {
            const n = counts[el.dataset.yellow] || 0;
            el.textContent = String(n);
            el.hidden = n < 1;
            el.title = el.dataset.yellow === 'bot'
                ? n + ' pending message' + (n === 1 ? '' : 's')
                : n + ' chat' + (n === 1 ? '' : 's') + ' with a yellow dot';
        });
    }

    function channelById(id) {
        return channels.find(function (c) { return c.id === id; })
            || archivedChannels.find(function (c) { return c.id === id; })
            || null;
    }

    function renderArchived() {
        const list = document.getElementById('slackArchivedList');
        const btn = document.getElementById('slackArchivedBtn');
        if (!list) return;
        if (btn) {
            btn.textContent = showArchived ? 'Hide archived' : 'Show archived';
            btn.classList.toggle('is-on', showArchived);
        }
        if (!showArchived) {
            list.hidden = true;
            list.innerHTML = '';
            return;
        }
        list.hidden = false;
        list.innerHTML = '';
        if (!archivedChannels.length) {
            list.innerHTML = '<div class="slack-archived-empty">No archived chats</div>';
            return;
        }
        archivedChannels.forEach(function (ch) {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'slack-item is-archived' + (ch.id === activeId ? ' is-active' : '');
            const prefix = (ch.type === 'public' || ch.type === 'private') ? '<span class="slack-item__hash">#</span>' : '';
            const avatar = ch.avatar
                ? '<img class="' + ((ch.type === 'bot' || ch.type === 'public' || ch.type === 'private') ? 'slack-bot-logo' : '') + '" src="' + esc(ch.avatar) + '" alt="">'
                : (ch.type === 'group' ? '<i class="ri-group-line"></i>' : (ch.type === 'task' ? '<i class="ri-task-line"></i>' : '<i class="ri-archive-line"></i>'));
            if (chatHoverTitle(ch)) item.title = chatHoverTitle(ch);
            item.innerHTML = avatar + prefix + '<span class="slack-item__name">' + esc(chatLabel(ch)) + '</span>';
            item.addEventListener('click', function () { openChannel(ch.id); });
            list.appendChild(item);
        });
    }

    async function toggleRoomPin(id) {
        const data = await api('/chat/channels/' + id + '/pin', { method: 'POST' });
        channels.forEach(function (ch) {
            if (ch.id === id) ch.pinned = !!data.pinned;
        });
        renderNav();
        if (activeId === id) {
            const ch = channels.find(function (c) { return c.id === id; });
            if (ch) setHead(ch, ch);
        }
    }

    function updateTopbar() {
        const btn = document.getElementById('chatTopbarBtn');
        if (!btn) return;
        // Yellow count = live chats with messages and nothing unread. Done/Archived task chats are closed.
        const n = channels.filter(function (ch) { return ch.has_messages && !((ch.unread || 0) > 0) && !isClosedTaskChat(ch); }).length;
        btn.classList.toggle('has-unread', n > 0);
        btn.dataset.chatUnread = String(n);
        const red = channels.filter(function (ch) { return (ch.unread || 0) > 0; }).length;
        btn.classList.toggle('has-unread-red', red > 0);
        const redEl = btn.querySelector('.topbar-chat-btn__red');
        if (redEl) redEl.textContent = red > 99 ? '99+' : String(red);
        const el = btn.querySelector('.topbar-chat-btn__count');
        if (el) el.textContent = n > 99 ? '99+' : String(n);
    }

    function fillForwardTargets() {
        const sel = document.getElementById('slackForwardTarget');
        if (!sel) return;
        sel.innerHTML = channels.map(function (ch) {
            const label = (ch.type === 'public' || ch.type === 'private' ? '#' : '') + ch.name;
            return '<option value="' + ch.id + '">' + esc(label) + '</option>';
        }).join('');
    }

    function applyReceipts(receipts) {
        if (!receipts) return;
        Object.keys(receipts).forEach(function (id) {
            const el = document.querySelector('#slack-msg-' + id + ' .slack-msg__seen');
            if (!el) return;
            el.textContent = receipts[id].seen_label || (receipts[id].seen ? 'Seen' : 'Sent');
            el.classList.toggle('is-seen', !!receipts[id].seen);
        });
    }

    function messageCard(m, targetFeed) {
        if (m.client_id) {
            const pending = document.getElementById('slack-msg-' + m.client_id);
            if (pending) pending.remove();
        }
        if (document.getElementById('slack-msg-' + m.id)) {
            const existing = document.getElementById('slack-msg-' + m.id);
            existing.replaceWith(buildMessageEl(m));
            return false;
        }
        const dest = targetFeed || feed;
        dest.appendChild(buildMessageEl(m));
        const numId = Number(m.id);
        if (!Number.isNaN(numId) && numId > 0) {
            lastId = Math.max(lastId, numId);
            if (!oldestId || numId < oldestId) oldestId = numId;
        }
        return true;
    }

    function buildMessageEl(m) {
        const wrap = document.createElement('div');
        wrap.id = 'slack-msg-' + m.id;
        wrap.className = 'slack-msg' + (m.failed ? ' is-failed' : '') + (m.pending ? ' is-pending' : '');
        wrap.dataset.clientId = m.client_id || '';
        const systemCmds = { channel: 1, group: 1, member: 1, deleted: 1 };
        // Bot REPLIES to a person (e.g. "Marked task #12 as Done — Item added to ...") must keep their
        // action bar so they can be archived. Only real system notices may be sniffed by their text,
        // otherwise a task title containing "created" / "added" turned the reply into an
        // un-archivable system line.
        const botReplyCmds = { complete: 1, task: 1, assign: 1, deadline: 1, due: 1, overdue: 1, dar: 1, si: 1, help: 1, invent: 1 };
        // Text sniffing is only a fallback for old notices saved without a command. Any bot message
        // that has a command (task done, daily nudges, incentive notices, ...) is a normal, archivable message.
        const systemBody = !m.command && !botReplyCmds[m.command] && / created | added | deleted this /i.test(String(m.body || ''));
        if (m.is_bot && (systemCmds[m.command] || systemBody)) {
            wrap.className += ' is-system';
            wrap.innerHTML = '<div class="slack-sys">' + (m.html || esc(m.body || '')) + '</div>';
            return wrap;
        }
        const avatar = m.is_bot
            ? '<img class="slack-msg__avatar is-bot-logo" src="' + esc(m.avatar || '') + '" alt="5 Core Bot">'
            : '<img class="slack-msg__avatar" src="' + esc(m.avatar || '') + '" alt="">';
        let fwd = '';
        if (m.forwarded) {
            fwd = '<div class="slack-fwd">Forwarded from <strong>' + esc(m.forwarded.name) + '</strong><div>' + esc(m.forwarded.preview || '') + '</div></div>';
        }
        let quote = '';
        if (m.reply_to) {
            quote = '<div class="slack-quote' + (m.reply_to.deleted ? ' is-deleted' : '') + '" data-quote="' + esc(String(m.reply_to.id)) + '" title="Go to original message">' +
                '<strong>' + esc(m.reply_to.name || '') + '</strong><span>' + (m.reply_to.has_file && !m.reply_to.deleted ? '📎 ' : '') + esc(m.reply_to.preview || '') + '</span></div>';
        }
        let file = '';
        if (m.attachment_url) {
            file = m.attachment_is_image
                ? '<div class="slack-msg__file"><a href="' + esc(m.attachment_url) + '" target="_blank"><img src="' + esc(m.attachment_url) + '" alt=""></a></div>'
                : '<div class="slack-msg__file"><a href="' + esc(m.attachment_url) + '" target="_blank">' + esc(m.attachment_name || 'File') + '</a></div>';
        }
        const seen = (Number(m.user_id) === meId && m.seen_label)
            ? '<div class="slack-msg__seen' + (m.seen ? ' is-seen' : '') + '">' + esc(m.seen_label) + '</div>'
            : '';
        const edited = m.edited ? ' <span class="text-muted">(edited)</span>' : '';
        const rx = (m.reactions || []).map(function (r) {
            return '<button type="button" class="btn btn-sm btn-light me-1" data-react="' + esc(r.emoji) + '">' + esc(r.emoji) + ' ' + r.count + '</button>';
        }).join('');
        const replies = m.reply_count ? '<button type="button" class="btn btn-link btn-sm p-0" data-thread="' + m.id + '">' + m.reply_count + ' replies</button>' : '';
        const task = m.task_url ? '<div class="small"><a href="' + esc(m.task_url) + '">Open task #' + m.task_id + '</a></div>' : '';
        const own = Number(m.user_id) === meId;
        const actions = m.deleted ? '' : (
            '<div class="slack-msg__act">' +
            actBtn('data-reply', m.id, 'ri-reply-line', 'Reply') +
            actBtn('data-copy', m.id, 'ri-file-copy-line', 'Copy') +
            actBtn('data-fwd', m.id, 'ri-share-forward-line', 'Forward') +
            actBtn('data-reactbtn', m.id, 'ri-emotion-line', 'React') +
            (own ? actBtn('data-edit', m.id, 'ri-edit-line', 'Edit') : '') +
            (own ? actBtn('data-del', m.id, 'ri-close-circle-line', 'Delete', 'is-danger-act') : '') +
            actBtn('data-pin', m.id, m.pinned ? 'ri-pushpin-fill' : 'ri-pushpin-line', m.pinned ? 'Unpin' : 'Pin') +
            actBtn('data-save', m.id, m.bookmarked ? 'ri-bookmark-fill' : 'ri-bookmark-line', m.bookmarked ? 'Saved' : 'Save') +
            actBtn('data-task', m.id, 'ri-task-line', 'Create Task') +
            '<button type="button" class="is-ack-delete" data-ad="' + m.id + '" title="Hide this message for you only" aria-label="Hide this message for you only"><i class="ri-delete-bin-fill" aria-hidden="true"></i></button>' +
            '<button type="button" class="is-recycle" data-recycle="1" title="Archived messages" aria-label="Archived messages"><i class="ri-recycle-line" aria-hidden="true"></i></button>' +
            '</div>'
        );
        wrap.innerHTML = avatar + '<div style="flex:1;min-width:0">' +
            '<div class="slack-msg__meta"><strong>' + esc(m.name || (m.is_bot ? '5 Core Bot' : '')) + '</strong>' + esc(m.created_label || '') + edited + '</div>' +
            quote + fwd + '<div class="slack-msg__body">' + (m.html || esc(m.body || '')) + '</div>' + file + task +
            (rx ? '<div class="mt-1">' + rx + '</div>' : '') + replies + seen +
            '</div>' + actions;
        bindMessageActions(wrap, m);
        bindMessageContext(wrap, m);
        return wrap;
    }

    // Compact icon button for the hover toolbar; the label doubles as tooltip and right-click menu text.
    function actBtn(attr, id, icon, label, extra) {
        return '<button type="button" class="' + (extra || '') + '" ' + attr + '="' + id + '" data-label="' + esc(label) +
            '" title="' + esc(label) + '" aria-label="' + esc(label) + '"><i class="' + icon + '" aria-hidden="true"></i></button>';
    }

    // ---- WhatsApp-style reply: quote jump, right-click menu, long-press ----
    function flashMessage(el) {
        if (!el) return;
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        el.classList.remove('is-flash');
        void el.offsetWidth;
        el.classList.add('is-flash');
        setTimeout(function () { el.classList.remove('is-flash'); }, 2000);
    }

    async function jumpToMessage(id) {
        let el = document.getElementById('slack-msg-' + id);
        if (!el && activeId) {
            try { await openChannel(activeId, id); } catch (err) {}
            el = document.getElementById('slack-msg-' + id);
        }
        flashMessage(el);
    }

    const ctxMenu = document.createElement('div');
    ctxMenu.className = 'slack-ctx';
    ctxMenu.id = 'slackCtxMenu';
    document.body.appendChild(ctxMenu);

    function hideCtx() {
        ctxMenu.classList.remove('is-on');
        ctxMenu.innerHTML = '';
    }

    function showCtx(wrap, x, y) {
        const entries = [
            ['[data-reply]', '↩ Reply', 'is-primary'],
            ['[data-copy]', 'Copy', ''],
            ['[data-fwd]', 'Forward', ''],
            ['[data-reactbtn]', 'React', ''],
            ['[data-pin]', null, ''],
            ['[data-save]', null, ''],
            ['[data-task]', 'Create Task', ''],
            ['[data-edit]', 'Edit', ''],
            ['[data-del]', 'Delete', 'is-danger'],
            ['[data-ad]', 'Hide for me', 'is-danger']
        ];
        ctxMenu.innerHTML = '';
        entries.forEach(function (en) {
            const src = wrap.querySelector(en[0]);
            if (!src) return;
            if (en[0] === '[data-edit]') ctxMenu.appendChild(document.createElement('hr'));
            const b = document.createElement('button');
            b.type = 'button';
            b.className = en[2];
            b.textContent = en[1] || src.getAttribute('data-label') || src.textContent;
            b.addEventListener('click', function (ev) {
                ev.stopPropagation();
                hideCtx();
                src.click();
            });
            ctxMenu.appendChild(b);
        });
        if (!ctxMenu.children.length) return;
        ctxMenu.classList.add('is-on');
        const w = ctxMenu.offsetWidth;
        const h = ctxMenu.offsetHeight;
        ctxMenu.style.left = Math.max(4, Math.min(x, window.innerWidth - w - 4)) + 'px';
        ctxMenu.style.top = Math.max(4, Math.min(y, window.innerHeight - h - 4)) + 'px';
    }

    function bindMessageContext(wrap, m) {
        const quote = wrap.querySelector('[data-quote]');
        if (quote) quote.addEventListener('click', function (e) {
            e.stopPropagation();
            jumpToMessage(Number(quote.getAttribute('data-quote')));
        });
        if (!wrap.querySelector('.slack-msg__act')) return;
        wrap.addEventListener('contextmenu', function (e) {
            if (e.shiftKey || e.target.closest('a, input, textarea')) return; // Shift + right-click keeps the browser menu
            e.preventDefault();
            showCtx(wrap, e.clientX, e.clientY);
        });
        let timer = null;
        let startX = 0;
        let startY = 0;
        wrap.addEventListener('touchstart', function (e) {
            if (e.target.closest('a, button, input, textarea') || !e.touches[0]) return;
            startX = e.touches[0].clientX;
            startY = e.touches[0].clientY;
            timer = setTimeout(function () {
                timer = null;
                showCtx(wrap, startX, startY);
            }, 500);
        }, { passive: true });
        wrap.addEventListener('touchmove', function (e) {
            const t = e.touches[0];
            if (timer && t && (Math.abs(t.clientX - startX) > 10 || Math.abs(t.clientY - startY) > 10)) {
                clearTimeout(timer);
                timer = null;
            }
        }, { passive: true });
        ['touchend', 'touchcancel'].forEach(function (ev) {
            wrap.addEventListener(ev, function () { if (timer) { clearTimeout(timer); timer = null; } });
        });
    }

    document.addEventListener('click', function (e) {
        if (!e.target.closest('#slackCtxMenu')) hideCtx();
    });
    document.addEventListener('contextmenu', function (e) {
        if (!e.target.closest('.slack-msg') && !e.target.closest('#slackCtxMenu')) hideCtx();
    });
    window.addEventListener('scroll', hideCtx, true);
    window.addEventListener('resize', hideCtx);
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        if (ctxMenu.classList.contains('is-on')) { hideCtx(); return; }
        if (replyTo && replyTo.kind !== 'thread') clearReply();
    });

    function bindMessageActions(wrap, m) {
        const fwd = wrap.querySelector('[data-fwd]');
        if (fwd) fwd.addEventListener('click', function () { openForward(m.id); });
        const reply = wrap.querySelector('[data-reply]');
        if (reply) reply.addEventListener('click', function () { setReply(m); });
        const copy = wrap.querySelector('[data-copy]');
        if (copy) copy.addEventListener('click', function () {
            navigator.clipboard && navigator.clipboard.writeText(m.body || m.permalink || '');
        });
        const edit = wrap.querySelector('[data-edit]');
        if (edit) edit.addEventListener('click', async function () {
            const next = prompt('Edit message', m.body || '');
            if (next == null) return;
            const data = await api('/chat/messages/' + m.id, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ body: next })
            });
            (data.messages || []).forEach(function (row) { messageCard(row); });
        });
        const del = wrap.querySelector('[data-del]');
        if (del) del.addEventListener('click', async function () {
            if (!confirm('Delete this message?')) return;
            await api('/chat/messages/' + m.id, { method: 'DELETE' });
            const body = wrap.querySelector('.slack-msg__body');
            if (body) body.innerHTML = '<em>This message was deleted.</em>';
        });
        const pin = wrap.querySelector('[data-pin]');
        if (pin) pin.addEventListener('click', async function () {
            await api('/chat/messages/' + m.id + '/pin', { method: 'POST' });
            openChannel(activeId);
        });
        const save = wrap.querySelector('[data-save]');
        if (save) save.addEventListener('click', async function () {
            await api('/chat/messages/' + m.id + '/bookmark', { method: 'POST' });
            const nowSaved = save.getAttribute('data-label') !== 'Saved';
            const lbl = nowSaved ? 'Saved' : 'Save';
            save.setAttribute('data-label', lbl);
            save.title = lbl;
            save.setAttribute('aria-label', lbl);
            save.innerHTML = '<i class="' + (nowSaved ? 'ri-bookmark-fill' : 'ri-bookmark-line') + '" aria-hidden="true"></i>';
        });
        const task = wrap.querySelector('[data-task]');
        if (task) task.addEventListener('click', function () { openTaskFrom(m); });
        const ad = wrap.querySelector('[data-ad]');
        if (ad) ad.addEventListener('click', function () { openAckDelete(m.id); });
        const recycle = wrap.querySelector('[data-recycle]');
        if (recycle) recycle.addEventListener('click', function () { openRecycleBin(); });
        const thread = wrap.querySelector('[data-thread]');
        if (thread) thread.addEventListener('click', function () { openThread(m.id); });
        wrap.addEventListener('click', function (e) {
            if (!isMobileChat()) return;
            if (e.target.closest('.slack-msg__act') || e.target.closest('a') || e.target.closest('button')) return;
            wrap.classList.toggle('is-open');
        });
        wrap.querySelectorAll('[data-react]').forEach(function (btn) {
            btn.addEventListener('click', function () { reactTo(m.id, btn.getAttribute('data-react')); });
        });
        const reactBtn = wrap.querySelector('[data-reactbtn]');
        if (reactBtn) reactBtn.addEventListener('click', function () {
            const emoji = prompt('Reaction emoji', '👍');
            if (emoji) reactTo(m.id, emoji);
        });
        const retry = wrap.querySelector('[data-retry]');
        if (retry) retry.addEventListener('click', function () { retryClient(m.client_id || String(m.id)); });
    }

    async function reactTo(id, emoji) {
        const data = await api('/chat/messages/' + id + '/react', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ emoji: emoji })
        });
        (data.messages || []).forEach(function (row) { messageCard(row); });
    }

    function appendMessages(rows, replace, fromPoll, targetFeed) {
        if (replace && !targetFeed) {
            feed.innerHTML = '';
            firstUnreadId = 0;
            oldestId = 0;
            noMoreOlder = false;
            feedPinned = true;
        }
        if (!rows.length && replace && !targetFeed) {
            feed.innerHTML = '<div class="slack-empty">This is the start of the conversation.</div>';
            return;
        }
        const dest = targetFeed || feed;
        const atBottom = (dest === feed && feedPinned) || dest.scrollHeight - dest.scrollTop - dest.clientHeight < 80;
        let incoming = false;
        rows.forEach(function (m) {
            if (fromPoll && !m.is_bot && Number(m.user_id) !== meId) incoming = true;
            if (!targetFeed && firstUnreadId && Number(m.id) === Number(firstUnreadId) && !document.querySelector('.slack-new')) {
                const div = document.createElement('div');
                div.className = 'slack-new';
                div.textContent = 'New messages';
                dest.appendChild(div);
            }
            messageCard(m, dest);
        });
        if (replace || atBottom) {
            dest.scrollTop = dest.scrollHeight;
            if (dest === feed) {
                feedPinned = true;
                // Images/files above finish loading after this and push the end further down: pin again.
                requestAnimationFrame(function () { if (feedPinned) feed.scrollTop = feed.scrollHeight; });
                setTimeout(function () { if (feedPinned) feed.scrollTop = feed.scrollHeight; }, 250);
                setTimeout(function () { if (feedPinned) feed.scrollTop = feed.scrollHeight; }, 900);
            }
        }
        if (incoming && !initialLoad) playTone();
    }

    function presenceState(src) {
        const online = !!(src && src.online);
        const status = (src && src.status) || 'active';
        if (online && status === 'away') return 'away';
        if (online && status === 'dnd') return 'dnd';
        return online ? 'online' : 'offline';
    }

    function dmMessageDot(ch) {
        if (!ch) return '';
        if ((ch.unread || 0) > 0) {
            return '<span class="slack-dot is-msg-unread" title="Unread messages"></span>';
        }
        if (ch.has_messages && !isClosedTaskChat(ch)) {
            return '<span class="slack-dot is-msg-read" title="Has messages"></span>';
        }
        return '';
    }

    function applyChannelFlags(data) {
        if (!data || !data.channel_id) return;
        const ch = channels.find(function (c) { return c.id === Number(data.channel_id); });
        if (!ch) return;
        if (typeof data.has_messages === 'boolean') ch.has_messages = data.has_messages;
        if (typeof data.visible_count === 'number') ch.visible_count = data.visible_count;
        if (typeof data.channel_unread === 'number') ch.unread = data.channel_unread;
        renderNav();
    }

    function presenceDotClass(base, src) {
        const state = presenceState(src);
        if (state === 'offline') return base + ' is-off';
        if (state === 'away') return base + ' is-away';
        if (state === 'dnd') return base + ' is-dnd';
        return base;
    }

    function presenceTitle(src) {
        const state = presenceState(src);
        if (state === 'offline') return 'Offline';
        if (state === 'away') return 'Away';
        if (state === 'dnd') return 'Do not disturb';
        return 'Online';
    }

    function setHead(ch, detail) {
        const name = ch ? ((ch.type === 'public' || ch.type === 'private') ? '#' + ch.name : ch.name) : 'Slack';
        document.getElementById('slackRoomName').textContent = name;
        const src = detail || ch || {};
        const archived = !!((src && src.archived) || (ch && ch.archived));
        let sub = 'Message';
        const rosterTypes = { group: 1, public: 1, private: 1, task: 1 };
        if (src.member_names && src.member_names.length && ch && rosterTypes[ch.type]) {
            sub = src.member_names.join(', ');
        } else if (src.last_seen_label && !(ch && rosterTypes[ch.type])) {
            sub = src.last_seen_label;
        } else if (ch && rosterTypes[ch.type]) {
            sub = (src.member_count || ch.member_count || 0) + ' members';
        } else if (src.last_seen_label) {
            sub = src.last_seen_label;
        } else if (ch && ch.type === 'bot') {
            sub = 'Create a task, or check overdue, DAR, and SI';
        }
        if (archived) sub = sub && sub !== 'Message' ? ('Archived · ' + sub) : 'Archived';
        document.getElementById('slackRoomSub').textContent = sub;
        composer.hidden = !ch || archived;
        const dot = document.getElementById('slackRoomDot');
        if (dot) {
            const isDm = !!(ch && ch.type === 'dm');
            dot.className = isDm ? presenceDotClass('slack-presence-dot', src) : 'slack-presence-dot is-hidden';
            dot.title = isDm ? presenceTitle(src) : '';
        }
        bodyEl.placeholder = ch ? 'Message ' + name : 'Message';
        const membersBtn = document.getElementById('slackMembersBtn');
        const delBtn = document.getElementById('slackDeleteRoomBtn');
        const canAdd = !!(src.can_manage_members || (ch && ch.can_manage_members));
        const canDel = !!(src.can_delete || (ch && ch.can_delete));
        const editBtn = document.getElementById('slackEditRoomBtn');
        if (editBtn) editBtn.hidden = archived || !(src.can_edit || (ch && ch.can_edit));
        if (membersBtn) {
            const listable = !!(ch && ch.type !== 'dm' && ch.type !== 'bot');
            membersBtn.hidden = !listable;
            const n = Number((src.member_count != null ? src.member_count : (ch && ch.member_count)) || 0);
            membersBtn.innerHTML = '<i class="ri-group-line"></i>' + (n > 0 ? '<span class="slack-tool-count">' + n + '</span>' : '');
            membersBtn.title = n > 0 ? 'People (' + n + ')' : 'People';
            membersBtn.setAttribute('aria-label', membersBtn.title);
        }
        if (delBtn) {
            delBtn.hidden = archived || !canDel;
            delBtn.title = (ch && ch.type === 'group') ? 'Delete group' : ((ch && (ch.type === 'dm' || ch.type === 'task')) ? 'Delete chat' : 'Delete channel');
            delBtn.setAttribute('aria-label', delBtn.title);
        }
        const closeTaskBtn = document.getElementById('slackCloseTaskBtn');
        if (closeTaskBtn) {
            const canClose = !!(ch && ch.type === 'task' && !archived && (src.can_close_task != null ? src.can_close_task : ch.can_close_task));
            closeTaskBtn.hidden = !canClose;
            closeTaskBtn.disabled = false;
        }
        const pinRoomBtn = document.getElementById('slackPinRoomBtn');
        if (pinRoomBtn) {
            const pinned = !!(ch && (src.pinned || ch.pinned));
            pinRoomBtn.hidden = !ch || archived;
            pinRoomBtn.innerHTML = '<i class="' + (pinned ? 'ri-pushpin-fill' : 'ri-pushpin-line') + '"></i>';
            pinRoomBtn.title = pinned ? 'Remove pin' : 'Pin';
            pinRoomBtn.setAttribute('aria-label', pinRoomBtn.title);
            pinRoomBtn.classList.toggle('is-pinned', pinned);
            const roomName = document.getElementById('slackRoomName');
            if (roomName) roomName.style.color = pinned ? '#d32f2f' : '';
        }
    }

    function clearReply() {
        replyTo = null;
        const bar = document.getElementById('slackReplyBar');
        bar.classList.remove('is-on');
        bar.innerHTML = '';
    }

    function setReply(m) {
        if (!m || !m.id || String(m.id).indexOf('c') === 0 || Number.isNaN(Number(m.id))) return; // unsent messages cannot be quoted
        let preview = String(m.body || '').replace(/\s+/g, ' ').trim();
        if (!preview && m.attachment_name) preview = m.attachment_is_image ? 'Photo' : m.attachment_name;
        replyTo = { id: m.id, name: m.name || '', body: m.body || '', kind: 'quote' };
        const bar = document.getElementById('slackReplyBar');
        bar.classList.add('is-on');
        bar.innerHTML = '<div class="slack-replybar"><div class="slack-replybar__q" id="slackReplyJump" title="Go to message"><strong>' +
            esc(Number(m.user_id) === meId ? 'You' : (m.name || '')) + '</strong><span>' + esc(preview.slice(0, 140)) +
            '</span></div><button type="button" id="slackReplyClear" aria-label="Cancel reply" title="Cancel reply">&times;</button></div>';
        document.getElementById('slackReplyJump').addEventListener('click', function () { jumpToMessage(Number(m.id)); });
        document.getElementById('slackReplyClear').addEventListener('click', clearReply);
        bodyEl.focus();
    }

    async function openThread(parentId) {
        const pane = document.getElementById('slackThread');
        pane.classList.add('is-open');
        document.getElementById('slackApp').classList.add('is-thread');
        if (isMobileChat()) history.pushState({ chat: 'thread', id: parentId }, '', location.href);
        const data = await api('/chat/channels/' + activeId + '/messages?parent_id=' + parentId);
        const tf = document.getElementById('slackThreadFeed');
        tf.innerHTML = '';
        appendMessages(data.messages || [], false, false, tf);
        replyTo = { id: parentId, name: 'thread', body: '', kind: 'thread' };
        document.getElementById('slackReplyBar').classList.add('is-on');
        document.getElementById('slackReplyBar').innerHTML = 'Replying in thread <button type="button" id="slackReplyClear">Cancel</button>';
        const clr = document.getElementById('slackReplyClear');
        if (clr) clr.addEventListener('click', clearReply);
    }

    function renderPins(rows) {
        const el = document.getElementById('slackPins');
        if (!rows || !rows.length) {
            el.classList.remove('is-on');
            el.innerHTML = '';
            return;
        }
        el.classList.add('is-on');
        el.innerHTML = '<strong>Pinned</strong> ' + rows.map(function (m) {
            return '<button type="button" data-pinjump="' + m.id + '">' + esc((m.body || m.attachment_name || 'Message').slice(0, 60)) + '</button>';
        }).join(' · ');
        el.querySelectorAll('[data-pinjump]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const node = document.getElementById('slack-msg-' + btn.getAttribute('data-pinjump'));
                if (node) node.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        });
    }

    async function openChannel(id, aroundId) {
        activeId = id;
        lastId = 0;
        oldestId = 0;
        const found = channelById(id);
        const ch = found || {};
        firstUnreadId = ch.unread > 0 ? (ch.first_unread_id || 0) : 0;
        composer.hidden = !found || !!ch.archived;
        renderNav();
        setHead(ch);
        const draft = localStorage.getItem(DRAFT_KEY + id);
        if (draft && !bodyEl.value) bodyEl.value = draft;
        const q = aroundId ? ('?around=' + aroundId) : '';
        const data = await api('/chat/channels/' + id + '/messages' + q);
        if (data.channel) {
            Object.assign(ch, data.channel);
            const idx = channels.findIndex(function (c) { return c.id === id; });
            if (idx >= 0) Object.assign(channels[idx], data.channel);
            const archivedIdx = archivedChannels.findIndex(function (c) { return c.id === id; });
            if (archivedIdx >= 0) Object.assign(archivedChannels[archivedIdx], data.channel);
            if (idx >= 0) {
                channels[idx].unread = 0;
                if ((data.messages || []).length) channels[idx].has_messages = true;
                else if (!aroundId) { channels[idx].has_messages = false; channels[idx].visible_count = 0; }
            }
            setHead(ch, data.channel);
            renderNav();
        }
        appendMessages(data.messages || [], true, false);
        applyReceipts(data.receipts || {});
        renderPins(data.pinned || []);
        showTyping(data.typing || []);
        document.getElementById('slackApp').classList.add('is-room');
        document.getElementById('slackApp').classList.remove('is-thread');
        history.pushState({ chat: 'room', id: id }, '', '/chat?channel=' + id + (aroundId ? '&message=' + aroundId : ''));
        knownInbox[id] = ch.last_id || lastId;
        broadcastChat({ type: 'open', channelId: id });
        if (aroundId) {
            const node = document.getElementById('slack-msg-' + aroundId);
            if (node) node.scrollIntoView({ block: 'center' });
        }
    }

    function noticeInbox(next) {
        if (initialLoad) {
            next.forEach(function (ch) { knownInbox[ch.id] = ch.last_id || 0; });
            return;
        }
        let ping = false;
        next.forEach(function (ch) {
            const prev = knownInbox[ch.id] || 0;
            if (ch.last_id > prev && ch.id !== activeId && ch.unread > 0) ping = true;
            knownInbox[ch.id] = ch.last_id || prev;
        });
        if (ping) playTone();
    }

    function showTyping(rows) {
        const el = document.getElementById('slackTyping');
        if (!el) return;
        if (!rows || !rows.length) { el.textContent = ''; return; }
        el.textContent = rows.map(function (r) { return r.name; }).join(', ') + (rows.length === 1 ? ' is' : ' are') + ' typing…';
    }

    function showAlerts(alerts) {
        if (!alerts || !alerts.length || typeof Notification === 'undefined') return;
        if (Notification.permission === 'default') Notification.requestPermission();
        if (Notification.permission !== 'granted') return;
        alerts.forEach(function (a) {
            if (Number(a.channel_id) === activeId && document.hasFocus()) return;
            try {
                const n = new Notification(a.title || 'Chat', { body: a.body || '', tag: 'chat-' + a.message_id });
                n.onclick = function () {
                    window.focus();
                    if (a.channel_id) openChannel(a.channel_id, a.message_id);
                };
            } catch (e) {}
        });
    }

    async function tick() {
        if (sending) return;
        if (!navigator.onLine) {
            setConn('off', 'Offline');
            return;
        }
        tickN += 1;
        if (syncAbort) syncAbort.abort();
        syncAbort = new AbortController();
        try {
            const inbox = (tickN % 4 === 0) ? '&inbox=1' : '';
            const data = await api('/chat/sync?channel=' + (activeId || 0) + '&after=' + lastId + inbox, { signal: syncAbort.signal });
            if (connState !== 'online') {
                setConn('online', 'Connected');
                fetch('/chat/health-event', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ type: 'reconnect', channel_id: activeId || null })
                });
                flushOutbox();
            }
            if (data.channels) {
                noticeInbox(data.channels);
                const prevById = {};
                channels.forEach(function (c) { prevById[c.id] = c; });
                channels = data.channels.map(function (c) {
                    const prev = prevById[c.id];
                    if (prev) {
                        if ((!c.member_ids || !c.member_ids.length) && prev.member_ids) c.member_ids = prev.member_ids;
                        if ((!c.member_names || !c.member_names.length) && prev.member_names) c.member_names = prev.member_names;
                    }
                    return c;
                });
                renderNav();
                const ch = channels.find(function (c) { return c.id === activeId; });
                if (ch) setHead(ch, data.channel || ch);
            }
            if (data.messages && data.messages.length) appendMessages(data.messages, false, true);
            applyReceipts(data.receipts || {});
            if (typeof data.unread === 'number') updateTopbar(data.unread);
            showTyping(data.typing || []);
            showAlerts(data.alerts || []);
        } catch (e) {
            if (e && e.name === 'AbortError') return;
            setConn('wait', 'Reconnecting...');
        }
        initialLoad = false;
    }

    function appendOptimistic(tempId, text, failed, quote) {
        const empty = feed.querySelector('.slack-empty');
        if (empty) empty.remove();
        const now = new Date();
        const label = now.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
        appendMessages([{
            id: tempId,
            client_id: tempId,
            user_id: meId,
            is_bot: false,
            name: meName,
            avatar: meAvatar,
            body: text,
            html: esc(text).replace(/\n/g, '<br>'),
            created_label: label,
            seen_label: failed ? 'Failed · Retry' : 'Sending…',
            seen: false,
            pending: !failed,
            failed: !!failed,
            reply_to: quote || null
        }], false, false);
        const el = document.getElementById('slack-msg-' + tempId);
        if (el && failed) {
            const seen = el.querySelector('.slack-msg__seen');
            if (seen) {
                seen.innerHTML = 'Failed <button type="button" data-retry="' + tempId + '">Retry</button>';
                bindMessageActions(el, { id: tempId, client_id: tempId, body: text, user_id: meId });
            }
        }
    }

    function setUploadProgress(pct) {
        const bar = document.getElementById('slackProgress');
        const fill = bar ? bar.querySelector('span') : null;
        if (!bar || !fill) return;
        if (pct == null) {
            bar.classList.remove('is-on');
            fill.style.width = '0%';
            return;
        }
        bar.classList.add('is-on');
        fill.style.width = Math.max(0, Math.min(100, pct)) + '%';
    }

    function postMessage(channelId, text, file, cid, parentId, replyToId) {
        const fd = new FormData();
        fd.append('body', text);
        fd.append('client_id', cid);
        if (parentId) fd.append('parent_id', parentId);
        if (replyToId) fd.append('reply_to_id', replyToId);
        if (file) fd.append('file', file);
        return new Promise(function (resolve, reject) {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', '/chat/channels/' + channelId + '/messages');
            xhr.setRequestHeader('X-CSRF-TOKEN', csrf);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            if (file && xhr.upload) {
                xhr.upload.onprogress = function (e) {
                    if (e.lengthComputable) setUploadProgress(Math.round((e.loaded / e.total) * 100));
                };
            }
            xhr.onload = function () {
                setUploadProgress(null);
                let data = {};
                try { data = JSON.parse(xhr.responseText || '{}'); } catch (err) {}
                if (xhr.status >= 200 && xhr.status < 300) resolve(data);
                else reject(new Error(data.message || 'Request failed'));
            };
            xhr.onerror = function () {
                setUploadProgress(null);
                reject(new Error('Network error'));
            };
            xhr.send(fd);
        });
    }

    function markFailed(cid, text, channelId, file, parentId, replyToId) {
        const box = readOutbox();
        if (!box.find(function (r) { return r.client_id === cid; })) {
            box.push({ client_id: cid, channel_id: channelId, body: text, parent_id: parentId || null, reply_to_id: replyToId || null, created_at: Date.now(), has_file: !!file });
            writeOutbox(box);
        }
        if (file) pendingFiles[cid] = file;
        const pending = document.getElementById('slack-msg-' + cid);
        if (pending) {
            pending.classList.remove('is-pending');
            pending.classList.add('is-failed');
            const seen = pending.querySelector('.slack-msg__seen');
            if (seen) {
                seen.innerHTML = 'Failed <button type="button" data-retry="' + cid + '">Retry</button>';
                seen.querySelector('[data-retry]').addEventListener('click', function () { retryClient(cid); });
            }
        }
        fetch('/chat/health-event', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ type: 'failed_delivery', channel_id: channelId })
        });
    }

    async function retryClient(cid) {
        const row = readOutbox().find(function (r) { return r.client_id === cid; }) || { client_id: cid, channel_id: activeId, body: '' };
        const el = document.getElementById('slack-msg-' + cid);
        const text = row.body || (el && el.querySelector('.slack-msg__body') ? el.querySelector('.slack-msg__body').textContent : '');
        try {
            const data = await postMessage(row.channel_id || activeId, text, pendingFiles[cid] || null, cid, row.parent_id, row.reply_to_id);
            writeOutbox(readOutbox().filter(function (r) { return r.client_id !== cid; }));
            if (el) el.remove();
            appendMessages(data.messages || [], false, false);
        } catch (e) {
            markFailed(cid, text, row.channel_id || activeId, pendingFiles[cid], row.parent_id, row.reply_to_id);
        }
    }

    async function flushOutbox() {
        const rows = readOutbox();
        for (let i = 0; i < rows.length; i++) {
            await retryClient(rows[i].client_id);
        }
    }

    composer.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (!activeId || sending) return;
        const text = bodyEl.value;
        const file = fileEl.files[0] || null;
        if (!text.trim() && !file) return;
        if (syncAbort) syncAbort.abort();
        const cid = clientId();
        const isThreadReply = !!(replyTo && replyTo.kind === 'thread');
        const parentId = isThreadReply ? replyTo.id : null;
        const replyToId = (replyTo && !isThreadReply) ? replyTo.id : null;
        let quotePreview = null;
        if (replyToId) {
            const q = document.querySelector('#slackReplyBar .slack-replybar__q');
            quotePreview = q ? { id: replyToId, name: q.querySelector('strong').textContent, preview: q.querySelector('span').textContent } : null;
            clearReply();
        }
        appendOptimistic(cid, text, false, quotePreview);
        bodyEl.value = '';
        localStorage.removeItem(DRAFT_KEY + activeId);
        clearComposerFile();
        sending = true;
        if (!navigator.onLine) {
            markFailed(cid, text, activeId, file, parentId, replyToId);
            sending = false;
            return;
        }
        try {
            const data = await postMessage(activeId, text, file, cid, parentId, replyToId);
            const pending = document.getElementById('slack-msg-' + cid);
            if (pending) pending.remove();
            appendMessages(data.messages || [], false, false);
            writeOutbox(readOutbox().filter(function (r) { return r.client_id !== cid; }));
            const sentChannel = channels.find(function (c) { return c.id === activeId; });
            if (sentChannel) {
                sentChannel.has_messages = true;
                sentChannel.visible_count = (sentChannel.visible_count || 0) + ((data.messages || []).length || 1);
                renderNav();
            }
            broadcastChat({ type: 'messages', channelId: activeId, messages: data.messages || [] });
        } catch (err) {
            markFailed(cid, text, activeId, file, parentId, replyToId);
        } finally {
            sending = false;
        }
    });

    const pastePreview = document.getElementById('slackPastePreview');
    let pastePreviewUrl = '';
    let settingComposerFile = false;

    function clearComposerFile() {
        fileEl.value = '';
        fileNameEl.textContent = '';
        if (pastePreviewUrl) {
            URL.revokeObjectURL(pastePreviewUrl);
            pastePreviewUrl = '';
        }
        if (pastePreview) {
            pastePreview.hidden = true;
            pastePreview.innerHTML = '';
        }
    }

    function renderComposerFile(file) {
        fileNameEl.textContent = file ? (file.name || 'Snippet') : '';
        if (pastePreviewUrl) {
            URL.revokeObjectURL(pastePreviewUrl);
            pastePreviewUrl = '';
        }
        if (!pastePreview) return;
        if (!file || !file.type || file.type.indexOf('image/') !== 0) {
            pastePreview.hidden = true;
            pastePreview.innerHTML = '';
            return;
        }
        pastePreviewUrl = URL.createObjectURL(file);
        pastePreview.hidden = false;
        pastePreview.innerHTML = '<img alt="Pasted snippet"><button type="button">Remove</button>';
        pastePreview.querySelector('img').src = pastePreviewUrl;
        pastePreview.querySelector('button').addEventListener('click', function () {
            clearComposerFile();
            bodyEl.focus();
        });
    }

    function setComposerFile(file) {
        settingComposerFile = true;
        try {
            if (!file) {
                fileEl.value = '';
            } else {
                const dt = new DataTransfer();
                dt.items.add(file);
                fileEl.files = dt.files;
            }
            renderComposerFile(file || null);
        } finally {
            settingComposerFile = false;
        }
    }

    function snippetExt(type) {
        const map = { 'image/jpeg': 'jpg', 'image/jpg': 'jpg', 'image/png': 'png', 'image/gif': 'gif', 'image/webp': 'webp' };
        return map[(type || '').toLowerCase()] || '';
    }

    function blobToPngFile(blob) {
        return new Promise(function (resolve, reject) {
            const url = URL.createObjectURL(blob);
            const img = new Image();
            img.onload = function () {
                const canvas = document.createElement('canvas');
                canvas.width = img.naturalWidth || img.width;
                canvas.height = img.naturalHeight || img.height;
                canvas.getContext('2d').drawImage(img, 0, 0);
                URL.revokeObjectURL(url);
                canvas.toBlob(function (png) {
                    if (!png) {
                        reject(new Error('empty'));
                        return;
                    }
                    resolve(new File([png], 'snippet-' + Date.now() + '.png', { type: 'image/png' }));
                }, 'image/png');
            };
            img.onerror = function () {
                URL.revokeObjectURL(url);
                reject(new Error('bad image'));
            };
            img.src = url;
        });
    }

    function normalizeSnippet(blob) {
        const type = (blob.type || '').toLowerCase();
        const ext = snippetExt(type);
        if (ext) {
            const mime = type === 'image/jpg' ? 'image/jpeg' : type;
            const named = blob.name && new RegExp('\\.' + ext + '$', 'i').test(blob.name);
            return Promise.resolve(new File([blob], named ? blob.name : ('snippet-' + Date.now() + '.' + ext), { type: mime }));
        }
        return blobToPngFile(blob);
    }

    function fileFromDataUrl(dataUrl) {
        const match = String(dataUrl || '').match(/^data:(image\/[a-z0-9.+-]+);base64,(.+)$/i);
        if (!match) return null;
        try {
            const binary = atob(match[2]);
            const bytes = new Uint8Array(binary.length);
            for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
            return new Blob([bytes], { type: match[1].toLowerCase() });
        } catch (err) {
            return null;
        }
    }

    function fileFromClipboard(clipboardData) {
        if (!clipboardData) return null;
        const items = clipboardData.items ? Array.prototype.slice.call(clipboardData.items) : [];
        for (let i = 0; i < items.length; i++) {
            const item = items[i];
            if (item.kind === 'file' && /^image\//i.test(item.type || '')) {
                const blob = item.getAsFile();
                if (blob && blob.size) return blob;
            }
        }
        const files = clipboardData.files ? Array.prototype.slice.call(clipboardData.files) : [];
        for (let i = 0; i < files.length; i++) {
            if (/^image\//i.test(files[i].type || '') && files[i].size) return files[i];
        }
        let html = '';
        try { html = clipboardData.getData('text/html') || ''; } catch (err) { html = ''; }
        const src = html.match(/<img[^>]+src=["'](data:image\/[a-z0-9.+-]+;base64,[^"']+)["']/i);
        return src ? fileFromDataUrl(src[1]) : null;
    }

    function readClipboardImage() {
        if (!navigator.clipboard || !navigator.clipboard.read) return Promise.resolve(null);
        return navigator.clipboard.read().then(function (items) {
            const jobs = [];
            items.forEach(function (item) {
                const type = (item.types || []).find(function (t) { return t.indexOf('image/') === 0; });
                if (type) jobs.push(item.getType(type));
            });
            return jobs.length ? jobs[0] : null;
        }).catch(function () { return null; });
    }

    function attachSnippet(blob) {
        if (!blob) return;
        normalizeSnippet(blob).then(function (file) {
            setComposerFile(file);
            bodyEl.focus();
        }).catch(function () {});
    }

    function pasteTargetIsComposer(target) {
        if (!target || !target.closest) return false;
        if (target === bodyEl) return true;
        if (target.closest('input, textarea, select, [contenteditable="true"]')) return false;
        return !!target.closest('.slack-main');
    }

    document.addEventListener('paste', function (e) {
        if (composer.hidden || !activeId) return;
        if (!pasteTargetIsComposer(e.target)) return;
        const blob = fileFromClipboard(e.clipboardData);
        if (blob) {
            e.preventDefault();
            attachSnippet(blob);
            return;
        }
        const snippetShortcut = (e.ctrlKey || e.metaKey) && e.shiftKey;
        if (!snippetShortcut) return;
        readClipboardImage().then(function (img) {
            if (img) attachSnippet(img);
        });
    });

    bodyEl.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            composer.requestSubmit();
            return;
        }
        if (!(e.ctrlKey || e.metaKey) || !e.shiftKey || (e.key !== 'v' && e.key !== 'V')) return;
        window.setTimeout(function () {
            if (fileEl.files && fileEl.files[0]) return;
            readClipboardImage().then(function (img) {
                if (img) attachSnippet(img);
            });
        }, 0);
    });
    document.getElementById('slackAttachBtn').addEventListener('click', function () { fileEl.click(); });
    // Large hover tooltips (native title tooltips cannot be resized, so render our own at 2x size).
    (function () {
        const tip = document.createElement('div');
        tip.className = 'slack-tip';
        document.body.appendChild(tip);
        let cur = null;
        let timer = null;

        function hideTip() {
            clearTimeout(timer);
            tip.classList.remove('is-on');
            if (cur && cur.dataset.tip && !cur.hasAttribute('title')) cur.setAttribute('title', cur.dataset.tip);
            if (cur) delete cur.dataset.tip;
            cur = null;
        }

        function showTip(el) {
            tip.textContent = el.dataset.tip;
            tip.classList.add('is-on');
            const r = el.getBoundingClientRect();
            const w = tip.offsetWidth;
            const h = tip.offsetHeight;
            let left = r.left + r.width / 2 - w / 2;
            left = Math.max(6, Math.min(left, window.innerWidth - w - 6));
            let top = r.bottom + 8;
            if (top + h > window.innerHeight - 6) top = Math.max(6, r.top - h - 8);
            tip.style.left = left + 'px';
            tip.style.top = top + 'px';
        }

        document.addEventListener('mouseover', function (e) {
            const el = e.target.closest ? e.target.closest('[title]') : null;
            if (!el || el === cur || !el.getAttribute('title')) return;
            hideTip();
            cur = el;
            el.dataset.tip = el.getAttribute('title');
            el.removeAttribute('title'); // suppress the small native tooltip
            timer = setTimeout(function () { if (cur === el) showTip(el); }, 250);
        });
        document.addEventListener('mouseout', function (e) {
            if (cur && !cur.contains(e.relatedTarget)) hideTip();
        });
        setInterval(function () { if (cur && !document.body.contains(cur)) { cur = null; tip.classList.remove('is-on'); } }, 400);
        ['mousedown', 'scroll', 'keydown'].forEach(function (ev) {
            document.addEventListener(ev, hideTip, true);
        });
    })();
    document.getElementById('slackQuickReplies').addEventListener('click', function (e) {
        const btn = e.target.closest('.slack-quick__btn');
        if (!btn) return;
        const text = btn.getAttribute('data-reply') || '';
        const cur = bodyEl.value;
        bodyEl.value = cur.trim() === '' ? text : cur.replace(/\s+$/, '') + ' ' + text;
        bodyEl.focus();
        bodyEl.setSelectionRange(bodyEl.value.length, bodyEl.value.length);
        bodyEl.dispatchEvent(new Event('input', { bubbles: true }));
    });
    const cameraEl = document.getElementById('slackCamera');
    document.getElementById('slackCameraBtn').addEventListener('click', function () { cameraEl.click(); });
    function takeFile(input) {
        if (!input.files[0]) return;
        setComposerFile(input.files[0]);
    }
    fileEl.addEventListener('change', function () {
        if (settingComposerFile) return;
        renderComposerFile(fileEl.files[0] || null);
    });
    cameraEl.addEventListener('change', function () { takeFile(cameraEl); });

    function renderPeople(q) {
        const query = String(q || '').toLowerCase().trim();
        const rows = directory.filter(function (u) {
            if (!query) return false;
            return (u.name || '').toLowerCase().indexOf(query) >= 0 || (u.email || '').toLowerCase().indexOf(query) >= 0;
        }).slice(0, 12);
        peopleList.innerHTML = rows.map(function (u) {
            return '<button type="button" data-user="' + u.id + '"><img src="' + esc(u.avatar || '') + '" alt=""><span class="' + presenceDotClass('slack-dot', u) + '" title="' + esc(presenceTitle(u)) + '"></span><span>' + esc(u.name) + (u.online ? ' · Active' : ' · Offline') + '</span></button>';
        }).join('');
        peopleList.classList.toggle('is-open', rows.length > 0);
        peopleList.querySelectorAll('button').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                const data = await api('/chat/dms', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ user_id: Number(btn.dataset.user) })
                });
                searchEl.value = '';
                peopleList.classList.remove('is-open');
                const inbox = await api('/chat/inbox');
                channels = inbox.channels || channels;
                if (inbox.directory) directory = inbox.directory;
                renderNav();
                openChannel(data.channel_id);
            });
        });
    }
    searchEl.addEventListener('input', function () { renderPeople(searchEl.value); });
    document.getElementById('slackNewDmBtn').addEventListener('click', function () {
        searchEl.focus();
        searchEl.placeholder = 'Type a name to message';
    });
    document.addEventListener('click', function (e) {
        if (!e.target.closest('.slack-nav__search')) peopleList.classList.remove('is-open');
    });

    function fillDirectorySelect(sel) {
        if (!sel) return;
        sel.innerHTML = directory.map(function (u) {
            return '<option value="' + u.id + '">' + esc(u.name) + (u.online ? ' (Active now)' : '') + '</option>';
        }).join('');
    }
    function peopleByDepartment(query) {
        const q = String(query || '').toLowerCase().trim();
        const groups = {};
        directory.forEach(function (u) {
            const hay = ((u.name || '') + ' ' + (u.email || '') + ' ' + (u.department || '')).toLowerCase();
            if (q && hay.indexOf(q) < 0) return;
            const dept = u.department || 'Other';
            if (!groups[dept]) groups[dept] = [];
            groups[dept].push(u);
        });
        return Object.keys(groups).sort(function (a, b) { return a.localeCompare(b); }).map(function (dept) {
            return { department: dept, people: groups[dept] };
        });
    }
    function selectedPeopleIds() {
        return Array.from(document.querySelectorAll('#slackPeopleGrid input[type="checkbox"]:checked:not(:disabled)')).map(function (el) {
            return Number(el.value);
        }).filter(function (id) { return id > 0; });
    }
    function paintPeopleGrid(existingIds) {
        const grid = document.getElementById('slackPeopleGrid');
        const countEl = document.getElementById('slackPeopleCount');
        if (!grid) return;
        const existing = {};
        (existingIds || []).forEach(function (id) { existing[Number(id)] = true; });
        const cols = peopleByDepartment(document.getElementById('slackPeopleSearch').value);
        if (!cols.length) {
            grid.innerHTML = '<div class="slack-people-empty">No people match that search.</div>';
            if (countEl) countEl.textContent = '';
            return;
        }
        grid.innerHTML = cols.map(function (col) {
            const rows = col.people.map(function (u) {
                const inGroup = !!existing[u.id];
                return '<label class="' + (inGroup ? 'is-in' : '') + '">' +
                    '<input type="checkbox" value="' + u.id + '"' + (inGroup ? ' checked disabled' : '') + '>' +
                    '<span>' + esc(u.name) + (u.online ? ' · Active' : '') + '</span></label>';
            }).join('');
            return '<div class="slack-people-col"><h6>' + esc(col.department) + '</h6>' + rows + '</div>';
        }).join('');
        if (countEl) {
            const ready = selectedPeopleIds().length;
            countEl.textContent = ready ? (ready + ' selected') : (Object.keys(existing).length ? Object.keys(existing).length + ' already in this group' : '');
        }
        grid.querySelectorAll('input[type="checkbox"]').forEach(function (box) {
            box.addEventListener('change', function () { paintPeopleCount(existing); });
        });
    }
    function paintPeopleCount(existing) {
        const countEl = document.getElementById('slackPeopleCount');
        if (!countEl) return;
        const ready = selectedPeopleIds().length;
        const already = Object.keys(existing || {}).length;
        countEl.textContent = ready
            ? (ready + ' selected')
            : (already ? already + ' already in this group' : '');
    }
    function openPeopleModal(mode, existingIds) {
        document.getElementById('slackPeopleMode').value = mode;
        document.getElementById('slackPeopleTitle').textContent = mode === 'add' ? 'Add people' : 'New group';
        document.getElementById('slackPeopleSubmit').textContent = mode === 'add' ? 'Add people' : 'Create';
        document.getElementById('slackPeopleNameWrap').hidden = mode === 'add';
        document.getElementById('slackPeopleSearch').value = '';
        if (mode !== 'add') document.getElementById('slackPeopleName').value = '';
        paintPeopleGrid(existingIds || []);
        window.bootstrap && window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackGroupModal')).show();
    }
    document.getElementById('slackPeopleSearch').addEventListener('input', function () {
        const mode = document.getElementById('slackPeopleMode').value;
        const ch = channels.find(function (c) { return c.id === activeId; }) || {};
        paintPeopleGrid(mode === 'add' ? (ch.member_ids || []) : []);
    });
    document.getElementById('slackNewGroupBtn').addEventListener('click', function () {
        openPeopleModal('create', []);
    });
    function openAddPeople() {
        const ch = channels.find(function (c) { return c.id === activeId; }) || {};
        openPeopleModal('add', ch.member_ids || []);
    }
    const canManageAll = @json((bool) $canManageChannels);
    function activeChannel() {
        return channels.find(function (c) { return c.id === activeId; }) || null;
    }
    function applyMemberResponse(ch, res) {
        if (res.member_ids) ch.member_ids = res.member_ids;
        if (res.member_names) ch.member_names = res.member_names;
        if (typeof res.member_count === 'number') ch.member_count = res.member_count;
        if (res.admin_ids) ch.admin_ids = res.admin_ids;
        renderMembers();
        setHead(ch, ch);
        if (res.messages && res.messages.length) appendMessages(res.messages, false, false);
    }
    function showMembersErr(text) {
        const err = document.getElementById('slackMembersErr');
        err.textContent = text || '';
        err.hidden = !text;
    }
    function renderMembers() {
        const ch = activeChannel();
        const list = document.getElementById('slackMembersList');
        const countEl = document.getElementById('slackMembersCount');
        if (!ch || !list) return;
        const canManage = !!ch.can_manage_members;
        document.getElementById('slackMembersAddBtn').hidden = !canManage || !!ch.archived;
        const q = document.getElementById('slackMembersSearch').value.toLowerCase().trim();
        const byId = {};
        directory.forEach(function (u) { byId[Number(u.id)] = u; });
        const adminIds = (ch.admin_ids || []).map(Number);
        const creatorId = Number(ch.created_by || 0);
        const ids = (ch.member_ids || []).map(Number);
        const rows = ids.map(function (id) {
            return byId[id] || { id: id, name: 'User #' + id, department: '' };
        }).filter(function (u) {
            return !q || ((u.name || '') + ' ' + (u.email || '') + ' ' + (u.department || '')).toLowerCase().indexOf(q) >= 0;
        }).sort(function (a, b) {
            const aa = adminIds.indexOf(Number(a.id)) >= 0 ? 0 : 1;
            const bb = adminIds.indexOf(Number(b.id)) >= 0 ? 0 : 1;
            if (aa !== bb) return aa - bb;
            return String(a.name || '').localeCompare(String(b.name || ''));
        });
        countEl.textContent = ids.length + ' member' + (ids.length === 1 ? '' : 's');
        if (!rows.length) {
            list.innerHTML = '<div class="text-muted small py-2">No members match.</div>';
            return;
        }
        list.innerHTML = rows.map(function (u) {
            const id = Number(u.id);
            const isCreator = id === creatorId;
            const isAdmin = adminIds.indexOf(id) >= 0;
            const isMe = id === Number(meId);
            let actions = '';
            if (canManage && !ch.archived) {
                if (!isCreator) {
                    actions += '<button type="button" class="btn btn-sm btn-outline-secondary me-1" data-admin-member="' + id + '" data-admin-set="' + (isAdmin ? '0' : '1') + '">' + (isAdmin ? 'Remove admin' : 'Make admin') + '</button>';
                }
                if (!isCreator && (!isMe || canManageAll)) {
                    actions += '<button type="button" class="btn btn-sm btn-outline-danger" data-remove-member="' + id + '">Remove</button>';
                }
            }
            return '<div class="d-flex align-items-center justify-content-between border-bottom py-2 gap-2">' +
                '<div class="min-w-0"><div class="fw-semibold">' + esc(u.name || '') + (isMe ? ' (you)' : '') +
                (isAdmin ? ' <span class="badge bg-success-subtle text-success border border-success-subtle">' + (isCreator ? 'Creator · Admin' : 'Group admin') + '</span>' : '') + '</div>' +
                (u.department ? '<div class="small text-muted">' + esc(u.department) + '</div>' : '') + '</div>' +
                '<div class="text-nowrap">' + actions + '</div></div>';
        }).join('');
    }
    document.getElementById('slackMembersBtn').addEventListener('click', function () {
        const ch = activeChannel();
        if (!ch) return;
        document.getElementById('slackMembersTitle').textContent = (ch.name || 'Group') + ' · members';
        document.getElementById('slackMembersSearch').value = '';
        showMembersErr('');
        renderMembers();
        window.bootstrap && window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackMembersModal')).show();
    });
    document.getElementById('slackMembersAddBtn').addEventListener('click', function () {
        const modalEl = document.getElementById('slackMembersModal');
        const inst = window.bootstrap && window.bootstrap.Modal.getOrCreateInstance(modalEl);
        if (inst) {
            modalEl.addEventListener('hidden.bs.modal', function once() {
                modalEl.removeEventListener('hidden.bs.modal', once);
                openAddPeople();
            });
            inst.hide();
        } else {
            openAddPeople();
        }
    });
    document.getElementById('slackMembersSearch').addEventListener('input', renderMembers);
    document.getElementById('slackMembersList').addEventListener('click', async function (e) {
        const ch = activeChannel();
        if (!ch) return;
        const headers = { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' };
        const nameOf = function (uid) { return (directory.find(function (u) { return Number(u.id) === uid; }) || {}).name || 'this person'; };

        const adminBtn = e.target.closest('[data-admin-member]');
        if (adminBtn) {
            const uid = Number(adminBtn.getAttribute('data-admin-member'));
            const makeAdmin = adminBtn.getAttribute('data-admin-set') === '1';
            showMembersErr('');
            adminBtn.disabled = true;
            try {
                const res = await api('/chat/channels/' + ch.id + '/admins', {
                    method: 'POST', headers: headers, body: JSON.stringify({ user_id: uid, admin: makeAdmin })
                });
                applyMemberResponse(ch, res);
            } catch (ex) {
                adminBtn.disabled = false;
                showMembersErr(ex.message || 'Could not change admin.');
            }
            return;
        }

        const btn = e.target.closest('[data-remove-member]');
        if (!btn) return;
        const uid = Number(btn.getAttribute('data-remove-member'));
        if (!confirm('Remove ' + nameOf(uid) + ' from ' + (ch.name || 'this chat') + '?')) return;
        showMembersErr('');
        btn.disabled = true;
        let res;
        try {
            res = await api('/chat/channels/' + ch.id + '/members', {
                method: 'POST', headers: headers, body: JSON.stringify({ remove: [uid] })
            });
        } catch (ex) {
            btn.disabled = false;
            showMembersErr(ex.message || 'Could not remove this person.');
            return;
        }
        if (!res || (res.removed_ids || []).indexOf(uid) < 0) {
            btn.disabled = false;
            showMembersErr('This person could not be removed.');
            return;
        }
        applyMemberResponse(ch, res);
    });
    function openEditChannel(id) {
        const ch = channels.find(function (c) { return c.id === id; });
        if (!ch) return;
        document.getElementById('slackEditChannelId').value = String(ch.id);
        document.getElementById('slackEditChannelName').value = ch.name || '';
        document.getElementById('slackEditChannelTopic').value = ch.topic || '';
        const err = document.getElementById('slackEditChannelErr');
        err.hidden = true;
        window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackEditChannelModal')).show();
    }
    document.getElementById('slackEditRoomBtn').addEventListener('click', function () {
        if (activeId) openEditChannel(activeId);
    });
    document.getElementById('slackEditChannelForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        const id = Number(document.getElementById('slackEditChannelId').value || 0);
        const err = document.getElementById('slackEditChannelErr');
        err.hidden = true;
        try {
            const data = await api('/chat/channels/' + id + '/update', { method: 'POST', body: new FormData(e.target) });
            const ch = channels.find(function (c) { return c.id === id; });
            if (ch && data.channel) {
                ch.name = data.channel.name;
                ch.topic = data.channel.topic;
                ch.can_edit = data.channel.can_edit;
            }
            window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackEditChannelModal')).hide();
            renderNav();
            if (ch && activeId === id) setHead(ch, data.channel || ch);
        } catch (ex) {
            err.textContent = ex.message || 'Could not save.';
            err.hidden = false;
        }
    });
    document.getElementById('slackCloseTaskBtn').addEventListener('click', async function () {
        const btn = this;
        const ch = channels.find(function (c) { return c.id === activeId; });
        if (!ch || ch.type !== 'task') return;
        if (!confirm('Is this chat completed? This will mark the task as Done.')) return;
        btn.disabled = true;
        try {
            const data = await api('/chat/channels/' + ch.id + '/close-task', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: '{}'
            });
            ch.can_close_task = false;
            ch.task_status = data.task_status || 'Done';
            setHead(ch, Object.assign({}, ch, { can_close_task: false }));
            renderNav();
            if (typeof tick === 'function') { try { tick(); } catch (e) {} } // pulls in the "task closed" notice
        } catch (err) {
            btn.disabled = false;
            alert(err.message || 'Could not close the task.');
        }
    });
    document.getElementById('slackDeleteRoomBtn').addEventListener('click', async function () {
        const ch = channels.find(function (c) { return c.id === activeId; });
        if (!ch) return;
        const kind = ch.type === 'group' ? 'group' : (ch.type === 'dm' || ch.type === 'task' ? 'chat' : 'channel');
        if (!confirm('Delete this ' + kind + '? It will disappear for everyone.')) return;
        try {
            await api('/chat/channels/' + ch.id + '/delete', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: '{}'
            });
        } catch (err) {
            alert(err.message || ('Could not delete this ' + kind + '.'));
            return;
        }
        const inbox = await api('/chat/inbox');
        channels = inbox.channels || [];
        if (inbox.directory) directory = inbox.directory;
        if (showArchived) {
            try { await loadArchived(); } catch (e) {}
        }
        renderNav();
        const next = channels.find(function (c) { return c.type === 'bot'; }) || channels[0];
        if (next) openChannel(next.id);
        else {
            activeId = 0;
            feed.innerHTML = '<div class="slack-empty">Select a conversation to start messaging.</div>';
            setHead(null);
            composer.hidden = true;
        }
    });
    document.getElementById('slackGroupForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        const mode = document.getElementById('slackPeopleMode').value;
        const ids = selectedPeopleIds();
        if (ids.length < 1) {
            alert(mode === 'add' ? 'Select at least one person to add.' : 'Select at least one teammate.');
            return;
        }
        if (mode === 'add') {
            let added;
            try {
                added = await api('/chat/channels/' + activeId + '/members', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ add: ids })
                });
            } catch (err) {
                alert(err.message || 'Could not add people.');
                return;
            }
            const ch = channels.find(function (c) { return c.id === activeId; });
            if (ch && added) {
                if (added.member_ids) ch.member_ids = added.member_ids;
                if (added.member_names) ch.member_names = added.member_names;
                if (typeof added.member_count === 'number') ch.member_count = added.member_count;
                setHead(ch, ch);
            }
            window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackGroupModal')).hide();
            if (added && added.messages && added.messages.length) {
                appendMessages(added.messages, false, false);
            } else {
                alert('Those people are already in this channel.');
            }
            openChannel(activeId);
            return;
        }
        const fd = new FormData();
        const name = document.getElementById('slackPeopleName').value;
        if (name) fd.append('name', name);
        ids.forEach(function (id) { fd.append('member_ids[]', String(id)); });
        const data = await api('/chat/groups', { method: 'POST', body: fd });
        window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackGroupModal')).hide();
        e.target.reset();
        const inbox = await api('/chat/inbox');
        channels = inbox.channels || channels;
        if (inbox.directory) directory = inbox.directory;
        renderNav();
        openChannel(data.channel_id);
    });

    const newCh = document.getElementById('slackNewChannelBtn');
    if (newCh) {
        newCh.addEventListener('click', function () {
            window.bootstrap && window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackChannelModal')).show();
        });
        document.getElementById('slackChannelForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            const data = await api('/chat/channels', { method: 'POST', body: new FormData(e.target) });
            window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackChannelModal')).hide();
            e.target.reset();
            const inbox = await api('/chat/inbox');
            channels = inbox.channels || channels;
            renderNav();
            openChannel(data.channel_id);
        });
    }

    function hideArchivedMessage(id) {
        document.querySelectorAll('#slack-msg-' + id).forEach(function (el) { el.remove(); });
        const pinBtn = document.querySelector('#slackPins [data-pinjump="' + id + '"]');
        if (pinBtn) pinBtn.remove();
        const pins = document.getElementById('slackPins');
        if (pins && !pins.querySelector('[data-pinjump]')) {
            pins.classList.remove('is-on');
            pins.innerHTML = '';
        }
        if (feed && !feed.querySelector('.slack-msg') && !feed.querySelector('.slack-empty')) {
            feed.innerHTML = '<div class="slack-empty">This is the start of the conversation.</div>';
        }
    }
    function openAckDelete(id) {
        document.getElementById('slackAckDeleteMessageId').value = id;
        window.bootstrap && window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackAckDeleteModal')).show();
    }
    document.getElementById('slackAckDeleteTrash').addEventListener('click', async function () {
        const mid = document.getElementById('slackAckDeleteMessageId').value;
        if (!mid) return;
        const data = await api('/chat/messages/' + mid + '/archive', { method: 'POST' });
        window.bootstrap && window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackAckDeleteModal')).hide();
        hideArchivedMessage(mid);
        applyChannelFlags(data);
    });
    document.getElementById('slackAckRecycle').addEventListener('click', function () {
        const ack = document.getElementById('slackAckDeleteModal');
        if (!window.bootstrap) {
            openRecycleBin();
            return;
        }
        ack.addEventListener('hidden.bs.modal', function () { openRecycleBin(); }, { once: true });
        window.bootstrap.Modal.getOrCreateInstance(ack).hide();
    });

    async function openRecycleBin() {
        const list = document.getElementById('slackRecycleList');
        const modal = document.getElementById('slackRecycleModal');
        if (!list || !modal) return;
        list.innerHTML = '<div class="text-muted">Loading…</div>';
        window.bootstrap && window.bootstrap.Modal.getOrCreateInstance(modal).show();
        let data;
        try {
            data = await api('/chat/archived-messages');
        } catch (err) {
            list.innerHTML = '<div class="text-danger">' + esc(err.message || 'Could not load archived messages.') + '</div>';
            return;
        }
        const rows = data.messages || [];
        if (!rows.length) {
            list.innerHTML = '<div class="text-muted">No archived messages</div>';
            return;
        }
        list.innerHTML = rows.map(function (m) {
            return '<div class="slack-recycle-row">' +
                '<div class="slack-recycle-row__meta"><strong>' + esc(m.name || '') + '</strong> · ' + esc(m.channel_name || '') + ' · ' + esc(m.archived_label || m.created_label || '') + '</div>' +
                '<div class="slack-recycle-row__body">' + esc(m.body || '') + '</div>' +
                '<button type="button" data-restore="' + m.id + '">Restore for me</button>' +
                '</div>';
        }).join('');
        list.querySelectorAll('[data-restore]').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                const id = btn.getAttribute('data-restore');
                btn.disabled = true;
                try {
                    const result = await api('/chat/messages/' + id + '/unarchive', { method: 'POST' });
                    applyChannelFlags(result);
                    if (Number(result.channel_id) === activeId) openChannel(activeId);
                    openRecycleBin();
                } catch (err) {
                    btn.disabled = false;
                    alert(err.message || 'Could not restore this message.');
                }
            });
        });
    }

    function openForward(id) {
        document.getElementById('slackForwardMessageId').value = id;
        fillForwardTargets();
        window.bootstrap && window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackForwardModal')).show();
    }
    document.getElementById('slackForwardForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        const mid = document.getElementById('slackForwardMessageId').value;
        const dest = document.getElementById('slackForwardTarget').value;
        const data = await api('/chat/messages/' + mid + '/forward', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ channel_id: Number(dest) })
        });
        window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackForwardModal')).hide();
        await openChannel(data.channel_id);
    });

    bodyEl.addEventListener('input', function () {
        if (activeId) localStorage.setItem(DRAFT_KEY + activeId, bodyEl.value);
        const at = bodyEl.value.lastIndexOf('@');
        const pick = document.getElementById('slackMentionPick');
        if (at >= 0) {
            const q = bodyEl.value.slice(at + 1).split(/\s/)[0].toLowerCase();
            const extras = [];
            if (canAnnounce && 'channel'.indexOf(q) === 0) extras.push({ id: 0, name: 'channel' });
            if (canAnnounce && 'everyone'.indexOf(q) === 0) extras.push({ id: 0, name: 'everyone' });
            const rows = extras.concat(directory.filter(function (u) {
                return (u.name || '').toLowerCase().indexOf(q) >= 0;
            }).slice(0, 8));
            pick.innerHTML = rows.map(function (u) {
                return '<button type="button" data-mention="' + esc(u.name) + '">@' + esc(u.name) + '</button>';
            }).join('');
            pick.classList.toggle('is-open', rows.length > 0);
            pick.querySelectorAll('button').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    bodyEl.value = bodyEl.value.slice(0, at) + '@' + btn.getAttribute('data-mention') + ' ';
                    pick.classList.remove('is-open');
                    bodyEl.focus();
                });
            });
        } else {
            pick.classList.remove('is-open');
        }
        if (activeId) {
            fetch('/chat/presence', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ typing_channel_id: activeId })
            });
        }
    });

    // Images and files load after the list is drawn and make it taller; stay at the bottom if that is where the reader is.
    feed.addEventListener('load', function (e) {
        if (feedPinned && e.target && e.target.tagName === 'IMG') feed.scrollTop = feed.scrollHeight;
    }, true);

    let feedLastTop = 0;
    feed.addEventListener('scroll', async function () {
        const goingUp = feed.scrollTop < feedLastTop;
        feedLastTop = feed.scrollTop;
        feedPinned = feed.scrollHeight - feed.scrollTop - feed.clientHeight < 80;
        // Only fetch older messages when the reader is moving up into the top edge.
        if (!goingUp || loadingOlder || noMoreOlder || !activeId || feed.scrollTop > 40 || !oldestId) return;
        loadingOlder = true;
        const channelAtStart = activeId;
        try {
            const data = await api('/chat/channels/' + activeId + '/messages?before=' + oldestId);
            if (channelAtStart !== activeId) { loadingOlder = false; return; }
            const rows = data.messages || [];
            if (!rows.length) noMoreOlder = true;
            // Keep the reader on the same message: add the height of what was inserted to the CURRENT
            // scroll position (the reader may have kept scrolling while the request ran).
            const heightBefore = feed.scrollHeight;
            rows.slice().reverse().forEach(function (m) {
                if (document.getElementById('slack-msg-' + m.id)) return;
                feed.insertBefore(buildMessageEl(m), feed.firstChild);
                const numId = Number(m.id);
                if (!Number.isNaN(numId) && numId > 0 && (!oldestId || numId < oldestId)) oldestId = numId;
            });
            feed.scrollTop += feed.scrollHeight - heightBefore;
            feedLastTop = feed.scrollTop;
        } catch (e) {}
        loadingOlder = false;
    });

    document.getElementById('slackPinRoomBtn').addEventListener('click', function () {
        if (!activeId) return;
        toggleRoomPin(activeId);
    });
    document.getElementById('slackMarkReadBtn').addEventListener('click', async function () {
        if (!activeId) return;
        const data = await api('/chat/channels/' + activeId + '/read', { method: 'POST' });
        if (typeof data.unread === 'number') updateTopbar(data.unread);
        const ch = channels.find(function (c) { return c.id === activeId; });
        if (ch) ch.unread = 0;
        renderNav();
    });
    async function loadArchived() {
        const data = await api('/chat/archived');
        archivedChannels = data.channels || [];
        renderArchived();
    }
    document.getElementById('slackArchivedBtn').addEventListener('click', async function () {
        const btn = this;
        if (showArchived) {
            showArchived = false;
            renderArchived();
            return;
        }
        btn.disabled = true;
        try {
            showArchived = true;
            await loadArchived();
        } catch (err) {
            showArchived = false;
            renderArchived();
            alert(err.message || 'Could not load archived chats.');
        } finally {
            btn.disabled = false;
        }
    });
    document.getElementById('slackMarkAllBtn').addEventListener('click', async function () {
        await api('/chat/read-all', { method: 'POST' });
        channels.forEach(function (c) { c.unread = 0; });
        renderNav();
        updateTopbar(0);
    });
    document.getElementById('slackSearchOpen').addEventListener('click', function () {
        const sel = document.getElementById('slackSearchUser');
        sel.innerHTML = '<option value="">Any person</option>' + directory.map(function (u) {
            return '<option value="' + u.id + '">' + esc(u.name) + '</option>';
        }).join('');
        window.bootstrap && window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackSearchModal')).show();
    });
    document.getElementById('slackSearchForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        const fd = new FormData(e.target);
        const qs = new URLSearchParams();
        fd.forEach(function (v, k) { if (v) qs.set(k, v); });
        const data = await api('/chat/search?' + qs.toString());
        const box = document.getElementById('slackSearchResults');
        box.innerHTML = (data.results || []).map(function (r) {
            return '<button type="button" class="list-group-item list-group-item-action" data-jump-ch="' + r.channel_id + '" data-jump-m="' + r.id + '">' +
                '<strong>' + esc(r.channel_name || '') + '</strong> · ' + esc(r.name) + '<div class="small">' + esc(r.preview) + '</div></button>';
        }).join('') || '<div class="text-muted">No matches</div>';
        box.querySelectorAll('[data-jump-ch]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackSearchModal')).hide();
                openChannel(Number(btn.getAttribute('data-jump-ch')), Number(btn.getAttribute('data-jump-m')));
            });
        });
    });
    document.getElementById('slackPrefsBtn').addEventListener('click', function () {
        window.bootstrap && window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackPrefsModal')).show();
    });
    document.getElementById('slackPrefsForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        await api('/chat/prefs', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                mode: document.getElementById('slackNotifyMode').value,
                tone: document.getElementById('slackNotifyTone').value
            })
        });
        window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackPrefsModal')).hide();
    });
    document.getElementById('slackTonePreview').addEventListener('click', function () {
        playTone(document.getElementById('slackNotifyTone').value);
    });
    document.getElementById('slackStatusSel').addEventListener('change', function () {
        fetch('/chat/presence', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ status: this.value })
        });
    });
    document.getElementById('slackThreadClose').addEventListener('click', function () {
        document.getElementById('slackThread').classList.remove('is-open');
        document.getElementById('slackApp').classList.remove('is-thread');
        replyTo = null;
        document.getElementById('slackReplyBar').classList.remove('is-on');
    });

    function showInbox() {
        document.getElementById('slackApp').classList.remove('is-room', 'is-thread');
        document.getElementById('slackThread').classList.remove('is-open');
        composer.hidden = true;
        activeId = 0;
        history.replaceState({ chat: 'inbox' }, '', '/chat');
    }
    (function () {
        const menu = document.getElementById('slackMenu');
        const backdrop = document.getElementById('slackMenuBackdrop');
        const menuBtn = document.getElementById('slackMenuBtn');
        function setMenu(open) {
            menu.hidden = !open;
            backdrop.hidden = !open;
            menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        menuBtn.addEventListener('click', function () { setMenu(menu.hidden); });
        document.getElementById('slackMenuClose').addEventListener('click', function () { setMenu(false); });
        backdrop.addEventListener('click', function () { setMenu(false); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !menu.hidden) setMenu(false);
        });
        document.getElementById('slackCloseBtn').addEventListener('click', function () {
            // Leave the chat: back to the page the user came from, otherwise Home.
            try {
                const ref = document.referrer ? new URL(document.referrer) : null;
                if (ref && ref.origin === location.origin && ref.pathname.indexOf('/chat') !== 0) {
                    location.href = ref.href;
                    return;
                }
            } catch (e) {}
            location.href = @json(url('/'));
        });
    })();
    document.getElementById('slackBackBtn').addEventListener('click', function () {
        if (document.getElementById('slackApp').classList.contains('is-thread')) {
            document.getElementById('slackThreadClose').click();
            return;
        }
        showInbox();
    });
    window.addEventListener('popstate', function () {
        if (!isMobileChat()) return;
        if (document.getElementById('slackApp').classList.contains('is-thread')) {
            document.getElementById('slackThreadClose').click();
            return;
        }
        if (document.getElementById('slackApp').classList.contains('is-room')) {
            showInbox();
        }
    });
    if (tabBus) {
        tabBus.onmessage = function (ev) {
            const d = ev.data || {};
            if (d.type === 'messages' && d.channelId === activeId && d.messages) {
                appendMessages(d.messages, false, false);
            }
            if (d.type === 'unread' && typeof d.unread === 'number') updateTopbar(d.unread);
        };
    }
    function revealInstall() {
        const btn = document.getElementById('slackInstallBtn');
        if (btn && window.__inventPwaInstall && !window.matchMedia('(display-mode: standalone)').matches) {
            btn.classList.add('is-on');
        }
    }
    window.addEventListener('invent-pwa-install-ready', revealInstall);
    revealInstall();
    document.getElementById('slackInstallBtn').addEventListener('click', function () {
        if (typeof installPWA === 'function') {
            installPWA().then(function () {
                document.getElementById('slackInstallBtn').classList.remove('is-on');
            });
        }
    });

    function openTaskFrom(m) {
        const authorId = Number(m.user_id) || 0;
        const title = String(m.body || '').replace(/\s+/g, ' ').trim().slice(0, 1000);
        const link = m.permalink || (location.origin + '/chat?channel=' + activeId + '&message=' + m.id);
        if (typeof window.openQuickTaskForm === 'function') {
            window.openQuickTaskForm({
                title: title,
                group: '',
                assignorId: meId,
                assigneeIds: (authorId > 0 && !m.is_bot) ? [authorId] : [],
                chatMessageId: m.id,
                referenceLink: link
            });
            return;
        }
        document.getElementById('slackTaskMessageId').value = m.id;
        document.getElementById('slackTaskPreview').textContent = m.body || '';
        const sel = document.getElementById('slackTaskAssignee');
        sel.innerHTML = directory.map(function (u) {
            return '<option value="' + u.id + '"' + (authorId === Number(u.id) ? ' selected' : '') + '>' + esc(u.name) + '</option>';
        }).join('');
        if (authorId && sel.querySelector('option[value="' + authorId + '"]')) {
            sel.value = String(authorId);
        }
        window.bootstrap && window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackTaskModal')).show();
    }
    document.getElementById('slackTaskForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        const mid = document.getElementById('slackTaskMessageId').value;
        const data = await api('/chat/messages/' + mid + '/task', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                assign_user_id: Number(document.getElementById('slackTaskAssignee').value || meId),
                due_date: document.getElementById('slackTaskDue').value || null
            })
        });
        window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackTaskModal')).hide();
        if (data.task_url) window.open(data.task_url, '_blank');
    });

    window.addEventListener('offline', function () { setConn('off', 'Offline'); });
    window.addEventListener('online', function () {
        setConn('wait', 'Reconnecting...');
        flushOutbox();
        tick();
    });
    window.addEventListener('beforeunload', function () {
        navigator.sendBeacon && navigator.sendBeacon('/chat/presence', new Blob([JSON.stringify({ typing_channel_id: 0 })], { type: 'application/json' }));
    });

    function paintArchivedModal() {
        const box = document.getElementById('slackArchChatsList');
        if (!box) return;
        if (!archivedChannels.length) {
            box.innerHTML = '<div class="text-muted">No archived chats</div>';
            return;
        }
        box.innerHTML = '';
        archivedChannels.forEach(function (ch) {
            const row = document.createElement('button');
            row.type = 'button';
            row.className = 'slack-arch-row';
            if (chatHoverTitle(ch)) row.title = chatHoverTitle(ch);
            const prefix = (ch.type === 'public' || ch.type === 'private') ? '# ' : '';
            const avatar = ch.avatar ? '<img src="' + esc(ch.avatar) + '" alt="">' : '<i class="ri-archive-line"></i>';
            row.innerHTML = avatar + '<span>' + esc(prefix + chatLabel(ch)) + '</span><span class="slack-arch-row__type">' + esc(ch.type || '') + '</span>';
            row.addEventListener('click', function () {
                window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackArchChatsModal')).hide();
                showArchived = true;
                renderArchived();
                openChannel(ch.id);
            });
            box.appendChild(row);
        });
    }
    async function loadArchivedBadge(openModal) {
        try {
            const archived = await api('/chat/archived');
            archivedChannels = archived.channels || [];
            const cnt = document.getElementById('slackArchCount');
            if (cnt) cnt.textContent = String(archivedChannels.length);
            if (openModal) {
                paintArchivedModal();
                window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackArchChatsModal')).show();
            }
        } catch (e) {
            if (openModal) {
                const box = document.getElementById('slackArchChatsList');
                if (box) box.innerHTML = '<div class="text-danger">' + esc(e.message || 'Could not load archived chats.') + '</div>';
                window.bootstrap.Modal.getOrCreateInstance(document.getElementById('slackArchChatsModal')).show();
            }
        }
    }

    api('/chat/inbox').then(async function (data) {
        channels = data.channels || [];
        directory = data.directory || [];
        renderNav();
        loadArchivedBadge(openArchivedModal);
        if (startChannel && !channels.find(function (c) { return c.id === startChannel; })) {
            try {
                const archived = await api('/chat/archived');
                archivedChannels = archived.channels || [];
                if (archivedChannels.find(function (c) { return c.id === startChannel; })) {
                    showArchived = true;
                    renderArchived();
                    return openChannel(startChannel, startMessage || 0);
                }
            } catch (e) {}
        }
        const preferred = channels.find(function (c) { return c.id === startChannel; })
            || channels.find(function (c) { return c.unread > 0; })
            || channels.find(function (c) { return c.type === 'bot'; })
            || channels[0];
        if (preferred && (startChannel || startMessage || !isMobileChat())) {
            return openChannel(preferred.id, startMessage || 0);
        }
    }).catch(function (err) {
        feed.innerHTML = '<div class="slack-empty">' + esc(err.message) + '</div>';
    }).finally(function () {
        setInterval(tick, 800);
        setInterval(function () {
            fetch('/chat/presence', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ status: document.getElementById('slackStatusSel').value })
            });
        }, 15000);
        if (typeof Notification !== 'undefined' && Notification.permission === 'default') {
            Notification.requestPermission();
        }
        flushOutbox();
    });
})();
</script>
@endsection
