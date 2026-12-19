@php use App\Mail\OrderShipped; use App\Models\Order\OrderPricing; @endphp
<!DOCTYPE html>
<html lang="sr">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Porudžbina je poslata</title>
</head>
<body style="font-family: Arial, sans-serif;">

<div style="text-align: center; margin-bottom: 20px;">
    <img src="{{ asset('images/mail/logo.jpg') }}" alt="Sla Design" width="100" style="max-width: 100px;">
</div>

<h1 style="text-align: center; color: #333;">Porudžbina je poslata</h1>

<p>Zdravo, {{ $user->first_name }} {{ $user->last_name }},</p>

<p>Vaša porudžbina je poslata Post Expressom. Dostava traje od 1 do 5 radnih dana.</p>

<div style="margin: 24px 0; padding: 20px; background: #f6e8e6; text-align: center;">
    <p style="margin: 0 0 6px;">Broj pošiljke</p>
    <p style="margin: 0 0 18px; font-size: 22px; font-weight: bold;">{{ $order->tracking_number }}</p>
    <a href="{{ OrderShipped::TRACKING_PAGE }}" style="display: inline-block; padding: 14px 28px; background: #332a2d; color: #ffffff; font-weight: bold; text-decoration: none;">Pratite pošiljku</a>
</div>

<p><strong>Kako da pratite pošiljku:</strong> kopirajte broj, kliknite na „Pratite pošiljku“, pa na stranici Pošte Srbije upišite broj i kliknite na „Pratite“. Ako se pošiljka još ne vidi, pokušajte ponovo kasnije.</p>

<p><strong>Adresa za dostavu:</strong> {{ $address }}</p>

<p><strong>Plaćate pouzećem, kada paket stigne:</strong> {{ OrderPricing::format($order->price + $shippingPrice) }}</p>

@include('mail.order-details')

<p>Hvala vam što ste odabrali SlaDesign. Cenimo vaše poverenje!</p>

</body>
</html>
