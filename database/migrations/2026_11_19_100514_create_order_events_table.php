<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de cada pedido: quién lo creó, aprobó, preparó, entregó, rechazó o canceló, y cuándo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        $this->backfillFromOrders();
    }

    public function down(): void
    {
        Schema::dropIfExists('order_events');
    }

    private function backfillFromOrders(): void
    {
        DB::table('orders')->orderBy('id')->chunkById(500, function ($orders) {
            $events = [];

            foreach ($orders as $order) {
                $events[] = ['order_id' => $order->id, 'user_id' => $order->created_by, 'type' => 'created', 'note' => null, 'created_at' => $order->created_at];

                if ($order->approved_at) {
                    $events[] = ['order_id' => $order->id, 'user_id' => $order->approved_by, 'type' => 'approved', 'note' => null, 'created_at' => $order->approved_at];
                }

                if ($order->rejected_at) {
                    $events[] = ['order_id' => $order->id, 'user_id' => $order->rejected_by, 'type' => 'rejected', 'note' => $order->rejection_reason, 'created_at' => $order->rejected_at];
                }

                if ($order->delivered_at) {
                    $events[] = ['order_id' => $order->id, 'user_id' => null, 'type' => 'delivered', 'note' => null, 'created_at' => $order->delivered_at];
                }

                if ($order->cancelled_at) {
                    $events[] = ['order_id' => $order->id, 'user_id' => null, 'type' => 'cancelled', 'note' => null, 'created_at' => $order->cancelled_at];
                }
            }

            DB::table('order_events')->insert($events);
        });
    }
};
