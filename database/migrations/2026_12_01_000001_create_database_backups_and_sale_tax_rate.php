<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('database_backups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status')->default('pending')->index();
            $table->string('path')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
        Schema::table('sales', fn (Blueprint $table) => $table->decimal('tax_rate', 7, 4)->nullable());
        Schema::table('activity_logs', fn (Blueprint $table) => $table->index('created_at', 'activity_logs_retention_index'));
        foreach (app(\App\Services\Settings::class)->defaults() as $key => $value) {
            \Illuminate\Support\Facades\DB::table('system_settings')->insertOrIgnore([
                'key' => $key, 'value' => $value,
                'type' => in_array($key, ['activity_retention_months', 'backup_keep_count']) ? 'integer' : ($key === 'pos_tax_percent' ? 'decimal' : 'string'),
                'group' => match ($key) {
                    'activity_retention_months', 'backup_keep_count' => 'retention',
                    'receipt_heading', 'receipt_footer', 'pos_tax_percent' => 'sales',
                    default => 'business',
                },
                'is_public' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        \Illuminate\Support\Facades\Cache::forget('system-settings.v1');
    }

    public function down(): void
    {
        Schema::table('activity_logs', fn (Blueprint $table) => $table->dropIndex('activity_logs_retention_index'));
        Schema::table('sales', fn (Blueprint $table) => $table->dropColumn('tax_rate'));
        Schema::dropIfExists('database_backups');
    }
};
