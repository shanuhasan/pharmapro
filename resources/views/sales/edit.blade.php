<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('sales.index') }}" class="text-slate-400 hover:text-teal-700">Invoices</a>
            <i class="fas fa-chevron-right text-[10px] text-slate-300"></i>
            <a href="{{ route('sales.show', $sale) }}" class="text-slate-400 hover:text-teal-700">{{ $sale->invoice_number }}</a>
            <i class="fas fa-chevron-right text-[10px] text-slate-300"></i>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Edit Invoice</h2>
        </div>
    </x-slot>

    @php($cur = setting('currency_symbol', '₹'))

    <style>
        .ed-card { background:#fff; border:1px solid #eef2f6; border-radius:18px; box-shadow:0 1px 2px rgba(15,23,42,.04),0 6px 20px -8px rgba(15,23,42,.10); }
        .ed-label { display:block; font-size:.6875rem; font-weight:600; letter-spacing:.08em; text-transform:uppercase; color:#64748b; margin-bottom:.4rem; }
        .ed-input { display:block; width:100%; border-radius:10px; border:1px solid #d8dee6; background:#fff; padding:.55rem .8rem; font-size:.875rem; color:#0f172a; }
        .ed-dropdown { position:absolute; z-index:40; left:0; right:0; margin-top:.4rem; background:#fff; border:1px solid #e2e8f0; border-radius:14px; box-shadow:0 18px 40px -14px rgba(15,23,42,.3); max-height:20rem; overflow-y:auto; padding:.35rem; }
        .ed-result { display:flex; align-items:center; gap:.75rem; padding:.6rem .7rem; border-radius:10px; cursor:pointer; }
        .ed-result:hover { background:#f0fdfa; }
        .pay-opt { flex:1; display:flex; flex-direction:column; align-items:center; gap:.3rem; padding:.6rem .5rem; border:1px solid #e2e8f0; border-radius:12px; font-size:.75rem; font-weight:600; color:#475569; background:#fff; transition:all .15s; }
        .pay-opt i { font-size:1rem; color:#94a3b8; }
        .pay-opt.is-active { border-color:#0d9488; background:#f0fdfa; color:#0f766e; box-shadow:0 0 0 3px rgba(13,148,136,.12); }
        .pay-opt.is-active i { color:#0d9488; }
        .app-theme .app-main #edit_cart input[type="number"] { width:4rem; padding:.35rem .4rem; text-align:center; border-radius:8px; }
        .app-theme .app-main #edit_cart input.price-input { width:5.5rem; text-align:right; }
        .app-theme .app-main #edit_cart th, .app-theme .app-main #edit_cart td { padding-left:.6rem; padding-right:.6rem; }
        .app-theme .app-main #edit_cart td:first-child { min-width:11rem; }
        .pct-input { width:4.25rem !important; padding:.3rem .5rem !important; text-align:right; font-size:.8125rem !important; border-radius:8px !important; }
    </style>

    <div class="py-6">
        @if($hasReturns)
            <div class="mb-6 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-amber-900" role="alert">
                <span class="mt-0.5 w-6 h-6 shrink-0 rounded-full bg-amber-500 text-white grid place-items-center"><i class="fas fa-lock text-[11px]"></i></span>
                <p class="text-sm"><span class="font-semibold">This invoice can’t be edited.</span> A customer return has already been recorded against it, so changing its items would make the return and stock records disagree.
                    You can still <a href="{{ route('sales.show', $sale) }}" class="underline font-medium">edit the patient details</a> from the invoice page.</p>
            </div>
        @endif

        <div id="ed_alert" class="hidden mb-6 flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-rose-800" role="alert">
            <span class="mt-0.5 w-6 h-6 shrink-0 rounded-full bg-rose-500 text-white grid place-items-center"><i class="fas fa-exclamation text-[11px]"></i></span>
            <p class="text-sm font-medium pt-0.5" id="ed_alert_text"></p>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
            <!-- ============ Left: items + bill details ============ -->
            <div class="xl:col-span-8 space-y-6">
                <!-- Invoice strip -->
                <div class="ed-card px-5 py-4 flex flex-wrap items-center gap-x-8 gap-y-2 text-sm">
                    <div><span class="ed-label !mb-0">Invoice</span><span class="font-semibold text-slate-900">{{ $sale->invoice_number }}</span></div>
                    <div><span class="ed-label !mb-0">Branch</span><span class="font-medium text-slate-700">{{ $sale->branch->name ?? 'N/A' }}</span></div>
                    <div><span class="ed-label !mb-0">Original total</span><span class="font-medium text-slate-700 tabular-nums">{{ $cur }}{{ number_format($sale->total_amount, 2) }}</span></div>
                    <div><span class="ed-label !mb-0">Billed by</span><span class="font-medium text-slate-700">{{ $sale->user->name ?? '—' }}</span></div>
                    <p class="basis-full text-xs text-slate-500"><i class="fas fa-circle-info text-teal-600 mr-1"></i> Saving gives back the stock of removed or reduced items and takes stock for new or increased ones. Every change is written to the stock log. The invoice number stays the same.</p>
                </div>

                <!-- Items -->
                <div class="ed-card">
                    <div class="p-5 sm:p-6 border-b border-slate-100">
                        <div class="relative">
                            <i class="fas fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-teal-600"></i>
                            <input type="text" id="ed_med_search" autocomplete="off" @disabled($hasReturns)
                                   class="ed-input !py-3 !pl-11 !text-base !rounded-xl bg-slate-50/60"
                                   placeholder="Add a medicine: search by name or generic name…">
                            <div id="ed_med_results" class="ed-dropdown hidden"></div>
                        </div>
                    </div>

                    <div class="px-5 sm:px-6 pt-5 flex items-center justify-between">
                        <h3 class="text-base font-semibold text-slate-800 flex items-center gap-2">
                            <i class="fas fa-basket-shopping text-teal-600"></i> Invoice Items
                            <span id="ed_count" class="ml-1 inline-flex items-center justify-center min-w-[1.5rem] h-6 px-2 rounded-full bg-teal-50 text-teal-700 text-xs font-bold">0</span>
                        </h3>
                        <span class="text-xs text-slate-400 hidden sm:block">Edit strips, quantity or price inline</span>
                    </div>

                    <div class="p-5 sm:p-6 pt-3 overflow-x-auto">
                        <table class="min-w-full" id="edit_cart">
                            <thead>
                                <tr>
                                    <th>Medicine</th>
                                    <th>Batch</th>
                                    <th class="!text-right">Price</th>
                                    <th class="!text-center">Strip</th>
                                    <th class="!text-center">Qty</th>
                                    <th class="!text-right">Total</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="ed_body"></tbody>
                        </table>
                    </div>
                </div>

                <!-- Bill details -->
                <div class="ed-card p-5 sm:p-6">
                    <h3 class="text-base font-semibold text-slate-800 flex items-center gap-2 mb-5"><i class="fas fa-file-invoice text-teal-600"></i> Bill Details</h3>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div>
                            <span class="ed-label">Patient / customer</span>
                            <div class="relative mb-2">
                                <input type="text" id="ed_cust_search" autocomplete="off" class="ed-input" placeholder="Link registered customer…">
                                <div id="ed_cust_results" class="ed-dropdown hidden"></div>
                            </div>
                            <div id="ed_linked" class="{{ $sale->customer ? '' : 'hidden' }} mb-2 flex items-center justify-between rounded-lg border border-teal-200 bg-teal-50/70 px-3 py-2 text-xs text-teal-900">
                                <span>Linked: <strong id="ed_linked_name">{{ $sale->customer->name ?? '' }}</strong></span>
                                <button type="button" id="ed_unlink" class="text-rose-600 hover:underline">Unlink</button>
                            </div>
                            <input type="hidden" id="ed_customer_id" value="{{ $sale->customer_id }}">
                            <div class="space-y-2">
                                <input type="text" id="ed_patient_name" class="ed-input" placeholder="Patient name" value="{{ $sale->customer_name ?: ($sale->customer->name ?? '') }}">
                                <input type="text" id="ed_patient_phone" class="ed-input" placeholder="Phone (optional)" value="{{ $sale->customer_phone ?: ($sale->customer->phone ?? '') }}">
                                <textarea id="ed_patient_address" rows="2" class="ed-input" placeholder="Address (optional)">{{ $sale->customer_address ?: ($sale->customer->address ?? '') }}</textarea>
                            </div>
                        </div>
                        <div class="space-y-2">
                            <span class="ed-label">Doctor <span class="normal-case tracking-normal font-normal text-slate-400">(optional)</span></span>
                            <input type="text" id="ed_doctor_name" class="ed-input" placeholder="Doctor name" value="{{ $sale->doctor_name }}">
                            <textarea id="ed_doctor_address" rows="2" class="ed-input" placeholder="Doctor address / clinic">{{ $sale->doctor_address }}</textarea>
                        </div>
                        <div>
                            <span class="ed-label">Invoice date</span>
                            <input type="date" id="ed_sale_date" class="ed-input" value="{{ \Carbon\Carbon::parse($sale->sale_date)->format('Y-m-d') }}">
                            <p class="mt-2 text-[11px] text-slate-400">Changing the date does not change the invoice number.</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ============ Right: totals & payment ============ -->
            <div class="xl:col-span-4 xl:sticky xl:top-[5.5rem]">
                <div class="ed-card overflow-hidden">
                    <div class="relative overflow-hidden bg-gradient-to-br from-slate-900 via-slate-900 to-teal-900 px-6 py-6 text-white">
                        <div class="absolute -top-16 -right-16 w-48 h-48 rounded-full bg-teal-400/20 blur-2xl"></div>
                        <p class="relative text-[11px] font-semibold uppercase tracking-[.16em] text-teal-200/80">New amount payable</p>
                        <p class="relative mt-1 text-4xl font-bold tracking-tight tabular-nums" id="ed_total">{{ $cur }}0.00</p>
                        <div class="relative mt-4 flex items-center justify-between text-sm">
                            <span class="text-slate-300">Difference vs original</span>
                            <span class="font-semibold tabular-nums" id="ed_diff">{{ $cur }}0.00</span>
                        </div>
                    </div>

                    <div class="p-6 space-y-5">
                        <div class="space-y-3 text-sm">
                            <div class="flex justify-between"><span class="text-slate-500">Items total</span><span class="font-semibold text-slate-800 tabular-nums" id="ed_items_total">{{ $cur }}0.00</span></div>
                            @foreach([['discount', 'Discount', $discountPct, 'text-rose-600'], ['sgst', 'SGST', $sgstPct, 'text-slate-700'], ['cgst', 'CGST', $cgstPct, 'text-slate-700']] as [$key, $label, $val, $tone])
                                <div class="flex justify-between items-center gap-3">
                                    <span class="text-slate-500">{{ $label }}</span>
                                    <div class="flex items-center gap-2">
                                        <div class="relative"><input type="number" id="ed_{{ $key }}_pct" value="{{ $val }}" min="0" max="100" step="any" class="pct-input ed-input !pr-6"><span class="absolute right-2 top-1/2 -translate-y-1/2 text-[11px] text-slate-400">%</span></div>
                                        <span class="w-24 text-right font-semibold {{ $tone }} tabular-nums" id="ed_{{ $key }}_amt">{{ $cur }}0.00</span>
                                    </div>
                                </div>
                            @endforeach
                            <p class="text-[11px] text-slate-400">Prices are tax-inclusive; GST is shown from the net amount (same as the POS).</p>
                        </div>

                        <div class="h-px bg-slate-100"></div>

                        <div>
                            <span class="ed-label">Payment method</span>
                            <div class="flex gap-2">
                                @foreach(['cash' => ['fa-money-bill-wave', 'Cash'], 'card' => ['fa-credit-card', 'Card'], 'online' => ['fa-qrcode', 'Online']] as $m => [$icon, $lbl])
                                    <button type="button" class="pay-opt {{ $sale->payment_method === $m ? 'is-active' : '' }}" data-method="{{ $m }}"><i class="fas {{ $icon }}"></i>{{ $lbl }}</button>
                                @endforeach
                            </div>
                            <input type="hidden" id="ed_payment_method" value="{{ $sale->payment_method }}">
                        </div>

                        <div>
                            <span class="ed-label">Amount received</span>
                            <div class="relative">
                                <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 font-semibold">{{ $cur }}</span>
                                <input type="number" id="ed_paid" step="0.01" min="0" value="{{ number_format($sale->paid_amount, 2, '.', '') }}" class="ed-input !pl-9 !py-3 !text-lg font-bold text-right tabular-nums">
                            </div>
                            <div class="mt-2 flex justify-between text-xs">
                                <span id="ed_paid_auto" class="text-teal-700"><i class="fas fa-link text-[10px]"></i> Follows the total</span>
                                <button type="button" id="ed_paid_exact" class="hidden font-semibold text-teal-700 hover:text-teal-800">Set to exact amount</button>
                                <span class="text-slate-500">Change: <span class="font-semibold text-slate-800 tabular-nums" id="ed_change">{{ $cur }}0.00</span></span>
                            </div>
                        </div>

                        <button type="button" id="ed_save" @disabled($hasReturns)
                                class="w-full inline-flex items-center justify-center gap-2 rounded-xl py-3.5 px-4 text-base font-semibold text-white bg-gradient-to-b from-teal-500 to-teal-600 shadow-lg shadow-teal-600/30 hover:brightness-105 transition disabled:opacity-50 disabled:cursor-not-allowed">
                            <i class="fas fa-check-circle"></i> Save Invoice Changes
                        </button>
                        <a href="{{ route('sales.show', $sale) }}" class="block text-center text-sm font-medium text-slate-500 hover:text-slate-700">Cancel</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Batch picker -->
    <div id="ed_batch_modal" class="fixed z-50 inset-0 overflow-y-auto hidden" role="dialog" aria-modal="true" aria-labelledby="ed_batch_title">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="fixed inset-0 bg-slate-900/55 backdrop-blur-sm" id="ed_batch_backdrop"></div>
            <div class="relative w-full max-w-2xl bg-white rounded-2xl shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100">
                    <h3 class="text-base font-semibold text-slate-900" id="ed_batch_title">Select batch</h3>
                    <button type="button" class="w-8 h-8 grid place-items-center rounded-lg text-slate-400 hover:bg-slate-100" id="ed_batch_close" aria-label="Close"><i class="fas fa-times"></i></button>
                </div>
                <div class="px-6 py-4 overflow-x-auto">
                    <table class="min-w-full">
                        <thead><tr><th>Batch</th><th>Expiry</th><th>Available</th><th>Sale Price</th><th></th></tr></thead>
                        <tbody id="ed_batch_body"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>
    $(function () {
        $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });

        const currSym = @json($cur);
        const originalTotal = {{ (float) $sale->total_amount }};
        const locked = @json($hasReturns);
        const batchesUrl = @json(route('sales.batches', $sale));
        const saveUrl = @json(route('sales.update_invoice', $sale));
        const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const money = v => currSym + (Math.round(v * 100) / 100).toFixed(2);

        let cart = @json($items);
        let net = 0;
        // "Amount received" follows the total automatically until the user types their own amount
        // (e.g. cash tendered with change); "Set to exact amount" switches following back on.
        let paidManual = false;
        let initialised = false;

        // ---------- cart rendering ----------
        function render() {
            let html = '';
            if (cart.length === 0) {
                html = `<tr><td colspan="7"><div class="py-10 text-center text-sm text-slate-500">
                            <i class="fas fa-cart-shopping text-2xl text-slate-300"></i><p class="mt-2 font-semibold text-slate-700">No items</p>
                            <p class="text-xs text-slate-400">An invoice needs at least one item. Search above to add one.</p></div></td></tr>`;
            }
            cart.forEach((it, i) => {
                const strips = it.quantity / it.medicines_per_strip;
                const changed = it.original_qty !== undefined && it.quantity !== it.original_qty;
                html += `<tr>
                    <td><p class="font-semibold text-slate-800">${esc(it.name)}${it.original_qty === undefined ? ' <span class="ml-1 rounded-full bg-sky-100 text-sky-700 px-1.5 py-0.5 text-[10px] font-semibold align-middle">New</span>' : ''}</p>
                        <p class="text-[11px] text-slate-400">${it.medicines_per_strip} per strip · max ${it.max_qty}${it.original_qty !== undefined ? ' · was ' + it.original_qty : ''}</p></td>
                    <td><span class="font-mono text-xs text-slate-600 bg-slate-100 rounded-md px-2 py-1">${esc(it.batch || '—')}</span></td>
                    <td class="text-right"><input type="number" class="price-input rounded-md border-gray-300 text-sm" data-i="${i}" value="${it.price.toFixed(2)}" min="0" step="0.01" ${locked ? 'disabled' : ''}></td>
                    <td class="text-center"><input type="number" class="strip-input rounded-md border-gray-300 text-sm" data-i="${i}" value="${Number.isInteger(strips) ? strips : strips.toFixed(2)}" min="0" step="any" ${locked ? 'disabled' : ''}></td>
                    <td class="text-center"><input type="number" class="qty-input rounded-md border-gray-300 text-sm ${changed ? '!border-amber-400 !bg-amber-50' : ''}" data-i="${i}" value="${it.quantity}" min="1" max="${it.max_qty}" ${locked ? 'disabled' : ''}></td>
                    <td class="text-right font-semibold text-slate-900 tabular-nums row-total">${money(it.price * it.quantity)}</td>
                    <td class="text-right">${locked ? '' : `<button type="button" class="w-8 h-8 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 grid place-items-center ml-auto rm" data-i="${i}" title="Remove"><i class="fas fa-trash-can text-sm"></i></button>`}</td>
                </tr>`;
            });
            $('#ed_body').html(html);
            $('#ed_count').text(cart.length);
            totals();
        }

        function totals() {
            const itemsTotal = cart.reduce((s, it) => s + it.price * it.quantity, 0);
            const dPct = parseFloat($('#ed_discount_pct').val()) || 0;
            const sPct = parseFloat($('#ed_sgst_pct').val()) || 0;
            const cPct = parseFloat($('#ed_cgst_pct').val()) || 0;
            const discount = itemsTotal * dPct / 100;
            net = Math.max(0, itemsTotal - discount);
            const tax = net - net / (1 + (sPct + cPct) / 100);
            const totalPct = sPct + cPct;
            $('#ed_items_total').text(money(itemsTotal));
            $('#ed_discount_amt').text(money(discount));
            $('#ed_sgst_amt').text(money(totalPct ? tax * sPct / totalPct : 0));
            $('#ed_cgst_amt').text(money(totalPct ? tax * cPct / totalPct : 0));
            $('#ed_total').text(money(net));
            const diff = net - originalTotal;
            $('#ed_diff').text((diff > 0 ? '+' : diff < 0 ? '−' : '') + money(Math.abs(diff)))
                .toggleClass('text-amber-300', diff > 0.004).toggleClass('text-emerald-300', diff < -0.004);
            // Keep the recorded amount on first load; afterwards follow the total unless typed manually.
            if (initialised && !paidManual) {
                $('#ed_paid').val(net.toFixed(2));
            }
            $('#ed_paid_auto').toggleClass('hidden', paidManual);
            $('#ed_paid_exact').toggleClass('hidden', !paidManual);
            change();
        }

        function change() {
            const paid = parseFloat($('#ed_paid').val()) || 0;
            $('#ed_change').text(money(Math.max(0, paid - net)));
        }

        // ---------- inline edits ----------
        $(document).on('input', '.qty-input', function () {
            const it = cart[$(this).data('i')];
            let q = parseInt($(this).val());
            if (isNaN(q)) return;
            if (q > it.max_qty) { q = it.max_qty; $(this).val(q); }
            if (q < 1) return;
            it.quantity = q;
            const s = q / it.medicines_per_strip;
            $(this).closest('tr').find('.strip-input').val(Number.isInteger(s) ? s : s.toFixed(2));
            $(this).closest('tr').find('.row-total').text(money(it.price * q));
            totals();
        });
        $(document).on('change', '.qty-input', function () { if (!(parseInt($(this).val()) >= 1)) $(this).val(1).trigger('input'); });
        $(document).on('input', '.strip-input', function () {
            const it = cart[$(this).data('i')];
            const s = parseFloat($(this).val());
            if (isNaN(s)) return;
            let q = Math.max(1, Math.round(s * it.medicines_per_strip));
            if (q > it.max_qty) q = it.max_qty;
            it.quantity = q;
            $(this).closest('tr').find('.qty-input').val(q);
            $(this).closest('tr').find('.row-total').text(money(it.price * q));
            totals();
        });
        $(document).on('input', '.price-input', function () {
            const it = cart[$(this).data('i')];
            const p = parseFloat($(this).val());
            if (isNaN(p) || p < 0) return;
            it.price = p;
            $(this).closest('tr').find('.row-total').text(money(p * it.quantity));
            totals();
        });
        $(document).on('click', '.rm', function () { cart.splice($(this).data('i'), 1); render(); });
        $('#ed_discount_pct, #ed_sgst_pct, #ed_cgst_pct').on('input', totals);
        $('#ed_paid').on('input', function () { paidManual = true; totals(); });
        $('#ed_paid_exact').on('click', function () { paidManual = false; $('#ed_paid').val(net.toFixed(2)); totals(); });
        $('.pay-opt').on('click', function () {
            if (locked) return;
            $('.pay-opt').removeClass('is-active'); $(this).addClass('is-active');
            $('#ed_payment_method').val($(this).data('method'));
        });

        // ---------- add medicine ----------
        $('#ed_med_search').on('input', function () {
            const q = $(this).val();
            if (q.length < 2) { $('#ed_med_results').addClass('hidden'); return; }
            $.get('/api/medicine/search', { q }, function (data) {
                const html = data.length === 0
                    ? '<div class="px-3 py-6 text-center text-sm text-slate-500">No medicines found.</div>'
                    : data.map(m => `<div class="ed-result ed-med" data-id="${esc(m.id)}" data-name="${esc(m.name)}">
                            <span class="w-8 h-8 rounded-lg bg-teal-50 text-teal-600 grid place-items-center shrink-0"><i class="fas fa-capsules text-sm"></i></span>
                            <div class="min-w-0 flex-1"><p class="text-sm font-semibold text-slate-800 truncate">${esc(m.name)}</p><p class="text-xs text-slate-500 truncate">${esc(m.generic_name || 'N/A')}</p></div></div>`).join('');
                $('#ed_med_results').html(html).removeClass('hidden');
            });
        });

        $(document).on('click', '.ed-med', function () {
            const medId = $(this).data('id'), medName = $(this).data('name');
            $('#ed_med_search').val(''); $('#ed_med_results').addClass('hidden');
            $.get(batchesUrl, { medicine_id: medId }, function (batches) {
                if (batches.length === 0) { showError('No stock of ' + medName + ' in this invoice\'s branch.'); return; }
                $('#ed_batch_title').text('Select batch · ' + medName);
                const soon = Date.now() + 30 * 864e5;
                $('#ed_batch_body').html(batches.map(b => {
                    const inCart = cart.some(c => c.stock_id === b.id);
                    const expiring = b.expiry_date && new Date(b.expiry_date).getTime() <= soon;
                    return `<tr class="${expiring ? 'bg-amber-50/60' : ''}">
                        <td><span class="font-mono text-xs font-semibold text-slate-700 bg-slate-100 rounded-md px-2 py-1">${esc(b.batch_number || '—')}</span></td>
                        <td>${expiring ? `<span class="inline-flex items-center gap-1 rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-xs font-semibold"><i class="fas fa-triangle-exclamation text-[10px]"></i> ${esc(b.expiry_date)}</span>` : esc(b.expiry_date || 'N/A')}</td>
                        <td class="font-semibold tabular-nums">${b.available}</td>
                        <td class="font-semibold text-teal-700 tabular-nums">${money(b.sale_price)}</td>
                        <td class="text-right">${inCart ? '<span class="text-xs text-slate-400">Already on invoice</span>' :
                            `<button type="button" class="ed-add inline-flex items-center gap-1.5 rounded-lg bg-gradient-to-b from-teal-500 to-teal-600 text-white px-3 py-1.5 text-xs font-semibold"
                                data-b='${esc(JSON.stringify({ ...b, med_id: medId, med_name: medName }))}'><i class="fas fa-plus text-[10px]"></i> Add</button>`}</td></tr>`;
                }).join(''));
                $('#ed_batch_modal').removeClass('hidden');
            });
        });

        $(document).on('click', '.ed-add', function () {
            const b = JSON.parse($(this).attr('data-b'));
            cart.push({ stock_id: b.id, medicine_id: b.med_id, name: b.med_name, batch: b.batch_number, expiry: b.expiry_date,
                        price: parseFloat(b.sale_price), quantity: 1, max_qty: b.available, medicines_per_strip: b.medicines_per_strip || 1 });
            $('#ed_batch_modal').addClass('hidden');
            render();
        });
        $('#ed_batch_close, #ed_batch_backdrop').on('click', () => $('#ed_batch_modal').addClass('hidden'));

        // ---------- customer link ----------
        $('#ed_cust_search').on('input', function () {
            const q = $(this).val();
            if (q.length < 2) { $('#ed_cust_results').addClass('hidden'); return; }
            $.get('/api/customer/search', { q }, function (data) {
                const html = data.length === 0 ? '<div class="px-3 py-4 text-center text-sm text-slate-500">No customers found.</div>'
                    : data.map(c => `<div class="ed-result ed-cust" data-id="${esc(c.id)}" data-name="${esc(c.name)}" data-phone="${esc(c.phone || '')}" data-address="${esc(c.address || '')}">
                        <span class="w-8 h-8 rounded-full bg-slate-100 text-slate-500 grid place-items-center text-xs font-bold">${esc((c.name || '?').charAt(0).toUpperCase())}</span>
                        <div class="min-w-0"><p class="text-sm font-semibold text-slate-800 truncate">${esc(c.name)}</p><p class="text-xs text-slate-500">${esc(c.phone || 'No phone')}</p></div></div>`).join('');
                $('#ed_cust_results').html(html).removeClass('hidden');
            });
        });
        $(document).on('click', '.ed-cust', function () {
            $('#ed_customer_id').val($(this).data('id'));
            $('#ed_patient_name').val($(this).data('name'));
            if ($(this).data('phone')) $('#ed_patient_phone').val($(this).data('phone'));
            if ($(this).data('address')) $('#ed_patient_address').val($(this).data('address'));
            $('#ed_linked_name').text($(this).data('name')); $('#ed_linked').removeClass('hidden');
            $('#ed_cust_search').val(''); $('#ed_cust_results').addClass('hidden');
        });
        $('#ed_unlink').on('click', function () { $('#ed_customer_id').val(''); $('#ed_linked').addClass('hidden'); });
        $(document).on('click', function (e) {
            if (!$(e.target).closest('#ed_med_search, #ed_med_results').length) $('#ed_med_results').addClass('hidden');
            if (!$(e.target).closest('#ed_cust_search, #ed_cust_results').length) $('#ed_cust_results').addClass('hidden');
        });
        $(document).on('keydown', e => { if (e.key === 'Escape') $('#ed_batch_modal').addClass('hidden'); });

        // ---------- save ----------
        function showError(msg) {
            $('#ed_alert_text').text(msg); $('#ed_alert').removeClass('hidden');
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        $('#ed_save').on('click', function () {
            if (locked) return;
            $('#ed_alert').addClass('hidden');
            if (cart.length === 0) { showError('Add at least one item before saving.'); return; }
            const paid = parseFloat($('#ed_paid').val()) || 0;
            if (net - paid > 0.005) { showError('Amount received is less than the new total (' + money(net) + '). Use “Set to exact amount” or enter the amount paid.'); return; }
            if (!confirm('Save changes to this invoice? Stock will be adjusted for any changed quantities.')) return;

            const btn = $(this);
            btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving…');
            $.ajax({
                url: saveUrl, type: 'PUT', contentType: 'application/json',
                data: JSON.stringify({
                    sale_date: $('#ed_sale_date').val(),
                    customer_id: $('#ed_customer_id').val() || null,
                    patient_name: $('#ed_patient_name').val(),
                    patient_phone: $('#ed_patient_phone').val(),
                    patient_address: $('#ed_patient_address').val(),
                    doctor_name: $('#ed_doctor_name').val(),
                    doctor_address: $('#ed_doctor_address').val(),
                    discount_pct: parseFloat($('#ed_discount_pct').val()) || 0,
                    sgst_pct: parseFloat($('#ed_sgst_pct').val()) || 0,
                    cgst_pct: parseFloat($('#ed_cgst_pct').val()) || 0,
                    payment_method: $('#ed_payment_method').val(),
                    paid_amount: paid,
                    items: cart.map(it => ({ stock_id: it.stock_id, quantity: it.quantity, sale_price: it.price })),
                }),
                success: res => { window.location.href = res.redirect; },
                error: xhr => {
                    btn.prop('disabled', false).html('<i class="fas fa-check-circle"></i> Save Invoice Changes');
                    const r = xhr.responseJSON || {};
                    showError(r.errors ? Object.values(r.errors).flat().join(' ') : (r.message || 'Could not save the invoice.'));
                },
            });
        });

        render();
        initialised = true;
    });
    </script>
</x-admin-layout>
