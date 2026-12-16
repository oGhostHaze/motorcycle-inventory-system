<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class Audit
{
    public const FIELDS = [
        'name', 'email', 'role', 'is_active', 'permissions', 'status', 'code', 'sku', 'barcode',
        'category_id', 'subcategory_id', 'warehouse_id', 'inventory_location_id', 'product_id', 'supplier_id',
        'customer_id', 'sale_id', 'purchase_order_id', 'quantity', 'quantity_on_hand', 'quantity_reserved',
        'quantity_available', 'quantity_ordered', 'quantity_received', 'quantity_changed', 'unit_cost', 'is_preferred', 'cost_price', 'selling_price',
        'wholesale_price', 'alt_price1', 'alt_price2', 'alt_price3', 'price', 'unit_price',
        'min_stock_level', 'max_stock_level', 'reorder_point', 'reorder_quantity', 'track_serial',
        'track_warranty', 'warranty_months', 'invoice_number', 'po_number', 'return_number', 'shift_number',
        'subtotal', 'tax_amount', 'tax_rate', 'discount_amount', 'total_amount', 'paid_amount', 'change_amount',
        'payment_method', 'opening_cash', 'closing_cash', 'expected_cash', 'cash_difference',
        'started_at', 'ended_at', 'completed_at', 'received_date', 'order_date', 'movement_type',
        'type', 'reference_type', 'reference_id', 'quantity_before', 'quantity_after', 'quantity_change',
        'business_name', 'business_address', 'business_phone', 'business_email', 'receipt_heading',
        'receipt_footer', 'pos_tax_percent', 'activity_retention_months', 'backup_keep_count',
        'backup_id', 'size', 'sha256', 'count', 'cutoff', 'rows', 'target_database',
    ];

    public function record(string $action, ?Model $model = null, ?string $description = null, ?array $old = null, ?array $new = null): ActivityLog
    {
        $request = app()->bound('request') && !app()->runningInConsole() ? request() : null;

        $actor = auth()->id();
        // A user can delete their own account; the audit FK must then remain null.
        $actor = $actor && \App\Models\User::whereKey($actor)->exists() ? $actor : null;

        return ActivityLog::create([
            'user_id' => $actor, 'action' => $action,
            'model_type' => $model ? get_class($model) : null, 'model_id' => $model?->getKey(),
            'description' => $description ?? str_replace('.', ' ', $action),
            'old_values' => $old === null ? null : Arr::only($old, self::FIELDS),
            'new_values' => $new === null ? null : Arr::only($new, self::FIELDS),
            'ip_address' => $request?->ip(), 'user_agent' => $request ? mb_substr($request->userAgent() ?? '', 0, 1000) : null,
        ]);
    }

    public function modelChanged(Model $model, string $event): void
    {
        $old = $event === 'created' ? [] : Arr::only($model->getRawOriginal(), self::FIELDS);
        $new = $event === 'deleted' ? [] : Arr::only($model->getAttributes(), self::FIELDS);
        if ($event === 'updated') {
            $new = array_intersect_key($new, $model->getChanges());
            $old = array_intersect_key($old, $new);
            if (!$new) {
                if ($model instanceof \App\Models\User && array_intersect(['password', 'two_factor_secret', 'two_factor_confirmed_at'], array_keys($model->getChanges()))) {
                    $this->record('user.security_updated', $model, 'Updated account security credentials');
                }
                return;
            }
        }
        $module = \Illuminate\Support\Str::snake(class_basename($model));
        $action = $event === 'updated' && isset($new['status']) ? (string) $new['status'] : $event;
        $this->record("{$module}.{$action}", $model, class_basename($model)." #{$model->getKey()} {$action}", $old, $new);
    }

    public function prune(): int
    {
        $cutoff = now()->subMonthsNoOverflow((int) app(Settings::class)->get('activity_retention_months'));
        $count = 0;
        do {
            $ids = ActivityLog::where('created_at', '<', $cutoff)->orderBy('id')->limit(500)->pluck('id');
            $deleted = $ids->isEmpty() ? 0 : ActivityLog::whereIn('id', $ids)->delete();
            $count += $deleted;
        } while ($deleted > 0);
        if ($count) {
            $this->record('logs.pruned', null, "Removed {$count} expired activity records", null, ['count' => $count, 'cutoff' => $cutoff->toIso8601String()]);
        }

        return $count;
    }
}
