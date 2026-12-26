{{--
  Batched mismatch inventory sync. Always shows HTTP status / response body
  instead of a blank "Sync failed."

  @param string $url
  @param string $confirm
  @param int $limit
--}}
<script>
document.getElementById('btn-sync-mismatch-now')?.addEventListener('click', function () {
    var btn = this;
    var scope = btn.getAttribute('data-scope') || 'mismatch';
    var tabLabel = scope === 'linked_mismatch' ? 'Linked mismatch SKU' : 'Inv SKU Mismatch';
    var confirmMsg = String(@json($confirm)).replace(/Linked mismatch SKU/g, tabLabel);
    if (!confirm(confirmMsg)) {
        return;
    }
    btn.disabled = true;
    var original = btn.innerHTML;
    var url = @json($url);
    var offset = 0;
    var total = null;
    var ready = false;
    var totals = { updated: 0, failed: 0, skipped: 0, pending: 0 };
    var problems = [];
    var noStockSkipped = 0;

    function paint(waiting) {
        var text = 'Starting…';
        if (total != null) {
            var done = Math.min(offset, total);
            text = total
                ? ('Syncing ' + done + ' of ' + total + (waiting ? ' — waiting, will retry' : ''))
                : 'No mismatch SKUs';
        }
        btn.innerHTML = '<i class="ri-loader-4-line"></i> ' + text;
    }

    function summary() {
        var text = 'Updated: ' + totals.updated
            + '\nFailed: ' + totals.failed
            + '\nSkipped: ' + totals.skipped;
        if (totals.pending) {
            text += '\nWaiting for marketplace review: ' + totals.pending;
        }
        if (noStockSkipped) {
            text += '\n\n' + noStockSkipped + ' listing(s) skipped: their Alibaba product keeps no stock (made-to-order), so there is nothing to push.';
        }
        if (problems.length) {
            text += '\n\nFailed:\n' + problems.slice(0, 12).join('\n')
                + (problems.length > 12 ? '\n… and ' + (problems.length - 12) + ' more' : '');
        }
        return text;
    }
    var retries = 0;
    var rateRetries = 0;
    var limit = {{ (int) ($limit ?? 1) }};

    function finish(msg) {
        alert(msg);
        btn.disabled = false;
        btn.innerHTML = original;
    }

    function tick() {
        paint(false);
        var ctrl = new AbortController();
        var timer = setTimeout(function () { ctrl.abort(); }, 35000);
        return fetch(url, {
            method: 'POST',
            signal: ctrl.signal,
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ offset: offset, limit: limit, scope: scope, ready: ready ? 1 : 0 }),
        }).then(function (r) {
            return r.text().then(function (text) {
                var data = null;
                try { data = text ? JSON.parse(text) : null; } catch (e) { data = null; }
                if (!data || typeof data !== 'object') {
                    var snippet = (text || '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 240);
                    throw new Error('HTTP ' + r.status + (snippet ? (': ' + snippet) : ' (empty response) at offset ' + offset));
                }
                if (!r.ok && !data.success) {
                    throw new Error(data.message || data.error || ('HTTP ' + r.status + ' at offset ' + offset));
                }
                return data;
            });
        }).then(function (data) {
            clearTimeout(timer);
            if (!data.success) {
                finish(data.message || ('Sync failed at offset ' + offset + '.'));
                return;
            }
            retries = 0;
            if (typeof data.total === 'number') total = data.total;
            if (data.rate_limited && rateRetries < 40) {
                rateRetries++;
                paint(true);
                setTimeout(tick, data.retry_after_ms || 2000);
                return;
            }
            if (data.rate_limited) {
                finish('Alibaba is still busy after waiting. A background inventory push is using the same connection. Leave this page for a minute, then click Push Shopify inventory again.\n' + summary());
                return;
            }
            rateRetries = 0;
            if (data.prepared) {
                ready = true;
                if (data.done) {
                    alert(data.message || 'No mismatch SKUs to sync.');
                    location.reload();
                    return;
                }
                paint(false);
                setTimeout(tick, 200);
                return;
            }
            ready = true;
            totals.updated += data.updated || 0;
            totals.failed += data.failed || 0;
            totals.skipped += data.skipped || 0;
            totals.pending += data.pending_review || 0;
            // A SKU that was only skipped (nothing updated or failed) says why, so it is not a silent "Skipped: N".
            var onlySkipped = (data.skipped || 0) > 0 && !(data.updated || 0) && !(data.failed || 0);
            if (onlySkipped && /keeps no stock/i.test(data.message || '')) {
                noStockSkipped += data.skipped || 0;
                onlySkipped = false;
            }
            if (((data.failed || 0) > 0 || (data.pending_review || 0) > 0 || onlySkipped) && data.message
                && problems.indexOf(data.message) === -1) {
                problems.push(data.message);
            }
            if (typeof data.offset === 'number') offset = data.offset;
            paint(false);
            if (data.done) {
                var idle = totals.updated === 0 && totals.failed === 0 && totals.skipped === 0 && !totals.pending && !problems.length;
                var lead = (idle && data.message) ? data.message : 'Mismatch inventory sync complete.';
                alert(lead + '\n' + summary());
                location.reload();
                return;
            }
            setTimeout(tick, 400);
        }).catch(function (err) {
            clearTimeout(timer);
            var msg = String((err && err.message) || '');
            var timeoutish = /504|502|503|timeout|gateway|empty response|abort/i.test(msg);
            var maxRetries = 1;
            if (retries < maxRetries) {
                retries++;
                setTimeout(tick, timeoutish ? 2000 : 1500);
                return;
            }
            finish(((err && err.message) || ('Request failed at offset ' + offset + '.'))
                + '\nProgress so far —\n' + summary());
        });
    }

    tick();
});
</script>
