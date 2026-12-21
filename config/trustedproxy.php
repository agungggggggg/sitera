<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted Reverse Proxies
    |--------------------------------------------------------------------------
    |
    | Biarkan kosong (null) saat SITERA berjalan langsung di belakang Nginx
    | pada VPS agar header X-Forwarded-* tidak dapat dipalsukan dari luar.
    | Isi dengan IP/CIDR proxy (pisahkan koma) atau "*" hanya jika aplikasi
    | berada di belakang reverse proxy eksternal seperti Cloudflare/LB.
    |
    */
    'proxies' => env('TRUSTED_PROXIES'),
];
