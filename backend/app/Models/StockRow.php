<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

/**
 * Satu baris stok fisik per gerai per produk per batch (FEFO).
 */
// [TAG: MODEL_STOCK_ROW]
class StockRow extends Model
{
    protected $collection = 'stock_rows';

    protected $fillable = [
        'batch',
        'storeId',
        'productId',
        'opening',
        'received',
        'sold',
        'damaged',
        'returned',
        'physical',
        'expires',
        'created',
    ];
}
