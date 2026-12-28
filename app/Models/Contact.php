<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Datos comunes de clientes y proveedores. Cada uno tiene su propia tabla.
 *
 * @property int $id
 * @property string $name
 * @property string|null $document_type
 * @property string|null $document_number
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property bool $is_active
 */
#[Fillable(['name', 'document_type', 'document_number', 'phone', 'email', 'address'])]
abstract class Contact extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    /**
     * Documento listo para mostrar, por ejemplo "Pasaporte A123".
     */
    public function documentLabel(): string
    {
        if ($this->document_number === null) {
            return '—';
        }

        /** @var array<string, string> $types */
        $types = config('sisventas.document_types');

        return ($types[$this->document_type] ?? $this->document_type).' '.$this->document_number;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
