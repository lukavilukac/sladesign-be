@php use App\Models\Order\OrderPricing; @endphp
{{-- Shared by the customer and the shop mail. Mail clients need absolute image addresses. --}}
@if($order->note)
    <p><strong>Napomena:</strong><br>{!! nl2br(e($order->note)) !!}</p>
@endif
<table style="width: 100%; border-collapse: collapse; margin-top: 20px;">
    <thead>
    <tr>
        <th style="border: 1px solid #ddd; padding: 10px; text-align: left;">Proizvod</th>
        <th style="border: 1px solid #ddd; padding: 10px; text-align: left;">Količina</th>
        <th style="border: 1px solid #ddd; padding: 10px; text-align: left;">Cena</th>
    </tr>
    </thead>
    <tbody>
    @foreach($order->order_lines as $orderLine)
        @php
            $image = $orderLine->product->product_image;
            $imagePath = $image?->thumbnail_path ?: $image?->path;
        @endphp
        <tr>
            <td style="border: 1px solid #ddd; padding: 10px;">
                @if($imagePath)
                    <img src="{{ url($imagePath) }}" alt="" width="80" style="display: block; max-width: 80px; margin-bottom: 8px;">
                @endif
                {{ $orderLine->product->name }}
                @foreach($orderLine->modifiers as $modifier)
                    <br><strong>{{ $modifier->modifier_group_name }}: {{ $modifier->value }}@if($modifier->description) ({{ $modifier->description }})@endif</strong>
                @endforeach
            </td>
            <td style="border: 1px solid #ddd; padding: 10px;">{{ $orderLine->quantity }}</td>
            <td style="border: 1px solid #ddd; padding: 10px;">
                {{ OrderPricing::format($orderLine->price * $orderLine->quantity) }}
                @if($orderLine->quantity > 1)
                    <br><span style="color: #666; font-size: 13px;">{{ $orderLine->quantity }} × {{ OrderPricing::format($orderLine->price) }}</span>
                @endif
            </td>
        </tr>
    @endforeach

    <tr>
        <td colspan="2" style="border: 1px solid #ddd; padding: 10px; text-align: right;"><strong>{{ $order->isPickup() ? 'Lično preuzimanje' : 'Dostava' }}:</strong></td>
        <td style="border: 1px solid #ddd; padding: 10px;"><strong>{{ $shippingPrice > 0 ? OrderPricing::format($shippingPrice) : ($order->isPickup() ? 'Besplatno' : 'Besplatna') }}</strong></td>
    </tr>
    <tr>
        <td colspan="2" style="border: 1px solid #ddd; padding: 10px; text-align: right;"><strong>Broj porudžbine:</strong></td>
        <td style="border: 1px solid #ddd; padding: 10px;"><strong>{{ $order->order_number }}</strong></td>
    </tr>
    <tr>
        <td colspan="2" style="border: 1px solid #ddd; padding: 10px; text-align: right;"><strong>Datum:</strong></td>
        <td style="border: 1px solid #ddd; padding: 10px;"><strong>{{ $order->created_at->timezone('Europe/Belgrade')->format('d. m. Y. H:i:s') }}</strong></td>
    </tr>
    <tr>
        <td colspan="2" style="border: 1px solid #ddd; padding: 10px; text-align: right;"><strong>Ukupno:</strong></td>
        <td style="border: 1px solid #ddd; padding: 10px;"><strong>{{ OrderPricing::format($order->price + $shippingPrice) }}</strong></td>
    </tr>
    </tbody>
</table>
