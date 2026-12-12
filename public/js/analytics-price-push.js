// Each analytics view owns one grid. Keep its actual selection, including off-screen rows.
window.AnalyticsPricePush = (() => {
    const button = document.getElementById('ch-manual-sprice-push-btn');
    const key = sku => String(sku ?? '').trim().toUpperCase();
    let selection;
    let gridPrice;

    // The channel script may load before or after the grid's own price formatter.
    function useGrid(skus, displayedPrice) {
        gridPrice = displayedPrice;
        setSelection(skus);
    }

    function setSelection(skus) {
        selection = skus;
        document.getElementById('ch-manual-sprice-push-count').textContent = skus.size || 'All';
    }

    function bind({ label, live, rows, sku, price, inventory, blocked, queue, notify, priceName = 'S PRC', staged = false }) {
        async function push() {
            if (button.disabled) return;
            if (!live()) return notify('error', 'Live price pushes are disabled here.');
            // Never interpret an uninitialised selection or an unmatched selection as "All".
            const readPrice = price ?? gridPrice;
            if (!selection || !readPrice) return notify('error', 'Load data first.');
            const keys = new Set(Array.from(selection, key));
            const selected = keys.size > 0;
            const items = [];
            const seen = new Set();
            let skipped = 0;
            for (const row of rows(selected)) {
                const data = row.getData ? row.getData() : row;
                const id = String(sku(data) ?? '').trim();
                const k = key(id);
                if (!k || seen.has(k) || (selected && !keys.has(k))) continue;
                if (data.is_parent || data.is_parent_summary || data.is_parent_row || k.includes('PARENT')) continue;
                seen.add(k);
                const stock = Number(inventory(data));
                if (!Number.isFinite(stock) || stock <= 0) {
                    skipped++;
                    continue;
                }
                const amount = Math.round(Number(readPrice(data)) * 100) / 100;
                if (!Number.isFinite(amount) || amount <= 0 || blocked?.(data, amount)) {
                    skipped++;
                    continue;
                }
                items.push({ row, sku: id, price: amount });
            }
            if (!items.length) {
                return notify('error', `No eligible ${selected ? 'selected ' : ''}SKUs. Check inventory, ${priceName} and listing rules.`);
            }
            const scope = selected ? `${items.length} selected SKU(s)` : `ALL ${items.length} eligible SKU(s) in the current filtered view`;
            const prompt = (selected ? '' : 'Nothing is selected.\n')
                + (staged ? `Save ${priceName} for the next ${label} upload for ${scope}?` : `Push ${priceName} to ${label} for ${scope}?`)
                + (skipped ? `\n${skipped} skipped due to inventory, price or listing rules.` : '')
                + (staged ? '\nPrice stays unchanged until a base cost import confirms the change.' : '\nThis updates live listings, even if the price already matches.');
            if (!window.confirm(prompt)) return;

            button.disabled = true;
            const icon = button.querySelector('i');
            icon.className = 'fas fa-spinner fa-spin';
            try {
                await queue(items);
            } catch (error) {
                notify('error', 'Could not queue the price push. Check its status before retrying.');
            } finally {
                button.disabled = false;
                icon.className = 'fas fa-paper-plane';
            }
        }
        button.addEventListener('click', push);
        return push;
    }

    // Legacy grids have no channel auto-push script. Submit only the explicitly confirmed batch.
    async function submit(url, items) {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json', 'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({ items, source: 'manual' }),
        });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error('Could not queue prices.');
        return result.mode === 'none' ? 'No prices queued.' : 'Price push queued.';
    }

    return { bind, useGrid, setSelection, submit };
})();
