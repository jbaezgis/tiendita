<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Pedido {{ $order->order_number }}</title>
    <style>
        @page { margin: 28px 32px 60px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #27272a; }
        h1 { font-size: 16px; margin: 0; color: #2e3180; }
        table { width: 100%; border-collapse: collapse; }
        .muted { color: #71717a; }
        .right { text-align: right; }
        .header td { vertical-align: top; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 9px; background: #eef0fb; color: #2e3180; font-weight: bold; }
        .box { border: 1px solid #e4e4e7; border-radius: 6px; padding: 8px 10px; }
        .grid td { width: 50%; vertical-align: top; padding: 0 4px; }
        .items th { background: #2e3180; color: #fff; padding: 6px; text-align: left; font-size: 9px; }
        .items td { padding: 6px; border-bottom: 1px solid #e4e4e7; }
        .items .cancelled td { color: #a1a1aa; text-decoration: line-through; }
        .totals td { padding: 3px 6px; }
        .totals .grand td { font-size: 12px; font-weight: bold; color: #2e3180; border-top: 1px solid #2e3180; }
        .signatures td { width: 50%; padding: 40px 20px 0; text-align: center; }
        .signatures span { display: block; border-top: 1px solid #a1a1aa; padding-top: 4px; }
        footer { position: fixed; bottom: -40px; left: 0; right: 0; font-size: 8px; color: #a1a1aa; text-align: center; }
    </style>
</head>
<body>
    <footer>Tiendita ValoraBrands · Documento interno, no válido como factura fiscal · Generado el {{ now()->format('d/m/Y h:i A') }}</footer>

    <table class="header">
        <tr>
            <td>
                @if($logoBase64)
                    <img src="{{ $logoBase64 }}" alt="Tiendita" style="height: 34px;">
                @endif
            </td>
            <td class="right">
                <h1>Pedido {{ $order->order_number }}</h1>
                <p style="margin: 4px 0;"><span class="badge">{{ $order->getStatusText() }}</span></p>
                <p class="muted" style="margin: 0;">Creado el {{ $order->created_at->format('d/m/Y h:i A') }}</p>
            </td>
        </tr>
    </table>

    <table class="grid" style="margin: 16px 0;">
        <tr>
            <td>
                <div class="box">
                    <strong>Integrante</strong><br>
                    {{ $order->employee?->name }}<br>
                    <span class="muted">Código {{ $order->employee?->code }} · Cédula {{ $order->employee?->cedula }}</span><br>
                    <span class="muted">{{ collect([$order->employee?->company?->name, $order->employee?->department])->filter()->implode(' · ') }}</span>
                </div>
            </td>
            <td>
                <div class="box">
                    <strong>Pago</strong><br>
                    Descuento por nómina{{ $order->installments > 1 ? " en {$order->installments} cuotas de RD$ ".number_format($order->installmentAmount(), 2) : '' }}<br>
                    @if($order->payroll_authorized_at)
                        <span class="muted">Autorizado el {{ $order->payroll_authorized_at->format('d/m/Y h:i A') }}</span><br>
                    @endif
                    @if($order->invoice_reference)
                        <span class="muted">Factura ERP: {{ $order->invoice_reference }}</span>
                    @endif
                </div>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>Código</th>
                <th>Producto</th>
                <th class="right">Cant.</th>
                <th class="right">Precio</th>
                <th>ITBIS</th>
                <th class="right">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @foreach($order->items as $item)
                <tr @class(['cancelled' => $item->status === 'cancelled' && ! in_array($order->status, ['rejected', 'cancelled'])])>
                    <td class="muted">{{ $item->product?->code }}</td>
                    <td>{{ $item->displayName() }}</td>
                    <td class="right">
                        {{ $item->effectiveQuantity() }}
                        @if($item->approved_quantity !== null && $item->approved_quantity !== $item->quantity)
                            <span class="muted">(de {{ $item->quantity }})</span>
                        @endif
                    </td>
                    <td class="right">RD$ {{ number_format($item->price, 2) }}</td>
                    <td>{{ $item->tax_type?->label() }}</td>
                    <td class="right">RD$ {{ number_format($item->subtotal, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table style="margin-top: 10px;">
        <tr>
            <td style="width: 55%; vertical-align: top;">
                @if($order->notes)
                    <div class="box"><strong>Notas del integrante</strong><br>{{ $order->notes }}</div>
                @endif
            </td>
            <td>
                <table class="totals">
                    <tr><td class="muted">Subtotal (base)</td><td class="right">RD$ {{ number_format($order->subtotal, 2) }}</td></tr>
                    <tr><td class="muted">ITBIS</td><td class="right">RD$ {{ number_format($order->tax_total, 2) }}</td></tr>
                    <tr class="grand"><td>Total</td><td class="right">RD$ {{ number_format($order->total, 2) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="signatures">
        <tr>
            <td><span>Entregado por</span></td>
            <td><span>Recibido conforme · {{ $order->employee?->name }}</span></td>
        </tr>
    </table>
</body>
</html>
