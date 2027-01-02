<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Order extends Model
{
    protected $fillable = [
        'order_number',
        'public_reference',
        'payment_method',
        'wholesale_account_id',
        'customer_user_id',
        'customer_audience',
        'customer_name',
        'phone_normalized',
        'phone_display',
        'delivery_region_id',
        'delivery_region_snapshot',
        'governorate',
        'street',
        'building_identifier',
        'additional_address',
        'delivery_instructions',
        'customer_notes',
        'language',
        'source',
        'status',
        'version',
        'financial_version',
        'responsible_employee_id',
        'confirmed_by',
        'confirmed_at',
        'canceled_by',
        'canceled_at',
        'cancellation_reason',
        'delivered_at',
        'contact_status',
        'last_contacted_at',
        'last_contacted_by',
        'needs_attention',
        'attention_reason',
        'requires_financial_review',
        'financial_review_reason',
        'financial_review_requested_by',
        'financial_review_requested_at',
        'payment_status',
        'original_merchandise_agorot',
        'offer_discount_agorot',
        'promotional_offer_discount_agorot',
        'merchandise_coupon_discount_agorot',
        'manual_discount_agorot',
        'manual_discount_reason',
        'delivery_fee_agorot',
        'delivery_fee_overridden',
        'delivery_fee_override_reason',
        'delivery_coupon_discount_agorot',
        'final_total_agorot',
        'paid_amount_agorot',
        'refunded_amount_agorot',
        'overpayment_detected',
        'currency',
        'accepted_quote_fingerprint',
        'promotional_offers_snapshot',
        'submitted_at',
        'last_edited_at',
        'last_edited_by',
        'policy_accepted_at',
        'terms_version',
        'returns_version',
        'privacy_version',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $order): void {
            if ($order->public_reference === null) {
                do {
                    $reference = 'BW-'.Str::upper(Str::random(16));
                } while (self::where('public_reference', $reference)->exists());
                $order->public_reference = $reference;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'delivery_region_snapshot' => 'array',
            'version' => 'integer',
            'financial_version' => 'integer',
            'confirmed_at' => 'datetime',
            'canceled_at' => 'datetime',
            'delivered_at' => 'datetime',
            'last_contacted_at' => 'datetime',
            'needs_attention' => 'boolean',
            'requires_financial_review' => 'boolean',
            'financial_review_requested_at' => 'datetime',
            'original_merchandise_agorot' => 'integer',
            'offer_discount_agorot' => 'integer',
            'promotional_offer_discount_agorot' => 'integer',
            'merchandise_coupon_discount_agorot' => 'integer',
            'manual_discount_agorot' => 'integer',
            'delivery_fee_agorot' => 'integer',
            'delivery_fee_overridden' => 'boolean',
            'delivery_coupon_discount_agorot' => 'integer',
            'final_total_agorot' => 'integer',
            'paid_amount_agorot' => 'integer',
            'refunded_amount_agorot' => 'integer',
            'overpayment_detected' => 'boolean',
            'promotional_offers_snapshot' => 'array',
            'submitted_at' => 'datetime',
            'last_edited_at' => 'datetime',
            'policy_accepted_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OrderHistory::class)->latest('id');
    }

    public function deliveryRegion(): BelongsTo
    {
        return $this->belongsTo(DeliveryRegion::class);
    }

    public function wholesaleAccount(): BelongsTo
    {
        return $this->belongsTo(User::class, 'wholesale_account_id');
    }

    public function idempotency(): HasOne
    {
        return $this->hasOne(OrderIdempotency::class);
    }

    public function outbox(): HasMany
    {
        return $this->hasMany(NotificationOutbox::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(OrderNote::class)->latest('id');
    }

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class)->latest('id');
    }

    public function responsibleEmployee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_employee_id');
    }

    public function confirmedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function canceledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'canceled_by');
    }

    public function couponReservations(): HasMany
    {
        return $this->hasMany(CouponReservation::class, 'order_reference', 'order_number');
    }

    public function promotionalOfferReservations(): HasMany
    {
        return $this->hasMany(PromotionalOfferReservation::class, 'order_reference', 'order_number');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class)->latest('paid_at')->latest('id');
    }

    public function refundReviews(): HasMany
    {
        return $this->hasMany(RefundReview::class)->latest('id');
    }

    public function refund(): HasOne
    {
        return $this->hasOne(OrderRefund::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(OrderInvoice::class);
    }

    public function invoiceVersions(): HasMany
    {
        return $this->hasMany(OrderInvoiceVersion::class)->orderByDesc('version_number');
    }

    public function lastEditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_edited_by');
    }

    public function financialAudits(): HasMany
    {
        return $this->hasMany(FinancialAudit::class)->latest('id');
    }

    public function returnInquiries(): HasMany
    {
        return $this->hasMany(OrderReturnInquiry::class)->latest('id');
    }

    public function loyaltyMovements(): HasMany
    {
        return $this->hasMany(LoyaltyPointMovement::class)->latest('id');
    }
}
