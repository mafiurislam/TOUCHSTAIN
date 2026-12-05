<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DeliverySetting;
use App\Models\InventoryLog;
use App\Models\Order;
use App\Models\Product;
use App\Services\Delivery\DeliveryManager;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    /**
     * Orders listing with comprehensive filters
     */
    public function index(Request $request)
    {
        Order::ensureAdminSeenColumn();

        // Read-only on GET so browser prefetch / speculation NEVER clears notifications prematurely.
        // Notifications are cleared explicitly via POST /admin/orders/mark-seen once the Orders page is visible.
        $isDefaultOrdersView = !$request->filled('status')
            && !$request->filled('payment_status')
            && !$request->filled('search')
            && !$request->filled('date_from')
            && !$request->filled('date_to');

        $newlySeenOrderIds = $isDefaultOrdersView ? Order::getUnseenIds() : [];

        $query = Order::with(['items.product', 'user', 'shipment'])->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('order_status', $request->input('status'));
        } else {
            // Exclude unconfirmed checkout attempts from default view
            $query->whereNotIn('order_status', ['unconfirmed']);
        }

        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->input('payment_status'));
        }

        if ($request->filled('search')) {
            $s = trim($request->input('search'));
            $query->where(function ($q) use ($s) {
                $q->where('id', $s)
                  ->orWhere('contact_person_name', 'like', "%{$s}%")
                  ->orWhere('contact_person_number', 'like', "%{$s}%")
                  ->orWhereHas('user', function ($uq) use ($s) {
                      $uq->where('name', 'like', "%{$s}%")
                         ->orWhere('phone', 'like', "%{$s}%")
                         ->orWhere('email', 'like', "%{$s}%");
                  });
            });
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->input('date_to'));
        }

        $orders = $query->paginate(20)->withQueryString();

        $statusCounts = [
            'all' => Order::whereNotIn('order_status', ['unconfirmed'])->count(),
            'pending' => Order::where('order_status', 'pending')->count(),
            'confirmed' => Order::where('order_status', 'confirmed')->count(),
            'processing' => Order::where('order_status', 'processing')->count(),
            'out_for_delivery' => Order::where('order_status', 'out_for_delivery')->count(),
            'delivered' => Order::where('order_status', 'delivered')->count(),
            'canceled' => Order::where('order_status', 'canceled')->count(),
            'returned' => Order::where('order_status', 'returned')->count(),
            'unconfirmed' => Order::where('order_status', 'unconfirmed')->count(),
        ];

        return view('admin.orders.index', compact('orders', 'statusCounts', 'newlySeenOrderIds', 'isDefaultOrdersView'));
    }

    /**
     * Live JSON endpoint returning the count of unseen customer orders for dashboard badge polling.
     */
    public function unseenCount()
    {
        return response()->json([
            'status' => true,
            'unseen_count' => Order::getUnseenCount(),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /**
     * Explicitly mark displayed orders as seen when the admin actually opens the Orders page.
     */
    public function markSeen(Request $request)
    {
        Order::ensureAdminSeenColumn();

        $orderIds = $request->input('order_ids', []);
        if (is_array($orderIds) && !empty($orderIds)) {
            Order::markIdsAsSeen($orderIds);
        } else {
            Order::markAllAsSeen();
        }

        return response()->json([
            'status' => true,
            'unseen_count' => Order::getUnseenCount(),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /**
     * View detailed order information
     */
    public function show(Request $request, $id)
    {
        Order::ensureAdminSeenColumn();
        $order = Order::with(['items', 'user', 'shipment.trackingEvents', 'bankTransfer.logs'])->findOrFail($id);

        $isPrefetch = $request->headers->has('Sec-Purpose')
            || $request->headers->has('Purpose')
            || $request->headers->has('X-Purpose')
            || $request->headers->has('X-Moz');

        if (!$isPrefetch && is_null($order->admin_seen_at) && $order->order_status !== 'unconfirmed') {
            $order->update(['admin_seen_at' => now()]);
        }
        $deliverySettings = DeliverySetting::getOrCreate();

        return view('admin.orders.show', compact('order', 'deliverySettings'));
    }

    /**
     * Update order status with stock and tracking synchronization
     */
    public function updateStatus(Request $request, $id)
    {
        $order = Order::with('items')->findOrFail($id);
        $oldStatus = $order->order_status;
        $newStatus = $request->input('order_status', $oldStatus);
        $paymentStatus = $request->input('payment_status', $order->payment_status);
        $adminNote = $request->input('admin_note');

        $order->update([
            'order_status' => $newStatus,
            'payment_status' => $paymentStatus,
            'order_note' => $adminNote ?: $order->order_note,
        ]);

        // Stock Restoration if order is canceled or returned
        if (in_array($newStatus, ['canceled', 'returned']) && !in_array($oldStatus, ['canceled', 'returned'])) {
            foreach ($order->items as $item) {
                $p = Product::find($item->product_id);
                if ($p) {
                    $p->increment('total_stock', $item->quantity);
                    InventoryLog::create([
                        'product_id' => $p->id,
                        'type' => 'order_restore',
                        'quantity' => $item->quantity,
                        'current_stock' => $p->total_stock,
                        'notes' => "Stock restored from canceled/returned Order #{$order->id}",
                        'user_id' => auth()->id(),
                    ]);
                }
            }
        }

        $msg = "Order #{$id} updated to " . str_replace('_', ' ', $newStatus) . "!";

        // Automatically send order to Shiprocket when confirmed or processing
        if (in_array($newStatus, ['confirmed', 'processing'])) {
            try {
                $deliveryManager = app(\App\Services\Delivery\DeliveryManager::class);
                $res = $deliveryManager->driver()->createShipment($order);
                if (!empty($res['success'])) {
                    $msg .= " 🚚 Order sent to Shiprocket & added to Delivery Hub!";
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Shiprocket create shipment on status update notice: ' . $e->getMessage());
            }
        }

        AuditLog::record('Orders', 'Update Status', "Order [#{$id}] status changed from '{$oldStatus}' to '{$newStatus}'");

        return back()->with('success', $msg);
    }

    /**
     * Professional Printable Invoice
     */
    public function invoice($id)
    {
        $order = Order::with(['items.product', 'user', 'shipment'])->findOrFail($id);
        return view('admin.orders.invoice', compact('order'));
    }

    /**
     * Bulk update orders status (or permanently delete when 'final_delete_confirm' is selected)
     */
    public function bulkStatus(Request $request)
    {
        $orderIds = $request->input('order_ids', []);
        $newStatus = $request->input('bulk_status');

        if (empty($orderIds) || empty($newStatus)) {
            return back()->with('error', 'Please select at least one order and an action.');
        }

        if ($newStatus === 'final_delete_confirm') {
            $ordersToDelete = Order::with(['items', 'shipments.trackingEvents', 'returns', 'bankTransfers', 'bankTransferLogs'])
                ->whereIn('id', $orderIds)
                ->get();

            $deletedIds = [];
            foreach ($ordersToDelete as $ord) {
                $deletedIds[] = $ord->id;
                $this->deleteOrderCompletely($ord);
            }

            AuditLog::record('Orders', 'Bulk Delete Orders', 'Permanently deleted ' . count($deletedIds) . ' order(s): #' . implode(', #', $deletedIds));

            return redirect()->route('admin.orders')->with('success', 'Permanently deleted ' . count($deletedIds) . ' order(s)!');
        }

        Order::whereIn('id', $orderIds)->update(['order_status' => $newStatus]);
        AuditLog::record('Orders', 'Bulk Status Update', "Updated " . count($orderIds) . " orders to {$newStatus}");

        return back()->with('success', "Successfully updated " . count($orderIds) . " orders to {$newStatus}!");
    }

    /**
     * Permanently delete an order and all associated child records safely
     */
    protected function deleteOrderCompletely(Order $order): void
    {
        // Cancel Shiprocket shipments gracefully if present
        foreach ($order->shipments as $shipment) {
            if (!empty($shipment->shiprocket_order_id)) {
                try {
                    $deliveryManager = app(\App\Services\Delivery\DeliveryManager::class);
                    $deliveryManager->driver()->cancelShipment($shipment);
                } catch (\Throwable $e) {
                    // Ignore external API cancellation errors and proceed with local deletion
                }
            }
            try {
                $shipment->trackingEvents()->delete();
            } catch (\Throwable $e) {}
            $shipment->delete();
        }

        try {
            $order->returns()->delete();
        } catch (\Throwable $e) {}

        try {
            $order->bankTransferLogs()->delete();
        } catch (\Throwable $e) {}

        try {
            $order->bankTransfers()->delete();
        } catch (\Throwable $e) {}

        $order->items()->delete();
        $order->delete();
    }

    /**
     * Delete an order and its associated shipment and tracking data
     */
    public function destroy(Request $request, $id)
    {
        $order = Order::with(['items', 'shipments.trackingEvents', 'returns', 'bankTransfers', 'bankTransferLogs'])->findOrFail($id);

        $orderId = $order->id;
        $this->deleteOrderCompletely($order);

        AuditLog::record('Orders', 'Delete Order', "Order #{$orderId} permanently deleted by admin");

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => true,
                'message' => "Order #{$orderId} deleted successfully.",
            ]);
        }

        return redirect()->route('admin.orders')->with('success', "Order #{$orderId} deleted permanently!");
    }
}
