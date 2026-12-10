<?php

declare(strict_types=1);

namespace App\Modules\Notification\Exceptions;

use RuntimeException;

/** Thrown by the delivery job to make the queue retry with backoff. */
final class NotificationDeliveryException extends RuntimeException {}
