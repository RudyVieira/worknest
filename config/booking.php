<?php

return [

    // Délai pour payer une réservation, en minutes. Ensuite, ses places sont libérées.
    'payment_delay' => (int) env('BOOKING_PAYMENT_DELAY', 30),

    // Une réservation payée est intégralement remboursée si elle est annulée au moins
    // ce nombre d'heures avant son début. Ensuite, elle ne l'est plus.
    'refund_hours' => (int) env('BOOKING_REFUND_HOURS', 24),

];
