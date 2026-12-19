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

<p>Zdravo, {{$user->first_name}} {{$user->last_name}},</p>

<p>Vaša narudžbina sa sledećim detaljima je potvrđena.</p>

@if($order->isPickup())
    <p><strong>Lično preuzimanje:</strong> {{ \App\Models\Order\Order::PICKUP_ADDRESS }}, radnim danom po dogovoru.</p>
    <p>Javićemo vam se da dogovorimo vreme. Sačekajte naš poziv ili poruku pre dolaska. Plaćate gotovinom pri preuzimanju ili prenosom na račun pre dolaska. Porudžbinu čuvamo 7 dana od dana poručivanja.</p>
@endif

@include('mail.order-details')

<!-- Poruka o Zatvaranju -->
<p>Hvala vam što ste odabrali SlaDesign. Cenimo vaše poverenje!</p>

</body>
</html>
