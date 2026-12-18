<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['withdrawal_requests', 'sandbox_payouts', 'pickup_requests', 'grocery_redemptions'] as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'source_channel')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->string('source_channel', 16)->nullable()->index();
                });
            }
        }

        $this->rebuildSandboxPayoutTrigger(includeSourceChannel: true);
    }

    public function down(): void
    {
        $this->rebuildSandboxPayoutTrigger(includeSourceChannel: false);

        foreach (['withdrawal_requests', 'sandbox_payouts', 'pickup_requests', 'grocery_redemptions'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'source_channel')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropIndex([$tableName.'_source_channel_index']);
                    $table->dropColumn('source_channel');
                });
            }
        }
    }

    private function rebuildSandboxPayoutTrigger(bool $includeSourceChannel): void
    {
        if (! Schema::hasTable('sandbox_payouts')) {
            return;
        }

        $identity = [
            'request_number', 'customer_id', 'rt_id', 'service_area_id', 'amount', 'channel',
            'recipient', 'request_payload', 'payload_hash', 'reference_id', 'provider_key',
            'environment', 'consent_version', 'consented_at', 'created_at',
        ];
        if ($includeSourceChannel) {
            $identity[] = 'source_channel';
        }
        $attachedOnce = ['balance_hold_id', 'provider_id', 'business_id', 'ledger_entry_id', 'reversal_entry_id'];

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS sandbox_payouts_identity_update');
            $condition = implode(' OR ', array_map(static fn (string $field): string => "NEW.{$field} IS NOT OLD.{$field}", $identity));
            $condition .= ' OR '.implode(' OR ', array_map(static fn (string $field): string => "(OLD.{$field} IS NOT NULL AND NEW.{$field} IS NOT OLD.{$field})", $attachedOnce));
            DB::unprepared("CREATE TRIGGER sandbox_payouts_identity_update BEFORE UPDATE ON sandbox_payouts WHEN {$condition} BEGIN SELECT RAISE(ABORT, 'immutable payout identity'); END");
        } else {
            DB::unprepared('DROP TRIGGER IF EXISTS sandbox_payouts_identity_update');
            $condition = implode(' OR ', array_map(static fn (string $field): string => "NOT (NEW.{$field} <=> OLD.{$field})", $identity));
            $condition .= ' OR '.implode(' OR ', array_map(static fn (string $field): string => "(OLD.{$field} IS NOT NULL AND NOT (NEW.{$field} <=> OLD.{$field}))", $attachedOnce));
            DB::unprepared("CREATE TRIGGER sandbox_payouts_identity_update BEFORE UPDATE ON sandbox_payouts FOR EACH ROW BEGIN IF {$condition} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'immutable payout identity'; END IF; END");
        }
    }
};
