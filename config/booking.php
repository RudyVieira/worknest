<?php

return [

    // Délai pour payer une réservation, en minutes. Ensuite, ses places sont libérées.
    'payment_delay' => (int) env('BOOKING_PAYMENT_DELAY', 30),

];
