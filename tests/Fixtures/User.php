<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * The host application's own user class.
 */
final readonly class User
{
    public function __construct(public string $id, public bool $active = true)
    {
    }
}
