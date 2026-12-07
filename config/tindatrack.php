<?php

return [
    // may a tindera cancel her own sales from today? (the owner always can)
    'tindera_can_void' => (bool) env('TINDERA_CAN_VOID', true),

    // the first owner account, used only when the database is empty.
    // no password set = a random one is shown once while seeding
    'owner_name'     => env('OWNER_NAME', 'Louie Jay Pisos'),
    'owner_email'    => env('OWNER_EMAIL', 'admin@tindatrack.ph'),
    'owner_password' => env('OWNER_PASSWORD'),
];
