{{-- Shared look of the CVR Disc, Rev Disc, Std prc vs dil, Ship and Sprc Dil buttons and their right-side drawers. Parts: css, script. --}}
@if(($amzDrawerPart ?? '') === 'css')
        /* Toolbar buttons */
        .amz-ng-btn.btn {
            display: inline-flex; align-items: center; gap: 6px; height: 31px; padding: 0 12px 0 5px;
            border: 0; border-radius: 999px; color: #fff; font-size: 12.5px; font-weight: 700; white-space: nowrap;
            background: linear-gradient(120deg, var(--a), var(--b));
            box-shadow: 0 3px 10px color-mix(in srgb, var(--a) 30%, transparent), inset 0 1px 0 rgba(255,255,255,.22);
            transition: transform .15s, filter .15s, box-shadow .15s;
        }
        .amz-ng-btn.btn > i { display: inline-grid; place-items: center; width: 21px; height: 21px; border-radius: 50%; background: rgba(255,255,255,.22); font-size: 10.5px; color: #fff; }
        .amz-ng-btn.btn:hover, .amz-ng-btn.btn:focus, .amz-ng-btn.btn:active { color: #fff; background: linear-gradient(120deg, var(--a), var(--b)); filter: brightness(1.08); transform: translateY(-1px); box-shadow: 0 6px 14px color-mix(in srgb, var(--a) 38%, transparent); }
        .amz-ng-btn.btn:focus-visible { outline: 3px solid color-mix(in srgb, var(--a) 40%, transparent); outline-offset: 2px; }
        .amz-ng-cvr { --a: #059669; --b: #14b8a6; }
        .amz-ng-rev { --a: #6d28d9; --b: #a855f7; }
        .amz-ng-std { --a: #e04e00; --b: #f59e0b; }
        .amz-ng-ship { --a: #0f5f5a; --b: #0d9488; }
        .amz-ng-dil { --a: #5b32c8; --b: #6366f1; }

        /* Drawer shell */
        .amz-ng { --ink: #1c1b2e; --mute: #6b6a80; --acc: var(--a); --line: color-mix(in srgb, var(--a) 13%, #ececf2); --soft: color-mix(in srgb, var(--a) 9%, #fff); --grad: linear-gradient(120deg, var(--a) 0%, color-mix(in srgb, var(--a) 55%, var(--b)) 55%, var(--b) 100%); --gap: clamp(6px, 1.1vh, 12px); --pad: clamp(5px, .9vh, 10px); --h: clamp(24px, 3.6vh, 32px); overflow: hidden; }
        .amz-ng > .modal-dialog { position: absolute; top: 0; right: 0; bottom: 0; width: min(var(--w, 640px), 100vw); max-width: 100vw; height: 100%; max-height: none; min-height: 0; margin: 0; transform: translateX(100%); transition: transform .32s cubic-bezier(.22, 1, .36, 1); }
        .amz-ng.show > .modal-dialog { transform: none; }
        .amz-ng > .modal-dialog > .modal-content { position: relative; height: 100%; max-height: none; display: flex; flex-direction: column; border: 0; border-radius: 22px 0 0 22px; overflow: hidden; background: color-mix(in srgb, var(--a) 3%, #f8f8fb); color: var(--ink); line-height: 1.35; box-shadow: -24px 0 70px rgba(20, 16, 60, .35); }
        .amz-ng label { margin: 0; }
        .amz-ng .text-muted { color: var(--mute) !important; }

        /* Header */
        .amz-ng .ng-head { position: relative; flex: none; overflow: hidden; display: flex; align-items: center; gap: 10px; padding: var(--pad) 18px; color: #fff; background: var(--grad); }
        .amz-ng .ng-head::after { content: ""; position: absolute; right: -50px; top: -130px; width: 240px; height: 240px; border-radius: 50%; background: rgba(255,255,255,.12); pointer-events: none; }
        .amz-ng .ng-head > * { position: relative; z-index: 1; }
        .amz-ng .ng-logo { flex: none; display: grid; place-items: center; width: 34px; height: 34px; border-radius: 11px; background: rgba(255,255,255,.2); font-size: 14px; }
        .amz-ng .ng-titles { flex: 1 1 auto; min-width: 0; }
        .amz-ng .ng-title { margin: 0; color: #fff; font-size: 18px; font-weight: 800; letter-spacing: -.3px; line-height: 1.2; }
        .amz-ng .ng-sub { font-size: 12px; opacity: .92; }
        .amz-ng .ng-close { flex: none; width: 30px; height: 30px; padding: 0; border: 0; border-radius: 50%; background: rgba(255,255,255,.18); color: #fff; font-size: 14px; }
        .amz-ng .ng-close:hover { background: rgba(255,255,255,.32); }
        .amz-ng .ng-link { flex: none; padding: 4px 12px; border-radius: 999px; background: rgba(255,255,255,.18); color: #fff; font-size: 12px; font-weight: 700; text-decoration: none; }
        .amz-ng .ng-link:hover { background: rgba(255,255,255,.32); color: #fff; }
        .amz-ng .sprice-rule-sw-single { display: flex; flex-direction: row-reverse; align-items: center; gap: 10px; min-height: 0; margin: 0 !important; padding: 5px 8px 5px 12px; border-radius: 999px; background: rgba(255,255,255,.18); color: #fff; }
        .amz-ng .sprice-rule-sw-single label { cursor: pointer; font-size: 12.5px; font-weight: 700 !important; }
        .amz-ng .sprice-rule-sw-single .form-check-input { float: none; margin: 0; width: 38px; height: 21px; border: 0; background-color: rgba(255,255,255,.4); cursor: pointer; }
        .amz-ng .sprice-rule-sw-single .form-check-input:checked { background-color: #22c55e; }

        /* Body, cards, footer */
        .amz-ng .modal-body { position: relative; flex: 1 1 auto; min-height: 0; overflow-y: auto; display: flex; flex-direction: column; gap: var(--gap); padding: var(--gap) 18px; }
        .amz-ng .modal-body > * { flex: none; }
        .amz-ng .ng-card { background: #fff; border: 1.5px solid var(--line); border-radius: 14px; padding: var(--pad) 12px; min-width: 0; }
        .amz-ng .ng-row { display: flex; align-items: center; gap: 10px; }
        .amz-ng .ng-row > .ng-grow { flex: 1 1 auto; min-width: 0; }
        .amz-ng .ng-label { display: block; font-size: 13px; font-weight: 800; color: var(--ink); }
        .amz-ng .ng-desc { font-size: 11.5px; line-height: 1.35; color: var(--mute); }
        .amz-ng .modal-footer { flex: none; flex-wrap: nowrap; gap: 8px; padding: var(--pad) 18px; border-top: 1.5px solid var(--line); background: #fff; }
        .amz-ng .modal-footer > * { margin: 0; }
        .amz-ng .ng-status { flex: 1 1 auto; min-width: 0; font-size: 12px; color: var(--mute); }

        /* Buttons */
        .amz-ng .ng-btn { flex: none; border: 0; border-radius: 999px; padding: 7px 20px; font-size: 13px; font-weight: 800; white-space: nowrap; transition: transform .15s, filter .15s, background .15s; }
        .amz-ng .ng-btn-ghost { background: var(--soft); color: var(--acc); }
        .amz-ng .ng-btn-ghost:hover { background: color-mix(in srgb, var(--a) 16%, #fff); }
        .amz-ng .ng-btn-main { padding: 7px 26px; color: #fff; background: var(--grad); box-shadow: 0 6px 16px color-mix(in srgb, var(--a) 32%, transparent); }
        .amz-ng .ng-btn-main:hover { filter: brightness(1.08); transform: translateY(-1px); }
        .amz-ng .ng-btn:disabled { opacity: .6; }
        .amz-ng .ng-add { align-self: flex-start; flex: none; border: 1.5px dashed color-mix(in srgb, var(--a) 40%, #fff); border-radius: 999px; padding: 3px 12px; background: var(--soft); color: var(--acc); font-size: 12px; font-weight: 700; white-space: nowrap; }
        .amz-ng .ng-add:hover { border-style: solid; }
        .amz-ng .ng-add i { font-size: 10px; margin-right: 3px; }
        .amz-ng button:focus-visible, .amz-ng summary:focus-visible { outline: 3px solid color-mix(in srgb, var(--a) 40%, transparent); outline-offset: 2px; }

        /* Inputs */
        .amz-ng .form-control, .amz-ng .form-select { height: var(--h); min-height: 0; padding: 0 8px; border: 1.5px solid var(--line); border-radius: 9px; background-color: #fcfcfe; color: var(--ink); font-size: 13px; font-weight: 700; font-variant-numeric: tabular-nums; box-shadow: none; }
        .amz-ng .form-select { padding-right: 26px; background-position: right 8px center; }
        .amz-ng .form-control:focus, .amz-ng .form-select:focus { border-color: var(--acc); background-color: #fff; box-shadow: 0 0 0 3px color-mix(in srgb, var(--a) 16%, transparent); }
        .amz-ng .form-control:disabled { background: #f3f3f7; opacity: .7; }
        .amz-ng input[type=number] { -moz-appearance: textfield; appearance: textfield; }
        .amz-ng input[type=number]::-webkit-inner-spin-button, .amz-ng input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
        .amz-ng .ng-switch { appearance: none; -webkit-appearance: none; position: relative; flex: none; margin: 0; width: 36px; height: 20px; border: 0; border-radius: 999px; background: #d6d5e2; cursor: pointer; transition: background .2s; }
        .amz-ng .ng-switch::after { content: ""; position: absolute; top: 3px; left: 3px; width: 14px; height: 14px; border-radius: 50%; background: #fff; box-shadow: 0 1px 4px rgba(20,16,60,.3); transition: transform .2s; }
        .amz-ng .ng-switch:checked { background: var(--acc); }
        .amz-ng .ng-switch:checked::after { transform: translateX(16px); }

        /* Tables */
        .amz-ng .ng-table { width: 100%; margin: 0; border-collapse: separate; border-spacing: 0; font-size: 13px; color: var(--ink); font-variant-numeric: tabular-nums; }
        .amz-ng .ng-table th { padding: 0 6px 5px; border: 0; background: none; font-size: 10.5px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: #8b8aa0; white-space: nowrap; }
        .amz-ng .table-responsive > .ng-table > thead > tr > th { position: static !important; background-color: transparent !important; box-shadow: none; }
        .amz-ng .ng-table td { padding: 3px 6px; border: 0; border-top: 1px solid var(--line); background: none; vertical-align: middle; white-space: nowrap; }
        .amz-ng .ng-table .form-control { max-width: 84px; margin: 0 auto; text-align: center; }
        .amz-ng .amz-review-disc-row-del, .amz-ng .amz-dil-groi-row-del, .amz-ng .amz-age-adj-del, .amz-ng .amz-sp-del { width: 22px; height: 22px; padding: 0; border: 0; border-radius: 50%; background: none; color: #a3a2b5; font-size: 16px; line-height: 1; cursor: pointer; }
        .amz-ng .amz-review-disc-row-del:hover, .amz-ng .amz-dil-groi-row-del:hover, .amz-ng .amz-age-adj-del:hover, .amz-ng .amz-sp-del:hover { background: #fee2e2; color: #dc2626; }
        .amz-ng .amz-cd-hist-dot, .amz-ng .amz-dg-hist-dot, .amz-ng .amz-sp-hist-dot { display: inline-block; vertical-align: middle; flex: 0 0 9px; width: 9px; height: 9px; padding: 0; border: 0; border-radius: 50%; cursor: pointer; box-shadow: 0 0 0 2px #fff, 0 0 0 3px rgba(20,16,60,.14); }
        .amz-ng .amz-cd-hist-dot:hover, .amz-ng .amz-dg-hist-dot:hover, .amz-ng .amz-sp-hist-dot:hover { transform: scale(1.35); }

        /* History chart floats over the content so the layout never grows */
        .amz-ng .ng-hist { display: none; }
        .amz-ng .ng-hist.is-open { display: block; position: absolute; z-index: 20; left: 18px; right: 18px; bottom: 64px; padding: 12px 16px; border: 1.5px solid var(--line); border-radius: 16px; background: #fff; box-shadow: 0 16px 50px rgba(20,16,60,.3); }
        .amz-ng .ng-hist-canvas { position: relative; height: 200px; }

        /* Help popover */
        .amz-ng .ng-help { flex: none; }
        .amz-ng .ng-help summary { cursor: pointer; font-size: 12.5px; font-weight: 800; color: var(--acc); white-space: nowrap; }
        .amz-ng .ng-help-pop { position: absolute; left: 18px; right: 18px; bottom: 62px; z-index: 25; max-width: 760px; padding: 12px 16px; border: 1.5px solid var(--line); border-radius: 14px; background: #fff; box-shadow: 0 12px 40px rgba(20,16,60,.25); }
        .amz-ng .ng-help ul { margin: 0; padding-left: 18px; font-size: 12px; line-height: 1.55; color: var(--mute); }

        @media (max-width: 700px) {
            .amz-ng > .modal-dialog > .modal-content { border-radius: 0; }
            .amz-ng .modal-body, .amz-ng .ng-head, .amz-ng .modal-footer { padding-left: 12px; padding-right: 12px; }
            .amz-ng .ng-logo, .amz-ng .ng-sub { display: none; }
            .amz-ng .modal-footer { flex-wrap: wrap; }
        }
        @media (prefers-reduced-motion: reduce) { .amz-ng > .modal-dialog { transition: none; } }
@endif

@if(($amzDrawerPart ?? '') === 'script')
        // Sprc Dil: each card's rule notes fold away behind a "Rules" toggle.
        $(document).off('click.amzNgRules').on('click.amzNgRules', '#amzDilGroiModal .amz-dg-rules-toggle', function(e) {
            e.preventDefault();
            const $box = $(this).closest('.amz-dg-card-rules').toggleClass('is-open');
            $(this).attr('aria-expanded', $box.hasClass('is-open') ? 'true' : 'false');
        });
        $(document).off('hidden.bs.modal.amzNg').on('hidden.bs.modal.amzNg', '.amz-ng', function() {
            $(this).find('details.ng-help').prop('open', false);
        });
@endif
