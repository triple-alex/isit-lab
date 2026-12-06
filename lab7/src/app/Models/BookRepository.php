<?php

declare(strict_types=1);

namespace App\Models;

final class BookRepository extends JsonRepository
{
    protected string $name = 'books';
}
