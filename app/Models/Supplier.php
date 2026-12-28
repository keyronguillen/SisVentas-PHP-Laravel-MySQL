<?php

namespace App\Models;

use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Supplier extends Contact
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory;
}
