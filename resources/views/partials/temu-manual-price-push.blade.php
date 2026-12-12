        function syncTemuPushSelection() {
            const keys = table.getSelectedData().map(ntoRowSku);
            window.AnalyticsPricePush?.setSelection(new Set(keys));
        }
        table.on('rowSelectionChanged', syncTemuPushSelection);
        table.on('tableBuilt', syncTemuPushSelection);
        window.AnalyticsPricePush?.bind({
            label: @json($marketplace),
            priceName: 'S Base Prc',
            live: () => NTO_PUSH_SPRICE_LIVE,
            rows(selected) {
                temuClearCapMemo();
                return selected ? table.getSelectedData() : table.getData('active');
            },
            sku: ntoRowSku,
            inventory: chPromoInv,
            price: ntoRowPushPrice,
            blocked: ntoRowNegSnroiBlocked,
            notify: (type, message) => showToast(message, type),
            queue(items) {
                if (ntoPushSpriceExpecting) return showToast('A price push is already being queued.', 'info');
                @if ($marketplace === 'Temu 1')
                return queueNtoPushSpriceItems(items.map(({ row, price }) => ntoPushItem(row.getData ? row.getData() : row, price)));
                @else
                ntoPatchPushRows(items.map(item => item.sku), { nto_push_status: 'pushing' });
                queueNtoPushSpriceItems(items.map(({ sku, price }) => ({ sku, price })));
                @endif
            },
        });
