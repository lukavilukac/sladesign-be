<!DOCTYPE html>
<html lang="sr">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Potvrda Narudžbine</title>
</head>
<body style="font-family: Arial, sans-serif;">

<!-- Company Logo -->
<div style="text-align: center; margin-bottom: 20px;">
    <img src="{{ asset('images/mail/logo.jpg') }}" alt="Sla Design" width="100" style="max-width: 100px;">
</div>

<!-- Detalji Narudžbine -->
<h1 style="text-align: center; color: #333;">Potvrda Narudžbine</h1>

<p>Zdravo, dobila si narudžbinu od: {{$user->first_name}} {{$user->last_name}}</p>
<p>email: {{$user->email}}</p>
@if($order->isPickup())
<p><strong>LIČNO PREUZIMANJE, paket se ne šalje.</strong></p>
<p>Tel: {{$user->phone_number}}</p>
<p>Javi se kupcu da dogovorite vreme. Plaća gotovinom pri preuzimanju ili prenosom na račun pre dolaska.</p>
@else
<p>Tel: {{$order->shipping->phone_number}}</p>
<p>Drzava: {{$order->shipping->country}}</p>
<p>Grad: {{$order->shipping->city}}</p>
<p>Adresa: {{$order->shipping->address}}</p>
<p>Stan/sprat: {{$order->shipping->apartment}}</p>
@endif

<p>Detalji:</p>
<p><a href="{{ route('admin.orders.show', ['id' => $order->id]) }}">Pogledaj porudžbinu #{{ $order->id }}</a></p>

@include('mail.order-details')

</body>
</html>
