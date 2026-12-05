<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class Order extends Model
{
    protected $guarded = [];

    protected static bool $adminSeenChecked = false;

    protected $casts = [
        'order_amount' => 'float',
        'subtotal' => 'float',
        'product_discount' => 'float',
        'coupon_discount_amount' => 'float',
        'delivery_charge' => 'float',
        'delivery_address' => 'array',
        'admin_seen_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function () {
            static::ensureAdminSeenColumn();
        });
    }

    /**
     * Ensure `admin_seen_at` column exists on orders table (zero-downtime self-healing for SQLite/Hostinger).
     * Existing historical orders are marked seen on first initialization so only newly arrived orders notify.
     */
    public static function ensureAdminSeenColumn(): void
    {
        if (static::$adminSeenChecked) {
            return;
        }

        try {
            if (Schema::hasTable('orders') && !Schema::hasColumn('orders', 'admin_seen_at')) {
                Schema::table('orders', function (Blueprint $table) {
                    $table->timestamp('admin_seen_at')->nullable();
                });

                DB::table('orders')
                    ->whereNull('admin_seen_at')
                    ->whereNotIn('order_status', ['unconfirmed'])
                    ->update(['admin_seen_at' => now()]);
            }
            static::$adminSeenChecked = true;
        } catch (\Throwable $e) {
            Log::warning('Order::ensureAdminSeenColumn failed: ' . $e->getMessage());
        }
    }

    /**
     * Count finalized customer orders not yet viewed by the admin.
     */
    public static function getUnseenCount(): int
    {
        static::ensureAdminSeenColumn();

        try {
            if (!Schema::hasTable('orders') || !Schema::hasColumn('orders', 'admin_seen_at')) {
                return 0;
            }

            return (int) static::whereNotIn('order_status', ['unconfirmed'])
                ->whereNull('admin_seen_at')
                ->count();
        } catch (\Throwable $e) {
            Log::warning('Order::getUnseenCount failed: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Get IDs of all finalized customer orders not yet viewed by the admin.
     */
    public static function getUnseenIds(): array
    {
        static::ensureAdminSeenColumn();

        try {
            if (!Schema::hasTable('orders') || !Schema::hasColumn('orders', 'admin_seen_at')) {
                return [];
            }

            return static::whereNotIn('order_status', ['unconfirmed'])
                ->whereNull('admin_seen_at')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        } catch (\Throwable $e) {
            Log::warning('Order::getUnseenIds failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Mark specific order IDs as seen by admin.
     */
    public static function markIdsAsSeen(array $ids): int
    {
        static::ensureAdminSeenColumn();

        $cleanIds = array_values(array_filter(array_map('intval', $ids), fn ($id) => $id > 0));
        if (empty($cleanIds)) {
            return 0;
        }

        try {
            if (!Schema::hasTable('orders') || !Schema::hasColumn('orders', 'admin_seen_at')) {
                return 0;
            }

            return (int) static::whereIn('id', $cleanIds)
                ->whereNotIn('order_status', ['unconfirmed'])
                ->whereNull('admin_seen_at')
                ->update(['admin_seen_at' => now()]);
        } catch (\Throwable $e) {
            Log::warning('Order::markIdsAsSeen failed: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Mark all finalized unseen orders as seen by admin and return their IDs.
     */
    public static function markAllAsSeen(): array
    {
        static::ensureAdminSeenColumn();

        try {
            if (!Schema::hasTable('orders') || !Schema::hasColumn('orders', 'admin_seen_at')) {
                return [];
            }

            $unseenIds = static::whereNotIn('order_status', ['unconfirmed'])
                ->whereNull('admin_seen_at')
                ->pluck('id')
                ->all();

            if (!empty($unseenIds)) {
                static::whereIn('id', $unseenIds)->update(['admin_seen_at' => now()]);
            }

            return $unseenIds;
        } catch (\Throwable $e) {
            Log::warning('Order::markAllAsSeen failed: ' . $e->getMessage());
            return [];
        }
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function bankTransfer()
    {
        return $this->hasOne(BankTransfer::class, 'order_id')->latestOfMany();
    }

    public function bankTransfers()
    {
        return $this->hasMany(BankTransfer::class, 'order_id')->orderByDesc('id');
    }

    public function bankTransferLogs()
    {
        return $this->hasMany(BankTransferLog::class, 'order_id')->orderByDesc('id');
    }

    /**
     * Delivery & Shiprocket relationships
     */
    public function shipment()
    {
        return $this->hasOne(Shipment::class, 'order_id')->latestOfMany();
    }

    public function shipments()
    {
        return $this->hasMany(Shipment::class, 'order_id')->orderByDesc('id');
    }

    public function returns()
    {
        return $this->hasMany(ShipmentReturn::class, 'order_id')->orderByDesc('id');
    }

    public function isRazorpay(): bool
    {
        return in_array(strtolower($this->payment_method ?? ''), ['razorpay', 'online', 'online_payment']);
    }

    public function isUpi(): bool
    {
        return in_array(strtolower($this->payment_method ?? ''), ['upi', 'upi_qr', 'upi_payment']);
    }

    public function isBankTransfer(): bool
    {
        return false;
    }

    public function isOnlinePayment(): bool
    {
        return in_array(strtolower($this->payment_method), ['razorpay', 'online_payment', 'online', 'upi_qr', 'online_qr', 'upi']);
    }

    public function isCod(): bool
    {
        return in_array(strtolower($this->payment_method), ['cash_on_delivery', 'cod', 'cash on delivery']);
    }

    public function isPrepaid(): bool
    {
        return !$this->isCod();
    }

    public function requiresVerification(): bool
    {
        return $this->isBankTransfer();
    }

    /**
     * Calculate total weight of order in KG
     */
    public function calculateTotalWeight(): float
    {
        $weight = 0.0;
        foreach ($this->items as $item) {
            $prod = Product::find($item->product_id);
            $itemWeight = $prod && $prod->weight > 0 ? (float)$prod->weight : 0.5;
            if ($itemWeight > 10) {
                // Stored in grams (e.g. 200g, 500g, 1000g) -> convert to KG
                $itemWeight = $itemWeight / 1000;
            }
            $weight += $itemWeight * max(1, (int)$item->quantity);
        }
        return max(0.2, round($weight, 2));
    }

    /**
     * Extract recipient / destination pincode from order delivery address
     */
    public function getDeliveryPincode(): string
    {
        $addr = $this->delivery_address;
        if (is_array($addr)) {
            if (!empty($addr['pincode'])) return (string)$addr['pincode'];
            if (!empty($addr['postal_code'])) return (string)$addr['postal_code'];
            if (!empty($addr['zip'])) return (string)$addr['zip'];
            
            // Regex match 6 digit Indian pincode
            $str = ($addr['address'] ?? '') . ' ' . ($addr['street'] ?? '') . ' ' . ($addr['city'] ?? '');
            if (preg_match('/\b[1-9][0-9]{5}\b/', $str, $matches)) {
                return $matches[0];
            }
        } elseif (is_string($addr)) {
            if (preg_match('/\b[1-9][0-9]{5}\b/', $addr, $matches)) {
                return $matches[0];
            }
        }
        return '400074'; // Default Mumbai Chembur hub pincode fallback
    }

    public function getDeliveryCity(): string
    {
        $addr = $this->delivery_address;
        if (is_array($addr) && !empty($addr['city'])) {
            return (string)$addr['city'];
        }
        $full = is_array($addr) ? ($addr['address'] ?? '') : (string)$addr;
        foreach (['Mumbai', 'Delhi', 'Kolkata', 'Bangalore', 'Bengaluru', 'Chennai', 'Hyderabad', 'Pune', 'Ahmedabad', 'Surat', 'Jaipur', 'Lucknow', 'Kanpur', 'Nagpur', 'Indore', 'Thane', 'Bhopal', 'Visakhapatnam', 'Patna', 'Vadodara', 'Ghaziabad', 'Ludhiana', 'Agra', 'Nashik', 'Faridabad', 'Meerut', 'Rajkot', 'Varanasi', 'Srinagar', 'Aurangabad', 'Dhanbad', 'Amritsar', 'Navi Mumbai', 'Allahabad', 'Howrah', 'Gwalior', 'Jabalpur', 'Coimbatore', 'Vijayawada', 'Jodhpur', 'Madurai', 'Raipur', 'Kota', 'Guwahati', 'Chandigarh', 'Solapur', 'Hubli', 'Noida', 'Gurgaon', 'Bhubaneswar', 'Dehradun', 'Kochi'] as $city) {
            if (stripos($full, $city) !== false) {
                return $city;
            }
        }
        return 'Mumbai';
    }

    public function getDeliveryState(): string
    {
        $addr = $this->delivery_address;
        if (is_array($addr) && !empty($addr['state'])) {
            return (string)$addr['state'];
        }
        $full = is_array($addr) ? ($addr['address'] ?? '') : (string)$addr;
        foreach (['Maharashtra', 'West Bengal', 'Delhi', 'Karnataka', 'Tamil Nadu', 'Gujarat', 'Uttar Pradesh', 'Telangana', 'Andhra Pradesh', 'Kerala', 'Rajasthan', 'Madhya Pradesh', 'Punjab', 'Haryana', 'Bihar', 'Odisha', 'Assam', 'Jharkhand', 'Chhattisgarh', 'Uttarakhand', 'Goa', 'Himachal Pradesh', 'Tripura', 'Meghalaya', 'Manipur', 'Nagaland', 'Mizoram', 'Sikkim', 'Arunachal Pradesh'] as $st) {
            if (stripos($full, $st) !== false) {
                return $st;
            }
        }
        return 'Maharashtra';
    }

    /**
     * Clean delivery address string
     */
    public function getDeliveryAddressFormatted(): string
    {
        $addr = $this->delivery_address;
        if (is_array($addr)) {
            return $addr['address'] ?? ($addr['street'] ?? 'Shop No. 3 & 4, Tower B, Braumonte, Road No. 28-A, Sion Koliwada, Sion, Mumbai, Maharashtra - 400022');
        }
        return (string)($addr ?: 'Shop No. 3 & 4, Tower B, Braumonte, Road No. 28-A, Sion Koliwada, Sion, Mumbai, Maharashtra - 400022');
    }

    public function getCustomerName(): string
    {
        $addr = $this->delivery_address;
        if (is_array($addr) && !empty($addr['contact_person_name'])) {
            return $addr['contact_person_name'];
        }
        if ($this->user) {
            return trim($this->user->f_name . ' ' . $this->user->l_name) ?: ($this->user->name ?: 'TOUCHSTAIN Customer');
        }
        return 'TOUCHSTAIN Customer';
    }

    public function getCustomerPhone(): string
    {
        $addr = $this->delivery_address;
        if (is_array($addr) && !empty($addr['contact_person_number'])) {
            return $addr['contact_person_number'];
        }
        return $this->user->phone ?? '+91 7679416294';
    }

    /**
     * Generate a unique, secure QR token for smart product & order tracking
     */
    public function getQrToken(): string
    {
        $hash = substr(hash('sha256', 'TOUCHSTAINS_QR_' . $this->id . '_' . ($this->created_at ? $this->created_at->timestamp : '1')), 0, 8);
        return 'ORD-' . $this->id . '-' . strtoupper($hash);
    }
}
