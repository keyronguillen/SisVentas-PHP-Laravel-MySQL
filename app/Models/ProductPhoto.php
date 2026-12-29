<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $product_id
 * @property string $hash
 * @property string $data Imagen WebP.
 */
#[Fillable(['product_id', 'hash', 'data'])]
class ProductPhoto extends Model
{
    protected $primaryKey = 'product_id';

    public $incrementing = false;

    public $timestamps = false;

    /**
     * La dirección cambia con la foto, así el navegador puede guardarla sin mostrar una antigua.
     */
    public function url(): string
    {
        return route('products.photo', [$this->product_id, 'v' => $this->hash]);
    }
}
