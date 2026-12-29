<?php

namespace App\Enums;

/**
 * Motivos para corregir una venta. Los valores se guardan en los documentos.
 */
enum NoteOperation: string
{
    case Return = 'return';
    case Discount = 'discount';
    case Charge = 'charge';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Return => 'Devolución de mercancía',
            self::Discount => 'Rebaja o cobro de más',
            self::Charge => 'Cargo o cobro de menos',
            self::Void => 'Anulación de la venta',
        };
    }

    /**
     * Las notas de crédito restan de la venta y las de débito suman.
     *
     * @return 'credit_note'|'debit_note'
     */
    public function documentType(): string
    {
        return $this === self::Charge ? 'debit_note' : 'credit_note';
    }

    /**
     * Las que se eligen en el formulario; la anulación tiene su propio botón.
     *
     * @return list<self>
     */
    public static function selectable(): array
    {
        return [self::Return, self::Discount, self::Charge];
    }
}
