<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class Settings
{
    public const RULES = [
        'business_name' => 'required|string|max:120',
        'business_address' => 'nullable|string|max:500',
        'business_phone' => 'nullable|string|max:60',
        'business_email' => 'nullable|email|max:190',
        'receipt_heading' => 'nullable|string|max:190',
        'receipt_footer' => 'nullable|string|max:500',
        'pos_tax_percent' => 'required|numeric|min:0|max:100',
        'activity_retention_months' => 'required|integer|min:1|max:24',
        'backup_keep_count' => 'required|integer|min:1|max:100',
    ];

    public const SECTIONS = [
        'business' => ['business_name', 'business_address', 'business_phone', 'business_email'],
        'sales' => ['receipt_heading', 'receipt_footer', 'pos_tax_percent'],
        'retention' => ['activity_retention_months', 'backup_keep_count'],
    ];

    public function defaults(): array
    {
        return [
            'business_name' => config('app.name'), 'business_address' => '', 'business_phone' => '',
            'business_email' => '', 'receipt_heading' => '', 'receipt_footer' => 'Thank you for your business!',
            'pos_tax_percent' => 0, 'activity_retention_months' => 2, 'backup_keep_count' => 14,
        ];
    }

    public function all(): array
    {
        if (!Schema::hasTable('system_settings')) {
            return $this->defaults();
        }

        return array_replace($this->defaults(), Cache::rememberForever('system-settings.v1', function () {
            return SystemSetting::whereIn('key', array_keys(self::RULES))->get()
                ->mapWithKeys(fn ($row) => [$row->key => $row->typed_value])->all();
        }));
    }

    public function get(string $key): mixed
    {
        if (!array_key_exists($key, self::RULES)) {
            throw new \InvalidArgumentException('Unsupported setting.');
        }

        return $this->all()[$key];
    }

    public function saveSection(string $section, array $values): void
    {
        $keys = self::SECTIONS[$section] ?? throw ValidationException::withMessages(['section' => 'Unknown settings section.']);
        if (array_diff(array_keys($values), $keys)) {
            throw ValidationException::withMessages(['section' => 'Unsupported setting in this section.']);
        }
        $values = Validator::make($values, array_intersect_key(self::RULES, array_flip($keys)))->validate();

        DB::transaction(function () use ($section, $values) {
            $before = array_intersect_key($this->all(), $values);
            foreach ($values as $key => $value) {
                $type = in_array($key, ['activity_retention_months', 'backup_keep_count']) ? 'integer'
                    : ($key === 'pos_tax_percent' ? 'decimal' : 'string');
                SystemSetting::updateOrCreate(['key' => $key], [
                    'value' => $value, 'type' => $type, 'group' => $section, 'is_public' => false,
                ]);
            }
            app(Audit::class)->record('settings.updated', null, "Updated {$section} settings", $before, $values);
            Cache::forget('system-settings.v1');
            DB::afterCommit(fn () => Cache::forget('system-settings.v1'));
        });
    }
}
