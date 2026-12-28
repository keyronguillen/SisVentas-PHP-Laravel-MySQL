<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Customer extends Contact
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;
}
