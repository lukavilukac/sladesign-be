<?php

$url = rtrim(env('SHOP_URL', 'https://sladesign-fe-e9snfoie.on-forge.com'), '/');

return [
    // The storefront. The admin makes the links for Instagram from it, so change SHOP_URL when the shop gets its final domain.
    'url' => $url,

    // Visits are counted only when they come from these sites, so a local or a test storefront changes nothing.
    'hosts' => array_filter([parse_url($url, PHP_URL_HOST), 'sladesignshop.com', 'www.sladesignshop.com']),
];
