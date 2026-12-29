<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * @property string|null $economic_activity
 */
#[Fillable(['name', 'document_type', 'document_number', 'phone', 'email', 'address', 'economic_activity'])]
class Customer extends Contact
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;
}
