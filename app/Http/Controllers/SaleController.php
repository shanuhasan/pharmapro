<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\Stock;
use App\Models\StockLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class SaleController extends Controller
{
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $data = Sale::with(['branch', 'customer'])->select('sales.*')->latest();
            return DataTables::of($data)
                ->addIndexColumn()
                ->addColumn('branch', function($row){
                    return $row->branch ? $row->branch->name : 'N/A';
                })
                ->addColumn('customer', function($row){
                    $name = $row->customer_name ?: ($row->customer ? $row->customer->name : null);
                    if ($name) {
                        return $row->customer ? $name : $name . ' (Walk-in)';
                    }
                    return 'Walk-in Customer';
                })
                ->editColumn('total_amount', function($row){
                    return setting('currency_symbol', '₹') . number_format($row->total_amount, 2);
                })
                ->editColumn('sale_date', function($row){
                    return \Carbon\Carbon::parse($row->sale_date)->format('Y-m-d');
                })
                ->addColumn('action', function($row){
                       $showUrl = route('sales.show', $row->id);
                       $printUrl = route('invoice.print', $row->id);
                       $currentName = $row->customer_name ?: ($row->customer ? $row->customer->name : '');
                       $currentPhone = $row->customer_phone ?: ($row->customer ? $row->customer->phone : '');
                       $currentAddress = $row->customer_address ?: ($row->customer ? $row->customer->address : '');
                       $currentDoctor = $row->doctor_name ?? '';
                       $currentDoctorAddress = $row->doctor_address ?? '';

                       $btn = '<a href="'.$showUrl.'" class="text-indigo-600 hover:text-indigo-900 mr-3" title="View"><i class="fas fa-eye"></i> View</a>';
                       $btn .= '<a href="'.route('sales.edit', $row->id).'" class="text-amber-600 hover:text-amber-800 mr-3" title="Edit invoice items, totals and payment"><i class="fas fa-pen-to-square"></i> Edit</a>';
                       $btn .= '<button type="button" class="text-blue-600 hover:text-blue-900 mr-3 edit-patient-btn" '
                           . 'data-id="'.$row->id.'" '
                           . 'data-invoice="'.e($row->invoice_number).'" '
                           . 'data-name="'.e($currentName).'" '
                           . 'data-phone="'.e($currentPhone).'" '
                           . 'data-address="'.e($currentAddress).'" '
                           . 'data-doctor="'.e($currentDoctor).'" '
                           . 'data-doctor-address="'.e($currentDoctorAddress).'" '
                           . 'data-customer-id="'.($row->customer_id ?? '').'" '
                           . 'title="Edit Patient"><i class="fas fa-user-edit"></i> Edit Patient</button>';
                       $btn .= '<a href="'.$printUrl.'" target="_blank" class="text-green-600 hover:text-green-900" title="Print"><i class="fas fa-print"></i> Print</a>';
                       return $btn;
                })
                ->rawColumns(['action'])
                ->make(true);
        }
        return view('sales.index');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'customer_id' => 'nullable|exists:customers,id',
            'subtotal' => 'required|numeric|min:0',
            'discount' => 'required|numeric|min:0',
            'tax' => 'required|numeric|min:0',
            'total_amount' => 'required|numeric|min:0',
            'paid_amount' => 'required|numeric|min:0',
            'change_amount' => 'required|numeric|min:0',
            'payment_method' => 'required|in:cash,card,online',
            'items' => 'required|array|min:1',
            'items.*.medicine_id' => 'required|exists:medicines,id',
            'items.*.stock_id' => 'required|exists:stock,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.sale_price' => 'required|numeric|min:0',
            'items.*.total' => 'required|numeric|min:0',
            'sale_date' => 'nullable|date',
        ]);

        DB::beginTransaction();
        try {
            // We will store manual customer directly in the sales table
            $customerName = null;
            $customerPhone = null;
            $customerAddress = null;
            
            if (empty($request->customer_id) && !empty($request->new_customer_name)) {
                $customerName = $request->new_customer_name;
                $customerPhone = $request->new_customer_phone ?? null;
                $customerAddress = $request->new_customer_address ?? null;
            }

            $branchId = (auth()->user()->role === 'admin' && $request->has('branch_id')) 
                ? $request->branch_id 
                : auth()->user()->branch_id;
            
            // Generate Invoice Number
            $saleDate = $request->sale_date ? \Carbon\Carbon::parse($request->sale_date) : now();
            $prefix = setting('invoice_prefix', 'INV-');
            $dateStr = $saleDate->format('Ymd');
            $lastSale = Sale::whereDate('sale_date', $saleDate->format('Y-m-d'))->where('branch_id', $branchId)->count();
            $invoiceNumber = $prefix . $branchId . '-' . $dateStr . '-' . str_pad($lastSale + 1, 3, '0', STR_PAD_LEFT);

            // Create Sale Record
            $sale = Sale::create([
                'branch_id' => $branchId,
                'customer_id' => $request->customer_id,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'customer_address' => $customerAddress,
                'doctor_name' => $request->doctor_name ?? null,
                'doctor_address' => $request->doctor_address ?? null,
                'invoice_number' => $invoiceNumber,
                'sale_date' => $saleDate->format('Y-m-d'),
                'subtotal' => $request->subtotal,
                'discount' => $request->discount,
                'tax' => $request->tax,
                'total_amount' => $request->total_amount,
                'paid_amount' => $request->paid_amount,
                'change_amount' => $request->change_amount,
                'payment_method' => $request->payment_method,
                'status' => 'completed',
                'created_by' => auth()->id(),
            ]);

            // Create Items & Deduct Stock
            foreach ($request->items as $item) {
                // Fetch stock
                $stock = Stock::findOrFail($item['stock_id']);
                
                // Safety check
                if ($stock->quantity < $item['quantity']) {
                    throw new \Exception("Insufficient stock for batch " . $stock->batch_number);
                }

                $oldQty = $stock->quantity;
                $stock->quantity -= $item['quantity'];
                $stock->save();

                SaleItem::create([
                    'sale_id' => $sale->id,
                    'medicine_id' => $item['medicine_id'],
                    'stock_id' => $stock->id,
                    'batch_number' => $stock->batch_number,
                    'quantity' => $item['quantity'],
                    'sale_price' => $item['sale_price'],
                    'discount' => 0, // Item level discount
                    'total' => $item['total'],
                ]);

                // Log Stock
                StockLog::create([
                    'stock_id' => $stock->id,
                    'user_id' => auth()->id(),
                    'type' => 'transfer_out', // Effectively an outgoing movement
                    'quantity_changed' => -$item['quantity'],
                    'previous_quantity' => $oldQty,
                    'new_quantity' => $stock->quantity,
                    'reason' => "Sale Checkout Invoice " . $invoiceNumber,
                    'reference_id' => $sale->id,
                ]);
            }

            DB::commit();
            return response()->json([
                'success' => true, 
                'message' => 'Sale completed successfully.', 
                'invoice_number' => $invoiceNumber,
                'sale_id' => $sale->id
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }
    
    public function show(Sale $sale)
    {
        $sale->load(['saleItems.medicine', 'customer', 'branch']);
        return view('sales.show', compact('sale'));
    }

    public function edit(Sale $sale)
    {
        $this->authorizeBranch($sale);
        $sale->load(['customer', 'branch', 'saleItems.medicine', 'saleItems.stock']);

        $hasReturns = SaleReturn::where('sale_id', $sale->id)->exists();

        // Cart rows for the editor. "max_qty" counts the quantity already sold on this invoice,
        // because editing gives that stock back before taking the new quantity.
        $items = $sale->saleItems->map(fn ($item) => [
            'stock_id' => $item->stock_id,
            'medicine_id' => $item->medicine_id,
            'name' => $item->medicine->name ?? 'Medicine #' . $item->medicine_id,
            'batch' => $item->batch_number,
            'expiry' => optional($item->stock)->expiry_date,
            'price' => (float) $item->sale_price,
            'quantity' => (int) $item->quantity,
            'original_qty' => (int) $item->quantity,
            'max_qty' => (int) (optional($item->stock)->quantity ?? 0) + (int) $item->quantity,
            'medicines_per_strip' => (int) ($item->medicine->medicines_per_strip ?? 1) ?: 1,
        ])->values();

        // Rebuild the percentages from the stored amounts (prices are tax-inclusive, as in the POS).
        $itemsTotal = (float) $sale->saleItems->sum('total');
        $net = (float) $sale->total_amount;
        $taxable = $net - (float) $sale->tax;
        $discountPct = $itemsTotal > 0 ? round((float) $sale->discount / $itemsTotal * 100, 2) : 0;
        $taxPct = $taxable > 0 ? round((float) $sale->tax / $taxable * 100, 2) : 0;

        return view('sales.edit', [
            'sale' => $sale,
            'items' => $items,
            'hasReturns' => $hasReturns,
            'discountPct' => $discountPct,
            'sgstPct' => round($taxPct / 2, 2),
            'cgstPct' => round($taxPct / 2, 2),
        ]);
    }

    /**
     * In-stock batches of a medicine in the invoice's own branch (for adding items while editing).
     */
    public function batches(Request $request, Sale $sale)
    {
        $this->authorizeBranch($sale);
        $request->validate(['medicine_id' => 'required|integer']);

        $stocks = Stock::with('medicine')
            ->where('branch_id', $sale->branch_id)
            ->where('medicine_id', $request->medicine_id)
            ->orderBy('expiry_date')
            ->get();

        $onInvoice = $sale->saleItems()->pluck('quantity', 'stock_id');

        return response()->json($stocks->map(fn ($s) => [
            'id' => $s->id,
            'batch_number' => $s->batch_number,
            'expiry_date' => $s->expiry_date,
            'sale_price' => (float) $s->sale_price,
            'available' => (int) $s->quantity + (int) ($onInvoice[$s->id] ?? 0),
            'medicines_per_strip' => (int) ($s->medicine->medicines_per_strip ?? 1) ?: 1,
        ])->filter(fn ($b) => $b['available'] > 0)->values());
    }

    /**
     * Full invoice edit: items, quantities, prices, discount, GST, payment, date and patient details.
     * Stock is adjusted by the difference between the old and new quantities, with a stock log per change.
     */
    public function updateInvoice(Request $request, Sale $sale)
    {
        $this->authorizeBranch($sale);

        $data = $request->validate([
            'sale_date' => 'required|date',
            'customer_id' => 'nullable|exists:customers,id',
            'patient_name' => 'nullable|string|max:255',
            'patient_phone' => 'nullable|string|max:50',
            'patient_address' => 'nullable|string|max:1000',
            'doctor_name' => 'nullable|string|max:255',
            'doctor_address' => 'nullable|string|max:1000',
            'discount_pct' => 'required|numeric|min:0|max:100',
            'sgst_pct' => 'required|numeric|min:0|max:100',
            'cgst_pct' => 'required|numeric|min:0|max:100',
            'payment_method' => 'required|in:cash,card,online',
            'paid_amount' => 'required|numeric|min:0',
            'items' => 'required|array|min:1',
            'items.*.stock_id' => 'required|integer|distinct',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.sale_price' => 'required|numeric|min:0',
        ]);

        if (SaleReturn::where('sale_id', $sale->id)->exists()) {
            return response()->json(['success' => false, 'message' => 'This invoice has a return recorded against it and can no longer be edited.'], 422);
        }

        try {
            DB::transaction(function () use ($data, $sale) {
                $oldQty = $sale->saleItems()->pluck('quantity', 'stock_id')->map(fn ($q) => (int) $q)->all();
                $newQty = collect($data['items'])->mapWithKeys(fn ($i) => [(int) $i['stock_id'] => (int) $i['quantity']])->all();
                $stockIds = array_unique(array_merge(array_keys($oldQty), array_keys($newQty)));

                $stocks = Stock::whereIn('id', $stockIds)->lockForUpdate()->get()->keyBy('id');

                // 1. Validate every requested batch before touching anything.
                foreach ($newQty as $stockId => $qty) {
                    $stock = $stocks->get($stockId);
                    if (!$stock || (int) $stock->branch_id !== (int) $sale->branch_id) {
                        throw new \RuntimeException('A selected batch does not belong to this invoice\'s branch.');
                    }
                    $available = (int) $stock->quantity + ($oldQty[$stockId] ?? 0);
                    if ($qty > $available) {
                        throw new \RuntimeException("Only {$available} available for batch " . ($stock->batch_number ?: '#' . $stock->id) . '.');
                    }
                }

                // 2. Apply only the difference per batch, logging each change.
                foreach ($stockIds as $stockId) {
                    $diff = ($newQty[$stockId] ?? 0) - ($oldQty[$stockId] ?? 0);
                    $stock = $stocks->get($stockId);
                    if ($diff === 0 || !$stock) {
                        continue;
                    }
                    $previous = (int) $stock->quantity;
                    $stock->quantity = $previous - $diff;
                    $stock->save();

                    StockLog::create([
                        'stock_id' => $stock->id,
                        'user_id' => auth()->id(),
                        'type' => $diff > 0 ? 'transfer_out' : 'adjustment',
                        'quantity_changed' => -$diff,
                        'previous_quantity' => $previous,
                        'new_quantity' => $stock->quantity,
                        'reason' => 'Invoice ' . $sale->invoice_number . ' edited',
                        'reference_id' => $sale->id,
                    ]);
                }

                // 3. Recreate the line items and recompute totals on the server (tax-inclusive prices, as in the POS).
                $sale->saleItems()->delete();
                $cartTotal = 0;
                foreach ($data['items'] as $item) {
                    $stock = $stocks->get((int) $item['stock_id']);
                    $lineTotal = round($item['sale_price'] * $item['quantity'], 2);
                    $cartTotal += $lineTotal;
                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'medicine_id' => $stock->medicine_id,
                        'stock_id' => $stock->id,
                        'batch_number' => $stock->batch_number,
                        'quantity' => $item['quantity'],
                        'sale_price' => $item['sale_price'],
                        'discount' => 0,
                        'total' => $lineTotal,
                    ]);
                }

                $discount = round($cartTotal * $data['discount_pct'] / 100, 2);
                $net = round($cartTotal - $discount, 2);
                $taxRate = ($data['sgst_pct'] + $data['cgst_pct']) / 100;
                $tax = round($net - $net / (1 + $taxRate), 2);
                $paid = round((float) $data['paid_amount'], 2);

                if ($net - $paid > 0.005) {
                    throw new \RuntimeException('Paid amount (' . number_format($paid, 2) . ') is less than the new total (' . number_format($net, 2) . ').');
                }

                // Patient details: a linked customer fills blanks, as in the patient-only edit.
                $name = $data['patient_name'] ?? null;
                $phone = $data['patient_phone'] ?? null;
                $address = $data['patient_address'] ?? null;
                if (!empty($data['customer_id']) && empty($name)) {
                    $customer = \App\Models\Customer::find($data['customer_id']);
                    $name = $customer?->name;
                    $phone = $phone ?: $customer?->phone;
                    $address = $address ?: $customer?->address;
                }

                $sale->update([
                    'sale_date' => $data['sale_date'],
                    'customer_id' => $data['customer_id'] ?? null,
                    'customer_name' => $name,
                    'customer_phone' => $phone,
                    'customer_address' => $address,
                    'doctor_name' => $data['doctor_name'] ?? null,
                    'doctor_address' => $data['doctor_address'] ?? null,
                    'subtotal' => round($cartTotal - $tax, 2),
                    'discount' => $discount,
                    'tax' => $tax,
                    'total_amount' => $net,
                    'paid_amount' => $paid,
                    'change_amount' => round(max(0, $paid - $net), 2),
                    'payment_method' => $data['payment_method'],
                ]);
            });
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        session()->flash('success', 'Invoice ' . $sale->invoice_number . ' updated. Stock has been adjusted.');

        return response()->json(['success' => true, 'redirect' => route('sales.show', $sale)]);
    }

    /**
     * Admins may edit any branch's invoices; other roles only their own branch.
     */
    private function authorizeBranch(Sale $sale): void
    {
        $user = auth()->user();
        if ($user->role !== 'admin' && (int) $user->branch_id !== (int) $sale->branch_id) {
            abort(403, 'You can only edit invoices of your own branch.');
        }
    }

    public function update(Request $request, Sale $sale)
    {
        $request->validate([
            'customer_id' => 'nullable|exists:customers,id',
            'customer_name' => 'nullable|string|max:255',
            'patient_name' => 'nullable|string|max:255',
            'customer_phone' => 'nullable|string|max:50',
            'patient_phone' => 'nullable|string|max:50',
            'customer_address' => 'nullable|string|max:1000',
            'patient_address' => 'nullable|string|max:1000',
            'doctor_name' => 'nullable|string|max:255',
            'doctor_address' => 'nullable|string|max:1000',
        ]);

        $patientName = $request->input('patient_name', $request->input('customer_name'));
        $patientPhone = $request->input('patient_phone', $request->input('customer_phone'));
        $patientAddress = $request->input('patient_address', $request->input('customer_address'));
        $customerId = $request->filled('customer_id') ? $request->customer_id : null;

        // If a customer_id is supplied and name is blank, default to that customer's details
        if ($customerId && empty($patientName)) {
            $customer = \App\Models\Customer::find($customerId);
            if ($customer) {
                $patientName = $customer->name;
                if (empty($patientPhone)) $patientPhone = $customer->phone;
                if (empty($patientAddress)) $patientAddress = $customer->address;
            }
        }

        $sale->update([
            'customer_id' => $customerId,
            'customer_name' => $patientName,
            'customer_phone' => $patientPhone,
            'customer_address' => $patientAddress,
            'doctor_name' => $request->doctor_name,
            'doctor_address' => $request->doctor_address,
        ]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Invoice patient details updated successfully.',
                'sale' => $sale->fresh(['customer'])
            ]);
        }

        return redirect()->route('sales.show', $sale)->with('success', 'Invoice patient details updated successfully.');
    }
}
