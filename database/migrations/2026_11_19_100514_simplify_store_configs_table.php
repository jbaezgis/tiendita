<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La tienda deja de funcionar por temporadas: está abierta todo el año y solo se cierra
 * temporalmente (con mensaje y, opcionalmente, fecha de reapertura automática).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_configs', function (Blueprint $table) {
            $table->dropColumn(['current_season', 'season_start_date', 'season_end_date', 'store_opening_date', 'store_closing_date']);
        });

        Schema::table('store_configs', function (Blueprint $table) {
            $table->boolean('is_open')->default(true)->change();
            $table->decimal('max_order_amount', 10, 2)->nullable()->default(null)->change();
            $table->string('closure_message', 500)->nullable()->after('is_open');
            $table->dateTime('reopens_at')->nullable()->after('closure_message');
            $table->string('purchase_limit_period', 10)->default('order')->after('max_order_amount');
            $table->unsignedTinyInteger('max_installments')->default(1)->after('purchase_limit_period');
            $table->text('store_policies')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('store_configs', function (Blueprint $table) {
            $table->dropColumn(['closure_message', 'reopens_at', 'purchase_limit_period', 'max_installments', 'store_policies']);
        });

        Schema::table('store_configs', function (Blueprint $table) {
            $table->boolean('is_open')->default(false)->change();
            $table->decimal('max_order_amount', 10, 2)->default(10000.00)->change();
            $table->string('current_season')->default('Sin temporada');
            $table->date('season_start_date')->nullable();
            $table->date('season_end_date')->nullable();
            $table->dateTime('store_opening_date')->nullable();
            $table->dateTime('store_closing_date')->nullable();
        });
    }
};
