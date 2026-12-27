<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The reservation was not paid with Stripe, or Stripe is not configured.
 */
class RefundUnavailable extends RuntimeException {}
