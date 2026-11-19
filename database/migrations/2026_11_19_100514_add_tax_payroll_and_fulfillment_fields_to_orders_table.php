<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Desglose de ITBIS y costo, descuento por nómina, referencia de factura del ERP y
 * trazabilidad del despacho (listo para entregar, entregado, cancelado).
 *
 * Desde aquí `orders.subtotal` es la base sin ITBIS y `orders.total` lo que paga el integrante.
 * Las líneas guardan una copia del nombre, el costo y el ITBIS del producto al momento del pedido.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('status', 20)->default('pending')->change();
            $table->decimal('tax_total', 10, 2)->default(0)->after('subtotal');
            $table->decimal('cost_total', 10, 2)->nullable()->after('total');
            $table->unsignedTinyInteger('installments')->default(1)->after('cost_total');
            $table->timestamp('payroll_authorized_at')->nullable()->after('installments');
            $table->timestamp('payroll_reported_at')->nullable()->after('payroll_authorized_at');
            $table->string('invoice_reference', 50)->nullable()->after('payroll_reported_at');
            $table->text('admin_notes')->nullable()->after('notes');
            $table->timestamp('ready_at')->nullable()->after('approved_at');
            $table->timestamp('delivered_at')->nullable()->after('ready_at');
            $table->foreignId('delivered_by')->nullable()->after('delivered_at')->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable()->after('delivered_by');
            $table->index(['status', 'created_at']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('status', 20)->default('pending')->change();
            $table->string('product_name')->nullable()->after('product_id');
            $table->decimal('unit_cost', 10, 2)->nullable()->after('price');
            $table->string('tax_type', 20)->default('itbis_18')->after('unit_cost');
            $table->decimal('tax_rate', 5, 4)->default(0.18)->after('tax_type');
            $table->decimal('tax_amount', 10, 2)->default(0)->after('tax_rate');
        });

        $this->backfillExistingOrders();
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['product_name', 'unit_cost', 'tax_type', 'tax_rate', 'tax_amount']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
            $table->dropConstrainedForeignId('delivered_by');
            $table->dropColumn([
                'tax_total', 'cost_total', 'installments', 'payroll_authorized_at', 'payroll_reported_at',
                'invoice_reference', 'admin_notes', 'ready_at', 'delivered_at', 'cancelled_at',
            ]);
        });

        DB::table('orders')->update(['subtotal' => DB::raw('total')]);
    }

    /**
     * Los pedidos anteriores se hicieron con precios que ya incluían ITBIS 18%:
     * se desglosa hacia atrás para que los reportes fiscales incluyan el historial.
     */
    private function backfillExistingOrders(): void
    {
        DB::table('order_items')
            ->orderBy('id')
            ->chunkById(500, function ($items) {
                foreach ($items as $item) {
                    $productName = DB::table('products')->where('id', $item->product_id)->value('name');
                    $taxAmount = round($item->subtotal - $item->subtotal / 1.18, 2);

                    DB::table('order_items')->where('id', $item->id)->update([
                        'product_name' => $productName,
                        'tax_amount' => $taxAmount,
                    ]);
                }
            });

        DB::table('orders')->orderBy('id')->chunkById(500, function ($orders) {
            foreach ($orders as $order) {
                $taxTotal = (float) DB::table('order_items')->where('order_id', $order->id)->sum('tax_amount');
                $isApproved = in_array($order->status, ['approved', 'delivered'], true);

                DB::table('orders')->where('id', $order->id)->update([
                    'tax_total' => $taxTotal,
                    'subtotal' => round($order->total - $taxTotal, 2),
                    'delivered_at' => $order->status === 'delivered' ? $order->updated_at : null,
                    'cancelled_at' => $order->status === 'cancelled' ? $order->updated_at : null,
                ]);

                if ($isApproved) {
                    DB::table('order_items')->where('order_id', $order->id)->update([
                        'approved_quantity' => DB::raw('quantity'),
                        'delivered_quantity' => $order->status === 'delivered' ? DB::raw('quantity') : 0,
                        'status' => $order->status === 'delivered' ? 'delivered' : 'approved',
                    ]);
                }

                if (in_array($order->status, ['rejected', 'cancelled'], true)) {
                    DB::table('order_items')->where('order_id', $order->id)->update(['status' => 'cancelled']);
                }
            }
        });
    }
};
