@php use App\Models\Order\Order; use App\Models\Order\OrderPricing; @endphp
<!DOCTYPE html>
<html lang="sr">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Preuzimanje porudžbine</title>
</head>
<body style="font-family: Arial, sans-serif;">

<div style="text-align: center; margin-bottom: 20px;">
    <img src="{{ asset('images/mail/logo.jpg') }}" alt="Sla Design" width="100" style="max-width: 100px;">
</div>

<h1 style="text-align: center; color: #333;">Preuzimanje porudžbine</h1>

<p>Zdravo, {{ $user->first_name }} {{ $user->last_name }},</p>

<p>Javljamo vam od kada možete da preuzmete svoju porudžbinu.</p>

<div style="margin: 24px 0; padding: 20px; background: #f6e8e6; text-align: center;">
    <p style="margin: 0 0 6px;">Možete da je preuzmete</p>
    <p style="margin: 0 0 18px; font-size: 22px; font-weight: bold;">{{ $readyAt }}</p>
    <p style="margin: 0 0 6px;">Adresa</p>
    <p style="margin: 0; font-weight: bold;">{{ Order::PICKUP_ADDRESS }}</p>
</div>

<p><strong>Plaćate gotovinom pri preuzimanju ili prenosom na račun:</strong> {{ OrderPricing::format($order->price + $shippingPrice) }}</p>

@include('mail.order-details')

<p>Hvala vam što ste odabrali SlaDesign. Cenimo vaše poverenje!</p>

</body>
</html>
