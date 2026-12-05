@extends('admin.layouts.master')

@section('title', 'Order Management')

@section('content')

    <div class="admin-card">
        <div class="admin-card-header">
            <div>
                <h1 class="admin-card-title">🧾 Order Management</h1>
                <p style="font-size:12.5px;color:var(--text-muted);margin-top:2px">Track, process, dispatch, and manage invoices for customer orders</p>
            </div>
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                <a href="{{ url('/admin/delivery') }}" class="btn-theme" style="background:#059669">🚚 Shiprocket Logistics →</a>
            </div>
        </div>

        <!-- Status Filter Tabs -->
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px;border-bottom:1px solid var(--border);padding-bottom:14px">
            @php
                $currStatus = request('status', 'all');
            @endphp
            <a href="{{ route('admin.orders') }}" class="btn-secondary {{ $currStatus === 'all' ? 'active-pill' : '' }}" style="{{ $currStatus === 'all' ? 'background:var(--primary);color:#fff;font-weight:700' : '' }}">
                All ({{ $statusCounts['all'] }})
            </a>
            <a href="{{ route('admin.orders', ['status' => 'pending']) }}" class="btn-secondary" style="{{ $currStatus === 'pending' ? 'background:#F59E0B;color:#fff;font-weight:700' : '' }}">
                ⏳ Pending ({{ $statusCounts['pending'] }})
            </a>
            <a href="{{ route('admin.orders', ['status' => 'confirmed']) }}" class="btn-secondary" style="{{ $currStatus === 'confirmed' ? 'background:#3B82F6;color:#fff;font-weight:700' : '' }}">
                ✓ Confirmed ({{ $statusCounts['confirmed'] }})
            </a>
            <a href="{{ route('admin.orders', ['status' => 'processing']) }}" class="btn-secondary" style="{{ $currStatus === 'processing' ? 'background:#8B5CF6;color:#fff;font-weight:700' : '' }}">
                📦 Processing ({{ $statusCounts['processing'] }})
            </a>
            <a href="{{ route('admin.orders', ['status' => 'out_for_delivery']) }}" class="btn-secondary" style="{{ $currStatus === 'out_for_delivery' ? 'background:#06B6D4;color:#fff;font-weight:700' : '' }}">
                🚚 Out for Delivery ({{ $statusCounts['out_for_delivery'] }})
            </a>
            <a href="{{ route('admin.orders', ['status' => 'delivered']) }}" class="btn-secondary" style="{{ $currStatus === 'delivered' ? 'background:#10B981;color:#fff;font-weight:700' : '' }}">
                🏠 Delivered ({{ $statusCounts['delivered'] }})
            </a>
            <a href="{{ route('admin.orders', ['status' => 'canceled']) }}" class="btn-secondary" style="{{ $currStatus === 'canceled' ? 'background:#EF4444;color:#fff;font-weight:700' : '' }}">
                ✕ Canceled ({{ $statusCounts['canceled'] }})
            </a>
            @if(($statusCounts['unconfirmed'] ?? 0) > 0)
                <a href="{{ route('admin.orders', ['status' => 'unconfirmed']) }}" class="btn-secondary" style="{{ $currStatus === 'unconfirmed' ? 'background:#64748B;color:#fff;font-weight:700' : '' }}">
                    ⏸️ Incomplete Checkout ({{ $statusCounts['unconfirmed'] }})
                </a>
            @endif
        </div>

        <!-- Filter Ribbon -->
        <form action="{{ route('admin.orders') }}" method="GET" style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px;background:#F8FAFC;padding:14px;border-radius:12px;border:1px solid var(--border)">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search by Order ID, Customer Name, or Phone..." class="search-input" style="flex:1.5;min-width:220px">
            
            <input type="date" name="date_from" value="{{ request('date_from') }}" style="padding:9px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:13px;background:#fff">
            <input type="date" name="date_to" value="{{ request('date_to') }}" style="padding:9px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:13px;background:#fff">

            <button type="submit" class="btn-theme" style="padding:9px 18px">Filter</button>
            <a href="{{ route('admin.orders') }}" class="btn-secondary">Reset</a>
        </form>

        <!-- Bulk Actions Standalone Form (NO nested forms inside table!) -->
        <form id="bulkStatusForm" action="{{ route('admin.orders.bulk-status') }}" method="POST" onsubmit="return confirmBulkAction()" style="margin-bottom:14px">
            @csrf
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                <span style="font-size:12.5px;font-weight:700;color:#475569">Bulk Actions:</span>
                <select id="bulkStatusSelect" name="bulk_status" required style="padding:7px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:12.5px;background:#fff">
                    <option value="">Select Target Action</option>
                    <option value="confirmed">Mark as Confirmed</option>
                    <option value="processing">Mark as Processing</option>
                    <option value="out_for_delivery">Mark as Out for Delivery</option>
                    <option value="delivered">Mark as Delivered</option>
                    <option value="canceled">Mark as Canceled</option>
                    <option value="final_delete_confirm">🗑️ Final Delete Confirm</option>
                </select>
                <button type="submit" class="btn-secondary" style="padding:7px 14px">Apply to Selected</button>
            </div>
        </form>

        <!-- Orders Table -->
        <div style="overflow-x:auto">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th style="width:30px"><input type="checkbox" id="checkAll" onclick="toggleSelectAll(this)" style="accent-color:var(--primary)"></th>
                        <th>Order #</th>
                        <th>Product</th>
                        <th>Date</th>
                        <th>Customer Info</th>
                        <th>Payment</th>
                        <th>Total Amount</th>
                        <th>Order Status</th>
                        <th>Shipment / Logistics</th>
                        <th style="text-align:right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($orders as $ord)
                        @php
                            $firstItem = $ord->items->first();
                            $prodImg = $firstItem ? $firstItem->product_image : null;
                            if (!$prodImg && $firstItem && $firstItem->product && !empty($firstItem->product->images_list)) {
                                $prodImg = $firstItem->product->images_list[0];
                            }
                            $imgUrl = \App\Models\Product::getProductImageUrl($prodImg);
                            $totalItemsCount = $ord->items->count();
                            $isNewlyArrived = in_array($ord->id, $newlySeenOrderIds ?? []);
                        @endphp
                        <tr style="{{ $isNewlyArrived ? 'background:#FEF2F2;' : '' }}">
                            <td>
                                <input type="checkbox" name="order_ids[]" value="{{ $ord->id }}" form="bulkStatusForm" class="order-checkbox" style="accent-color:var(--primary)">
                            </td>
                            <td style="font-weight:800;font-family:monospace;color:var(--primary)">
                                <a href="{{ route('admin.orders.show', $ord->id) }}" style="color:var(--primary);text-decoration:none">
                                    #{{ $ord->id }}
                                </a>
                                @if($isNewlyArrived)
                                    <span style="display:inline-block;margin-left:5px;background:#EF4444;color:#fff;font-family:'Plus Jakarta Sans',sans-serif;font-size:9.5px;font-weight:800;padding:2px 6px;border-radius:999px;vertical-align:middle;letter-spacing:0.4px">NEW</span>
                                @endif
                            </td>
                            <td>
                                @if($firstItem)
                                    <div style="display:flex;align-items:center;gap:10px;min-width:160px">
                                        <div style="position:relative;width:44px;height:44px;background:#fff;border:1px solid #CBD5E1;border-radius:8px;padding:2px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                                            <img src="{{ $imgUrl }}" alt="{{ $firstItem->product_name }}" style="max-width:100%;max-height:100%;object-fit:contain;border-radius:6px" onerror="this.src='{{ asset('storage/restaurant/touchstains-logo.png') }}'">
                                            @if($totalItemsCount > 1)
                                                <span style="position:absolute;bottom:-4px;right:-4px;background:#01684B;color:#fff;font-size:9px;font-weight:800;padding:1px 5px;border-radius:10px;border:1.5px solid #fff">
                                                    +{{ $totalItemsCount - 1 }}
                                                </span>
                                            @endif
                                        </div>
                                        <div>
                                            <div style="font-weight:700;font-size:12.5px;color:var(--text-primary);max-width:150px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis" title="{{ $firstItem->product_name }}">
                                                {{ $firstItem->product_name }}
                                            </div>
                                            <div style="font-size:11px;color:var(--text-muted)">
                                                Qty: <strong style="color:var(--primary)">{{ $firstItem->quantity }}</strong>
                                                @if($firstItem->product && $firstItem->product->sku)
                                                    • <span style="font-family:monospace">{{ $firstItem->product->sku }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                @else
                                    <span style="font-size:11px;color:var(--text-muted)">No items</span>
                                @endif
                            </td>
                            <td style="font-size:12px;color:var(--text-muted);white-space:nowrap">
                                {{ $ord->created_at ? $ord->created_at->format('d M Y, h:i A') : 'N/A' }}
                            </td>
                            <td>
                                <div style="font-weight:700;font-size:13px">{{ $ord->getCustomerName() }}</div>
                                <div style="font-size:11.5px;color:var(--text-muted)">{{ $ord->getCustomerPhone() }}</div>
                            </td>
                            <td>
                                <div style="font-size:12px;font-weight:700">{{ strtoupper(str_replace('_', ' ', $ord->payment_method)) }}</div>
                                <span style="font-size:10.5px;padding:2px 6px;border-radius:4px;font-weight:700;background:{{ $ord->payment_status === 'paid' ? '#DCFCE7' : '#FEF3C7' }};color:{{ $ord->payment_status === 'paid' ? '#166534' : '#92400E' }}">
                                    {{ strtoupper($ord->payment_status) }}
                                </span>
                            </td>
                            <td style="font-weight:800;font-size:14px">₹{{ number_format($ord->order_amount, 2) }}</td>
                            <td>
                                @php
                                    $st = $ord->order_status;
                                @endphp
                                <span class="status-badge {{ $st === 'delivered' ? 'status-success' : ($st === 'canceled' ? 'status-danger' : ($st === 'confirmed' ? 'status-info' : 'status-warning')) }}">
                                    {{ str_replace('_', ' ', $st) }}
                                </span>
                            </td>
                            <td>
                                @if($ord->shipment)
                                    <div style="font-size:11.5px">
                                        @if($ord->shipment->awb_number)
                                            <span style="font-weight:700;color:#047857">🚚 {{ $ord->shipment->courier_name ?: 'Shiprocket' }}</span>
                                            <div style="font-family:monospace;font-weight:600;color:#334155">{{ $ord->shipment->awb_number }}</div>
                                        @else
                                            <span style="font-weight:700;color:#2563EB">📦 Shiprocket #{{ $ord->shipment->shiprocket_order_id }}</span>
                                            <form action="{{ route('admin.delivery.shipments.generate-awb', $ord->shipment->id) }}" method="POST" style="margin-top:3px">
                                                @csrf
                                                <button type="submit" class="btn-theme" style="padding:2px 8px;font-size:10.5px;background:#2563EB" title="Book Courier & Schedule Pickup">
                                                    🚀 Ship Now
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                @else
                                    <form action="{{ route('admin.delivery.orders.create-shipment', $ord->id) }}" method="POST" style="margin:0">
                                        @csrf
                                        <button type="submit" class="btn-secondary" style="padding:3px 8px;font-size:11px;border-color:#01684B;color:#01684B;font-weight:600" title="Send to Shiprocket">
                                            🚚 To Shiprocket
                                        </button>
                                    </form>
                                @endif
                            </td>
                            <td style="text-align:right">
                                <div style="display:inline-flex;gap:6px;align-items:center">
                                    <a href="{{ route('admin.orders.show', $ord->id) }}" class="btn-secondary" style="padding:5px 10px;font-size:11.5px">Manage</a>
                                    <a href="{{ route('admin.orders.invoice', $ord->id) }}" target="_blank" class="btn-secondary" style="padding:5px 10px;font-size:11.5px" title="Print Invoice (With Scannable Barcode)">🖨️</a>
                                    @if($ord->shipment && $ord->shipment->awb_number)
                                        <a href="{{ route('admin.delivery.shipments.print-label', $ord->shipment->id) }}" target="_blank" class="btn-secondary" style="padding:5px 9px;font-size:11.5px;color:#01684B;border-color:#A7F3D0;background:#F0FDF4" title="Print 4x6 Shipping Label">🏷️</a>
                                    @endif
                                    <button type="button"
                                            class="btn-secondary"
                                            style="padding:5px 9px;font-size:11.5px;color:#DC2626;border-color:#FCA5A5;background:#FEF2F2"
                                            title="Delete Order"
                                            onclick="openDeleteOrderModal({{ $ord->id }}, '{{ addslashes($ord->getCustomerName()) }}', '₹{{ number_format($ord->order_amount, 2) }}', '{{ route('admin.orders.delete', $ord->id) }}')">
                                        🗑️ Delete
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" style="text-align:center;padding:36px;color:#94A3B8">No orders found matching criteria.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div style="margin-top:20px">
            {{ $orders->links() }}
        </div>
    </div>

    <!-- Standalone Order Delete Confirmation Modal -->
    <div id="deleteOrderModal" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,0.55);backdrop-filter:blur(3px);z-index:2000;align-items:center;justify-content:center;padding:16px">
        <div style="background:#fff;border-radius:16px;width:100%;max-width:440px;padding:24px;box-shadow:0 20px 50px rgba(0,0,0,0.25);border:1px solid var(--border)">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
                <h3 style="font-size:17px;font-weight:800;color:#DC2626;margin:0">🗑️ Delete Order <span id="delModalOrderId">#0</span></h3>
                <button type="button" onclick="closeDeleteOrderModal()" style="border:none;background:#F1F5F9;width:30px;height:30px;border-radius:8px;cursor:pointer;font-size:16px;font-weight:800;color:#475569">&times;</button>
            </div>

            <div style="background:#FEF2F2;border:1px solid #FECACA;border-radius:10px;padding:12px 14px;font-size:12.5px;color:#991B1B;margin-bottom:16px;line-height:1.5">
                <div>Customer: <strong id="delModalCustomer">—</strong> • Amount: <strong id="delModalAmount">—</strong></div>
                <div style="margin-top:4px">This order will be <strong>permanently deleted</strong> and will no longer appear in your dashboard.</div>
            </div>

            <form id="singleOrderDeleteForm" action="" method="POST" onsubmit="return validateSingleDeleteConfirm()">
                @csrf
                <div style="margin-bottom:18px">
                    <label for="deleteConfirmSelect" style="display:block;font-size:12.5px;font-weight:700;color:#1E293B;margin-bottom:6px">
                        Select Confirmation Option *
                    </label>
                    <select id="deleteConfirmSelect" name="delete_confirmation" required onchange="onDeleteConfirmSelectChange()" style="width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:10px;font-size:13.5px;font-weight:600;background:#F8FAFC;color:#0F172A">
                        <option value="">-- Select Option --</option>
                        <option value="final_delete_confirm">Final Delete Confirm</option>
                    </select>
                </div>

                <div style="display:flex;gap:10px;justify-content:flex-end">
                    <button type="button" onclick="closeDeleteOrderModal()" class="btn-secondary" style="padding:9px 16px">Cancel</button>
                    <button type="submit" id="confirmDeleteSubmitBtn" disabled class="btn-theme" style="background:#DC2626;opacity:0.5;cursor:not-allowed;padding:9px 18px;box-shadow:none">
                        🗑️ Delete Order Permanently
                    </button>
                </div>
            </form>
        </div>
    </div>

@endsection

@push('scripts')
<script>
    function toggleSelectAll(master) {
        document.querySelectorAll('.order-checkbox').forEach(cb => {
            cb.checked = master.checked;
        });
    }

    function openDeleteOrderModal(orderId, customerName, amount, deleteUrl) {
        document.getElementById('delModalOrderId').textContent = '#' + orderId;
        document.getElementById('delModalCustomer').textContent = customerName;
        document.getElementById('delModalAmount').textContent = amount;
        document.getElementById('singleOrderDeleteForm').action = deleteUrl;

        const sel = document.getElementById('deleteConfirmSelect');
        sel.value = '';
        onDeleteConfirmSelectChange();

        const modal = document.getElementById('deleteOrderModal');
        modal.style.display = 'flex';
    }

    function closeDeleteOrderModal() {
        const modal = document.getElementById('deleteOrderModal');
        modal.style.display = 'none';
    }

    function onDeleteConfirmSelectChange() {
        const sel = document.getElementById('deleteConfirmSelect');
        const btn = document.getElementById('confirmDeleteSubmitBtn');
        const ready = sel.value === 'final_delete_confirm';
        btn.disabled = !ready;
        btn.style.opacity = ready ? '1' : '0.5';
        btn.style.cursor = ready ? 'pointer' : 'not-allowed';
    }

    function validateSingleDeleteConfirm() {
        const sel = document.getElementById('deleteConfirmSelect');
        if (sel.value !== 'final_delete_confirm') {
            alert('Please select "Final Delete Confirm" first.');
            return false;
        }
        return true;
    }

    function confirmBulkAction() {
        const checked = document.querySelectorAll('.order-checkbox:checked');
        const action = document.getElementById('bulkStatusSelect').value;
        if (checked.length === 0) {
            alert('Please select at least one order first.');
            return false;
        }
        if (action === 'final_delete_confirm') {
            return confirm('Permanently delete ' + checked.length + ' selected order(s)? This cannot be undone.');
        }
        return true;
    }

    document.getElementById('deleteOrderModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeDeleteOrderModal();
        }
    });

    // Explicitly mark orders as seen ONLY when the admin actually opens & views the Orders page
    (function acknowledgeViewedOrders() {
        const isDefaultView = {{ !empty($isDefaultOrdersView) ? 'true' : 'false' }};
        const unseenIds = @json($newlySeenOrderIds ?? []);
        if (!isDefaultView || !Array.isArray(unseenIds) || unseenIds.length === 0) {
            return;
        }

        let acknowledged = false;
        async function markNow() {
            if (acknowledged || document.prerendering || document.visibilityState !== 'visible') {
                return;
            }
            acknowledged = true;
            try {
                const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                const res = await fetch('/admin/orders/mark-seen', {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfMeta ? csrfMeta.getAttribute('content') : ''
                    },
                    body: JSON.stringify({ order_ids: unseenIds })
                });
                if (!res.ok) {
                    acknowledged = false;
                    return;
                }
                const data = await res.json();
                if (data && typeof data.unseen_count !== 'undefined' && typeof window.renderOrderBadges === 'function') {
                    window.renderOrderBadges(data.unseen_count);
                }
            } catch (e) {
                acknowledged = false;
            }
        }

        if (document.prerendering) {
            document.addEventListener('prerenderingchange', markNow, { once: true });
        } else if (document.visibilityState === 'visible') {
            markNow();
        } else {
            document.addEventListener('visibilitychange', function onVis() {
                if (document.visibilityState === 'visible') {
                    document.removeEventListener('visibilitychange', onVis);
                    markNow();
                }
            });
        }
    })();
</script>
@endpush
